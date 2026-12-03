<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Usage;

/**
 * Anthropic Messages 协议驱动
 *
 * 与 OpenAI 的关键差异：
 * - system 提示必须从 messages 抽出，放到顶层 system 字段
 * - 鉴权用 x-api-key + anthropic-version
 * - 图像片段用 {type:image, source:{type:base64,...}} 而非 image_url
 * - 工具调用是 content 里的 tool_use 块，工具结果用 user + tool_result 块回传
 * - 采样参数只接受 temperature 与 top_p，两者互斥
 */
class AnthropicDriver extends AbstractDriver
{
    /** 协议版本，Anthropic 要求显式声明 */
    protected const API_VERSION = '2023-06-01';

    public static function driverName(): string
    {
        return 'anthropic';
    }

    public static function driverLabel(): string
    {
        return 'Anthropic（Claude）';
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
     * Anthropic 不用 Bearer，用 x-api-key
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

        return [
            'x-api-key' => $key,
            'anthropic-version' => self::API_VERSION,
        ];
    }

    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $data = $this->requestJson($provider, 'POST', '/messages', $payload);

        return $this->parseMessage($data, $model);
    }

    public function stream(Provider $provider, Model $model, array $messages, array $options, callable $onDelta): AiResult
    {
        $payload = $this->buildPayload($model, $messages, $options);
        $payload['stream'] = true;

        $response = $this->sendWithRetry($provider, 'POST', '/messages', $payload, true);

        $text = '';
        $reasoning = '';
        $usage = new Usage();
        $finishReason = '';
        $toolCalls = [];
        // 流式工具调用按 content block index 累积参数分片
        $blocks = [];

        foreach ($this->readSse($response) as $raw) {
            $event = json_decode($raw, true);

            if (! is_array($event)) {
                continue;
            }

            $type = $event['type'] ?? '';

            switch ($type) {
                case 'content_block_start':
                    $block = $event['content_block'] ?? [];
                    $index = (int) ($event['index'] ?? 0);

                    if (($block['type'] ?? '') === 'tool_use') {
                        $blocks[$index] = [
                            'id' => (string) ($block['id'] ?? ''),
                            'name' => (string) ($block['name'] ?? ''),
                            'json' => '',
                        ];
                    }
                    break;

                case 'content_block_delta':
                    $delta = $event['delta'] ?? [];
                    $deltaType = $delta['type'] ?? '';
                    $index = (int) ($event['index'] ?? 0);

                    if ($deltaType === 'text_delta') {
                        $chunk = (string) ($delta['text'] ?? '');
                        if ($chunk !== '') {
                            $text .= $chunk;
                            $onDelta($chunk, ['reasoning' => false]);
                        }
                    } elseif ($deltaType === 'thinking_delta') {
                        $chunk = (string) ($delta['thinking'] ?? '');
                        if ($chunk !== '') {
                            $reasoning .= $chunk;
                            $onDelta($chunk, ['reasoning' => true]);
                        }
                    } elseif ($deltaType === 'input_json_delta') {
                        if (isset($blocks[$index])) {
                            $blocks[$index]['json'] .= (string) ($delta['partial_json'] ?? '');
                        }
                    }
                    break;

                case 'message_delta':
                    if (! empty($event['delta']['stop_reason'])) {
                        $finishReason = (string) $event['delta']['stop_reason'];
                    }
                    if (! empty($event['usage'])) {
                        $usage = $this->parseUsage($event['usage'], $model);
                    }
                    break;

                case 'message_start':
                    $startUsage = $event['message']['usage'] ?? null;
                    if (is_array($startUsage)) {
                        // message_start 只带输入侧用量，输出侧在 message_delta 里补
                        $usage = new Usage(
                            (int) ($startUsage['input_tokens'] ?? 0),
                            (int) ($startUsage['output_tokens'] ?? 0),
                            (int) ($startUsage['input_tokens'] ?? 0) + (int) ($startUsage['output_tokens'] ?? 0),
                        );
                    }
                    break;

                case 'error':
                    throw new AiException(
                        (string) ($event['error']['message'] ?? '流式响应返回错误'),
                        AiException::TYPE_UPSTREAM,
                        200,
                        $raw
                    );
            }
        }

        foreach ($blocks as $block) {
            $toolCalls[] = [
                'id' => $block['id'],
                'type' => 'function',
                'function' => [
                    'name' => $block['name'],
                    'arguments' => $block['json'] === '' ? '{}' : $block['json'],
                ],
            ];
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
        // Anthropic 官方不提供 Embedding 接口，明确报错好过静默返回空向量
        throw new AiException(
            'Anthropic 不提供 Embedding 接口，请为向量能力选择其他供应商（如 OpenAI、硅基流动、百炼）',
            AiException::TYPE_INVALID
        );
    }

    public function rerank(Provider $provider, Model $model, string $query, array $documents, array $options = []): array
    {
        throw new AiException('Anthropic 不提供 Rerank 接口，请为向量能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function image(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        throw new AiException('Anthropic 不提供图像生成接口，请为图像能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function video(Provider $provider, Model $model, string $prompt, array $options = []): AiResult
    {
        throw new AiException('Anthropic 不提供视频生成接口，请为视频能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function audio(Provider $provider, Model $model, string $input, array $options = []): AiResult
    {
        throw new AiException('Anthropic 不提供语音合成接口，请为音频能力选择其他供应商', AiException::TYPE_INVALID);
    }

    public function listModels(Provider $provider): array
    {
        $endpoint = $provider->models_endpoint ?: self::defaultModelsEndpoint();

        try {
            $data = $this->requestJson($provider, 'GET', $endpoint);
        } catch (AiException $e) {
            // 部分代理未实现 /models，返回空列表而非阻断流程
            return [];
        }

        $items = $data['data'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $key = $item['id'] ?? null;
            if (! is_string($key) || $key === '') {
                continue;
            }
            $result[] = ['key' => $key, 'name' => (string) ($item['display_name'] ?? $key)];
        }

        return $result;
    }

    /**
     * 构造请求体：抽出 system、转换消息与工具
     */
    protected function buildPayload(Model $model, array $messages, array $options): array
    {
        [$system, $converted] = $this->convertMessages($messages);

        $params = $this->mapParams($model, $options);

        // 基座用 max_tokens 表达最大输出，Anthropic 必需该字段
        $maxTokens = (int) ($params['max_tokens'] ?? 0);
        if ($maxTokens <= 0) {
            $maxTokens = $model->max_output > 0 ? $model->max_output : 4096;
        }

        // temperature 与 top_p 在 Anthropic 上互斥，优先保留 temperature
        if (isset($params['temperature'], $params['top_p'])) {
            unset($params['top_p']);
        }

        // 不支持的参数直接丢弃，Anthropic 对未知字段返回 400
        $allowed = ['temperature', 'top_p', 'top_k', 'stop_sequences', 'metadata'];
        $filtered = array_intersect_key($params, array_flip($allowed));

        $payload = array_merge($filtered, [
            'model' => $model->model_key,
            'messages' => $converted,
            'max_tokens' => $maxTokens,
        ]);

        if ($system !== '') {
            $payload['system'] = $system;
        }

        // 工具定义：OpenAI 形状 → Anthropic 形状
        if ($model->can('tools') && ! empty($params['tools'])) {
            $payload['tools'] = $this->convertTools($params['tools']);

            if (! empty($params['tool_choice'])) {
                $payload['tool_choice'] = $this->convertToolChoice($params['tool_choice']);
            }
        }

        return $payload;
    }

    /**
     * 消息转换
     *
     * @return array{0: string, 1: array} [system 文本, Anthropic 消息数组]
     */
    protected function convertMessages(array $messages): array
    {
        $systemParts = [];
        $converted = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? '';
            $content = $message['content'] ?? '';

            if ($role === 'system') {
                $systemParts[] = $this->normalizeTextContent($content);
                continue;
            }

            if ($role === 'tool') {
                // 工具结果必须放在 user 消息的 tool_result 块中
                $converted[] = [
                    'role' => 'user',
                    'content' => [[
                        'type' => 'tool_result',
                        'tool_use_id' => (string) ($message['tool_call_id'] ?? ''),
                        'content' => $this->normalizeTextContent($content),
                    ]],
                ];
                continue;
            }

            if ($role === 'assistant') {
                $blocks = [];

                $text = $this->normalizeTextContent($content);
                if ($text !== '') {
                    $blocks[] = ['type' => 'text', 'text' => $text];
                }

                if (! empty($message['tool_calls']) && is_array($message['tool_calls'])) {
                    foreach ($message['tool_calls'] as $tc) {
                        $arguments = $tc['function']['arguments'] ?? '{}';
                        $decoded = is_string($arguments) ? json_decode($arguments, true) : $arguments;

                        $blocks[] = [
                            'type' => 'tool_use',
                            'id' => (string) ($tc['id'] ?? ''),
                            'name' => (string) ($tc['function']['name'] ?? ''),
                            'input' => is_array($decoded) ? $decoded : new \stdClass(),
                        ];
                    }
                }

                if ($blocks !== []) {
                    $converted[] = ['role' => 'assistant', 'content' => $blocks];
                }
                continue;
            }

            // user
            $converted[] = [
                'role' => 'user',
                'content' => $this->convertUserContent($content),
            ];
        }

        return [implode("\n\n", array_filter($systemParts)), $this->mergeAdjacent($converted)];
    }

    /**
     * 用户内容转换：文本直传，图片转 base64 源
     */
    protected function convertUserContent(mixed $content): array|string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return (string) $content;
        }

        $blocks = [];
        foreach ($content as $part) {
            if (! is_array($part)) {
                $blocks[] = ['type' => 'text', 'text' => (string) $part];
                continue;
            }

            $type = $part['type'] ?? '';

            if ($type === 'text') {
                $blocks[] = ['type' => 'text', 'text' => (string) ($part['text'] ?? '')];
            } elseif ($type === 'image_url' || $type === 'image') {
                $source = $this->toAnthropicImageSource($part);
                if ($source !== null) {
                    $blocks[] = ['type' => 'image', 'source' => $source];
                } else {
                    $blocks[] = ['type' => 'text', 'text' => '[图片]'];
                }
            } else {
                $blocks[] = ['type' => 'text', 'text' => (string) ($part['text'] ?? '')];
            }
        }

        return $blocks;
    }

    /**
     * 图片片段 → Anthropic 图片源
     *
     * 支持 data URL（base64）与公网 URL 两种；URL 需先下载再转 base64，
     * 这里只处理 base64，公网图片说明无法直传。
     */
    protected function toAnthropicImageSource(array $part): ?array
    {
        $url = $part['image_url']['url'] ?? $part['url'] ?? $part['data'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (str_starts_with($url, 'data:')) {
            // data:image/png;base64,xxxx
            if (preg_match('#^data:([^;]+);base64,(.+)$#s', $url, $m) === 1) {
                return [
                    'type' => 'base64',
                    'media_type' => $m[1],
                    'data' => $m[2],
                ];
            }

            return null;
        }

        // Anthropic 也支持 URL 源
        return ['type' => 'url', 'url' => $url];
    }

    /**
     * 合并相邻同角色消息
     *
     * Anthropic 要求 user/assistant 交替出现，连续同角色会返回 400。
     * tool_result 与后续 user 文本落在同一角色时需要合并为一个 content 数组。
     *
     * 合并后必须把 tool_result 块排到最前：Anthropic 规定「紧跟在 tool_use
     * 之后的 user 消息，tool_result 必须是第一个块」，文本排在前面会被拒绝。
     */
    protected function mergeAdjacent(array $messages): array
    {
        $merged = [];

        foreach ($messages as $message) {
            $last = count($merged) - 1;

            if ($last >= 0 && $merged[$last]['role'] === $message['role']) {
                $prevContent = $merged[$last]['content'];
                $curContent = $message['content'];

                $prevBlocks = is_array($prevContent) ? $prevContent : [['type' => 'text', 'text' => $prevContent]];
                $curBlocks = is_array($curContent) ? $curContent : [['type' => 'text', 'text' => $curContent]];

                $merged[$last]['content'] = $this->sortBlocks(array_merge($prevBlocks, $curBlocks));
                continue;
            }

            $merged[] = $message;
        }

        // Anthropic 要求首条为 user：以 assistant 开头时补一条占位 user
        if ($merged !== [] && $merged[0]['role'] === 'assistant') {
            array_unshift($merged, ['role' => 'user', 'content' => [['type' => 'text', 'text' => '继续']]]);
        }

        return $merged;
    }

    /**
     * 把 tool_result 块排到最前，其余块保持原顺序
     */
    protected function sortBlocks(array $blocks): array
    {
        $toolResults = [];
        $others = [];

        foreach ($blocks as $block) {
            if (($block['type'] ?? '') === 'tool_result') {
                $toolResults[] = $block;
            } else {
                $others[] = $block;
            }
        }

        return array_merge($toolResults, $others);
    }

    /**
     * 工具定义转换：{type:function,function:{...}} → {name,description,input_schema}
     */
    protected function convertTools(array $tools): array
    {
        $converted = [];

        foreach ($tools as $tool) {
            $function = $tool['function'] ?? $tool;

            if (empty($function['name'])) {
                continue;
            }

            $converted[] = array_filter([
                'name' => (string) $function['name'],
                'description' => (string) ($function['description'] ?? ''),
                'input_schema' => $function['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
            ], static fn ($v) => $v !== '');
        }

        return $converted;
    }

    /**
     * 工具选择转换
     */
    protected function convertToolChoice(mixed $choice): array|string
    {
        if (is_string($choice)) {
            return match ($choice) {
                'auto' => ['type' => 'auto'],
                'none' => ['type' => 'none'],
                'required', 'any' => ['type' => 'any'],
                default => ['type' => 'auto'],
            };
        }

        if (is_array($choice)) {
            $name = $choice['function']['name'] ?? $choice['name'] ?? null;
            if (is_string($name) && $name !== '') {
                return ['type' => 'tool', 'name' => $name];
            }
        }

        return ['type' => 'auto'];
    }

    /**
     * 解析非流式响应
     */
    protected function parseMessage(array $data, Model $model): AiResult
    {
        $blocks = $data['content'] ?? [];

        if (! is_array($blocks)) {
            throw new AiException('Claude 接口返回结构异常：缺少 content', AiException::TYPE_UPSTREAM);
        }

        $text = '';
        $reasoning = '';
        $toolCalls = [];

        foreach ($blocks as $block) {
            $type = $block['type'] ?? '';

            if ($type === 'text') {
                $text .= (string) ($block['text'] ?? '');
            } elseif ($type === 'thinking') {
                $reasoning .= (string) ($block['thinking'] ?? '');
            } elseif ($type === 'tool_use') {
                $toolCalls[] = [
                    'id' => (string) ($block['id'] ?? ''),
                    'type' => 'function',
                    'function' => [
                        'name' => (string) ($block['name'] ?? ''),
                        'arguments' => json_encode($block['input'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE),
                    ],
                ];
            }
        }

        $usage = isset($data['usage']) && is_array($data['usage'])
            ? $this->parseUsage($data['usage'], $model)
            : new Usage();

        $result = new AiResult(
            data: $text,
            text: $text,
            usage: $usage,
            finishReason: (string) ($data['stop_reason'] ?? 'stop'),
        );

        $result->meta = array_filter([
            'model' => $data['model'] ?? $model->model_key,
            'reasoning' => $reasoning !== '' ? $reasoning : null,
            'tool_calls' => $toolCalls !== [] ? $toolCalls : null,
        ], static fn ($v) => $v !== null);

        return $result;
    }

    protected function parseUsage(array $usage, Model $model): Usage
    {
        $prompt = (int) ($usage['input_tokens'] ?? 0);
        $completion = (int) ($usage['output_tokens'] ?? 0);

        $cost = ($prompt / 1000) * $model->pricePer('input')
            + ($completion / 1000) * $model->pricePer('output');

        return new Usage($prompt, $completion, $prompt + $completion, $cost);
    }
}