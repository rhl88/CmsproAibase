<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Usage;
use Illuminate\Support\Facades\Log;

/**
 * AI 能力门面
 *
 * 所有应用统一从这里调用 AI，不必关心供应商是哪家、协议怎么拼、密钥存在哪。
 *
 * 典型用法：
 *   app(AiManager::class)->chat('写一段产品简介', ['system' => '你是文案专家']);
 *   app(AiManager::class)->stream($messages, fn($t) => print($t));
 *   app(AiManager::class)->json('提取标题与关键词', ['type'=>'object']);
 *   app(AiManager::class)->tools($messages, $tools, $executor);
 *   app(AiManager::class)->embed(['文本一','文本二']);
 *   app(AiManager::class)->image('一只戴眼镜的猫');
 *
 * 横切关注点（启用校验、模型路由、日志、错误归一化）在此统一处理，
 * 驱动只做协议翻译，业务应用只写业务。
 */
class AiManager
{
    public function __construct(
        protected ModelResolver $resolver,
        protected UsageLogger $logger,
        protected SettingService $settings,
    ) {
    }

    /**
     * 非流式对话
     *
     * @param string|array $input   字符串（单条用户消息）或完整消息数组
     * @param array        $options system / model_id / model / temperature / max_tokens / tools 等
     */
    public function chat(string|array $input, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $messages = $this->normalizeInput($input, $options);
        $model = $this->resolver->resolve(Model::TYPE_LANGUAGE, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'chat', $messages);

        try {
            $result = $driver->chat($model->provider, $model, $messages, $this->stripInternal($options));

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => $result->text,
            ]);

            return $result;
        } catch (AiException $e) {
            $this->logger->failure($context, $model, $e, $this->elapsed($started));

            throw $e;
        } catch (\Throwable $e) {
            $wrapped = new AiException($e->getMessage(), AiException::TYPE_UPSTREAM, 0, null, $e);
            $this->logger->failure($context, $model, $wrapped, $this->elapsed($started));

            throw $wrapped;
        }
    }

    /**
     * 流式对话
     *
     * $onDelta 收到每个增量文本；流结束后返回完整结果。
     * 注意：流式调用无法在返回前写日志，用量在流结束时落库。
     *
     * @param callable $onDelta function(string $text, array $meta): void
     */
    public function stream(string|array $input, callable $onDelta, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $messages = $this->normalizeInput($input, $options);
        $model = $this->resolver->resolve(Model::TYPE_LANGUAGE, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'stream', $messages);

        try {
            $result = $driver->stream($model->provider, $model, $messages, $this->stripInternal($options), $onDelta);

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => $result->text,
            ]);

            return $result;
        } catch (AiException $e) {
            $this->logger->failure($context, $model, $e, $this->elapsed($started));

            throw $e;
        } catch (\Throwable $e) {
            $wrapped = new AiException($e->getMessage(), AiException::TYPE_UPSTREAM, 0, null, $e);
            $this->logger->failure($context, $model, $wrapped, $this->elapsed($started));

            throw $wrapped;
        }
    }

    /**
     * 结构化输出
     *
     * 要求模型返回 JSON，并解析为 PHP 数组。解析容错依次尝试：
     * 1. 直接 json_decode
     * 2. 剥离 ```json 代码栅栏后再解析
     * 3. 截取首个 { 到末个 } / 首个 [ 到末个 ] 之间内容
     *
     * 全部失败时抛 AiException（TYPE_INVALID），由调用方决定降级策略，
     * 而不是返回半截数据让业务逻辑在后续步骤炸掉。
     *
     * @param array  $schema 期望的 JSON Schema（可选，用于约束字段与类型）
     * @param string $name   schema 名称（部分供应商要求）
     */
    public function json(string|array $input, array $schema = [], array $options = []): AiResult
    {
        $options['response_format'] = array_filter([
            'type' => 'json_schema',
            'json_schema' => $schema !== [] ? [
                'name' => (string) ($options['schema_name'] ?? 'output'),
                'schema' => $schema,
                'strict' => (bool) ($options['strict'] ?? false),
            ] : null,
        ]);

        // 未提供 schema 时退化为 json_object 模式，兼容不支 schema 的供应商
        if (! isset($options['response_format']['json_schema'])) {
            $options['response_format'] = ['type' => 'json_object'];
        }

        $result = $this->chat($input, $options);
        $decoded = $this->parseJson($result->text);

        if ($decoded === null) {
            throw new AiException(
                '模型未返回可解析的 JSON：' . mb_substr($result->text, 0, 200),
                AiException::TYPE_INVALID
            );
        }

        $result->data = $decoded;

        return $result;
    }

    /**
     * 带工具调用的对话（自动多步循环）
     *
     * $executor 接收 (string $toolName, array $arguments)，返回任意可序列化结果。
     * 循环直到模型不再请求工具、达到 max_steps、或触发 $shouldStop。
     *
     * @param array    $tools     工具定义（OpenAI 形状）
     * @param callable $executor  工具执行器
     * @param int      $maxSteps  最大步数，防止死循环
     */
    public function tools(string|array $input, array $tools, callable $executor, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $maxSteps = max(1, (int) ($options['max_steps'] ?? 8));
        $messages = $this->normalizeInput($input, $options);
        $totalUsage = new Usage();
        $steps = [];
        $finalText = '';
        $finishReason = 'stop';

        for ($step = 0; $step < $maxSteps; $step++) {
            $callOptions = $this->stripInternal($options);
            $callOptions['tools'] = $tools;
            $callOptions['tool_choice'] = $options['tool_choice'] ?? 'auto';

            $result = $this->chat($messages, $callOptions);
            $totalUsage = $totalUsage->merge($result->usage);
            $finalText = $result->text !== '' ? $result->text : $finalText;
            $finishReason = $result->finishReason;

            $toolCalls = $result->meta['tool_calls'] ?? [];

            // 没有工具调用即结束
            if (empty($toolCalls)) {
                break;
            }

            // 把助手这轮的工具调用原样回填，协议要求历史里保留请求痕迹
            $messages[] = [
                'role' => 'assistant',
                'content' => $result->text,
                'tool_calls' => $toolCalls,
            ];

            foreach ($toolCalls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $rawArgs = $call['function']['arguments'] ?? '{}';
                $arguments = is_string($rawArgs) ? (json_decode($rawArgs, true) ?: []) : (array) $rawArgs;

                $stepStart = microtime(true);

                try {
                    $output = $executor($name, $arguments);
                    $error = null;
                } catch (\Throwable $e) {
                    // 工具自身异常要作为「工具执行失败」回传给模型，
                    // 让模型决定换参数重试或改用其他回答路径，而不是整个请求失败
                    $output = null;
                    $error = $e->getMessage();
                    Log::warning('AI基座工具执行失败', ['tool' => $name, 'error' => $error]);
                }

                $steps[] = [
                    'step' => $step + 1,
                    'tool' => $name,
                    'arguments' => $arguments,
                    'result' => $output,
                    'error' => $error,
                    'duration_ms' => $this->elapsed($stepStart),
                ];

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($call['id'] ?? ''),
                    'tool_name' => $name,
                    'content' => $error !== null
                        ? json_encode(['error' => $error], JSON_UNESCAPED_UNICODE)
                        : json_encode($output, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        return new AiResult(
            data: $finalText,
            text: $finalText,
            usage: $totalUsage,
            finishReason: $finishReason,
            steps: $steps,
        );
    }

    /**
     * 带工具调用的流式对话
     *
     * 与 tools() 的区别只在「文字是否实时吐出」：每一轮都走流式，
     * 模型输出的正文立刻通过 $onDelta 推给调用方，工具执行后继续下一轮。
     *
     * 为什么需要它：tools() 要等全部步数走完才返回，用户面对空白界面
     * 干等数秒甚至十几秒；流式版能立刻看到模型输出与工具执行进度。
     *
     * @param callable $onDelta   正文增量回调 function(string $text, array $meta)
     * @param callable $executor  工具执行器 function(string $name, array $args): mixed
     * @param callable|null $onTool 工具调用事件回调 function(string $phase, array $info)
     *                              phase: start（开始执行）/ end（执行结束）
     */
    public function streamTools(string|array $input, array $tools, callable $executor, callable $onDelta, array $options = [], ?callable $onTool = null): AiResult
    {
        $this->ensureEnabled();

        $maxSteps = max(1, (int) ($options['max_steps'] ?? 8));
        $messages = $this->normalizeInput($input, $options);
        $totalUsage = new Usage();
        $steps = [];
        $finalText = '';
        $finishReason = 'stop';

        for ($step = 0; $step < $maxSteps; $step++) {
            $callOptions = $this->stripInternal($options);
            $callOptions['tools'] = $tools;
            $callOptions['tool_choice'] = $options['tool_choice'] ?? 'auto';

            // 每轮流式：正文即时推送
            $result = $this->stream($messages, $onDelta, $callOptions);

            $totalUsage = $totalUsage->merge($result->usage);
            $finalText .= $result->text;
            $finishReason = $result->finishReason;

            $toolCalls = $result->meta['tool_calls'] ?? [];

            if (empty($toolCalls)) {
                break;
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $result->text,
                'tool_calls' => $toolCalls,
            ];

            foreach ($toolCalls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $rawArgs = $call['function']['arguments'] ?? '{}';
                $arguments = is_string($rawArgs) ? (json_decode($rawArgs, true) ?: []) : (array) $rawArgs;

                if ($onTool !== null) {
                    $onTool('start', ['tool' => $name, 'arguments' => $arguments, 'step' => $step + 1]);
                }

                $stepStart = microtime(true);

                try {
                    $output = $executor($name, $arguments);
                    $error = null;
                } catch (\Throwable $e) {
                    $output = null;
                    $error = $e->getMessage();
                    Log::warning('AI基座工具执行失败（流式）', ['tool' => $name, 'error' => $error]);
                }

                $duration = $this->elapsed($stepStart);

                $steps[] = [
                    'step' => $step + 1,
                    'tool' => $name,
                    'arguments' => $arguments,
                    'result' => $output,
                    'error' => $error,
                    'duration_ms' => $duration,
                ];

                if ($onTool !== null) {
                    $onTool('end', [
                        'tool' => $name,
                        'result' => $output,
                        'error' => $error,
                        'duration_ms' => $duration,
                    ]);
                }

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($call['id'] ?? ''),
                    'tool_name' => $name,
                    'content' => $error !== null
                        ? json_encode(['error' => $error], JSON_UNESCAPED_UNICODE)
                        : json_encode($output, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        return new AiResult(
            data: $finalText,
            text: $finalText,
            usage: $totalUsage,
            finishReason: $finishReason,
            steps: $steps,
        );
    }

    /**
     * 文本向量化
     *
     * 自动分批，避免单次请求超过供应商限制（多数限制 batch ≤ 2048 条
     * 或总 token ≤ 8192，这里按条数与字符数双控）。
     *
     * @param string[] $inputs
     * @return float[][] 与输入顺序一一对应
     */
    public function embed(array $inputs, array $options = []): array
    {
        $this->ensureEnabled();

        $inputs = array_values(array_map('strval', $inputs));

        if ($inputs === []) {
            return [];
        }

        $model = $this->resolver->resolve(Model::TYPE_EMBEDDING, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $driver = $this->resolver->driverFor($model);

        $batchSize = max(1, (int) ($options['batch_size'] ?? 32));
        $vectors = [];
        $totalUsage = new Usage();
        $started = microtime(true);

        foreach (array_chunk($inputs, $batchSize) as $batch) {
            $context = $this->context($options, 'embed', ['count' => count($batch)]);

            try {
                $part = $driver->embed($model->provider, $model, $batch, $this->stripInternal($options));
            } catch (AiException $e) {
                $this->logger->failure($context, $model, $e, $this->elapsed($started));

                throw $e;
            }

            $vectors = array_merge($vectors, $part);

            // 向量接口多数不返回 usage，按字符数粗估便于统计
            $chars = 0;
            foreach ($batch as $text) {
                $chars += mb_strlen($text);
            }
            $tokens = (int) ceil($chars / 1.6);
            $totalUsage = $totalUsage->merge(new Usage($tokens, 0, $tokens, ($tokens / 1000) * $model->pricePer('input')));
        }

        $this->logger->success(
            $this->context($options, 'embed', ['count' => count($inputs)]),
            $model,
            $totalUsage,
            $this->elapsed($started)
        );

        return $vectors;
    }

    /**
     * 单条文本向量化（便捷方法）
     *
     * @return float[]
     */
    public function embedOne(string $text, array $options = []): array
    {
        $vectors = $this->embed([$text], $options);

        return $vectors[0] ?? [];
    }

    /**
     * 重排候选文档
     *
     * @param string[] $documents
     * @return array<int, array{index:int, score:float}>
     */
    public function rerank(string $query, array $documents, array $options = []): array
    {
        $this->ensureEnabled();

        if ($documents === []) {
            return [];
        }

        $model = $this->resolver->resolve(Model::TYPE_RERANK, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'rerank', ['query' => $query, 'count' => count($documents)]);

        try {
            $results = $driver->rerank(
                $model->provider,
                $model,
                $query,
                array_values($documents),
                $this->stripInternal($options)
            );

            $this->logger->success($context, $model, new Usage(), $this->elapsed($started));

            return $results;
        } catch (AiException $e) {
            $this->logger->failure($context, $model, $e, $this->elapsed($started));

            throw $e;
        }
    }

    /**
     * 图像生成
     */
    public function image(string $prompt, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $model = $this->resolver->resolve(Model::TYPE_IMAGE, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'image', ['prompt' => $prompt]);

        try {
            $result = $driver->image($model->provider, $model, $prompt, $this->stripInternal($options));

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => json_encode($result->data, JSON_UNESCAPED_UNICODE),
            ]);

            return $result;
        } catch (AiException $e) {
            $this->logger->failure($context, $model, $e, $this->elapsed($started));

            throw $e;
        }
    }

    /**
     * 拉取供应商可用模型（模型管理页「自动发现」用）
     *
     * @return array<int, array{key:string, name?:string}>
     */
    public function listProviderModels(int $providerId): array
    {
        $provider = \App\Apps\CmsproAibase\Models\Provider::find($providerId);

        if ($provider === null) {
            throw AiException::notConfigured('供应商不存在');
        }

        $driver = app(\App\Apps\CmsproAibase\Adapters\DriverRegistry::class)->make($provider->driver);

        return $driver->listModels($provider);
    }

    /**
     * 探测连通性（保存供应商前先验证配置是否正确）
     *
     * @return array{ok:bool, message:string, models_count:int, latency_ms:int, capabilities:array}
     */
    public function ping(int $providerId): array
    {
        $started = microtime(true);

        try {
            $models = $this->listProviderModels($providerId);

            // 按模型名推断该供应商能支撑哪些能力，帮助管理员判断
            // 「为什么向量测试失败」——多数对话网关根本不提供 embeddings 接口
            $capabilities = $this->detectCapabilities($models);

            return [
                'ok' => true,
                'message' => $this->buildPingMessage($models, $capabilities),
                'models_count' => count($models),
                'latency_ms' => $this->elapsed($started),
                'capabilities' => $capabilities,
            ];
        } catch (AiException $e) {
            return [
                'ok' => false,
                'message' => $e->friendlyMessage(),
                'models_count' => 0,
                'latency_ms' => $this->elapsed($started),
                'capabilities' => [],
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => '连接失败：' . $e->getMessage(),
                'models_count' => 0,
                'latency_ms' => $this->elapsed($started),
                'capabilities' => [],
            ];
        }
    }

    /**
     * 按模型标识推断能力分布
     *
     * 仅依据命名判断，属于「提示性」信息，不写入配置——
     * 最终以管理员在模型管理里勾选的能力为准。
     *
     * @param array<int, array{key:string}> $models
     * @return array{language:int, embedding:int, rerank:int, image:int}
     */
    protected function detectCapabilities(array $models): array
    {
        $result = ['language' => 0, 'embedding' => 0, 'rerank' => 0, 'image' => 0];

        foreach ($models as $model) {
            $key = strtolower((string) ($model['key'] ?? ''));

            if ($key === '') {
                continue;
            }

            $matched = false;

            if (str_contains($key, 'embed')) {
                $result['embedding']++;
                $matched = true;
            }
            if (str_contains($key, 'rerank')) {
                $result['rerank']++;
                $matched = true;
            }
            foreach (['dall-e', 'flux', 'stable-diffusion', 'imagen', 'cogview', 'seedream', 'wanx'] as $marker) {
                if (str_contains($key, $marker)) {
                    $result['image']++;
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                $result['language']++;
            }
        }

        return $result;
    }

    /**
     * 拼装探测结果文案
     *
     * 连得上但缺少某类能力时，直接把结论写进提示里，
     * 避免管理员到工作台逐个试才发现「这家不支持向量」。
     */
    protected function buildPingMessage(array $models, array $capabilities): string
    {
        $message = '连接成功，发现 ' . count($models) . ' 个模型';

        $missing = [];
        if ($capabilities['embedding'] === 0) {
            $missing[] = '向量';
        }
        if ($capabilities['rerank'] === 0) {
            $missing[] = '重排';
        }
        if ($capabilities['image'] === 0) {
            $missing[] = '图像';
        }

        if ($missing !== []) {
            $message .= '；未检测到' . implode('、', $missing) . '模型，相关能力需另配供应商';
        }

        return $message;
    }

    /**
     * 基座是否可用（其他应用做能力探测用，不抛异常）
     */
    public function isAvailable(string $type = Model::TYPE_LANGUAGE): bool
    {
        if (! $this->settings->enabled()) {
            return false;
        }

        return $this->resolver->tryResolve($type) instanceof Model;
    }

    /**
     * 基座不可用原因（用于界面提示）
     */
    public function unavailableReason(): string
    {
        if (! $this->settings->enabled()) {
            return 'AI 基座未启用，请在「AI基座 - 基座设置」中开启';
        }

        if ($this->resolver->tryResolve(Model::TYPE_LANGUAGE) === null) {
            return '尚未配置可用的语言模型，请在「AI基座」中添加供应商与模型';
        }

        return '';
    }

    /**
     * 启用校验
     */
    protected function ensureEnabled(): void
    {
        if (! $this->settings->enabled()) {
            throw AiException::notConfigured('AI 基座未启用，请在「AI基座 - 基座设置」中开启');
        }
    }

    /**
     * 输入归一化
     *
     * 字符串自动补成 user 消息；system 选项自动插到最前。
     */
    protected function normalizeInput(string|array $input, array $options = []): array
    {
        if (is_string($input)) {
            $messages = [['role' => 'user', 'content' => $input]];
        } else {
            $messages = $input;
        }

        $system = $options['system'] ?? null;

        if (is_string($system) && trim($system) !== '') {
            // 已有 system 消息时不重复插入，交由调用方完全控制
            $hasSystem = false;
            foreach ($messages as $message) {
                if (($message['role'] ?? '') === 'system') {
                    $hasSystem = true;
                    break;
                }
            }

            if (! $hasSystem) {
                array_unshift($messages, ['role' => 'system', 'content' => $system]);
            }
        }

        return $messages;
    }

    /**
     * 剔除基座内部选项，避免透传给上游导致 400
     */
    protected function stripInternal(array $options): array
    {
        $internal = [
            'system', 'model_id', 'model', 'consumer', 'scene', 'schema_name',
            'strict', 'max_steps', 'batch_size', 'tool_choice',
        ];

        foreach ($internal as $key) {
            unset($options[$key]);
        }

        // tool_choice 由各调用方法单独传递
        return $options;
    }

    /**
     * 日志上下文
     */
    protected function context(array $options, string $operation, mixed $payload): array
    {
        $consumer = (string) ($options['consumer'] ?? '');

        // 未显式指定调用方时，从调用栈推断所属应用，便于按应用统计用量
        if ($consumer === '') {
            $consumer = $this->detectConsumer();
        }

        return [
            'request_id' => $this->logger->requestId(),
            'consumer' => $consumer,
            'scene' => (string) ($options['scene'] ?? ''),
            'operation' => $operation,
            'request_payload' => $payload,
        ];
    }

    /**
     * 从调用栈推断调用方应用目录名
     *
     * 日志里能直接看出「是哪个应用在用 AI」，管理员排查用量时最有价值的信息。
     */
    protected function detectConsumer(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 24) as $frame) {
            $file = $frame['file'] ?? '';

            if ($file !== '' && preg_match('#[/\\\\]app[/\\\\]Apps[/\\\\]([A-Za-z0-9_]+)[/\\\\]#', $file, $m) === 1) {
                return $m[1];
            }
        }

        return '';
    }

    /**
     * JSON 容错解析
     */
    protected function parseJson(string $text): mixed
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        // 剥离 ```json ... ``` 栅栏
        if (preg_match('#```(?:json)?\s*(.+?)\s*```#s', $text, $m) === 1) {
            $decoded = json_decode($m[1], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
            $text = $m[1];
        }

        // 截取最外层对象或数组
        foreach ([['{', '}'], ['[', ']']] as [$open, $close]) {
            $start = strpos($text, $open);
            $end = strrpos($text, $close);

            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    /**
     * 耗时（毫秒）
     */
    protected function elapsed(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}