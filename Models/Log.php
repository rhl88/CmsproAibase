<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;

/**
 * 调用日志
 *
 * 一次 API 调用写一行（流式调用在流结束后写）。供应商名与模型标识做快照，
 * 供应商或模型被删除后日志仍可读。
 */
class Log extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const STATUS_FAILED = 0;
    public const STATUS_SUCCESS = 1;
    /** 处理中：异步任务（如视频生成）已提交上游、本地轮询超时返回，任务仍在进行 */
    public const STATUS_PROCESSING = 2;

    protected $table = 'app_cmspro_aibase_logs';

    protected $fillable = [
        'request_id', 'consumer', 'scene', 'operation',
        'provider_id', 'provider_name', 'model_id', 'model_key',
        'prompt_tokens', 'completion_tokens', 'total_tokens', 'cost',
        'duration_ms', 'attempts', 'status', 'error_type', 'error_message',
        'http_status', 'request_payload', 'response_payload', 'client_ip',
    ];

    protected $casts = [
        'provider_id' => 'integer',
        'model_id' => 'integer',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'cost' => 'float',
        'duration_ms' => 'integer',
        'attempts' => 'integer',
        'status' => 'integer',
        'http_status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function scopeSuccess($query)
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }
}