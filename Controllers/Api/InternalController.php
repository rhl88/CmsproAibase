<?php

namespace App\Apps\CmsproAibase\Controllers\Api;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\OpenAIApiService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/**
 * Go 通道内部接口
 *
 * 仅供本机「本地服务」应用（cmspro.localservice）的 Go AI 透传处理器调用：
 * - POST /api/aibase/internal/dispatch      决策：给 Go 上游地址、鉴权头、改写后的请求体
 * - POST /api/aibase/internal/log-callback  回调：Go 流结束后回写用量
 *
 * 为什么决策放在 PHP：上游地址、密钥、多 KEY 调度、模型别名都在数据库里，
 * Go 侧不应也无法直接读库。Go 只负责「按决策结果把字节转发出去」，
 * 这样密钥轮换、调度策略改动对所有通道（PHP / Go / 业务应用）同时生效。
 */
class InternalController extends Controller
{
    public function __construct(protected OpenAIApiService $api)
    {
    }

    /**
     * 决策接口
     */
    public function dispatch(Request $request): JsonResponse
    {
        $body = (array) $request->json()->all();
        $path = (string) $request->header('X-Cmspro-Dispatch-Path', 'v1/chat/completions');

        $isModels = $this->isModelsPath($path);

        // 1. 开关未开：对外表现与 PHP 通道一致（404，不暴露应用存在）
        if (! $this->api->enabled()) {
            return $isModels
                ? $this->localError(404, 'API 服务未开启')
                : response()->json(ApiResponse::error(404, 'API 服务未开启'), 404);
        }

        // 2. 鉴权：客户端 Authorization 由 Go 原样带到这里的 request header
        if (! $this->api->authenticate($request->header('Authorization'))) {
            return $isModels
                ? $this->localError(401, '无效的 API 密钥')
                : response()->json(ApiResponse::error(401, '无效的 API 密钥'), 401);
        }

        // 3. models 由 PHP 直接给数据（本地短路），不建租约、不发日志回调
        if ($isModels) {
            return response()->json(ApiResponse::success([
                'local_response' => [
                    'status' => 200,
                    'body' => [
                        'object' => 'list',
                        'data' => $this->api->listModels(),
                    ],
                ],
            ]));
        }

        // 4. 模型解析：客户端传的可能是别名，必须换成真实模型标识再转发
        $clientModel = (string) ($body['model'] ?? '');
        $model = $this->api->resolveModel($clientModel);

        if ($model === null) {
            return response()->json(ApiResponse::error(
                404,
                "模型 {$clientModel} 不存在，请调用 /models 接口查看可用模型"
            ), 404);
        }

        // 5. 请求体改写：真实模型标识回写；流式补 include_usage 以便回调有用量
        $override = null;
        $decoded = json_decode((string) $request->getContent());
        $bodyObj = is_object($decoded) ? ($decoded->body ?? null) : null;

        // 流式判定取「外层声明」或「请求体内声明」之一：Go 侧解出的 stream
        // 放在决策请求外层，而客户端原始请求体里也会有 stream，两者任一为真即是流式
        $stream = ! empty($body['stream']) || ($bodyObj instanceof \stdClass && ! empty($bodyObj->stream));

        if ($bodyObj instanceof \stdClass) {
            $bodyObj->model = $model->model_key;

            if ($stream) {
                $streamOptions = (isset($bodyObj->stream_options) && $bodyObj->stream_options instanceof \stdClass)
                    ? $bodyObj->stream_options
                    : new \stdClass();

                if (! property_exists($streamOptions, 'include_usage')) {
                    $streamOptions->include_usage = true;
                }

                $bodyObj->stream_options = $streamOptions;
            }

            $override = $bodyObj;
        }

        try {
            $target = $this->api->upstreamTarget($model, $stream);
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(503, $e->getMessage()), 503);
        }

        // 6. 租约：回调时凭 dispatch_id 找回上下文，同时防伪造/重放
        $dispatchId = 'dp-' . bin2hex(random_bytes(16));

        Cache::put('cmspro_aibase_dispatch:' . $dispatchId, [
            'model_id' => $model->id,
            'model_key' => $model->model_key,
            'provider_name' => $model->provider?->name ?? '',
            'stream' => $stream ? 1 : 0,
            'client_ip' => (string) ($body['client_ip'] ?? ''),
            'start_time' => microtime(true),
        ], 600);

        $data = [
            'dispatch_id' => $dispatchId,
            'upstream_url' => $target['url'],
            // 鉴权头从决策结果下发：密钥可能来自多 KEY 池，Go 侧无从得知
            'auth_header' => $target['headers']['Authorization']
                ?? $target['headers']['x-api-key']
                ?? $target['headers']['x-goog-api-key']
                ?? '',
            'auth_extra' => (object) array_filter(
                $target['headers'],
                static fn ($k) => ! in_array($k, ['Content-Type', 'Authorization', 'x-api-key', 'x-goog-api-key'], true),
                ARRAY_FILTER_USE_KEY
            ),
            'proxy' => null,
            'account_id' => $model->provider_id,
            'proxy_ip' => null,
            'retry_policy' => $this->api->retryPolicy(),
        ];

        // 只有真改写过才下发：Go 侧拿到 "null" 字面量会误判非空并转发坏 body
        if ($override !== null) {
            $data['body_override'] = $override;
        }

        return response()->json(ApiResponse::success($data));
    }

    /**
     * 日志回调
     *
     * Go 在流结束（成功/失败/中断）后调用。这里只补一条调用日志，
     * 不做密钥健康度维护：密钥级故障已在 PHP 通道与调度器里处理，
     * 让 Go 回调也去改密钥状态会造成两处状态互相覆盖。
     */
    public function logCallback(Request $request): JsonResponse
    {
        $payload = (array) $request->json()->all();
        $dispatchId = (string) ($payload['dispatch_id'] ?? '');

        if ($dispatchId === '') {
            return response()->json(ApiResponse::error(400, '缺少 dispatch_id'), 400);
        }

        // pull 原子消费：重复回调与伪造 ID 都无法命中
        $record = Cache::pull('cmspro_aibase_dispatch:' . $dispatchId);

        if ($record === null) {
            return response()->json(ApiResponse::error(404, 'dispatch 记录不存在或已过期'), 404);
        }

        $model = Model::find($record['model_id']);
        $status = (string) ($payload['status'] ?? 'failed');
        $success = in_array($status, ['success', 'interrupted'], true);

        $duration = (int) ((microtime(true) - (float) $record['start_time']) * 1000);

        try {
            $logger = app(\App\Apps\CmsproAibase\Services\UsageLogger::class);

            $context = [
                'request_id' => $logger->requestId(),
                'consumer' => 'api',
                'scene' => 'api.go',
                'operation' => $record['stream'] ? 'stream' : 'chat',
                'request_payload' => null,
            ];

            $usage = new \App\Apps\CmsproAibase\Support\Usage(
                (int) ($payload['prompt_tokens'] ?? 0),
                (int) ($payload['completion_tokens'] ?? 0),
                (int) ($payload['total_tokens'] ?? 0),
            );

            if ($success) {
                $logger->success($context, $model, $usage, $duration);
            } else {
                $logger->failure(
                    $context,
                    $model,
                    new \App\Apps\CmsproAibase\Support\AiException(
                        (string) ($payload['error_message'] ?? '流式调用失败'),
                        \App\Apps\CmsproAibase\Support\AiException::TYPE_UPSTREAM
                    ),
                    $duration
                );
            }
        } catch (\Throwable $e) {
            // 日志写失败不能反过来影响 Go 的转发结果
            \Illuminate\Support\Facades\Log::warning('AI基座 Go 通道日志回调失败', [
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(ApiResponse::success());
    }

    /**
     * models 端点的本地错误短路
     *
     * 以 local_response 下发原始 JSON 错误体，让客户端拿到的错误形态
     * 与 PHP 通道完全一致（而非 ApiResponse 包装）。
     */
    protected function localError(int $status, string $message): JsonResponse
    {
        return response()->json(ApiResponse::success([
            'local_response' => [
                'status' => $status,
                'body' => [
                    'error' => [
                        'message' => $message,
                        'type' => 'invalid_request_error',
                        'code' => $status,
                    ],
                ],
            ],
        ]));
    }

    protected function isModelsPath(string $path): bool
    {
        $path = ltrim($path, '/');

        if (str_starts_with($path, 'v1/')) {
            $path = substr($path, 3);
        }

        return $path === 'models';
    }
}