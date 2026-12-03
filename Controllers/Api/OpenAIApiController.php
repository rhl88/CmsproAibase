<?php

namespace App\Apps\CmsproAibase\Controllers\Api;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\OpenAIApiService;
use App\Apps\CmsproAibase\Support\AiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 对外 OpenAI 兼容接口
 *
 * 让外部客户端（各类 AI 工具、其他系统）能直接使用基座里配置好的供应商与密钥，
 * 不必在每处再配一遍。入站只做 OpenAI Chat Completions 一种协议：基座内部的
 * 统一请求形状就是 OpenAI，别的协议在驱动层已经翻译过，这里再引入一套入站协议
 * 只会让排查路径翻倍。
 *
 * 鉴权只认一个全局 API 密钥（可在设置页留空，仅限内网调试）。
 */
class OpenAIApiController extends Controller
{
    public function __construct(protected OpenAIApiService $api)
    {
    }

    /**
     * GET /api/aibase/v1/models
     */
    public function models(Request $request): JsonResponse
    {
        if (! $this->api->enabled()) {
            return $this->error(404, 'API 服务未开启', 'invalid_request_error');
        }

        if (! $this->api->authenticate($request->header('Authorization'))) {
            return $this->error(401, '无效的 API 密钥', 'authentication_error');
        }

        return response()->json([
            'object' => 'list',
            'data' => $this->api->listModels(),
        ]);
    }

    /**
     * POST /api/aibase/v1/chat/completions
     *
     * 非流式直接返回上游 JSON；流式原样透传 SSE 字节（不做协议转换），
     * 让客户端拿到与直连上游一致的格式。
     */
    public function chatCompletions(Request $request): mixed
    {
        if (! $this->api->enabled()) {
            return $this->error(404, 'API 服务未开启', 'invalid_request_error');
        }

        if (! $this->api->authenticate($request->header('Authorization'))) {
            return $this->error(401, '无效的 API 密钥', 'authentication_error');
        }

        $payload = (array) $request->json()->all();

        if (empty($payload['messages']) || ! is_array($payload['messages'])) {
            return $this->error(400, 'messages 不能为空', 'invalid_request_error');
        }

        $clientModel = (string) ($payload['model'] ?? '');
        $model = $this->api->resolveModel($clientModel);

        if ($model === null) {
            return $this->error(
                404,
                "模型 {$clientModel} 不存在，请调用 /models 接口查看可用模型",
                'model_not_found'
            );
        }

        // 回写真实模型标识：客户端可能传的是数字 ID 或 provider/model 形式
        $payload['model'] = $model->model_key;

        $stream = ! empty($payload['stream']);

        // 流式请求补 include_usage：上游不回 usage 就没法记 token 消耗
        if ($stream) {
            $streamOptions = (array) ($payload['stream_options'] ?? []);
            if (! array_key_exists('include_usage', $streamOptions)) {
                $streamOptions['include_usage'] = true;
            }
            $payload['stream_options'] = $streamOptions;
        }

        try {
            $target = $this->api->upstreamTarget($model, $stream);
        } catch (AiException $e) {
            return $this->error(503, $e->friendlyMessage(), 'upstream_unavailable');
        }

        if ($stream) {
            return $this->streamThrough($target, $payload);
        }

        try {
            $result = $this->api->request($target, $payload, app(\App\Apps\CmsproAibase\Services\SettingService::class)->requestTimeout());
        } catch (AiException $e) {
            return $this->error(502, $e->friendlyMessage(), 'upstream_error');
        }

        if (is_string($result['body'])) {
            return response($result['body'], $result['status'])
                ->header('Content-Type', 'application/json');
        }

        return response()->json($result['body'], $result['status']);
    }

    /**
     * 流式透传
     *
     * 上游字节原样写给客户端，不做协议转换——客户端已经按 OpenAI 格式
     * 发请求，上游回的也是同一格式，中间再解析重组只会引入兼容性问题。
     */
    protected function streamThrough(array $target, array $payload): StreamedResponse
    {
        $service = $this->api;
        $timeout = app(\App\Apps\CmsproAibase\Services\SettingService::class)->requestTimeout();

        return new StreamedResponse(function () use ($service, $target, $payload, $timeout) {
            @ini_set('zlib.output_compression', '0');

            $started = false;

            // 首个数据块到达时才发响应头：上游若在建立阶段就失败，
            // 还能改写 HTTP 状态码，而不是先发 200 再塞一个错误 JSON
            $start = function () use (&$started) {
                if ($started) {
                    return;
                }

                $started = true;
                http_response_code(200);
                header('Content-Type: text/event-stream; charset=utf-8');
                header('Cache-Control: no-cache, no-transform');
                header('X-Accel-Buffering: no');
            };

            try {
                $service->streamRequest($target, $payload, $timeout, function (string $chunk) use ($start) {
                    $start();
                    echo $chunk;
                    flush();
                });
            } catch (AiException $e) {
                if (! $started) {
                    http_response_code($e->httpStatus > 0 ? $e->httpStatus : 502);
                    header('Content-Type: application/json');

                    echo json_encode([
                        'error' => [
                            'message' => $e->friendlyMessage(),
                            'type' => $e->errorType,
                        ],
                    ], JSON_UNESCAPED_UNICODE);

                    return;
                }

                // 已经开始输出：只能在流里补一个错误事件，客户端能解析到
                echo 'data: ' . json_encode([
                    'error' => ['message' => $e->friendlyMessage(), 'type' => $e->errorType],
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            }

            if (! $started) {
                // 上游 200 但一个字节都没给：给客户端可解析的空流结束
                $start();
                echo "data: [DONE]\n\n";
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * OpenAI 风格错误体
     *
     * 客户端库（openai-python/js 等）按 error.message 展示，按 error.code
     * 分支处理，因此不能用基座内部的 ApiResponse 结构。
     */
    protected function error(int $status, string $message, string $type): JsonResponse
    {
        return response()->json([
            'error' => [
                'message' => $message,
                'type' => $type,
                'code' => $status,
            ],
        ], $status);
    }
}