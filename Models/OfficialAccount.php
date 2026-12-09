<?php

namespace App\Apps\CmsproAibase\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * CMSPRO 官方账号连接
 *
 * 基座从官网取模型需要「站点令牌」，而站点令牌只能通过官网统一登录授权拿到。
 * 本表存的是本站点身份（site_id + site_secret）与授权后的令牌，
 * 密钥、令牌都用 Crypt 加密落库，接口与日志不会泄漏明文。
 *
 * 单行语义：status=1 的那条即当前连接，重新授权会复用同一行。
 */
class OfficialAccount extends Model
{
    protected $table = 'app_cmspro_aibase_official_accounts';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const STATUS_CONNECTED = 1;
    public const STATUS_DISCONNECTED = 0;

    /** 官网默认地址：全系统统一口径，跨版本发布不变 */
    public const DEFAULT_BASE = 'https://v5.cmspro.cn';

    protected $fillable = [
        'base_url', 'gateway_base_url', 'client_id', 'client_secret', 'access_token', 'token_type',
        'expires_at', 'official_uid', 'official_nickname', 'status', 'last_check_at',
    ];

    protected $hidden = ['client_secret', 'access_token'];

    protected $casts = [
        'status' => 'integer',
        'expires_at' => 'datetime:Y-m-d H:i:s',
        'last_check_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 当前连接记录（已连接优先，其次最近一条，便于「保存了地址还没授权」也能读到）
     */
    public static function current(): ?self
    {
        return static::where('status', self::STATUS_CONNECTED)->orderByDesc('id')->first()
            ?? static::orderByDesc('id')->first();
    }

    public function getClientSecret(): string
    {
        return $this->decrypt($this->getRawOriginal('client_secret'));
    }

    public function setClientSecret(string $secret): void
    {
        $this->attributes['client_secret'] = $secret === '' ? null : Crypt::encryptString($secret);
    }

    public function getAccessToken(): string
    {
        return $this->decrypt($this->getRawOriginal('access_token'));
    }

    public function setAccessToken(string $token): void
    {
        $this->attributes['access_token'] = $token === '' ? null : Crypt::encryptString($token);
    }

    /**
     * 令牌是否可用（状态已连接、令牌非空且未过期）
     */
    public function tokenUsable(): bool
    {
        if ((int) $this->status !== self::STATUS_CONNECTED || $this->getAccessToken() === '') {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    protected function decrypt(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            // 跨站迁移后 APP_KEY 变更会解不开：按未配置处理，避免整页 500
            return '';
        }
    }
}
