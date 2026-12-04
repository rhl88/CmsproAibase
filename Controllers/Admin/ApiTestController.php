<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Http\Responses\ApiResponse;
use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 接口测试页 · 通用 OpenAI 兼容代理
 *
 * 页面支持对接任意 OpenAI 兼容上游（含本基座对外接口 /api/aibase/v1）。
 * 浏览器直连上游会被 CORS / 混合内容拦截，且基座内部端点在登录态失效
 * 时会 302 重定向到登录页（HTML），前端 JSON 解析报
 * "Unexpected token '<'"——因此六类测试统一改为经本控制器代理转发：
 * 前端只请求后台自身路由（有 CSRF 与登录态保障），上游地址与密钥由
 * 管理员在页面填写，服务端用 Guzzle 直接转发并透传上游响应。
 *
 * 仅管理员测试工具：上游地址由管理员填写（SSRF 面向后台高权限场景，
 * 受 admin 鉴权与 workbench.use 权限双重约束），不对外提供。
 */
class ApiTestController extends BaseController
{
    /** 连接超时（秒） */
    private const CONNECT_TIMEOUT = 15;

    /** 常规请求超时（秒） */
    private const REQUEST_TIMEOUT = 300;

    /** 视频请求超时（秒）：需覆盖提交任务 + 服务端轮询（480s）的完整时长 */
    private const VIDEO_TIMEOUT = 600;

    /** 视频轮询：总上限（秒）与间隔（秒） */
    private const VIDEO_POLL_TIMEOUT = 480;
    private const VIDEO_POLL_INTERVAL = 3;

    /** 上游地址统一校验规则：仅接受 http/https，具体归一化在 normalizeBaseUrl 中处理 */
    private const BASE_URL_RULE = ['required', 'string', 'max:500', 'regex:#^https?://#i'];

    /**
     * 渲染接口测试页
     *
     * 无权限时返回 403 提示页（与工作台等其他页面入口一致）。
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.api-test.index');
    }

    /* ─────────── 代理端点 ─────────── */

    /**
     * 对话测试代理：转发 {base_url}/chat/completions
     *
     * stream=true 时 SSE 透传（Guzzle 流式逐块转发，保留上游 [DONE]）；
     * stream=false 时响应体与状态码原样透传（含上游错误 JSON），
     * 让管理员直接看到上游的真实错误结构。json_output 开启时附加
     * response_format: {type: json_object}。
     */
    public function chat(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'messages' => 'required|array|max:200',
            'messages.*.role' => 'required|string|max:30',
            'messages.*.content' => 'required|string|max:20000',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:1|max:100000',
            'stream' => 'nullable|boolean',
            'json_output' => 'nullable|boolean',
        ]);

        $payload = [
            'model' => $validated['model'],
            'messages' => $validated['messages'],
        ];

        if (isset($validated['temperature'])) {
            $payload['temperature'] = (float) $validated['temperature'];
        }
        if (isset($validated['max_tokens'])) {
            $payload['max_tokens'] = (int) $validated['max_tokens'];
        }
        if (! empty($validated['json_output'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $baseUrl = rtrim(trim($validated['base_url']), '/');
        $apiKey = $validated['api_key'] ?? '';

        if (! empty($validated['stream'])) {
            // 必须把 stream 下发进请求体：仅靠 Accept 头部分上游仍会返回
            // 非流式 JSON，前端按 SSE 解析就会得到「模型未返回内容」
            $payload['stream'] = true;

            return $this->proxyChatStream($baseUrl . '/chat/completions', $payload, $apiKey);
        }

        return $this->forwardUpstream('POST', $baseUrl . '/chat/completions', $payload, $apiKey, self::REQUEST_TIMEOUT);
    }

    /**
     * 向量测试代理：转发 {base_url}/embeddings，JSON 透传
     *
     * input 为字符串数组（前端将文本 A / 文本 B 拼为数组），
     * 向量数据原样透传，维度与相似度由前端计算展示。
     */
    public function embed(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'input' => 'required|array|min:1|max:100',
            'input.*' => 'required|string|max:20000',
            'dimensions' => 'nullable|integer|min:1|max:10000',
        ]);

        $payload = ['model' => $validated['model'], 'input' => array_values($validated['input'])];

        if (isset($validated['dimensions'])) {
            $payload['dimensions'] = (int) $validated['dimensions'];
        }

        return $this->forwardUpstream('POST', $this->baseUrl($validated) . '/embeddings', $payload, $validated['api_key'] ?? '', self::REQUEST_TIMEOUT);
    }

    /**
     * 重排测试代理：转发 {base_url}/rerank，JSON 透传
     *
     * documents 为字符串数组（前端按行拆分候选文档），
     * 兼容 Jina / Cohere 等常见返回形状，前端自行适配展示。
     */
    public function rerank(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'query' => 'required|string|max:5000',
            'documents' => 'required|array|min:1|max:100',
            'documents.*' => 'required|string|max:20000',
            'top_n' => 'nullable|integer|min:1|max:100',
        ]);

        $payload = ['model' => $validated['model'], 'query' => $validated['query'], 'documents' => array_values($validated['documents'])];

        if (isset($validated['top_n'])) {
            $payload['top_n'] = (int) $validated['top_n'];
        }

        return $this->forwardUpstream('POST', $this->baseUrl($validated) . '/rerank', $payload, $validated['api_key'] ?? '', self::REQUEST_TIMEOUT);
    }

    /**
     * 图像测试代理：转发 {base_url}/images/generations，JSON 透传
     */
    public function image(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'prompt' => 'required|string|max:10000',
            'size' => 'nullable|string|max:30',
            'n' => 'nullable|integer|min:1|max:4',
        ]);

        $payload = ['model' => $validated['model'], 'prompt' => $validated['prompt']];

        if (! empty($validated['size'])) {
            $payload['size'] = $validated['size'];
        }
        if (! empty($validated['n'])) {
            $payload['n'] = (int) $validated['n'];
        }

        return $this->forwardUpstream('POST', $this->baseUrl($validated) . '/images/generations', $payload, $validated['api_key'] ?? '', self::REQUEST_TIMEOUT);
    }

    /**
     * 音频测试代理：转发 {base_url}/audio/speech
     *
     * 上游返回二进制音频流，转成 {audio_data_url: 'data:<mime>;base64,...'}
     * 的 JSON 返回，前端直接内嵌 <audio> 播放；JSON 形态的 b64 响应同样兜住。
     */
    public function audio(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'input' => 'required|string|max:10000',
            'voice' => 'nullable|string|max:50',
        ]);

        $payload = ['model' => $validated['model'], 'input' => $validated['input']];

        if (! empty($validated['voice'])) {
            $payload['voice'] = $validated['voice'];
        }

        $client = $this->proxyClient(self::REQUEST_TIMEOUT);

        try {
            $response = $client->post($this->baseUrl($validated) . '/audio/speech', [
                'headers' => $this->upstreamHeaders($validated['api_key'] ?? ''),
                'json' => $payload,
            ]);
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(50001, '代理请求失败：' . $e->getMessage()));
        }

        return $this->audioDataUrlResponse($response);
    }

    /**
     * 视频测试代理：提交 {base_url}/videos 并服务端轮询任务状态
     *
     * 兼容两类上游形态（与 OpenAiDriver::video 的判定一致）：
     * 1. 同步网关：响应直接携带 url / b64_json，立即返回；
     * 2. 异步任务（OpenAI /videos 风格）：轮询 GET /videos/{id}，
     *    标准端点不可用时降级 /agnesapi?video_id=&model_name=（agnes 等网关）。
     *
     * 返回约定：{state: completed, video: {...}, task_id} / {state: timeout, task_id} /
     * 失败时统一 ApiResponse::error（message 含失败原因与任务 ID）。
     */
    public function video(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
            'model' => 'required|string|max:200',
            'prompt' => 'required|string|max:10000',
            // OpenAI Videos 兼容网关要求 seconds 为字符串（"4"–"12"）
            'seconds' => 'nullable|integer|min:1|max:120',
            'size' => 'nullable|string|max:30',
            'mode' => 'nullable|string|max:30',
        ]);

        @set_time_limit(0);

        $payload = ['model' => $validated['model'], 'prompt' => $validated['prompt']];

        if (! empty($validated['seconds'])) {
            $payload['seconds'] = (string) (int) $validated['seconds'];
        }
        if (! empty($validated['size'])) {
            $payload['size'] = $validated['size'];
        }
        if (! empty($validated['mode'])) {
            $payload['mode'] = $validated['mode'];
        }

        $context = $this->videoContext($validated);

        $submitted = $this->submitVideoJob($context, $payload);
        if (isset($submitted['error'])) {
            return response()->json(ApiResponse::error(50001, $submitted['error']));
        }

        // 同步网关：响应直接携带可播放内容
        $direct = $this->extractVideoItem($submitted['job']);
        if ($direct !== null) {
            return response()->json(ApiResponse::success([
                'state' => 'completed',
                'video' => $direct,
                'task_id' => (string) ($submitted['job']['id'] ?? ''),
            ]));
        }

        $taskId = (string) ($submitted['job']['id'] ?? '');
        if ($taskId === '') {
            return response()->json(ApiResponse::error(50001, '视频接口返回结构异常：缺少任务 ID'));
        }

        $outcome = $this->pollVideoTask($context, $taskId);

        if ($outcome['state'] === 'failed') {
            return response()->json(ApiResponse::error(50001, $outcome['message']));
        }

        return response()->json(ApiResponse::success($outcome));
    }

    /**
     * 上游模型列表代理：请求 {base_url}/models，JSON 透传
     *
     * 供「测试连接获取模型」按钮使用：弹出模型列表供管理员点击填充模型 ID。
     */
    public function proxyModels(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'base_url' => self::BASE_URL_RULE,
            'api_key' => 'nullable|string|max:500',
        ]);

        return $this->forwardUpstream('GET', $this->baseUrl($validated) . '/models', null, $validated['api_key'] ?? '', self::REQUEST_TIMEOUT);
    }

    /* ─────────── 私有工具：请求转发 ─────────── */

    /**
     * 通用 JSON 转发：上游响应体与状态码原样透传（含错误 JSON）
     *
     * 网络层异常（DNS / 连接失败 / 超时）无法透传，统一包成
     * ApiResponse::error(50001) 让前端可读；上游自身的 4xx/5xx
     * 错误体保持原样，便于管理员按上游文档排查。
     */
    protected function forwardUpstream(string $method, string $url, ?array $payload, string $apiKey, int $timeout)
    {
        $client = $this->proxyClient($timeout);

        $options = ['headers' => $this->upstreamHeaders($apiKey)];
        if ($payload !== null) {
            $options['json'] = $payload;
        }

        try {
            $response = $client->request($method, $url, $options);
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(50001, '代理请求失败：' . $e->getMessage()));
        }

        return response(
            (string) $response->getBody(),
            $response->getStatusCode(),
            ['Content-Type' => $response->getHeaderLine('Content-Type') ?: 'application/json']
        );
    }

    /**
     * 流式对话透传：Guzzle stream=true 逐块转发上游 SSE 给客户端
     *
     * 上游以 data: [DONE] 结尾，原样透传即可终止；上游不可达或返回
     * 错误时以 event: error 的 SSE 事件收尾，前端按流式错误渲染。
     */
    protected function proxyChatStream(string $url, array $payload, string $apiKey): StreamedResponse
    {
        return new StreamedResponse(function () use ($url, $payload, $apiKey) {
            // 关闭所有输出缓冲，保证分块即时下发（与工作台流式接口一致）
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }

            $client = $this->proxyClient(self::REQUEST_TIMEOUT);

            try {
                $upstream = $client->post($url, [
                    'headers' => $this->upstreamHeaders($apiKey, ['Accept' => 'text/event-stream']),
                    'json' => $payload,
                    'stream' => true,
                ]);
            } catch (\Throwable $e) {
                $this->emitSseError('代理请求失败：' . $e->getMessage());
                return;
            }

            $status = $upstream->getStatusCode();
            if ($status >= 400) {
                $this->emitSseError($this->extractUpstreamError((string) $upstream->getBody(), $status));
                return;
            }

            $this->pipeStreamBody($upstream->getBody());
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 逐块读取并转发上游流式响应体
     */
    protected function pipeStreamBody($body): void
    {
        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                continue;
            }

            echo $chunk;

            if (ob_get_level() > 0) {
                @ob_flush();
            }
            flush();
        }
    }

    /**
     * 以 SSE error 事件收尾（上游不可达 / 返回错误体时）
     */
    protected function emitSseError(string $message): void
    {
        echo 'event: error' . "\n";
        echo 'data: ' . json_encode(['message' => $message], JSON_UNESCAPED_UNICODE) . "\n\n";
        flush();
    }

    /**
     * 音频响应 → {audio_data_url} JSON
     *
     * 二进制音频转 base64 数据 URL；JSON 响应兜住错误体与 b64 形态
     * （判定与转换方式参照 OpenAiDriver::audio）。
     */
    protected function audioDataUrlResponse($response)
    {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status >= 400) {
            return response()->json(ApiResponse::error(50001, $this->extractUpstreamError($body, $status)));
        }

        $mime = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));

        if (str_contains($mime, 'json')) {
            $decoded = json_decode($body, true);
            $b64 = is_array($decoded) ? (string) ($decoded['b64_json'] ?? $decoded['audio'] ?? '') : '';

            if ($b64 === '') {
                return response()->json(ApiResponse::error(
                    50001,
                    $this->extractUpstreamError($body, $status) ?: '音频接口返回了无法解析的内容'
                ));
            }

            return response()->json(ApiResponse::success(['audio_data_url' => 'data:audio/mpeg;base64,' . $b64]));
        }

        if ($body === '') {
            return response()->json(ApiResponse::error(50001, '上游未返回音频内容'));
        }

        if ($mime === '' || str_contains($mime, 'octet-stream')) {
            $mime = 'audio/mpeg';
        }

        return response()->json(ApiResponse::success([
            'audio_data_url' => 'data:' . $mime . ';base64,' . base64_encode($body),
        ]));
    }

    /* ─────────── 私有工具：视频任务轮询 ─────────── */

    /**
     * 构造视频任务上下文（提交 / 轮询 / 内容拉取共用）
     *
     * 集中传递客户端、上游地址、密钥与模型名，避免方法参数超过 4 个。
     *
     * @return array{client:Client, base_url:string, api_key:string, model:string}
     */
    protected function videoContext(array $validated): array
    {
        return [
            'client' => $this->proxyClient(self::VIDEO_TIMEOUT),
            'base_url' => $this->baseUrl($validated),
            'api_key' => $validated['api_key'] ?? '',
            'model' => $validated['model'],
        ];
    }

    /**
     * 提交视频生成任务
     *
     * @param array{client:Client, base_url:string, api_key:string, model:string} $context
     * @return array{job?:array, error?:string}
     */
    protected function submitVideoJob(array $context, array $payload): array
    {
        try {
            return ['job' => $this->requestUpstreamJson(
                $context['client'],
                'POST',
                $context['base_url'] . '/videos',
                $payload,
                $context['api_key']
            )];
        } catch (\Throwable $e) {
            return ['error' => '提交视频任务失败：' . $e->getMessage()];
        }
    }

    /**
     * 轮询视频任务直至完成 / 失败 / 超时（上限 480 秒、间隔 3 秒）
     *
     * 标准查询端点 GET /videos/{id} 首次失败后降级兼容网关的
     * /agnesapi?video_id=&model_name= 私有端点并在后续轮询沿用
     * （判定与降级写法参照 OpenAiDriver::queryVideo）。
     *
     * @param array{client:Client, base_url:string, api_key:string, model:string} $context
     * @return array{state:string, task_id:string, video?:array, message?:string}
     */
    protected function pollVideoTask(array $context, string $taskId): array
    {
        $deadline = microtime(true) + self::VIDEO_POLL_TIMEOUT;
        $useCompatQuery = false;

        while (microtime(true) < $deadline) {
            sleep(self::VIDEO_POLL_INTERVAL);

            $status = $this->fetchVideoStatus($context, $taskId, $useCompatQuery);

            if (isset($status['error'])) {
                return ['state' => 'failed', 'task_id' => $taskId, 'message' => $status['error']];
            }

            // 标准端点不可用：后续轮询沿用兼容查询端点
            $useCompatQuery = $useCompatQuery || ($status['compat'] ?? false);

            $state = strtolower((string) ($status['body']['status'] ?? ''));

            if (in_array($state, ['completed', 'succeeded', 'success'], true)) {
                try {
                    $video = $this->videoCompletedItem($context, $taskId, $status['body']);
                } catch (\Throwable $e) {
                    return ['state' => 'failed', 'task_id' => $taskId, 'message' => '拉取视频内容失败：' . $e->getMessage()];
                }

                return ['state' => 'completed', 'task_id' => $taskId, 'video' => $video];
            }

            if (in_array($state, ['failed', 'error', 'cancelled', 'canceled'], true)) {
                $body = $status['body'];
                $reason = (string) ($body['error']['message'] ?? $body['error'] ?? '上游未给出失败原因');

                return ['state' => 'failed', 'task_id' => $taskId, 'message' => "视频生成失败（任务 ID {$taskId}）：{$reason}"];
            }

            // queued / in_progress：继续等待
        }

        // 超时：任务可能仍在上游进行中，前端凭 task_id 提示可稍后到上游查询
        return ['state' => 'timeout', 'task_id' => $taskId];
    }

    /**
     * 查询单次视频任务状态（标准端点优先，失败降级兼容端点）
     *
     * @param array{client:Client, base_url:string, api_key:string, model:string} $context
     * @return array{body:array, compat?:bool}|array{error:string}
     */
    protected function fetchVideoStatus(array $context, string $taskId, bool $useCompatQuery): array
    {
        $status = null;

        if (! $useCompatQuery) {
            try {
                $status = $this->requestUpstreamJson(
                    $context['client'],
                    'GET',
                    $context['base_url'] . '/videos/' . $taskId,
                    null,
                    $context['api_key']
                );

                return ['body' => $status];
            } catch (\Throwable) {
                // 标准端点不可用：本轮直接降级兼容查询端点
            }
        }

        try {
            $status = $this->requestUpstreamJson(
                $context['client'],
                'GET',
                $context['base_url'] . '/agnesapi?video_id=' . urlencode($taskId)
                    . '&model_name=' . urlencode($context['model']),
                null,
                $context['api_key']
            );
        } catch (\Throwable $e) {
            return ['error' => '查询视频任务失败：' . $e->getMessage()];
        }

        return ['body' => $status, 'compat' => true];
    }

    /**
     * 提取已完成视频任务的可播放内容
     *
     * 状态体未直接携带内容时，回退到 GET /videos/{id}/content 拉取二进制。
     *
     * @param array{client:Client, base_url:string, api_key:string, model:string} $context
     * @return array{url?:string, b64?:string, mime:string}
     */
    protected function videoCompletedItem(array $context, string $taskId, array $status): array
    {
        $item = $this->extractVideoItem($status);

        if ($item !== null) {
            return $item;
        }

        $response = $context['client']->get($context['base_url'] . '/videos/' . $taskId . '/content', [
            'headers' => $this->upstreamHeaders($context['api_key']),
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('HTTP ' . $response->getStatusCode());
        }

        $mime = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        $mime = $mime !== '' && ! str_contains($mime, 'octet-stream') ? $mime : 'video/mp4';

        return ['b64' => base64_encode((string) $response->getBody()), 'mime' => $mime];
    }

    /**
     * 从视频接口响应中提取可播放内容（与 OpenAiDriver::extractVideoItem 一致）
     *
     * @return array{url?:string, b64?:string, mime:string}|null
     */
    protected function extractVideoItem(array $data): ?array
    {
        $candidates = [
            $data['video'] ?? null,
            $data['data'][0] ?? null,
            $data,
        ];

        foreach ($candidates as $item) {
            if (! is_array($item)) {
                continue;
            }

            $url = (string) ($item['url'] ?? '');
            $b64 = (string) ($item['b64_json'] ?? $item['b64'] ?? '');

            if ($url !== '') {
                return ['url' => $url, 'mime' => 'video/mp4'];
            }

            if ($b64 !== '') {
                return ['b64' => $b64, 'mime' => (string) ($item['mime'] ?? 'video/mp4')];
            }
        }

        return null;
    }

    /* ─────────── 私有工具：基础件 ─────────── */

    /**
     * 归一化上游地址：去首尾空白与尾斜杠
     *
     * 协议合法性已由 validate 的 regex 规则保证（仅 http/https）。
     */
    protected function baseUrl(array $validated): string
    {
        return rtrim(trim($validated['base_url']), '/');
    }

    /**
     * 构造转发请求头：api_key 非空时携带 Bearer 鉴权
     */
    protected function upstreamHeaders(string $apiKey, array $extra = []): array
    {
        $headers = array_merge(['Accept' => 'application/json'], $extra);

        if (trim($apiKey) !== '') {
            $headers['Authorization'] = 'Bearer ' . trim($apiKey);
        }

        return $headers;
    }

    /**
     * 构造代理用 Guzzle 客户端（统一超时口径：连接 15s，总超时按端点区分）
     */
    protected function proxyClient(int $timeout): Client
    {
        return new Client([
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => $timeout,
            // 关闭「4xx/5xx 抛异常」：上游错误体需要原样透传，不走异常分支
            'http_errors' => false,
        ]);
    }

    /**
     * 请求上游 JSON 并解析（仅 2xx 且 JSON 合法时返回数组，否则抛异常）
     *
     * 供视频任务提交与轮询使用：错误需要中断流程并给出可读原因。
     */
    protected function requestUpstreamJson(Client $client, string $method, string $url, ?array $payload, string $apiKey): array
    {
        $options = ['headers' => $this->upstreamHeaders($apiKey)];
        if ($payload !== null) {
            $options['json'] = $payload;
        }

        $response = $client->request($method, $url, $options);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status >= 400) {
            throw new \RuntimeException($this->extractUpstreamError($body, $status) ?: "上游返回 HTTP {$status}");
        }

        $decoded = json_decode($body, true);

        if (! is_array($decoded)) {
            throw new \RuntimeException('上游返回了无法解析的非 JSON 内容');
        }

        return $decoded;
    }

    /**
     * 从上游错误体提取可读信息（error.message → message → 原文截断）
     */
    protected function extractUpstreamError(string $body, int $status): string
    {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $message = $decoded['error']['message'] ?? $decoded['error']['msg'] ?? $decoded['message'] ?? $decoded['msg'] ?? null;

            if (is_string($message) && $message !== '') {
                return $message;
            }
        }

        $trimmed = trim($body);

        return $trimmed !== '' ? mb_substr($trimmed, 0, 300) : "上游返回 HTTP {$status}";
    }
}
