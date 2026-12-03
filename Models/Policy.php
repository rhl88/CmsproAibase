<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Support\Facades\Crypt;

/**
 * 多 KEY 调度策略
 *
 * 一个策略描述「在供应商的多个密钥之间怎么挑、出错怎么办」。
 * 供应商通过 key_policy_id 引用，改策略即刻对全部引用方生效。
 */
class Policy extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const ALGO_ROUND_ROBIN = 'round_robin';
    public const ALGO_RANDOM = 'random';
    public const ALGO_FALLBACK = 'fallback';

    /** 算法 => 中文名，供后台下拉与列表展示 */
    public const ALGORITHMS = [
        self::ALGO_ROUND_ROBIN => '加权轮询',
        self::ALGO_RANDOM => '加权随机',
        self::ALGO_FALLBACK => '优先级故障转移',
    ];

    protected $table = 'app_cmspro_aibase_policies';

    protected $fillable = [
        'name', 'algorithm', 'switch_on_fail', 'cooldown_seconds',
        'status', 'sort', 'remark',
    ];

    protected $casts = [
        'switch_on_fail' => 'integer',
        'cooldown_seconds' => 'integer',
        'status' => 'integer',
        'sort' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function scopeEnabled($query)
    {
        return $query->where('status', 1);
    }

    public function algorithmLabel(): string
    {
        return self::ALGORITHMS[$this->algorithm] ?? $this->algorithm;
    }

    /**
     * 内置默认策略参数
     *
     * 供应商未指定策略（key_policy_id=0）或指到已删除的策略时使用，
     * 保证多 KEY 场景永远有确定行为，不会「不选策略就不能用」。
     */
    public static function defaults(): array
    {
        return [
            'name' => '内置默认',
            'algorithm' => self::ALGO_ROUND_ROBIN,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
            'sort' => 0,
        ];
    }
}