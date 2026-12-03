<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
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
        $payload = array_merge([
            'model' => $model->model_key,
            'prompt' => $prompt,
            'n' => (int) ($options['n'] ?? 1),
        ], $this->mapParams($model, array_diff_key($options, array_flip(['n']))));

        $data = $this->requestJson($provider, 'POST', '/images/generations', $payload);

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

        // 视觉能力未开启时，把多模态片段压平为纯文本，避免上游 400
        if (! $model->can('vision')) {
            $messages = $this->flattenMultimodal($messages);
        }

        $payload = array_merge(
            ['model' => $model->model_key, 'messages' => $messages],
            $this->mapParams($model, $options)
        );

        // 工具调用：能力未开启时静默移除，防止把不支持的工具参数发给上游
        if (isset($payload['tools'])) {
            if (! $model->can('tools') || empty($payload['tools'])) {
                unset($payload['tools'], $payload['tool_choice']);
            }
        }

        return $payload;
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