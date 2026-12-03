<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * 供应商模型
 *
 * 一个供应商 = 一套上游接入配置（地址 + 密钥 + 请求头 + 适配器）。
 * 密钥通过 Crypt 加密落库，读取时自动解密；列出接口只暴露脱敏值。
 */
class Provider extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aibase_providers';

    protected $fillable = [
        'name', 'driver', 'base_url', 'api_key', 'multi_key', 'key_policy_id',
        'headers', 'options',
        'param_map', 'default_params',
        'models_endpoint', 'connect_timeout', 'request_timeout',
        'status', 'sort', 'remark',
    ];

    protected $casts = [
        'multi_key' => 'integer',
        'key_policy_id' => 'integer',
        'headers' => 'array',
        'options' => 'array',
        'param_map' => 'array',
        'default_params' => 'array',
        'connect_timeout' => 'integer',
        'request_timeout' => 'integer',
        'status' => 'integer',
        'sort' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /** 隐藏密文字段，避免接口与日志意外泄漏 */
    protected $hidden = ['api_key'];

    /**
     * 写入密钥时加密
     *
     * 空值不写入，避免把已有密钥覆盖成空串（编辑表单未填写密钥 = 保持原值）。
     */
    public function setApiKeyAttribute($value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $this->attributes['api_key'] = Crypt::encryptString((string) $value);
    }

    /**
     * 读取密钥时解密
     *
     * 解密失败（如跨站迁移后 APP_KEY 变更）返回空串而非抛异常，
     * 由调用方按「未配置密钥」处理，避免整个列表页因单条脏数据 500。
     */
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
     * 脱敏密钥，供列表与详情接口展示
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
     * 是否已配置密钥
     *
     * Ollama 等本地服务无需密钥，由驱动自行声明。
     * 多 KEY 模式下，池里至少有一把可用密钥才算已配置。
     */
    public function hasApiKey(): bool
    {
        if ($this->multiKeyEnabled()) {
            return $this->providerKeys()->available()->exists();
        }

        return $this->api_key !== '';
    }

    /**
     * 是否启用多 KEY 模式
     */
    public function multiKeyEnabled(): bool
    {
        return (int) $this->multi_key === 1;
    }

    /**
     * 密钥池
     */
    public function providerKeys(): HasMany
    {
        return $this->hasMany(ProviderKey::class, 'provider_id');
    }

    /**
     * 多 KEY 调度策略（未指定或已删除时返回 null，由调用方退回内置默认）
     */
    public function keyPolicy(): ?Policy
    {
        if ((int) $this->key_policy_id <= 0) {
            return null;
        }

        return Policy::find($this->key_policy_id);
    }

    public function models(): HasMany
    {
        return $this->hasMany(Model::class, 'provider_id');
    }

    public function scopeEnabled($query)
    {
        return $query->where('status', 1);
    }
}