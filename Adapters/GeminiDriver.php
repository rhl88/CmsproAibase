<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Usage;

/**
 * Google Gemini generateContent 协议驱动
 *
 * 与 OpenAI 的关键差异：
 * - 路径为 /models/{model}:generateContent，流式为 :streamGenerateContent?alt=sse
 * - 鉴权可走 x-goog-api-key 头（比 URL 带 key 更安全），或 ?key= 查询参数
 * - 角色只有 user/model，system 放到 systemInstruction
 * - 生成参数集中在 generationConfig
 * - 内容块为 parts[{text}] / parts[{inlineData:{mimeType,data}}]
 * - 工具调用是 parts 里的 functionCall，结果用 functionResponse 回传
 */
class GeminiDriver extends AbstractDriver
{
    public static function driverName(): string
    {
        return 'gemini';
    }

    public static function driverLabel(): string
    {
        return 'Google Gemini';
    }

    public static function requiresApiKey(): bool
    {
        return true;
    }

    public static function defaultModelsEndpoint(): string
    {
        return '/models';
    }

    /**
     * Gemini 用 x-goog-api-key 头鉴权
     */
    protected function usesBearerAuth(): bool
    {
        return false;
    }

    protected function authHeaders(Provider $provider): array
    {
        // 走 apiKeyFor() 而不是直接读 api_key，多 KEY 模式下才能取到调度器选中的密钥
        $key = $this->apiKeyFor($provider);

        if ($key === '') {
            return [];
        }

        return ['x-goog-api-key' => $key];
    }

    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $path = '/models/' . rawurlencode($model->model_key) . ':generateContent';

        $data = $this->requestJson($provider, 'POST', $path, $payload);

        return $this->parseCandidate($data, $model);
    }

    public function stream(Provider $provider, Model $model, array $messages, array $options, callable $onDelta): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $path = '/models/' . rawurlencode($model->model_key) . ':streamGenerateContent?alt=sse';

        $response = $this->sendWithRetry($provider, 'POST', $path, $payload, true);

        $text = '';
        $reasoning = '';
        $usage = new Usage();
        $finishReason = '';
        $toolCalls = [];

        foreach ($this->readSse($response) as $raw) {
            $chunk = json_decode($raw, true);

            if (! is_array($chunk)) {
                continue;
            }

            if (isset($chunk['error'])) {
                throw new AiException(
                    (string) ($chunk['error']['message'] ?? '流式响应返回错误'),
                    AiException::TYPE_UPSTREAM,
                    200,
                    $raw
                );
            }

            $candidate = $chunk['candidates'][0] ?? null;

            if (is_array($candidate)) {
                foreach ($candidate['content']['parts'] ?? [] as $part) {
                    if (isset($part['text'])) {
                        // thought=true 的 part 是思考过程，不计入正式输出
                        $isThought = (bool) ($part['thought'] ?? false);
                        $chunkText = (string) $part['text'];

                        if ($chunkText === '') {
                            continue;
                        }

                        if ($isThought) {
                            $reasoning .= $chunkText;
                            $onDelta($chunkText, ['reasoning' => true]);
                        } else {
                            $text .= $chunkText;
                            $onDelta($chunkText, ['reasoning' => false]);
                        }
                    }

                    if (isset($part['functionCall'])) {
                        $toolCalls[] = [
                            'id' => 'call_' . count($toolCalls),
                            'type' => 'function',
                            'function' => [
                                'name' => (string) ($part['functionCall']['name'] ?? ''),
                                'arguments' => json_encode($part['functionCall']['args'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                            ],
                        ];
                    }
                }

                if (! empty($candidate['finishReason'])) {
                    $finishReason = strtolower((string) $candidate['finishReason']);
                }
            }

            if (! empty($chunk['usageMetadata'])) {
                $usage = $this->parseUsage($chunk['usageMetadata'], $model);
            }
        }

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $usage,
            finishReason: $finishReason !== '' ? $finishReason : (empty($toolCalls) ? 'stop' : 'tool_calls'),
        );

        $result->meta = array_filter([
            'model' => $model->model_key,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => $toolCalls !== [] ? $toolCalls : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    public function embed(Provider $provider, Model $model, array $inputs, array $options = []): array
    {
        if ($inputs === []) {
            return [];
        }

        // Gemini 批量接口一次请求最多 100 条，超出拆批
        $chunks = array_chunk(array_values($inputs), 100);
        $vectors = [];

        foreach ($chunks as $batch) {
            $requests = [];
            foreach ($batch as $text) {
                $requests[] = ['content' => ['parts' => [['text' => (string) $text]]]];
            }

            $path = '/models/' . rawurlencode($model->model_key) . ':batchEmbedContents';
            $data = $this->requestJson($provider, 'POST', $path, ['requests' => $requests]);

            foreach ($data['embeddings'] ?? [] as $item) {
                $values = $item['values'] ?? null;
                if (! is_array($values)) {
                    throw new AiException('向量接口返回结构异常：缺少 values', AiException::TYPE_UPSTREAM);
                }
                $vectors[] = array_map('floatval', $values);
            }
        }

        return $vectors;
    }

    public function rerank(Provider $provider, Model $model, string $query, array $documents, array $options = []): array
    {
        throw new AiException(
            'Gemini 未提供通用 Rerank 接口，请为重排能力选择其他供应商（如硅基流动、Jina）',
            AiException::TYPE_INVALID
        );
    }

    public function video(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        throw new AiException('Gemini 驱动暂未支持视频生成接口，请为视频能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function audio(Provider $provider, Model $model, string $input, array $options = []): AiResult
    {
        throw new AiException('Gemini 驱动暂未支持语音合成接口，请为音频能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function image(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        // Gemini 图像生成走 generateContent + responseModalities
        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => array_filter([
                'responseModalities' => ['TEXT', 'IMAGE'],
                'candidateCount' => (int) ($options['n'] ?? 1),
            ]),
        ];

        $path = '/models/' . rawurlencode($model->model_key) . ':generateContent';
        $data = $this->requestJson($provider, 'POST', $path, $payload);

        $images = [];
        $text = '';

        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['inlineData']['data'])) {
                $images[] = [
                    'b64' => (string) $part['inlineData']['data'],
                    'mime' => (string) ($part['inlineData']['mimeType'] ?? 'image/png'),
                ];
            }
            if (isset($part['text'])) {
                $text .= (string) $part['text'];
            }
        }

        $usage = isset($data['usageMetadata']) ? $this->parseUsage($data['usageMetadata'], $model) : new Usage();

        return new AiResult(
            data: ['images' => $images],
            text: $text,
            usage: $usage,
        );
    }

    public function listModels(Provider $provider): array
    {
        $endpoint = $provider->models_endpoint ?: self::defaultModelsEndpoint();
        $data = $this->requestJson($provider, 'GET', $endpoint);

        $items = $data['models'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $name = $item['name'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }

            // 上游返回 models/gemini-2.0-flash，去掉前缀便于直接填模型标识
            $key = str_starts_with($name, 'models/') ? substr($name, 7) : $name;

            $result[] = [
                'key' => $key,
                'name' => (string) ($item['displayName'] ?? $key),
            ];
        }

        return $result;
    }

    /**
     * 构造请求体
     */
    protected function buildPayload(Model $model, array $messages, array $options): array
    {
        [$system, $contents] = $this->convertMessages($messages);

        $params = $this->mapParams($model, $options);

        // 生成参数映射到 generationConfig
        $config = [];
        if (isset($params['temperature'])) {
            $config['temperature'] = (float) $params['temperature'];
        }
        if (isset($params['top_p'])) {
            $config['topP'] = (float) $params['top_p'];
        }
        if (isset($params['top_k'])) {
            $config['topK'] = (int) $params['top_k'];
        }
        if (isset($params['max_tokens'])) {
            $config['maxOutputTokens'] = (int) $params['max_tokens'];
        }
        if (isset($params['stop'])) {
            $stop = $params['stop'];
            $config['stopSequences'] = is_array($stop) ? array_values($stop) : [$stop];
        }

        // 结构化输出要求指定 responseMimeType
        if (! empty($params['response_format'])) {
            $config['responseMimeType'] = 'application/json';

            $schema = $params['response_format']['json_schema']['schema']
                ?? $params['response_format']['schema']
                ?? null;
            if (is_array($schema)) {
                $config['responseSchema'] = $schema;
            }
        }

        $payload = ['contents' => $contents];

        if ($config !== []) {
            $payload['generationConfig'] = $config;
        }

        if ($system !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        if ($model->can('tools') && ! empty($params['tools'])) {
            $payload['tools'] = [['functionDeclarations' => $this->convertTools($params['tools'])]];
        }

        return $payload;
    }

    /**
     * 消息转换
     *
     * @return array{0: string, 1: array} [system 文本, contents 数组]
     */
    protected function convertMessages(array $messages): array
    {
        $systemParts = [];
        $contents = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? '';
            $content = $message['content'] ?? '';

            if ($role === 'system') {
                $systemParts[] = $this->normalizeTextContent($content);
                continue;
            }

            if ($role === 'tool') {
                // 工具结果用 functionResponse，角色必须是 user
                $contents[] = [
                    'role' => 'user',
                    'parts' => [[
                        'functionResponse' => [
                            'name' => (string) ($message['tool_name'] ?? 'tool'),
                            'response' => ['result' => $this->normalizeTextContent($content)],
                        ],
                    ]],
                ];
                continue;
            }

            if ($role === 'assistant') {
                $parts = [];

                $text = $this->normalizeTextContent($content);
                if ($text !== '') {
                    $parts[] = ['text' => $text];
                }

                foreach ($message['tool_calls'] ?? [] as $index => $tc) {
                    $arguments = $tc['function']['arguments'] ?? '{}';
                    $decoded = is_string($arguments) ? json_decode($arguments, true) : $arguments;

                    $parts[] = [
                        'functionCall' => [
                            'name' => (string) ($tc['function']['name'] ?? ''),
                            'args' => is_array($decoded) ? $decoded : new \stdClass(),
                        ],
                    ];
                }

                if ($parts !== []) {
                    $contents[] = ['role' => 'model', 'parts' => $parts];
                }
                continue;
            }

            $contents[] = ['role' => 'user', 'parts' => $this->convertUserParts($content)];
        }

        // Gemini 允许连续同角色，但合并后语义更清晰
        return [implode("\n\n", array_filter($systemParts)), $this->mergeAdjacent($contents)];
    }

    /**
     * 用户内容 → parts
     */
    protected function convertUserParts(mixed $content): array
    {
        if (is_string($content)) {
            return [['text' => $content]];
        }

        if (! is_array($content)) {
            return [['text' => (string) $content]];
        }

        $parts = [];
        foreach ($content as $part) {
            if (! is_array($part)) {
                $parts[] = ['text' => (string) $part];
                continue;
            }

            $type = $part['type'] ?? '';

            if ($type === 'text') {
                $parts[] = ['text' => (string) ($part['text'] ?? '')];
                continue;
            }

            if ($type === 'image_url' || $type === 'image') {
                $inline = $this->toInlineData($part);
                $parts[] = $inline ?? ['text' => '[图片]'];
                continue;
            }

            // 文件输入：Gemini 支持 PDF / 音视频等直接用 inlineData 内联
            if ($type === 'file') {
                $inline = $this->fileToInlineData($part);
                $parts[] = $inline ?? ['text' => '[文件：' . (string) ($part['filename'] ?? '未命名') . '（未能读取内容）]'];
                continue;
            }

            $parts[] = ['text' => (string) ($part['text'] ?? '')];
        }

        return $parts;
    }

    /**
     * 图片片段 → inlineData
     */
    protected function toInlineData(array $part): ?array
    {
        $url = $part['image_url']['url'] ?? $part['url'] ?? $part['data'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (preg_match('#^data:([^;]+);base64,(.+)$#s', $url, $m) === 1) {
            return [
                'inlineData' => [
                    'mimeType' => $m[1],
                    'data' => $m[2],
                ],
            ];
        }

        // Gemini 不接受外链图片，只能走 base64
        return null;
    }

    /**
     * 文件片段 → inlineData
     *
     * Gemini 对文件输入的内联限制约 20MB，超出需走 Files API；
     * 这里只处理内联场景，超限由上游返回错误，报错信息会带出原因。
     */
    protected function fileToInlineData(array $part): ?array
    {
        // 标准形状 {file:{file_data:...}} 与简写 {data/base64/mime} 都支持
        $raw = $part['file']['file_data']
            ?? $part['data']
            ?? $part['base64']
            ?? $part['file_data']
            ?? null;

        $mime = $part['file']['mime_type']
            ?? $part['mime']
            ?? $part['mime_type']
            ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        if (preg_match('#^data:([^;]+);base64,(.+)$#s', $raw, $m) === 1) {
            return [
                'inlineData' => [
                    'mimeType' => $m[1],
                    'data' => $m[2],
                ],
            ];
        }

        // 裸 base64 必须由调用方声明 MIME，否则 Gemini 无法解析
        if (is_string($mime) && $mime !== '') {
            return [
                'inlineData' => [
                    'mimeType' => $mime,
                    'data' => $raw,
                ],
            ];
        }

        return null;
    }

    /**
     * 合并相邻同角色内容
     */
    protected function mergeAdjacent(array $contents): array
    {
        $merged = [];

        foreach ($contents as $content) {
            $last = count($merged) - 1;

            if ($last >= 0 && $merged[$last]['role'] === $content['role']) {
                $merged[$last]['parts'] = array_merge($merged[$last]['parts'], $content['parts']);
                continue;
            }

            $merged[] = $content;
        }

        return $merged;
    }

    /**
     * 工具定义转换
     */
    protected function convertTools(array $tools): array
    {
        $declarations = [];

        foreach ($tools as $tool) {
            $function = $tool['function'] ?? $tool;

            if (empty($function['name'])) {
                continue;
            }

            $declaration = [
                'name' => (string) $function['name'],
                'description' => (string) ($function['description'] ?? ''),
            ];

            // Gemini 不接受空 properties 的 object schema，无参数时省略 parameters
            $parameters = $function['parameters'] ?? null;
            if (is_array($parameters) && ! empty($parameters['properties'])) {
                $declaration['parameters'] = $parameters;
            }

            $declarations[] = $declaration;
        }

        return $declarations;
    }

    /**
     * 解析非流式响应
     */
    protected function parseCandidate(array $data, Model $model): AiResult
    {
        $candidate = $data['candidates'][0] ?? null;

        if (! is_array($candidate)) {
            // 被安全策略拦截时没有 candidates，只有 promptFeedback
            $blockReason = $data['promptFeedback']['blockReason'] ?? null;
            if (is_string($blockReason) && $blockReason !== '') {
                throw new AiException('内容被 Gemini 安全策略拦截：' . $blockReason, AiException::TYPE_INVALID);
            }

            throw new AiException('Gemini 接口返回结构异常：缺少 candidates', AiException::TYPE_UPSTREAM);
        }

        $text = '';
        $reasoning = '';
        $toolCalls = [];

        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (isset($part['text'])) {
                $isThought = (bool) ($part['thought'] ?? false);
                if ($isThought) {
                    $reasoning .= (string) $part['text'];
                } else {
                    $text .= (string) $part['text'];
                }
            }

            if (isset($part['functionCall'])) {
                $toolCalls[] = [
                    'id' => 'call_' . count($toolCalls),
                    'type' => 'function',
                    'function' => [
                        'name' => (string) ($part['functionCall']['name'] ?? ''),
                        'arguments' => json_encode($part['functionCall']['args'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                    ],
                ];
            }
        }

        $usage = isset($data['usageMetadata']) ? $this->parseUsage($data['usageMetadata'], $model) : new Usage();

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $usage,
            finishReason: strtolower((string) ($candidate['finishReason'] ?? 'stop')),
        );

        $result->meta = array_filter([
            'model' => $data['modelVersion'] ?? $model->model_key,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => $toolCalls !== [] ? $toolCalls : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    protected function parseUsage(array $usage, Model $model): Usage
    {
        $prompt = (int) ($usage['promptTokenCount'] ?? 0);
        $completion = (int) ($usage['candidatesTokenCount'] ?? 0);
        $total = (int) ($usage['totalTokenCount'] ?? ($prompt + $completion));

        $cost = ($prompt / 1000) * $model->pricePer('input')
            + ($completion / 1000) * $model->pricePer('output');

        return new Usage($prompt, $completion, $total, $cost);
    }
}