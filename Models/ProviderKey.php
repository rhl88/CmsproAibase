<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * 供应商密钥池中的一把密钥
 *
 * 仅当 providers.multi_key = 1 时被调度器读取；单密钥场景仍走
 * providers.api_key，存量数据不受影响。
 *
 * 密钥与 Provider 一样用 Crypt 加密落库，getApiKeyAttribute 解密失败
 * 返回空串而不是抛异常——单条脏数据不应该让整个供应商不可用。
 */
class ProviderKey extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aibase_provider_keys';

    protected $fillable = [
        'provider_id', 'api_key', 'name', 'weight', 'status',
        'fail_count', 'cold_until', 'last_error', 'last_used_at',
    ];

    protected $casts = [
        'provider_id' => 'integer',
        'weight' => 'integer',
        'status' => 'integer',
        'fail_count' => 'integer',
        'cold_until' => 'datetime:Y-m-d H:i:s',
        'last_used_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    protected $hidden = ['api_key'];

    public function setApiKeyAttribute($value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $this->attributes['api_key'] = Crypt::encryptString((string) $value);
    }

    public function getApiKeyAttribute($value): string
    {
        if (empty($value)) {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 脱敏值，供列表展示
     */
    public function getApiKeyMaskedAttribute(): string
    {
        $key = $this->api_key;

        if ($key === '') {
            return '';
        }

        if (strlen($key) <= 8) {
            return '********';
        }

        return substr($key, 0, 4) . '****' . substr($key, -4);
    }

    /**
     * 是否在冷却期内
     */
    public function isCooling(): bool
    {
        return $this->cold_until !== null && $this->cold_until->isFuture();
    }

    /**
     * 可参与调度：启用且不在冷却期
     */
    public function scopeAvailable($query)
    {
        return $query->where('status', 1)
            ->where(function ($q) {
                $q->whereNull('cold_until')->orWhere('cold_until', '<=', now());
            });
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }
}