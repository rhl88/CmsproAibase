<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Log;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\Usage;
use Illuminate\Support\Facades\Log as Logger;

/**
 * 调用日志与用量记录
 *
 * 统一在这里落库，保证所有能力（含失败）都有可追溯记录。
 * 日志写入失败绝不能影响业务主流程——AI 调用已经花了钱，
 * 不能因为日志表异常把结果丢掉。
 */
class UsageLogger
{
    /** 请求内容记录上限（字符），避免超长提示词撑爆日志表 */
    protected const MAX_PAYLOAD_CHARS = 20000;

    public function __construct(protected SettingService $settings)
    {
    }

    /**
     * 记录一次成功调用
     */
    public function success(array $context, ?Model $model, Usage $usage, int $durationMs, array $extra = []): ?Log
    {
        return $this->write(array_merge($context, [
            'model' => $model,
            'usage' => $usage,
            'duration_ms' => $durationMs,
            'status' => Log::STATUS_SUCCESS,
            'http_status' => 0,
            'error_type' => '',
            'error_message' => '',
        ], $extra));
    }

    /**
     * 记录一次失败调用
     */
    public function failure(array $context, ?Model $model, AiException $e, int $durationMs): ?Log
    {
        return $this->write(array_merge($context, [
            'model' => $model,
            'usage' => new Usage(),
            'duration_ms' => $durationMs,
            'status' => Log::STATUS_FAILED,
            'http_status' => $e->httpStatus,
            'error_type' => $e->errorType,
            'error_message' => mb_substr($e->getMessage(), 0, 1000),
        ]));
    }

    /**
     * 记录一次「处理中」调用
     *
     * 异步任务（视频生成等）已提交上游、本地轮询超时返回的场景：
     * 任务在上游仍可能完成，不算失败，状态标处理中并保留任务 ID 信息
     * 供人工追溯。
     */
    public function processing(array $context, ?Model $model, AiException $e, int $durationMs, array $extra = []): ?Log
    {
        return $this->write(array_merge($context, $extra, [
            'model' => $model,
            'usage' => new Usage(),
            'duration_ms' => $durationMs,
            'status' => Log::STATUS_PROCESSING,
            'http_status' => $e->httpStatus,
            'error_type' => $e->errorType,
            'error_message' => mb_substr($e->getMessage(), 0, 1000),
        ]));
    }

    /**
     * 写日志
     */
    protected function write(array $data): ?Log
    {
        try {
            /** @var Model|null $model */
            $model = $data['model'] ?? null;
            /** @var Provider|null $provider */
            $provider = $model?->provider;
            /** @var Usage $usage */
            $usage = $data['usage'] ?? new Usage();

            $payload = [
                'request_id' => (string) ($data['request_id'] ?? $this->requestId()),
                'consumer' => (string) ($data['consumer'] ?? ''),
                'scene' => (string) ($data['scene'] ?? ''),
                'operation' => (string) ($data['operation'] ?? 'chat'),
                'provider_id' => (int) ($provider?->id ?? 0),
                'provider_name' => (string) ($provider?->name ?? ''),
                'model_id' => (int) ($model?->id ?? 0),
                'model_key' => (string) ($model?->model_key ?? ''),
                'prompt_tokens' => $usage->promptTokens,
                'completion_tokens' => $usage->completionTokens,
                'total_tokens' => $usage->totalTokens,
                'cost' => round($usage->cost, 6),
                'duration_ms' => max(0, (int) ($data['duration_ms'] ?? 0)),
                'attempts' => max(1, (int) ($data['attempts'] ?? 1)),
                'status' => (int) ($data['status'] ?? Log::STATUS_SUCCESS),
                'error_type' => (string) ($data['error_type'] ?? ''),
                'error_message' => (string) ($data['error_message'] ?? ''),
                'http_status' => (int) ($data['http_status'] ?? 0),
                'client_ip' => (string) ($data['client_ip'] ?? $this->clientIp()),
            ];

            // 请求正文按设置决定是否记录，减少隐私内容落库
            if ($this->settings->recordPayload()) {
                $payload['request_payload'] = $this->truncate($data['request_payload'] ?? null);
                $payload['response_payload'] = $this->truncate($data['response_payload'] ?? null);
            }

            return Log::create($payload);
        } catch (\Throwable $e) {
            Logger::warning('AI基座日志写入失败', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 截断过长内容
     */
    protected function truncate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);

        if ($text === false) {
            return null;
        }

        return mb_strlen($text) > self::MAX_PAYLOAD_CHARS
            ? mb_substr($text, 0, self::MAX_PAYLOAD_CHARS) . '...[截断]'
            : $text;
    }

    /**
     * 生成请求 ID
     */
    public function requestId(): string
    {
        return (string) \Illuminate\Support\Str::uuid();
    }

    protected function clientIp(): string
    {
        try {
            return (string) (request()->ip() ?? '');
        } catch (\Throwable $e) {
            return 'cli';
        }
    }

    /**
     * 清理过期日志
     *
     * @return int 删除条数
     */
    public function prune(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        $cutoff = now()->subDays($days);
        $deleted = 0;

        // chunkById 分批删除，避免长事务锁表
        Log::where('create_time', '<=', $cutoff)
            ->select('id')
            ->chunkById(1000, function ($rows) use (&$deleted) {
                $deleted += Log::whereIn('id', $rows->pluck('id'))->delete();
            });

        return $deleted;
    }
}