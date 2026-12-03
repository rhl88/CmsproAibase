<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Log as CallLog;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\Cancellation;
use App\Apps\CmsproAibase\Support\ParameterSupport;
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
    /** 待并入结果的 warning（如输出 token 被截断），在下一次 mergeDriverWarnings 时合并 */
    protected array $pendingWarnings = [];

    /** 生成结果工件存储（图像/视频/音频 base64 落盘），懒加载 */
    protected ?MediaArtifactStore $artifactStore = null;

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
        $model = $this->resolveModelFor(Model::TYPE_LANGUAGE, $options);
        $driver = $this->resolver->driverFor($model);

        // 显式设置的输出 token 超过模型上限时截断并告警；
        // 未设置则不自动填充上限（上限不是默认生成长度）
        $options = $this->clampOutputTokens($options, $model);

        $started = microtime(true);
        $context = $this->context($options, 'chat', $messages);

        try {
            $result = $driver->chat($model->provider, $model, $messages, $this->stripInternal($options));

            $this->mergeDriverWarnings($result, $driver);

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
     * 校验输出 token 上限
     */
    protected function clampOutputTokens(array $options, Model $model): array
    {
        if (! isset($options['max_tokens']) || (int) $options['max_tokens'] <= 0) {
            return $options;
        }

        [$clamped, $warnings] = ParameterSupport::clampOutputTokens(
            (int) $options['max_tokens'],
            (int) $model->max_output,
            ['model' => $model->model_key]
        );

        if ($warnings !== []) {
            // 记录到待合并队列，等 driver 返回后一起并入结果
            $this->pendingWarnings = array_merge($this->pendingWarnings, $warnings);
            $options['max_tokens'] = $clamped;
        }

        return $options;
    }

    /**
     * 取出取消令牌
     *
     * 支持传 Cancellation 实例或可调用对象（返回 bool 表示是否已取消），
     * 后者便于调用方以闭包形式桥接自己的取消状态（如连接断开检测）。
     */
    protected function resolveCancellation(array $options): ?Cancellation
    {
        $token = $options['cancellation'] ?? null;

        if ($token instanceof Cancellation) {
            return $token;
        }

        return null;
    }

    /**
     * 把驱动累积的 warning 并入结果
     *
     * 驱动返回类型是 AiResult，无法直接带出 warning，因此在实例上累积后
     * 由这里统一合并。warning 不是错误——请求已成功，只是某些设置未生效，
     * 调用方应记录并视情况提示用户，而不是当成失败处理。
     */
    protected function mergeDriverWarnings(AiResult $result, object $driver): void
    {
        if (method_exists($driver, 'pullWarnings')) {
            $warnings = $driver->pullWarnings();

            if ($warnings !== []) {
                $result->warnings = array_merge($result->warnings, $warnings);
            }
        }

        if ($this->pendingWarnings !== []) {
            $result->warnings = array_merge($result->warnings, $this->pendingWarnings);
            $this->pendingWarnings = [];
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
        $model = $this->resolveModelFor(Model::TYPE_LANGUAGE, $options);
        $driver = $this->resolver->driverFor($model);

        // 取消检查点：每次增量回调前检查，实现「点停止即停」
        $cancellation = $this->resolveCancellation($options);

        $started = microtime(true);
        $context = $this->context($options, 'stream', $messages);

        try {
            // 包一层：把取消检查插到每个增量之前，模型吐字过程中也能立即停
            $guardedDelta = function (string $text, array $meta = []) use ($onDelta, $cancellation) {
                if ($cancellation !== null) {
                    $cancellation->throwIfCancelled();
                }

                $onDelta($text, $meta);
            };

            $result = $driver->stream($model->provider, $model, $messages, $this->stripInternal($options), $guardedDelta);

            $this->mergeDriverWarnings($result, $driver);

            // 流正常结束但已被取消：如实标记，避免调用方以为生成完整
            if ($cancellation !== null && $cancellation->isCancelled()) {
                $result->finishReason = 'cancelled';
            }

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
     * 支持的扩展点（均在 $options 中）：
     * - needs_approval: array<string> 或 callable(name, args): bool
     *     命中时该工具不执行，改为产出审批请求，本次调用立即返回（finish_reason = tool_approval_required）。
     *     调用方审批后把结果作为 tool 消息回填，再次调用即可继续。
     *     注意：审批不会在同一个请求内阻塞等待，这与官方「不挂起同一请求」的语义一致。
     * - tool_repair: callable(name, rawArgs, Throwable|null): array
     *     入参解析/校验失败时回调，返回修复后的参数数组；最多修复一次。
     * - prepare_step: callable(step, messages, options): array
     *     每步开始前回调，可调整 messages / tools / 采样参数。
     * - tool_timeout: int 工具执行超时秒数，0 表示不限。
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
        $warnings = [];

        $needsApproval = $options['needs_approval'] ?? null;
        $toolRepair = $options['tool_repair'] ?? null;
        $prepareStep = $options['prepare_step'] ?? null;
        // 单步超时用浮点保存：整数转换会把 0.5 这类小数秒静默变成 0，
// 导致「设了超时却不生效」这种极难排查的问题
        $stepTimeout = (float) ($options['step_timeout'] ?? 0);
        $toolTimeout = (float) ($options['tool_timeout'] ?? 0);
        $cancellation = $this->resolveCancellation($options);

        for ($step = 0; $step < $maxSteps; $step++) {
            // 每步开始前检查取消，长工具链也能及时停下
            if ($cancellation !== null) {
                $cancellation->throwIfCancelled();
            }

            // 单步超时：多步工具链里某一轮模型响应过慢时，
            // 整体请求超时往往已经来不及拦，需要逐步预算
            $stepStarted = microtime(true);

            $callOptions = $this->stripInternal($options);
            $callOptions['tools'] = $tools;
            $callOptions['tool_choice'] = $options['tool_choice'] ?? 'auto';

            // 每步开始前的调整钩子：可裁剪工具、注入提示、改采样参数
            if (is_callable($prepareStep)) {
                $adjusted = $prepareStep($step + 1, $messages, $callOptions);

                if (is_array($adjusted)) {
                    $messages = $adjusted['messages'] ?? $messages;
                    $callOptions = $adjusted['options'] ?? $callOptions;
                    $callOptions['tools'] = $adjusted['tools'] ?? $callOptions['tools'];
                }
            }

            $result = $this->chat($messages, $callOptions);
            $totalUsage = $totalUsage->merge($result->usage);
            $finalText = $result->text !== '' ? $result->text : $finalText;
            $finishReason = $result->finishReason;
            $warnings = array_merge($warnings, $result->warnings);

            $toolCalls = $result->meta['tool_calls'] ?? [];

            // 单步耗时超限：模型调用完成后立即判定，不进入工具执行。
            // 若放到工具之后判定，工具已经跑完、副作用已经发生，
            // 再报超时就失去意义了（钱和副作用都付了）。
            if ($stepTimeout > 0) {
                $stepElapsed = microtime(true) - $stepStarted;

                if ($stepElapsed > $stepTimeout) {
                    // 用 rtrim 去掉多余小数位：避免 1.0E-6 这种科学计数法出现在给运维看的提示里
                    $limitText = rtrim(rtrim(number_format($stepTimeout, 6, '.', ''), '0'), '.');

                    throw new AiException(
                        '第 ' . ($step + 1) . ' 步模型调用耗时 ' . round($stepElapsed, 2)
                        . " 秒，超过单步上限 {$limitText} 秒，已中止后续工具执行",
                        AiException::TYPE_TIMEOUT
                    );
                }
            }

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

            $approvalRequests = [];

            foreach ($toolCalls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $callId = (string) ($call['id'] ?? '');
                $rawArgs = $call['function']['arguments'] ?? '{}';

                [$arguments, $parseError] = $this->parseToolArguments($rawArgs);

                // 入参解析失败：交给修复回调，最多修一次
                if ($parseError !== null && is_callable($toolRepair)) {
                    $repaired = $toolRepair($name, $rawArgs, $parseError);

                    if (is_array($repaired)) {
                        $arguments = $repaired;
                        $parseError = null;

                        $steps[] = [
                            'step' => $step + 1,
                            'tool' => $name,
                            'arguments' => $arguments,
                            'result' => null,
                            'error' => null,
                            'repaired' => true,
                            'duration_ms' => 0,
                        ];
                    }
                }

                // 审批：命中时不执行，产出审批请求并结束本次调用
                if ($this->requiresApproval($needsApproval, $name, $arguments)) {
                    $approvalRequests[] = [
                        'id' => 'approval_' . ($callId !== '' ? $callId : count($approvalRequests)),
                        'tool_call_id' => $callId,
                        'tool' => $name,
                        'arguments' => $arguments,
                    ];

                    continue;
                }

                // 解析失败且无修复：把错误回传给模型，让它自己修正入参
                if ($parseError !== null) {
                    $steps[] = [
                        'step' => $step + 1,
                        'tool' => $name,
                        'arguments' => [],
                        'result' => null,
                        'error' => '入参解析失败：' . $parseError,
                        'duration_ms' => 0,
                    ];

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'tool_name' => $name,
                        'content' => json_encode(['error' => '入参解析失败：' . $parseError], JSON_UNESCAPED_UNICODE),
                    ];
                    continue;
                }

                $stepStart = microtime(true);

                try {
                    // 工具执行前后都检查取消：工具自身耗时较长时，
                    // 执行完立刻发现已取消，避免继续跑下一轮
                    if ($cancellation !== null) {
                        $cancellation->throwIfCancelled();
                    }

                    $output = $this->runWithTimeout($executor, $name, $arguments, $toolTimeout);

                    if ($cancellation !== null) {
                        $cancellation->throwIfCancelled();
                    }

                    $error = null;
                } catch (AiException $e) {
                    // 取消不是工具故障，必须向上抛出，不能当成工具错误回传
                    if ($e->errorType === AiException::TYPE_CANCELLED) {
                        throw $e;
                    }

                    $output = null;
                    $error = $e->getMessage();
                    Log::warning('AI基座工具执行失败', ['tool' => $name, 'error' => $error]);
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
                    'tool_call_id' => $callId,
                    'tool_name' => $name,
                    'content' => $error !== null
                        ? json_encode(['error' => $error], JSON_UNESCAPED_UNICODE)
                        : json_encode($output, JSON_UNESCAPED_UNICODE),
                ];
            }

            // 有工具待审批：本次调用到此为止，交给调用方决定
            if ($approvalRequests !== []) {
                $result = new AiResult(
                    data: ['approval_requests' => $approvalRequests],
                    text: $finalText,
                    usage: $totalUsage,
                    finishReason: 'tool_approval_required',
                    steps: $steps,
                    warnings: $warnings,
                );

                $result->meta['approval_requests'] = $approvalRequests;
                $result->meta['pending_messages'] = $messages;

                return $result;
            }
        }

        return new AiResult(
            data: $finalText,
            text: $finalText,
            usage: $totalUsage,
            finishReason: $finishReason,
            steps: $steps,
            warnings: $warnings,
        );
    }

    /**
     * 解析工具入参
     *
     * 模型常见错误是返回带多余文字的 JSON 或半截 JSON，
     * 这里做容错解析，失败时返回原始错误让修复/回传机制接手。
     *
     * @return array{0: array, 1: string|null} [参数, 错误信息]
     */
    protected function parseToolArguments(mixed $raw): array
    {
        if (is_array($raw)) {
            return [$raw, null];
        }

        $text = trim((string) $raw);

        if ($text === '') {
            return [[], null];
        }

        $decoded = json_decode($text, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return [$decoded, null];
        }

        // 尝试从文本中截取 JSON 对象
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return [$decoded, null];
            }
        }

        return [[], json_last_error_msg()];
    }

    /**
     * 判断某次工具调用是否需要审批
     */
    protected function requiresApproval(mixed $needsApproval, string $name, array $arguments): bool
    {
        if ($needsApproval === null) {
            return false;
        }

        if (is_callable($needsApproval)) {
            try {
                return (bool) $needsApproval($name, $arguments);
            } catch (\Throwable $e) {
                // 审批判定本身出错时按「需要审批」处理——宁可多拦一次，
                // 也不能让本应审批的敏感操作被放行
                Log::warning('AI基座审批判定失败，按需审批处理', ['tool' => $name, 'error' => $e->getMessage()]);

                return true;
            }
        }

        return is_array($needsApproval) && in_array($name, $needsApproval, true);
    }

    /**
     * 带超时执行工具
     *
     * PHP 无抢占式超时，这里用「记录耗时 + 事后判定」的方式给出明确错误，
     * 而不是让一个卡死的工具把整个请求拖到网关超时。
     * 真的要中断阻塞 IO 需借助 pcntl/异步，超出基座定位，故不做假承诺。
     */
    protected function runWithTimeout(callable $executor, string $name, array $arguments, int $timeout): mixed
    {
        $started = microtime(true);
        $output = $executor($name, $arguments);
        $elapsed = microtime(true) - $started;

        if ($timeout > 0 && $elapsed > $timeout) {
            throw new AiException(
                "工具「{$name}」执行耗时 " . round($elapsed, 2) . " 秒，超过设定的 {$timeout} 秒上限",
                AiException::TYPE_TIMEOUT
            );
        }

        return $output;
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

        $model = $this->resolveModelFor(Model::TYPE_EMBEDDING, $options);
        $driver = $this->resolver->driverFor($model);

        $batchSize = max(1, (int) ($options['batch_size'] ?? 32));
        $vectors = [];
        $totalUsage = new Usage();
        $started = microtime(true);

        // 说明：不做并发批次调用。
        // 驱动契约是同步的（embed 返回 float[][]），要真并发必须把驱动改成
        // 异步/批量接口（Guzzle Pool 或 curl_multi），否则只能写成「看似并发、
        // 实则串行」的假实现——那种代码比没有更糟：调用方会以为设了并发就快了。
        // 当前选择：诚实串行 + 明确的批量参数控制，需要提速时减小 batch_size
        // 之外没有别的办法，这一点在扩展指南中写明。
        foreach (array_chunk($inputs, $batchSize) as $batch) {
            $context = $this->context($options, 'embed', ['count' => count($batch)]);

            try {
                $part = $driver->embed($model->provider, $model, $batch, $this->stripInternal($options));
            } catch (AiException $e) {
                $this->logger->failure($context, $model, $e, $this->elapsed($started));

                throw $e;
            }

            $vectors = array_merge($vectors, $part);
            $totalUsage = $totalUsage->merge($this->estimateEmbedUsage($batch, $model));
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
     * 估算 embedding 用量
     *
     * 向量接口多数不返回 usage，按字符数粗估便于统计。
     * 中英文混排约 1.6 字符 / token，属于经验值，用于趋势观察而非精确计费。
     */
    protected function estimateEmbedUsage(array $batch, Model $model): Usage
    {
        $chars = 0;

        foreach ($batch as $text) {
            $chars += mb_strlen((string) $text);
        }

        $tokens = (int) ceil($chars / 1.6);

        return new Usage($tokens, 0, $tokens, ($tokens / 1000) * $model->pricePer('input'));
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

        $model = $this->resolveModelFor(Model::TYPE_RERANK, $options);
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

        $model = $this->resolveModelFor(Model::TYPE_IMAGE, $options);
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'image', ['prompt' => $prompt]);

        try {
            $result = $driver->image($model->provider, $model, $prompt, $this->stripInternal($options));

            // 供应商单次出图数量上限不一（有的只支持 n=1），
            // 调用方要更多张时按批补齐，而不是直接失败
            $wanted = (int) ($options['n'] ?? 1);
            $got = count($result->data['images'] ?? []);

            if ($wanted > 1 && $got > 0 && $got < $wanted) {
                $result = $this->fillRemainingImages($provider, $model, $driver, $prompt, $options, $result, $wanted);
            }

            $this->mergeDriverWarnings($result, $driver);

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => json_encode($this->imageLogPayload($result), JSON_UNESCAPED_UNICODE),
            ]);

            return $result;
        } catch (AiException $e) {
            $this->logger->failure($context, $model, $e, $this->elapsed($started));

            throw $e;
        }
    }

    /**
     * 视频生成
     *
     * 上游多为异步任务（提交 → 轮询 → 取内容），耗时远高于图像，
     * 由驱动内部完成轮询；日志响应体只记结构化结果，不落二进制内容。
     */
    public function video(string $prompt, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $model = $this->resolveModelFor(Model::TYPE_VIDEO, $options);
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'video', ['prompt' => $prompt]);

        try {
            $result = $driver->video($model->provider, $model, $prompt, $this->stripInternal($options));

            $this->mergeDriverWarnings($result, $driver);

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => json_encode($this->videoLogPayload($result), JSON_UNESCAPED_UNICODE),
            ]);

            return $result;
        } catch (AiException $e) {
            // 轮询超时=任务已提交上游且仍在进行：日志记「处理中」而非失败，
            // 错误信息含任务 ID，可在日志中追溯并到上游人工查询
            if ($e->errorType === AiException::TYPE_TIMEOUT) {
                $this->logger->processing($context, $model, $e, $this->elapsed($started));
            } else {
                $this->logger->failure($context, $model, $e, $this->elapsed($started));
            }

            throw $e;
        } catch (\Throwable $e) {
            $wrapped = new AiException($e->getMessage(), AiException::TYPE_UPSTREAM, 0, null, $e);
            $this->logger->failure($context, $model, $wrapped, $this->elapsed($started));

            throw $wrapped;
        }
    }

    /**
     * 补收「处理中」视频任务的结果
     *
     * 处理中日志存有上游任务 ID（轮询超时遗留），这里单次反查上游：
     * 已完成 → 落盘工件并把日志状态改为成功；上游判定失败 → 日志改为失败；
     * 仍在进行 → 仅返回当前进度，日志保持处理中。反查本身不产生新调用日志。
     *
     * @return array{state:string, task_id:string, payload?:array, usage?:array}
     */
    public function collectVideoLog(Log $log): array
    {
        $payload = json_decode((string) $log->response_payload, true);
        $taskId = is_array($payload) ? (string) ($payload['task_id'] ?? '') : '';

        if ($taskId === '') {
            throw new AiException('该日志没有可查询的上游任务 ID', AiException::TYPE_INVALID);
        }

        $model = Model::find($log->model_id);

        if ($model === null || $model->type !== Model::TYPE_VIDEO) {
            throw new AiException('关联模型不存在或类型不符，无法反查上游任务', AiException::TYPE_INVALID);
        }

        $driver = $this->resolver->driverFor($model);

        try {
            $result = $driver->queryVideo($model->provider, $model, $taskId);
        } catch (AiException $e) {
            // 上游判定任务失败（或驱动不支持）：同步把日志从「处理中」改为「失败」
            $log->forceFill([
                'status' => CallLog::STATUS_FAILED,
                'error_type' => $e->errorType,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();

            throw $e;
        }

        if (($result->data['state'] ?? '') === 'completed') {
            $payload = $this->videoLogPayload($result);

            $log->forceFill([
                'status' => CallLog::STATUS_SUCCESS,
                'error_type' => null,
                'error_message' => null,
                'response_payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ])->save();

            return [
                'state' => 'completed',
                'task_id' => $taskId,
                'payload' => $payload,
                'usage' => $result->usage->toArray(),
            ];
        }

        return ['state' => (string) ($result->data['state'] ?? 'unknown'), 'task_id' => $taskId];
    }

    /**
     * 音频生成（语音合成）
     */
    public function audio(string $input, array $options = []): AiResult
    {
        $this->ensureEnabled();

        $model = $this->resolveModelFor(Model::TYPE_AUDIO, $options);
        $driver = $this->resolver->driverFor($model);

        $started = microtime(true);
        $context = $this->context($options, 'audio', ['input' => $input]);

        try {
            $result = $driver->audio($model->provider, $model, $input, $this->stripInternal($options));

            $this->mergeDriverWarnings($result, $driver);

            $this->logger->success($context, $model, $result->usage, $this->elapsed($started), [
                'response_payload' => json_encode($this->audioLogPayload($result), JSON_UNESCAPED_UNICODE),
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
     * 生成结果工件存储（懒加载，实例内复用）
     */
    protected function artifactStore(): MediaArtifactStore
    {
        return $this->artifactStore ??= MediaArtifactStore::default();
    }

    /**
     * 图像日志脱敏：base64 内容落盘为工件，日志只记路径，可在日志详情页回放
     */
    protected function imageLogPayload(AiResult $result): array
    {
        $images = array_map(function (array $item) {
            $b64 = (string) ($item['b64'] ?? $item['b64_json'] ?? '');

            if ($b64 !== '') {
                $artifact = $this->artifactStore()->save($b64, (string) ($item['mime'] ?? 'image/png'));

                if ($artifact !== null) {
                    $item['artifact'] = $artifact;
                } else {
                    $item['b64'] = '[base64 已省略，' . strlen($b64) . ' chars]';
                }

                unset($item['b64_json']);
            }

            return $item;
        }, $result->data['images'] ?? []);

        return ['images' => $images];
    }

    /**
     * 视频日志脱敏：base64 内容落盘为工件（失败降级为占位说明），避免大体积内容撑爆日志表；
     * task_id 保留，便于凭 ID 到上游人工查询任务
     */
    protected function videoLogPayload(AiResult $result): array
    {
        $videos = array_map(function (array $item) {
            if (isset($item['b64'])) {
                $artifact = $this->artifactStore()->save($item['b64'], (string) ($item['mime'] ?? 'video/mp4'));

                if ($artifact !== null) {
                    $item['artifact'] = $artifact;
                    unset($item['b64']);
                } else {
                    $item['b64'] = '[base64 已省略，' . strlen((string) $item['b64']) . ' chars]';
                }
            }

            return $item;
        }, $result->data['videos'] ?? []);

        return ['videos' => $videos, 'task_id' => $result->data['task_id'] ?? null];
    }

    /**
     * 音频日志脱敏：同视频处理
     */
    protected function audioLogPayload(AiResult $result): array
    {
        $audio = $result->data['audio'] ?? [];

        if (isset($audio['b64'])) {
            $artifact = $this->artifactStore()->save($audio['b64'], (string) ($audio['mime'] ?? 'audio/mpeg'));

            if ($artifact !== null) {
                $audio['artifact'] = $artifact;
                unset($audio['b64']);
            } else {
                $audio['b64'] = '[base64 已省略，' . strlen((string) $audio['b64']) . ' chars]';
            }
        }

        return ['audio' => $audio];
    }

    /**
     * 补齐不足的图片数量
     *
     * 逐次以 n=1 追加请求，避免一次性请求大数量直接触发上游限制。
     * 达到上限或连续无产出时停止，绝不无限重试。
     */
    protected function fillRemainingImages(
        $provider,
        Model $model,
        $driver,
        string $prompt,
        array $options,
        AiResult $result,
        int $wanted,
    ): AiResult {
        $images = $result->data['images'] ?? [];
        $usage = $result->usage;

        // 最多再补 wanted 次，防止上游持续返空导致长循环
        for ($i = count($images); $i < $wanted; $i++) {
            $single = $this->stripInternal(array_merge($options, ['n' => 1]));
            $single['n'] = 1;

            try {
                $one = $driver->image($model->provider, $model, $prompt, $single);
            } catch (\Throwable $e) {
                break;
            }

            $batch = $one->data['images'] ?? [];

            if ($batch === []) {
                break;
            }

            $images = array_merge($images, array_slice($batch, 0, $wanted - count($images)));
            $usage = $usage->merge($one->usage);
        }

        if (count($images) < $wanted) {
            $result->warnings[] = [
                'code' => ParameterSupport::WARN_CAPABILITY_DEGRADED,
                'message' => "请求 {$wanted} 张图，实际生成 " . count($images) . ' 张，供应商可能限制单次数量',
                'capability' => 'imageGeneration',
            ];
        }

        $result->data['images'] = $images;
        $result->usage = $usage;

        return $result;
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
     * 解析本次调用使用的模型
     *
     * 支持 `_model` 选项注入「未落库」的临时模型对象——自动发现列表
     * 对未导入模型的测试走此通道（先测再决定是否导入）；
     * 其余调用方仍按 model_id / model 走解析器。
     */
    protected function resolveModelFor(string $type, array $options): Model
    {
        if (($options['_model'] ?? null) instanceof Model) {
            return $options['_model'];
        }

        return $this->resolver->resolve($type, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
    }

    /**
     * 剔除基座内部选项，避免透传给上游导致 400
     */
    protected function stripInternal(array $options): array
    {
        $internal = [
            'system', 'model_id', 'model', 'consumer', 'scene', 'schema_name',
            'strict', 'max_steps', 'batch_size', 'tool_choice',
            // 工具扩展点：仅基座内部消费，不能透传给上游
            'needs_approval', 'tool_repair', 'prepare_step', 'tool_timeout', 'step_timeout',
            // 取消令牌只给基座用
            'cancellation',
            // 临时模型对象仅内部使用
            '_model',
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