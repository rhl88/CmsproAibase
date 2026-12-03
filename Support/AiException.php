<?php

namespace App\Apps\CmsproAibase\Support;

use RuntimeException;

/**
 * AI 基座统一异常
 *
 * 类型化错误让调用方能区分「自己配错了」与「上游抖了」：
 * - auth        密钥无效、权限不足（4xx 401/403）—— 重试无意义
 * - rate_limit  上游限流（429）—— 可重试
 * - timeout     连接或读取超时 —— 可重试
 * - network     DNS/连接失败 —— 可重试
 * - upstream    上游 5xx 或返回错误体 —— 可重试
 * - invalid     请求参数不合法（4xx）—— 重试无意义
 * - not_configured 基座未启用、未配置供应商或模型 —— 重试无意义
 *
 * 「可重试」由 retryable() 统一判定，供 AbstractDriver 的重试循环使用。
 */
class AiException extends RuntimeException
{
    public const TYPE_AUTH = 'auth';
    public const TYPE_RATE_LIMIT = 'rate_limit';
    public const TYPE_TIMEOUT = 'timeout';
    public const TYPE_NETWORK = 'network';
    public const TYPE_UPSTREAM = 'upstream';
    public const TYPE_INVALID = 'invalid';
    public const TYPE_NOT_CONFIGURED = 'not_configured';
    public const TYPE_CANCELLED = 'cancelled';

    public function __construct(
        string $message,
        public string $errorType = self::TYPE_UPSTREAM,
        public int $httpStatus = 0,
        public ?string $upstreamBody = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function notConfigured(string $message): self
    {
        return new self($message, self::TYPE_NOT_CONFIGURED);
    }

    public static function invalid(string $message): self
    {
        return new self($message, self::TYPE_INVALID);
    }

    /**
     * 是否值得重试
     *
     * 鉴权与参数错误重试只会浪费配额并拉长响应时间，明确排除。
     */
    public function retryable(): bool
    {
        // 取消是调用方的明确意图，重试会让「停止」变成「停不下来」
        if ($this->errorType === self::TYPE_CANCELLED) {
            return false;
        }

        return in_array($this->errorType, [
            self::TYPE_RATE_LIMIT,
            self::TYPE_TIMEOUT,
            self::TYPE_NETWORK,
            self::TYPE_UPSTREAM,
        ], true);
    }

    /**
     * 面向最终用户的友好提示
     *
     * 规范化第二十章第 19 条：依赖外部服务时必须给出可操作的提示，
     * 不能把上游原始报错直接抛给界面。
     */
    public function friendlyMessage(): string
    {
        return match ($this->errorType) {
            self::TYPE_NOT_CONFIGURED => $this->getMessage(),
            self::TYPE_CANCELLED => '生成已中止',
            self::TYPE_AUTH => 'AI 供应商鉴权失败，请检查密钥是否正确或是否已过期',
            self::TYPE_RATE_LIMIT => 'AI 供应商触发限流，请稍后重试或更换模型',
            self::TYPE_TIMEOUT => 'AI 请求超时，请稍后重试或调大超时时间',
            self::TYPE_NETWORK => '无法连接 AI 供应商，请检查网络与接口地址',
            self::TYPE_INVALID => 'AI 请求参数不合法：' . $this->getMessage(),
            default => 'AI 供应商返回错误：' . $this->getMessage(),
        };
    }
}