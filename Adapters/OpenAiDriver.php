<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\ParameterSupport;
use App\Apps\CmsproAibase\Support\Usage;

/**
 * OpenAI 兼容协议驱动
 *
 * 覆盖绝大多数供应商：OpenAI、DeepSeek、月之暗面 Kimi、硅基流动、
 * 阿里云百炼、豆包、智谱、MiniMax、Ollama、各类中转站。
 * 只要上游接受 /chat/completions 即可接入，无需为每家写适配器。
 */
class OpenAiDriver extends AbstractDriver
{
    public static function driverName(): string
    {
        return 'openai';
    }

    public static function driverLabel(): string
    {
        return 'OpenAI 兼容';
    }

    public static function requiresApiKey(): bool
    {
        return true;
    }

    public static function defaultModelsEndpoint(): string
    {
        return '/models';
    }

    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $data = $this->requestJson($provider, 'POST', '/chat/completions', $payload);

        return $this->parseCompletion($data, $model);
    }

    public function stream(Provider $provider, Model $model, array $messages, array $options, callable $onDelta): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $payload['stream'] = true;

        // 请求流式用量：OpenAI 与多数兼容实现支持该字段，
        // 不支持的供应商会忽略，此时用量由字符数估算兜底
        $payload['stream_options'] = ['include_usage' => true];

        $response = $this->sendWithRetry($provider, 'POST', '/chat/completions', $payload, true);

        $text = '';
        $reasoning = '';
        $finishReason = '';
        $usage = new Usage();
        $toolCalls = [];
        $modelKey = $model->model_key;

        foreach ($this->readSse($response) as $raw) {
            $chunk = json_decode($raw, true);

            if (! is_array($chunk)) {
                continue;
            }

            // 部分供应商在流中返回错误对象
            if (isset($chunk['error'])) {
                throw new AiException(
                    (string) ($chunk['error']['message'] ?? '流式响应返回错误'),
                    AiException::TYPE_UPSTREAM,
                    200,
                    $raw
                );
            }

            if (! empty($chunk['model'])) {
                $modelKey = (string) $chunk['model'];
            }

            $choice = $chunk['choices'][0] ?? null;

            if (is_array($choice)) {
                $delta = $choice['delta'] ?? [];
                $content = $this->normalizeTextContent($delta['content'] ?? '');

                if ($content !== '') {
                    $text .= $content;
                    $onDelta($content, ['reasoning' => false]);
                }

                // DeepSeek-R1 等推理模型的思考过程
                $reasoningDelta = $this->normalizeTextContent($delta['reasoning_content'] ?? ($delta['reasoning'] ?? ''));
                if ($reasoningDelta !== '') {
                    $reasoning .= $reasoningDelta;
                    $onDelta($reasoningDelta, ['reasoning' => true]);
                }

                if (! empty($choice['finish_reason'])) {
                    $finishReason = (string) $choice['finish_reason'];
                }

                // 流式工具调用：同一 index 的分片需要拼接
                if (! empty($delta['tool_calls']) && is_array($delta['tool_calls'])) {
                    foreach ($delta['tool_calls'] as $tc) {
                        $index = (int) ($tc['index'] ?? 0);
                        $toolCalls[$index] ??= [
                            'id' => $tc['id'] ?? '',
                            'type' => 'function',
                            'function' => ['name' => '', 'arguments' => ''],
                        ];

                        if (! empty($tc['id'])) {
                            $toolCalls[$index]['id'] = $tc['id'];
                        }
                        if (! empty($tc['function']['name'])) {
                            $toolCalls[$index]['function']['name'] .= $tc['function']['name'];
                        }
                        if (isset($tc['function']['arguments'])) {
                            $toolCalls[$index]['function']['arguments'] .= $tc['function']['arguments'];
                        }
                    }
                }
            }

            // 流末尾单独一帧只带 usage
            if (! empty($chunk['usage']) && is_array($chunk['usage'])) {
                $usage = $this->parseUsage($chunk['usage'], $model);
            }
        }

        $usage = $this->ensureUsage($usage, $messages, $text, $model);

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $usage,
            finishReason: $finishReason !== '' ? $finishReason : (empty($toolCalls) ? 'stop' : 'tool_calls'),
        );

        $result->meta = array_filter([
            'model' => $modelKey,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => $toolCalls !== [] ? array_values($toolCalls) : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    public function embed(Provider $provider, Model $model, array $inputs, array $options = []): array
    {
        if ($inputs === []) {
            return [];
        }

        $payload = [
            'model' => $model->model_key,
            'input' => array_values($inputs),
        ];

        // 部分模型支持指定维度（text-embedding-3-*），供应商不支持会忽略
        if (! empty($options['dimensions'])) {
            $payload['dimensions'] = (int) $options['dimensions'];
        } elseif ($model->dimensions > 0) {
            $payload['dimensions'] = $model->dimensions;
        }

        $data = $this->requestJson($provider, 'POST', '/embeddings', $payload);

        $items = $data['data'] ?? null;

        if (! is_array($items)) {
            throw new AiException('向量接口返回结构异常：缺少 data 字段', AiException::TYPE_UPSTREAM);
        }

        // 上游按 index 返回，必须重排以对齐输入顺序
        usort($items, static fn ($a, $b) => ((int) ($a['index'] ?? 0)) <=> ((int) ($b['index'] ?? 0)));

        $vectors = [];
        foreach ($items as $item) {
            $embedding = $item['embedding'] ?? null;
            if (! is_array($embedding)) {
                throw new AiException('向量接口返回结构异常：embedding 非数组', AiException::TYPE_UPSTREAM);
            }
            $vectors[] = array_map('floatval', $embedding);
        }

        return $vectors;
    }

    public function rerank(Provider $provider, Model $model, string $query, array $documents, array $options = []): array
    {
        if ($documents === []) {
            return [];
        }

        // 硅基流动 / Jina 等采用的 /rerank 契约；OpenAI 官方无此接口
        $payload = [
            'model' => $model->model_key,
            'query' => $query,
            'documents' => array_values($documents),
        ];

        if (isset($options['top_n'])) {
            $payload['top_n'] = (int) $options['top_n'];
        }

        $data = $this->requestJson($provider, 'POST', '/rerank', $payload);

        return $this->parseRerankResults($data);
    }

    public function image(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        // 图生图 / 蒙版编辑走 /images/edits（multipart），纯文生图走 /images/generations
        $sourceImages = $this->collectImageInputs($options);

        if ($sourceImages !== []) {
            return $this->imageEdit($provider, $model, $prompt, $sourceImages, $options);
        }

        $payload = array_merge([
            'model' => $model->model_key,
            'prompt' => $prompt,
            'n' => (int) ($options['n'] ?? 1),
        ], $this->mapParams($model, array_diff_key($options, array_flip(['n']))));

        // 尺寸与宽高比：size 优先（兼容性最好），仅给 aspect_ratio 时
        // 转为 size 或保留字段，由供应方决定——OpenAI 支持 size 不支持比例
        if (empty($payload['size']) && ! empty($payload['aspect_ratio'])) {
            $converted = $this->aspectRatioToSize((string) $payload['aspect_ratio']);

            if ($converted !== null) {
                $payload['size'] = $converted;
                unset($payload['aspect_ratio']);

                $this->addWarning(
                    ParameterSupport::WARN_PARAMETER_UNSUPPORTED,
                    "接口不支持 aspect_ratio，已按比例换算为 size={$converted}",
                    ['parameter' => 'aspect_ratio', 'converted_to' => 'size']
                );
            }
        }

        // 反向提示词：OpenAI 官方不支持，靠模型参数映射到 negative_prompt 字段
        // 或由调用方改用「不要包含…」的正向表述；未映射时省略并告警
        if (! empty($payload['negative_prompt']) && empty($model->param_map['negative_prompt'])) {
            $payload['prompt'] = $payload['prompt'] . '。避免出现：' . $payload['negative_prompt'];
            unset($payload['negative_prompt']);

            $this->addWarning(
                ParameterSupport::WARN_PARAMETER_UNSUPPORTED,
                '该接口不支持 negative_prompt，已改写进正向提示词',
                ['parameter' => 'negative_prompt']
            );
        }

        $data = $this->requestJson($provider, 'POST', '/images/generations', $payload);

        return $this->parseImageResponse($data, $model);
    }

    /**
     * 宽高比换算为常见尺寸
     *
     * OpenAI 系只接受固定尺寸集合，这里映射到最接近的标准档位。
     * 非标准比例返回 null，交由上游裁决（部分供应商原生支持比例）。
     */
    protected function aspectRatioToSize(string $ratio): ?string
    {
        return match ($ratio) {
            '1:1' => '1024x1024',
            '16:9' => '1792x1024',
            '9:16' => '1024x1792',
            '3:2', '4:3' => '1792x1024',
            '2:3', '3:4' => '1024x1792',
            default => null,
        };
    }

    /**
     * 图生图 / 蒙版编辑
     *
     * OpenAI 的 /images/edits 要求 multipart/form-data，与文生图的 JSON
     * 请求完全不同；这里单独构造请求，避免把 JSON 与文件混在一起。
     *
     * @param array<int, array{data:string, mime:string, filename:string}> $images
     */
    protected function imageEdit(Provider $provider, Model $model, string $prompt, array $images, array $options): AiResult
    {
        $multipart = [
            ['name' => 'model', 'contents' => $model->model_key],
            ['name' => 'prompt', 'contents' => $prompt],
            ['name' => 'n', 'contents' => (string) (int) ($options['n'] ?? 1)],
        ];

        if (! empty($options['size'])) {
            $multipart[] = ['name' => 'size', 'contents' => (string) $options['size']];
        }

        // 输出格式：URL 省流量、BASE64 免外链失效，由调用方按存储方式选
        if (! empty($options['response_format'])) {
            $format = strtolower((string) $options['response_format']);

            if (in_array($format, ['url', 'b64_json'], true)) {
                $multipart[] = ['name' => 'response_format', 'contents' => $format];
            }
        }

        // 首张图为待编辑原图，其余作为参考图（部分模型支持多图输入）
        foreach ($images as $index => $image) {
            $field = $index === 0 ? 'image' : 'image[]';

            $multipart[] = [
                'name' => $field,
                'contents' => base64_decode($image['data'], true) ?: $image['data'],
                'filename' => $image['filename'],
                'headers' => ['Content-Type' => $image['mime']],
            ];
        }

        // 蒙版：inpainting 时指定需要重绘的区域
        if (! empty($options['mask'])) {
            $mask = $this->normalizeImageInput($options['mask']);
            if ($mask !== null) {
                $multipart[] = [
                    'name' => 'mask',
                    'contents' => base64_decode($mask['data'], true) ?: $mask['data'],
                    'filename' => $mask['filename'],
                    'headers' => ['Content-Type' => $mask['mime']],
                ];
            }
        }

        $client = $this->makeClient($provider);

        try {
            $response = $client->request('POST', $this->url($provider, '/images/edits'), [
                // multipart 由 Guzzle 自行设置 Content-Type 边界，不能手动覆盖
                'headers' => array_diff_key(
                    $this->headers($provider),
                    array_flip(['Content-Type'])
                ),
                'multipart' => $multipart,
                'http_errors' => false,
                'connect_timeout' => max(1, (int) $provider->connect_timeout),
                'timeout' => max(1, (int) $provider->request_timeout),
            ]);
        } catch (TransferException $e) {
            throw new AiException($e->getMessage(), AiException::TYPE_NETWORK, 0, null, $e);
        }

        $status = $response->getStatusCode();

        if ($status >= 400) {
            $body = $this->readBody($response);

            throw new AiException(
                $this->extractErrorMessage($body, $status),
                $this->classifyStatus($status),
                $status,
                $body
            );
        }

        $decoded = json_decode($this->readBody($response), true);

        if (! is_array($decoded)) {
            throw new AiException('图像编辑接口返回非 JSON 内容', AiException::TYPE_UPSTREAM, $status);
        }

        return $this->parseImageResponse($decoded, $model);
    }

    /**
     * 解析图像响应
     */
    protected function parseImageResponse(array $data, Model $model): AiResult
    {
        $items = $data['data'] ?? [];
        if (! is_array($items)) {
            throw new AiException('图像接口返回结构异常：缺少 data 字段', AiException::TYPE_UPSTREAM);
        }

        $images = [];
        foreach ($items as $item) {
            $image = [];
            if (! empty($item['url'])) {
                $image['url'] = (string) $item['url'];
            }
            if (! empty($item['b64_json'])) {
                $image['b64'] = (string) $item['b64_json'];
            }
            if ($image !== []) {
                $images[] = $image;
            }
        }

        $usage = isset($data['usage']) ? $this->parseUsage($data['usage'], $model) : new Usage();

        return new AiResult(
            data: ['images' => $images],
            text: '',
            usage: $usage,
            meta: ['revised_prompt' => $data['revised_prompt'] ?? null],
        );
    }

    /* ─────────── 视频生成 ─────────── */

    /**
     * 视频生成
     *
     * 兼容两类上游形态：
     * 1. 异步任务（OpenAI /videos 风格）：提交 → 轮询任务 → 拉取二进制内容
     * 2. 同步返回：响应体直接携带 video url / b64_json（部分中转网关）
     *
     * 轮询超时默认 300 秒，可经 poll_timeout / poll_interval 选项调整。
     */
    public function video(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        $payload = array_merge([
            'model' => $model->model_key,
            'prompt' => $prompt,
        ], $this->mapParams($model, $options, $provider));

        // OpenAI Videos 兼容网关（agnes 等）要求 seconds 为字符串（"4"–"12"）
        if (isset($payload['seconds'])) {
            $payload['seconds'] = (string) $payload['seconds'];
        }

        $job = $this->requestJson($provider, 'POST', '/videos', $payload);

        // 同步网关：直接携带可播放内容
        $direct = $this->extractVideoItem($job);
        if ($direct !== null) {
            return new AiResult(
                data: ['videos' => [$direct]],
                text: '',
                usage: isset($job['usage']) ? $this->parseUsage($job['usage'], $model) : new Usage(),
            );
        }

        $videoId = (string) ($job['id'] ?? '');
        if ($videoId === '') {
            throw new AiException('视频接口返回结构异常：缺少任务 ID', AiException::TYPE_UPSTREAM, 0, $job);
        }

        $timeout = max(30, (int) ($options['poll_timeout'] ?? 300));
        $interval = max(1, (int) ($options['poll_interval'] ?? 3));
        $deadline = microtime(true) + $timeout;

        // 轮询端点降级标记：部分 OpenAI Videos 兼容网关（如 agnes）不提供
        // 标准 GET /videos/{id}，仅支持私有查询端点 /agnesapi?video_id=&model_name=，
        // 标准端点首次请求失败后自动切换并在后续轮询沿用
        $useCompatQuery = false;

        while (microtime(true) < $deadline) {
            usleep($interval * 1000000);

            $status = null;

            if (! $useCompatQuery) {
                try {
                    $status = $this->requestJson($provider, 'GET', '/videos/' . $videoId);
                } catch (AiException $e) {
                    $useCompatQuery = true;
                }
            }

            if ($status === null) {
                $status = $this->requestJson($provider, 'GET',
                    '/agnesapi?video_id=' . urlencode($videoId) . '&model_name=' . urlencode($model->model_key));
            }

            $state = strtolower((string) ($status['status'] ?? ''));

            if (in_array($state, ['completed', 'succeeded', 'success'], true)) {
                $item = $this->extractVideoItem($status);

                if ($item === null) {
                    // 任务完成但未直接给内容：拉取二进制视频
                    $content = $this->requestBinary($provider, 'GET', '/videos/' . $videoId . '/content');
                    $mime = $content['mime'] !== '' && ! str_contains($content['mime'], 'octet-stream')
                        ? $content['mime']
                        : 'video/mp4';
                    $item = ['b64' => base64_encode($content['body']), 'mime' => $mime];
                }

                // task_id 供日志与前端追溯：轮询超时/失败后可凭此 ID 到上游人工查询
                return new AiResult(
                    data: ['videos' => [$item], 'task_id' => $videoId],
                    text: '',
                    usage: isset($status['usage']) ? $this->parseUsage($status['usage'], $model) : new Usage(),
                );
            }

            if (in_array($state, ['failed', 'error', 'cancelled', 'canceled'], true)) {
                $reason = (string) ($status['error']['message'] ?? $status['error'] ?? '上游未给出失败原因');

                throw new AiException(
                    "视频生成失败（任务 ID {$videoId}，可凭此 ID 到上游查询详情）：" . $reason,
                    AiException::TYPE_UPSTREAM,
                    0,
                    $status
                );
            }

            // in_progress / queued：继续等待
        }

        throw new AiException(
            "视频生成超时（{$timeout} 秒），任务可能仍在上游进行中，可稍后重试；"
            . "任务 ID {$videoId}，可凭此 ID 到上游查询任务状态",
            AiException::TYPE_TIMEOUT
        );
    }

    /**
     * 反查异步视频任务状态（单次查询）
     *
     * 与 video() 的轮询降级逻辑一致：标准 GET /videos/{id} 不可用时
     * 降级私有查询端点（agnes 等）；已完成则提取可播放内容并附 task_id。
     */
    public function queryVideo(Provider $provider, Model $model, string $taskId): AiResult
    {
        try {
            $status = $this->requestJson($provider, 'GET', '/videos/' . $taskId);
        } catch (AiException) {
            // 标准端点不可用：降级 OpenAI Videos 兼容网关的私有查询端点
            $status = $this->requestJson($provider, 'GET',
                '/agnesapi?video_id=' . urlencode($taskId) . '&model_name=' . urlencode($model->model_key));
        }

        $state = strtolower((string) ($status['status'] ?? ''));

        if (in_array($state, ['completed', 'succeeded', 'success'], true)) {
            $item = $this->extractVideoItem($status);

            if ($item === null) {
                // 任务完成但未直接给内容：拉取二进制视频
                $content = $this->requestBinary($provider, 'GET', '/videos/' . $taskId . '/content');
                $mime = $content['mime'] !== '' && ! str_contains($content['mime'], 'octet-stream')
                    ? $content['mime']
                    : 'video/mp4';
                $item = ['b64' => base64_encode($content['body']), 'mime' => $mime];
            }

            return new AiResult(
                data: ['videos' => [$item], 'task_id' => $taskId, 'state' => 'completed'],
                text: '',
                usage: isset($status['usage']) ? $this->parseUsage($status['usage'], $model) : new Usage(),
            );
        }

        if (in_array($state, ['failed', 'error', 'cancelled', 'canceled'], true)) {
            $reason = (string) ($status['error']['message'] ?? $status['error'] ?? '上游未给出失败原因');

            throw new AiException(
                "视频任务失败（任务 ID {$taskId}）：" . $reason,
                AiException::TYPE_UPSTREAM,
                0,
                $status
            );
        }

        // queued / in_progress / 未知状态：仍在进行
        return new AiResult(
            data: ['state' => $state !== '' ? $state : 'unknown', 'task_id' => $taskId],
            text: '',
        );
    }

    /**
     * 从视频接口响应中提取可播放内容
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

    /**
     * 发起返回二进制内容的请求（带重试）
     *
     * @return array{body:string, mime:string, status:int}
     */
    protected function requestBinary(Provider $provider, string $method, string $path): array
    {
        $response = $this->sendWithRetry($provider, $method, $path);
        $body = $this->readBody($response);
        $status = $response->getStatusCode();
        $mime = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));

        if ($status >= 400 || $body === '') {
            $message = $this->extractErrorMessage($body, $status);

            throw new AiException(
                $message !== '' ? $message : '上游未返回视频内容',
                AiException::TYPE_UPSTREAM,
                $status,
                $body
            );
        }

        return ['body' => $body, 'mime' => $mime, 'status' => $status];
    }

    /* ─────────── 音频生成（语音合成） ─────────── */

    /**
     * 音频生成（OpenAI /audio/speech 风格）
     *
     * 正常返回二进制音频流；部分网关返回 JSON（错误体或 b64_json），均兜住。
     */
    public function audio(Provider $provider, Model $model, string $input, array $options = []): AiResult
    {
        $payload = array_merge([
            'model' => $model->model_key,
            'input' => $input,
            'voice' => (string) ($options['voice'] ?? 'alloy'),
        ], $this->mapParams($model, $options, $provider));

        if (! empty($options['response_format'])) {
            $payload['response_format'] = (string) $options['response_format'];
        }

        if (! empty($options['speed'])) {
            $payload['speed'] = (float) $options['speed'];
        }

        $response = $this->sendWithRetry($provider, 'POST', '/audio/speech', $payload);
        $body = $this->readBody($response);
        $status = $response->getStatusCode();
        $mime = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));

        if ($status >= 400) {
            throw new AiException($this->extractErrorMessage($body, $status), AiException::TYPE_UPSTREAM, $status, $body);
        }

        // JSON 响应：可能是错误体，也可能是 b64 形态的音频
        if (str_contains($mime, 'json')) {
            $decoded = json_decode($body, true);
            $b64 = is_array($decoded) ? (string) ($decoded['b64_json'] ?? $decoded['audio'] ?? '') : '';

            if ($b64 !== '') {
                return new AiResult(data: ['audio' => ['b64' => $b64, 'mime' => 'audio/mpeg']], text: '');
            }

            throw new AiException(
                $this->extractErrorMessage($body, $status) ?: '音频接口返回了无法解析的内容',
                AiException::TYPE_UPSTREAM,
                $status,
                $body
            );
        }

        if ($body === '') {
            throw new AiException('上游未返回音频内容', AiException::TYPE_UPSTREAM, $status);
        }

        return new AiResult(
            data: [
                'audio' => [
                    'b64' => base64_encode($body),
                    'mime' => $mime !== '' && ! str_contains($mime, 'octet-stream') ? $mime : 'audio/mpeg',
                ],
            ],
            text: '',
        );
    }

    /**
     * 收集图像生成选项中的输入图片
     *
     * 支持三种写法，便于调用方按已有数据形态选择：
     * - image / images：单个或数组
     * - 每个元素可为 base64 字符串、data URL 或 ['dat/url' => ...]
     *
     * @return array<int, array{data:string, mime:string, filename:string}>
     */
    protected function collectImageInputs(array $options): array
    {
        $raw = $options['images'] ?? ($options['image'] ?? null);

        if ($raw === null || $raw === '') {
            return [];
        }

        if (! is_array($raw) || isset($raw['data']) || isset($raw['url'])) {
            $raw = [$raw];
        }

        $result = [];
        foreach ($raw as $item) {
            $normalized = $this->normalizeImageInput($item);
            if ($normalized !== null) {
                $result[] = $normalized;
            }
        }

        return $result;
    }

    /**
     * 归一化单个图片输入为 base64
     *
     * 公网 URL 需要先下载，这里不代劳——下载属于调用方职责
     * （可能涉及鉴权、防盗链、体积限制），基座只接受内联数据。
     *
     * @return array{data:string, mime:string, filename:string}|null
     */
    protected function normalizeImageInput(mixed $input): ?array
    {
        $raw = is_array($input)
            ? ($input['data'] ?? $input['b64'] ?? $input['base64'] ?? $input['url'] ?? null)
            : $input;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        if (preg_match('#^data:([^;]+);base64,(.+)$#s', $raw, $m) === 1) {
            return [
                'data' => $m[2],
                'mime' => $m[1],
                'filename' => $this->guessImageFilename($m[1]),
            ];
        }

        // 裸 base64：无法判断格式，按 PNG 处理（OpenAI 支持 png/webp/jpg）
        return [
            'data' => $raw,
            'mime' => 'image/png',
            'filename' => 'image.png',
        ];
    }

    /**
     * 按 MIME 推断文件名
     */
    protected function guessImageFilename(string $mime): string
    {
        $ext = match (strtolower($mime)) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'png',
        };

        return 'image.' . $ext;
    }

    public function listModels(Provider $provider): array
    {
        $endpoint = $provider->models_endpoint ?: self::defaultModelsEndpoint();
        $data = $this->requestJson($provider, 'GET', $endpoint);

        $items = $data['data'] ?? $data['models'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            // OpenAI 返回 {id:..}，Ollama 兼容层返回 {name:..}
            $key = $item['id'] ?? $item['name'] ?? null;
            if (! is_string($key) || $key === '') {
                continue;
            }
            $result[] = ['key' => $key, 'name' => (string) ($item['name'] ?? $key)];
        }

        return $result;
    }

    /**
     * 构造请求体
     */
    protected function buildPayload(Model $model, array $messages, array $options): array
    {
        $messages = $this->cleanMessages($messages);

        // 视觉能力未开启时，把多模态片段压平为纯文本，避免上游 400；
        // 开启时把文件简写统一成标准形状
        if (! $model->can('vision')) {
            $messages = $this->flattenMultimodal($messages);
        } else {
            $messages = $this->normalizeMultimodalParts($messages);
        }

        $payload = array_merge(
            ['model' => $model->model_key, 'messages' => $messages],
            $this->mapParams($model, $options)
        );

        // 推理强度：基座统一用 reasoning_effort，OpenAI 系放在顶层，
        // 部分供应商要求放在 reasoning.effort 子对象，由 param_map 覆盖处理
        if (isset($payload['reasoning_effort'])) {
            $effort = strtolower((string) $payload['reasoning_effort']);

            if (! in_array($effort, ['low', 'medium', 'high'], true)) {
                unset($payload['reasoning_effort']);
                $this->addWarning(
                    ParameterSupport::WARN_PARAMETER_UNSUPPORTED,
                    "reasoning_effort 取值「{$effort}」不合法，仅支持 low/medium/high，已省略",
                    ['parameter' => 'reasoning_effort']
                );
            } else {
                $payload['reasoning_effort'] = $effort;
            }
        }

        // 部分供应商不接受 parallel_tool_calls，映射未声明时按原生字段透传，
        // 不支持的会走 unsupported_params 声明机制

        // 工具调用：能力未开启时静默移除，防止把不支持的工具参数发给上游
        if (! empty($payload['tools'])) {
            if (! $model->can('tools')) {
                unset($payload['tools'], $payload['tool_choice'], $payload['parallel_tool_calls']);

                // 必须在 unset 之前判断是否有工具被移除，否则告警永远不会触发
                $this->addWarning(
                    ParameterSupport::WARN_CAPABILITY_DEGRADED,
                    '模型未声明工具调用能力，工具参数已移除，模型将无法调用工具',
                    ['capability' => 'tools']
                );
            }
        } else {
            // 工具为空数组时同样清理关联参数，避免上游因空 tools 报错
            unset($payload['tools'], $payload['tool_choice'], $payload['parallel_tool_calls']);
        }

        // 视觉能力降级时也要告知调用方，避免以为图片被模型看到
        if (! $model->can('vision') && $this->hasMediaParts($messages)) {
            $this->addWarning(
                ParameterSupport::WARN_CAPABILITY_DEGRADED,
                '模型未声明视觉能力，图片已转为文字占位，模型无法看到图片内容',
                ['capability' => 'vision']
            );
        }

        return $payload;
    }

    /**
     * 判断消息中是否含图片/文件片段
     */
    protected function hasMediaParts(array $messages): bool
    {
        foreach ($messages as $message) {
            $content = $message['content'] ?? null;

            if (! is_array($content)) {
                continue;
            }

            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }

                $type = $part['type'] ?? '';
                if ($type === 'image_url' || $type === 'image' || $type === 'file') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 归一化文件片段
     *
     * OpenAI 的文件输入有两种写法：
     * - {type:file, file:{file_data:"data:...", filename:"a.pdf"}}（内联 base64）
     * - {type:file, file:{file_id:"file-xxx"}}（已上传到 Files API）
     *
     * 输入简写（调用方常用）：
     * - {type:'file', data:'data:application/pdf;base64,...', filename:'a.pdf'}
     * - {type:'file', base64:'...', mime:'application/pdf', filename:'a.pdf'}
     *
     * @return array|null 归一化后的片段，无法识别时返回 null
     */
    protected function normalizeFilePart(array $part): ?array
    {
        // 已经是标准形状，直接透传
        if (isset($part['file']) && is_array($part['file'])) {
            $file = $part['file'];

            if (! empty($file['file_id'])) {
                return ['type' => 'file', 'file' => ['file_id' => (string) $file['file_id']]];
            }

            if (! empty($file['file_data'])) {
                $result = ['type' => 'file', 'file' => ['file_data' => (string) $file['file_data']]];

                if (! empty($file['filename'])) {
                    $result['file']['filename'] = (string) $file['filename'];
                }

                return $result;
            }

            return null;
        }

        // 简写：data / base64 / url
        $raw = $part['data'] ?? $part['base64'] ?? $part['file_data'] ?? $part['url'] ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        // 已是 data URL
        if (str_starts_with($raw, 'data:')) {
            $file = ['file_data' => $raw];
            if (! empty($part['filename'])) {
                $file['filename'] = (string) $part['filename'];
            }

            return ['type' => 'file', 'file' => $file];
        }

        // 公网 URL：OpenAI 不接受外链文件，需调用方先下载后传 base64
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return null;
        }

        // 裸 base64：拼成 data URL，MIME 取调用方声明，缺省按纯文本
        $mime = (string) ($part['mime'] ?? $part['mime_type'] ?? 'text/plain');
        $file = ['file_data' => 'data:' . $mime . ';base64,' . $raw];

        if (! empty($part['filename'])) {
            $file['filename'] = (string) $part['filename'];
        }

        return ['type' => 'file', 'file' => $file];
    }

    /**
     * 多模态片段压平为文本
     *
     * 图片片段在无视觉能力时退化为占位说明，提示模型「此处有图但不可见」，
     * 而不是静默丢弃导致模型答非所问。
     */
    protected function flattenMultimodal(array $messages): array
    {
        foreach ($messages as &$message) {
            $content = $message['content'] ?? null;

            if (! is_array($content)) {
                continue;
            }

            $text = '';
            foreach ($content as $part) {
                if (! is_array($part)) {
                    $text .= (string) $part;
                    continue;
                }

                $type = $part['type'] ?? '';

                if ($type === 'text') {
                    $text .= (string) ($part['text'] ?? '');
                } elseif ($type === 'image_url' || $type === 'image') {
                    $text .= '[图片]';
                } elseif ($type === 'file') {
                    $text .= '[文件：' . (string) ($part['filename'] ?? '') . ']';
                }
            }

            $message['content'] = $text;
        }
        unset($message);

        return $messages;
    }

    /**
     * 预处理消息中的多模态片段
     *
     * 图片保持原样（协议本身就支持），文件片段需要从简写统一成
     * OpenAI 的 {type:file,file:{...}} 形状；识别不了的文件片段
     * 退化为文本占位，避免整个请求因单条脏数据失败。
     */
    protected function normalizeMultimodalParts(array $messages): array
    {
        foreach ($messages as &$message) {
            $content = $message['content'] ?? null;

            if (! is_array($content)) {
                continue;
            }

            $normalized = [];
            foreach ($content as $part) {
                if (! is_array($part)) {
                    $normalized[] = ['type' => 'text', 'text' => (string) $part];
                    continue;
                }

                if (($part['type'] ?? '') === 'file') {
                    $filePart = $this->normalizeFilePart($part);

                    if ($filePart !== null) {
                        $normalized[] = $filePart;
                    } else {
                        $normalized[] = [
                            'type' => 'text',
                            'text' => '[文件：' . (string) ($part['filename'] ?? '未命名') . '（未能读取内容）]',
                        ];
                    }
                    continue;
                }

                $normalized[] = $part;
            }

            $message['content'] = $normalized;
        }
        unset($message);

        return $messages;
    }

    /**
     * 解析非流式响应
     */
    protected function parseCompletion(array $data, Model $model): AiResult
    {
        $choice = $data['choices'][0] ?? null;

        if (! is_array($choice)) {
            throw new AiException('对话接口返回结构异常：缺少 choices', AiException::TYPE_UPSTREAM);
        }

        $message = $choice['message'] ?? [];
        $text = $this->normalizeTextContent($message['content'] ?? '');
        $reasoning = $this->normalizeTextContent($message['reasoning_content'] ?? ($message['reasoning'] ?? ''));

        $usage = isset($data['usage']) && is_array($data['usage'])
            ? $this->parseUsage($data['usage'], $model)
            : $this->ensureUsage(new Usage(), [], $text, $model);

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $usage,
            finishReason: (string) ($choice['finish_reason'] ?? 'stop'),
        );

        $result->meta = array_filter([
            'model' => $data['model'] ?? $model->model_key,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => ! empty($message['tool_calls']) ? $message['tool_calls'] : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    /**
     * 归一化 usage
     *
     * 兼容 prompt_tokens/completion_tokens 与 input_tokens/output_tokens 两套命名。
     */
    protected function parseUsage(array $usage, Model $model): Usage
    {
        $prompt = (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
        $completion = (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
        $total = (int) ($usage['total_tokens'] ?? ($prompt + $completion));

        return new Usage($prompt, $completion, $total, $this->estimateCost($model, $prompt, $completion));
    }

    /**
     * 用量兜底估算
     *
     * 上游未返回 usage 时（部分中转站如此），按字符数粗估：中文约 1 字 1 token，
     * 英文约 4 字符 1 token，取 1.6 字符/token 作为折中系数。
     */
    protected function ensureUsage(Usage $usage, array $messages, string $text, Model $model): Usage
    {
        if ($usage->totalTokens > 0) {
            return $usage;
        }

        $promptChars = 0;
        foreach ($messages as $message) {
            $content = $message['content'] ?? '';
            $promptChars += mb_strlen(is_string($content) ? $content : json_encode($content, JSON_UNESCAPED_UNICODE));
        }

        $prompt = (int) ceil($promptChars / 1.6);
        $completion = (int) ceil(mb_strlen($text) / 1.6);

        return new Usage(
            $prompt,
            $completion,
            $prompt + $completion,
            $this->estimateCost($model, $prompt, $completion)
        );
    }

    /**
     * 按模型定价估算费用（单价：元 / 千 token）
     */
    protected function estimateCost(Model $model, int $promptTokens, int $completionTokens): float
    {
        $input = $model->pricePer('input');
        $output = $model->pricePer('output');

        if ($input <= 0 && $output <= 0) {
            return 0.0;
        }

        return ($promptTokens / 1000) * $input + ($completionTokens / 1000) * $output;
    }

    /**
     * 解析重排结果，兼容多种返回形状
     */
    protected function parseRerankResults(array $data): array
    {
        $items = $data['results'] ?? $data['data'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        $results = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $index = $item['index'] ?? $item['document_index'] ?? null;
            if ($index === null) {
                continue;
            }

            $results[] = [
                'index' => (int) $index,
                'score' => (float) ($item['relevance_score'] ?? $item['score'] ?? 0),
            ];
        }

        usort($results, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return $results;
    }
}