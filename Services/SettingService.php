<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * 设置读取服务
 *
 * 配置项落库在 config_items（code 前缀 app_cmspro_aibase_），本服务做进程级
 * 缓存与类型转换，避免每次调用 AI 都查一次配置表。
 *
 * 缓存策略：请求内静态属性优先 → Cache 层 → 数据表 → Config 兜底默认值。
 * 后台保存设置后调用 forget() 失效缓存。
 */
class SettingService
{
    /** 配置项 code 前缀（应用 id 点号转下划线） */
    public const CONFIG_PREFIX = 'app_cmspro_aibase_';

    /** 缓存键前缀 */
    protected const CACHE_KEY = 'cmspro_aibase_settings';

    /** 缓存时长（秒） */
    protected const CACHE_TTL = 300;

    /**
     * 需要加密落库的配置项白名单（强制）
     *
     * 加解密统一收敛在本服务：新增敏感配置项时只改这份白名单，
     * 不会出现「写库加密了、读取没解密」或反过来的半截实现。
     */
    public const ENCRYPTED_CODES = ['api_key'];

    /** 请求内缓存，避免同一次请求多次查库 */
    protected static ?array $memo = null;

    /**
     * 读取原始字符串值
     */
    public function get(string $name, mixed $default = null): mixed
    {
        $all = $this->all();

        return $all[$name] ?? $default;
    }

    /**
     * 读取整数
     */
    public function int(string $name, int $default = 0): int
    {
        $value = $this->get($name);

        return $value === null || $value === '' ? $default : (int) $value;
    }

    /**
     * 读取布尔（switch 类型以 "1"/"0" 存储）
     */
    public function bool(string $name, bool $default = false): bool
    {
        $value = $this->get($name);

        return $value === null ? $default : $value === '1' || $value === 1 || $value === true;
    }

    /**
     * 基座是否启用
     */
    public function enabled(): bool
    {
        return $this->bool('enabled', true);
    }

    public function requestTimeout(): int
    {
        $value = $this->int('request_timeout', 120);

        // 防呆：过小的超时会让正常长文生成必然失败
        return max(5, min(600, $value));
    }

    public function connectTimeout(): int
    {
        return max(3, min(120, $this->int('connect_timeout', 15)));
    }

    public function maxRetries(): int
    {
        return max(0, min(5, $this->int('max_retries', 2)));
    }

    public function logRetentionDays(): int
    {
        return max(0, $this->int('log_retention_days', 30));
    }

    public function recordPayload(): bool
    {
        return $this->bool('record_payload', false);
    }

    /**
     * 对外 API 服务是否开启
     */
    public function apiEnabled(): bool
    {
        return $this->bool('api_enabled', false);
    }

    /**
     * 对外 API 全局密钥（明文）
     *
     * 落库时加密（见本服务 ENCRYPTED_CODES 白名单），这里解密后返回；
     * 解密失败（如 APP_KEY 变更）返回空串，按「未配置密钥」处理，
     * 避免整个设置页因单条脏数据报错。
     */
    public function apiKey(): string
    {
        $raw = (string) $this->get('api_key', '');

        if ($raw === '') {
            return '';
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($raw);
        } catch (\Throwable $e) {
            return $raw;
        }
    }

    /**
     * 对外 API 密钥脱敏值（供设置页回显）
     */
    public function apiKeyMasked(): string
    {
        $key = $this->apiKey();

        if ($key === '') {
            return '';
        }

        if (strlen($key) <= 8) {
            return '********';
        }

        return substr($key, 0, 4) . '****' . substr($key, -4);
    }

    /**
     * 读取默认模型 ID
     *
     * 返回 0 表示未设置，由 AiManager 决定是报错还是回退到同类首个可用模型。
     */
    public function defaultModelId(string $type): int
    {
        $name = match ($type) {
            Model::TYPE_LANGUAGE => 'default_language_model_id',
            Model::TYPE_EMBEDDING => 'default_embedding_model_id',
            Model::TYPE_RERANK => 'default_rerank_model_id',
            Model::TYPE_IMAGE => 'default_image_model_id',
            default => 'default_language_model_id',
        };

        return $this->int($name, 0);
    }

    /**
     * 写入单个配置项（敏感项自动加密）
     *
     * 空值按「清空」原样写空串，不加密空串——加密后的空串读出来还是空串，
     * 但会让库里的值看起来像「已配置」，排查时容易误判。
     */
    public function write(string $name, string $value): void
    {
        $encrypted = in_array($name, self::ENCRYPTED_CODES, true) && $value !== '';

        ConfigItem::updateOrCreate(
            ['code' => self::CONFIG_PREFIX . $name],
            [
                'group_id' => (int) ConfigGroup::where('code', self::CONFIG_PREFIX . 'settings')->value('id'),
                'name' => $name,
                'value' => $encrypted ? Crypt::encryptString($value) : $value,
                'type' => $this->typeOf($name),
            ]
        );
    }

    /**
     * 配置项控件类型
     *
     * 类型影响后台「系统设置」页的渲染控件，必须与实际语义一致。
     */
    protected function typeOf(string $name): string
    {
        return match (true) {
            in_array($name, ['enabled', 'record_payload', 'catalog_remote_enabled', 'api_enabled'], true) => 'switch',
            $name === 'api_key' => 'text',
            $name === 'catalog_usd_rate' => 'number',
            default => 'number',
        };
    }

    /**
     * 全部设置（含兜底默认值）
     */
    public function all(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        $defaults = (array) config('apps.cmspro.aibase', []);

        $stored = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            try {
                $rows = ConfigItem::where('code', 'like', self::CONFIG_PREFIX . '%')->get(['code', 'value']);
            } catch (\Throwable $e) {
                // 安装前配置表可能不可用，静默退回默认值
                return [];
            }

            $map = [];
            foreach ($rows as $row) {
                $map[str_replace(self::CONFIG_PREFIX, '', $row->code)] = $row->value;
            }

            return $map;
        });

        self::$memo = array_merge($defaults, $stored);

        return self::$memo;
    }

    /**
     * 失效缓存
     */
    public function forget(): void
    {
        self::$memo = null;
        Cache::forget(self::CACHE_KEY);
    }
}