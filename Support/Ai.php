<?php

namespace App\Apps\CmsproAibase\Support;

use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\ConversationService;
use App\Apps\CmsproAibase\Services\DecisionService;
use App\Apps\CmsproAibase\Services\RagService;

/**
 * AI 门面
 *
 * 给其他应用一个稳定、简短、可读的调用入口，固定「谁在用 AI」的登记方式：
 *
 *   use App\Apps\CmsproAibase\Support\Ai;
 *
 *   Ai::for('cmspro.aicontent')->chat('写一段简介');
 *   Ai::rag()->search('退款政策');
 *
 * 相比直接 app(AiManager::class) 的好处：
 * 1. 调用方身份（consumer）一次声明，后续所有调用自动带上，用量统计可归因
 * 2. 基座未安装/未启用时，调用方可用 Ai::available() 先探测再决定降级
 * 3. 方法语义更贴近业务（Ai::rag() / Ai::decide()），降低接入成本
 */
class Ai
{
    /** 当前调用方标识，由 for() 设置 */
    protected static string $consumer = '';

    /** 当前调用方的默认场景 */
    protected static string $scene = '';

    /**
     * 声明调用方
     *
     * @param string $consumer 应用 app_id，如 cmspro.aicontent
     * @param string $scene    默认业务场景，如 article.summary
     */
    public static function for(string $consumer, string $scene = ''): self
    {
        static::$consumer = $consumer;
        static::$scene = $scene;

        return new self();
    }

    /**
     * 基座是否可用
     *
     * 调用方在真正调用前用它决定是否走降级分支，避免把异常抛给最终用户。
     */
    public static function available(string $type = 'language'): bool
    {
        if (! self::installed()) {
            return false;
        }

        try {
            return app(AiManager::class)->isAvailable($type);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 基座是否已安装并启用
     */
    public static function installed(): bool
    {
        try {
            return (bool) \Illuminate\Support\Facades\DB::table('apps')
                ->where('app_id', 'cmspro.aibase')
                ->where('status', 1)
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 不可用原因（用于界面提示文案）
     */
    public static function reason(): string
    {
        if (! self::installed()) {
            return '未安装或未启用「AI基座」应用';
        }

        try {
            return app(AiManager::class)->unavailableReason();
        } catch (\Throwable $e) {
            return 'AI 基座暂不可用';
        }
    }

    /* ─────────────── 能力入口 ─────────────── */

    /**
     * 非流式对话
     */
    public function chat(string|array $input, array $options = []): AiResult
    {
        return $this->manager()->chat($input, $this->withContext($options));
    }

    /**
     * 流式对话
     */
    public function stream(string|array $input, callable $onDelta, array $options = []): AiResult
    {
        return $this->manager()->stream($input, $onDelta, $this->withContext($options));
    }

    /**
     * 结构化输出
     */
    public function json(string|array $input, array $schema = [], array $options = []): AiResult
    {
        return $this->manager()->json($input, $schema, $this->withContext($options));
    }

    /**
     * 带工具的对话
     */
    public function tools(string|array $input, array $tools, callable $executor, array $options = []): AiResult
    {
        return $this->manager()->tools($input, $tools, $executor, $this->withContext($options));
    }

    /**
     * 带工具的流式对话
     */
    public function streamTools(
        string|array $input,
        array $tools,
        callable $executor,
        callable $onDelta,
        array $options = [],
        ?callable $onTool = null
    ): AiResult {
        return $this->manager()->streamTools(
            $input,
            $tools,
            $executor,
            $onDelta,
            $this->withContext($options),
            $onTool
        );
    }

    /**
     * 向量化
     */
    public function embed(array $inputs, array $options = []): array
    {
        return $this->manager()->embed($inputs, $this->withContext($options));
    }

    /**
     * 单条向量化
     */
    public function embedOne(string $text, array $options = []): array
    {
        return $this->manager()->embedOne($text, $this->withContext($options));
    }

    /**
     * 重排
     */
    public function rerank(string $query, array $documents, array $options = []): array
    {
        return $this->manager()->rerank($query, $documents, $this->withContext($options));
    }

    /**
     * 图像生成
     */
    public function image(string $prompt, array $options = []): AiResult
    {
        return $this->manager()->image($prompt, $this->withContext($options));
    }

    /**
     * RAG 服务
     */
    public static function rag(): RagService
    {
        return app(RagService::class);
    }

    /**
     * 决策服务
     */
    public static function decide(): DecisionService
    {
        return app(DecisionService::class);
    }

    /**
     * 会话服务
     */
    public static function conversation(): ConversationService
    {
        return app(ConversationService::class);
    }

    /**
     * 底层管理器（需要调用 listProviderModels / ping 等管理能力时使用）
     */
    public static function manager(): AiManager
    {
        return app(AiManager::class);
    }

    /**
     * 注入调用方上下文
     */
    protected function withContext(array $options): array
    {
        if (static::$consumer !== '' && empty($options['consumer'])) {
            $options['consumer'] = static::$consumer;
        }

        if (static::$scene !== '' && empty($options['scene'])) {
            $options['scene'] = static::$scene;
        }

        return $options;
    }
}