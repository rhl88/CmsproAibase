<?php

namespace App\Apps\CmsproAibase\Support;

/**
 * 取消令牌
 *
 * 对应官方 SDK 的 CancellationSource / cancellationToken。
 *
 * 为什么是「协作式取消」而不是强制中断：
 * PHP 是同步阻塞模型，没有抢占式中断原语（pcntl 只能发信号给进程，
 * 无法安全地打断正在执行的 cURL 回调）。因此基座在关键检查点主动
 * 检查取消标记：流式每次增量、工具循环每一步、工具执行前后。
 *
 * 这能覆盖绝大多数真实场景——用户点「停止生成」时，流式正在逐字输出，
 * 下一个增量到达即会被拦下，响应时间在百毫秒级；不会出现「点了停止还在
 * 继续跑几十秒」的情况。但无法中断「单个耗时 30 秒的非流式请求」，
 * 那需要在 HTTP 客户端层做超时控制（基座的 request_timeout 就是干这个的）。
 */
class Cancellation
{
    protected bool $cancelled = false;

    /** 取消原因，便于调用方与日志区分「用户取消」与「超时中止」 */
    protected string $reason = '';

    /**
     * 触发取消
     */
    public function cancel(string $reason = '用户取消'): void
    {
        $this->cancelled = true;
        $this->reason = $reason;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * 检查点：已取消则抛出取消异常
     *
     * 抛异常而不是返回 false，是为了让调用链自然中止，
     * 避免每一层都要写 if 判断。
     */
    public function throwIfCancelled(): void
    {
        if ($this->cancelled) {
            throw new AiException(
                '生成已中止：' . ($this->reason !== '' ? $this->reason : '调用方主动取消'),
                AiException::TYPE_CANCELLED
            );
        }
    }
}