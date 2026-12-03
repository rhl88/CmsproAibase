<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Usage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;

/**
 * Ollama 本地模型驱动
 *
 * 与 OpenAI 兼容层的关键差异：
 * - 无需 API 密钥
 * - 端点 /api/chat、/api/embed、/api/tags
 * - 流式响应是「每行一个完整 JSON」（NDJSON），不是 SSE
 * - 用量字段为 prompt_eval_count / eval_count
 * - 图像放在消息的 images 数组（裸 base64，不带 data: 前缀）
 */
class OllamaDriver extends AbstractDriver
{
    public static function driverName(): string
    {
        return 'ollama';
    }

    public static function driverLabel(): string
    {
        return 'Ollama 本地';
    }

    public static function requiresApiKey(): bool
    {
        return false;
    }

    public static function defaultModelsEndpoint(): string
    {
        return '/api/tags';
    }

    protected function authHeaders(Provider $provider): array
    {
        // 本地服务通常无需鉴权；若部署在网关后，可用供应商自定义头补
        return [];
    }

    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $payload['stream'] = false;

        $data = $this->requestJson($provider, 'POST', '/api/chat', $payload);

        return $this->parseChat($data, $model);
    }

    public function stream(Provider $provider, Model $model, array $messages, array $options, callable $onDelta): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $payload['stream'] = true;

        $response = $this->sendWithRetry($provider, 'POST', '/api/chat', $payload, true);

        $body = $response->getBody();
        $buffer = '';
        $text = '';
        $reasoning = '';
        $usage = new Usage();
        $finishReason = '';
        $toolCalls = [];

        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                usleep(1000);
                continue;
            }

            $buffer .= $chunk;

            // NDJSON：每行一个独立 JSON 对象
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if ($line === '') {
                    continue;
                }

                $data = json_decode($line, true);

                if (! is_array($data)) {
                    continue;
                }

                if (isset($data['error'])) {
                    throw new AiException((string) $data['error'], AiException::TYPE_UPSTREAM, 200, $line);
                }

                $message = $data['message'] ?? [];

                if (isset($message['content'])) {
                    $piece = (string) $message['content'];
                    if ($piece !== '') {
                        $text .= $piece;
                        $onDelta($piece, ['reasoning' => false]);
                    }
                }

                if (isset($message['thinking'])) {
                    $piece = (string) $message['thinking'];
                    if ($piece !== '') {
                        $reasoning .= $piece;
                        $onDelta($piece, ['reasoning' => true]);
                    }
                }

                foreach ($message['tool_calls'] ?? [] as $tc) {
                    $toolCalls[] = [
                        'id' => 'call_' . count($toolCalls),
                        'type' => 'function',
                        'function' => [
                            'name' => (string) ($tc['function']['name'] ?? ''),
                            'arguments' => json_encode($tc['function']['arguments'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                        ],
                    ];
                }

                if (! empty($data['done'])) {
                    $finishReason = (string) ($data['done_reason'] ?? 'stop');
                    $usage = $this->parseUsage($data, $model);
                }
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

        $data = $this->requestJson($provider, 'POST', '/api/embed', [
            'model' => $model->model_key,
            'input' => array_values($inputs),
        ]);

        $embeddings = $data['embeddings'] ?? null;

        if (! is_array($embeddings)) {
            throw new AiException('向量接口返回结构异常：缺少 embeddings', AiException::TYPE_UPSTREAM);
        }

        return array_map(static fn ($v) => array_map('floatval', (array) $v), $embeddings);
    }

    public function rerank(Provider $provider, Model $model, string $query, array $documents, array $options = []): array
    {
        throw new AiException('Ollama 未提供 Rerank 接口，请为重排能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function image(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        throw new AiException(
            'Ollama 未提供图像生成接口，请为图像能力选择其他供应商',
            AiException::TYPE_INVALID
        );
    }

    public function video(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        throw new AiException(
            'Ollama 未提供视频生成接口，请为视频能力选择其他供应商',
            AiException::TYPE_INVALID
        );
    }

    public function audio(Provider $provider, Model $model, string $input, array $options = []): AiResult
    {
        throw new AiException(
            'Ollama 未提供语音合成接口，请为音频能力选择其他供应商',
            AiException::TYPE_INVALID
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
            $name = $item['name'] ?? $item['model'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }
            $result[] = ['key' => $name, 'name' => $name];
        }

        return $result;
    }

    /**
     * 构造请求体
     */
    protected function buildPayload(Model $model, array $messages, array $options): array
    {
        $params = $this->mapParams($model, $options);

        $ollamaMessages = [];
        foreach ($messages as $message) {
            $role = $message['role'] ?? '';
            $content = $message['content'] ?? '';

            if ($role === 'system') {
                $ollamaMessages[] = ['role' => 'system', 'content' => $this->normalizeTextContent($content)];
                continue;
            }

            if ($role === 'tool') {
                $ollamaMessages[] = [
                    'role' => 'tool',
                    'content' => $this->normalizeTextContent($content),
                    'tool_name' => (string) ($message['tool_name'] ?? ''),
                ];
                continue;
            }

            $item = ['role' => $role === 'assistant' ? 'assistant' : 'user'];

            if (is_array($content)) {
                // 多模态：文本拼接，图片取裸 base64 放入 images
                $text = '';
                $images = [];
                foreach ($content as $part) {
                    if (! is_array($part)) {
                        $text .= (string) $part;
                        continue;
                    }
                    $type = $part['type'] ?? '';
                    if ($type === 'text') {
                        $text .= (string) ($part['text'] ?? '');
                    } elseif ($type === 'image_url' || $type === 'image') {
                        $base64 = $this->extractBase64($part);
                        if ($base64 !== null) {
                            $images[] = $base64;
                        }
                    }
                }
                $item['content'] = $text;
                if ($images !== []) {
                    $item['images'] = $images;
                }
            } else {
                $item['content'] = (string) $content;
            }

            if ($role === 'assistant' && ! empty($message['tool_calls'])) {
                $item['tool_calls'] = $message['tool_calls'];
            }

            $ollamaMessages[] = $item;
        }

        $payload = [
            'model' => $model->model_key,
            'messages' => $ollamaMessages,
        ];

        // Ollama 的采样参数在 options 子对象里
        $ollamaOptions = [];
        if (isset($params['temperature'])) {
            $ollamaOptions['temperature'] = (float) $params['temperature'];
        }
        if (isset($params['top_p'])) {
            $ollamaOptions['top_p'] = (float) $params['top_p'];
        }
        if (isset($params['top_k'])) {
            $ollamaOptions['top_k'] = (int) $params['top_k'];
        }
        if (isset($params['max_tokens'])) {
            $ollamaOptions['num_predict'] = (int) $params['max_tokens'];
        }
        if (isset($params['stop'])) {
            $stop = $params['stop'];
            $ollamaOptions['stop'] = is_array($stop) ? array_values($stop) : [$stop];
        }

        if ($ollamaOptions !== []) {
            $payload['options'] = $ollamaOptions;
        }

        if (! empty($params['response_format'])) {
            $payload['format'] = 'json';
        }

        if ($model->can('tools') && ! empty($params['tools'])) {
            $payload['tools'] = $params['tools'];
        }

        return $payload;
    }

    /**
     * 从 data URL 中提取裸 base64
     */
    protected function extractBase64(array $part): ?string
    {
        $url = $part['image_url']['url'] ?? $part['url'] ?? $part['data'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (preg_match('#^data:[^;]+;base64,(.+)$#s', $url, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * 解析非流式响应
     */
    protected function parseChat(array $data, Model $model): AiResult
    {
        $message = $data['message'] ?? [];

        if (! is_array($message)) {
            throw new AiException('Ollama 返回结构异常：缺少 message', AiException::TYPE_UPSTREAM);
        }

        $text = $this->normalizeTextContent($message['content'] ?? '');
        $reasoning = (string) ($message['thinking'] ?? '');

        $toolCalls = [];
        foreach ($message['tool_calls'] ?? [] as $tc) {
            $toolCalls[] = [
                'id' => 'call_' . count($toolCalls),
                'type' => 'function',
                'function' => [
                    'name' => (string) ($tc['function']['name'] ?? ''),
                    'arguments' => json_encode($tc['function']['arguments'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                ],
            ];
        }

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $this->parseUsage($data, $model),
            finishReason: (string) ($data['done_reason'] ?? 'stop'),
        );

        $result->meta = array_filter([
            'model' => $data['model'] ?? $model->model_key,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => $toolCalls !== [] ? $toolCalls : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    protected function parseUsage(array $data, Model $model): Usage
    {
        $prompt = (int) ($data['prompt_eval_count'] ?? 0);
        $completion = (int) ($data['eval_count'] ?? 0);

        // 本地模型通常无计价，费用按 0 计
        return new Usage($prompt, $completion, $prompt + $completion, 0.0);
    }
}