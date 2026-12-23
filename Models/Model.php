<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 模型条目
 *
 * 一行 = 「某供应商下的某个模型标识 + 类型」。同一 model_key 在语言与向量
 * 两类下可以各存一行（例如 text-embedding-3-small 只做向量，
 * gpt-4o 只做语言），因此唯一键为 (provider_id, model_key, type)。
 */
class Model extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    /** 模型类型 */
    public const TYPE_LANGUAGE = 'language';
    public const TYPE_EMBEDDING = 'embedding';
    public const TYPE_RERANK = 'rerank';
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_AUDIO = 'audio';

    public const TYPES = [
        self::TYPE_LANGUAGE => '语言模型',
        self::TYPE_EMBEDDING => '向量模型',
        self::TYPE_RERANK => '重排模型',
        self::TYPE_IMAGE => '图像模型',
        self::TYPE_VIDEO => '视频模型',
        self::TYPE_AUDIO => '音频模型',
    ];

    /** 语言模型的能力细分 */
    public const CAPABILITIES = [
        'chat' => '对话',
        'completion' => '补全',
        'vision' => '视觉理解',
        'reasoning' => '深度推理',
    ];

    protected $table = 'app_cmspro_aibase_models';

    protected $fillable = [
        'provider_id', 'model_key', 'name', 'type', 'capability', 'abilities',
        'params', 'param_map', 'unsupported_params', 'context_window', 'max_output', 'dimensions',
        'pricing', 'status', 'sort', 'remark',
    ];

    protected $casts = [
        'abilities' => 'array',
        'params' => 'array',
        'param_map' => 'array',
        'unsupported_params' => 'array',
        'pricing' => 'array',
        'provider_id' => 'integer',
        'context_window' => 'integer',
        'max_output' => 'integer',
        'dimensions' => 'integer',
        'status' => 'integer',
        'sort' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    protected $attributes = [
        'type' => self::TYPE_LANGUAGE,
        'capability' => 'chat',
        'status' => 1,
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    /**
     * 是否具备某项能力
     *
     * 未显式声明时按类型给保守默认值：语言模型支持流式与 JSON，
     * 工具调用与视觉能力必须显式开启，避免把不支持的工具参数发给上游导致 400。
     */
    public function can(string $ability): bool
    {
        $abilities = $this->abilities ?? [];

        if (array_key_exists($ability, $abilities)) {
            return (bool) $abilities[$ability];
        }

        return in_array($ability, ['stream', 'json'], true)
            && $this->type === self::TYPE_LANGUAGE;
    }

    /**
     * 是否图文多模态模型
     *
     * 当前架构按调用任务划分类型，图文理解由「语言模型 + 视觉理解能力」承载，
     * 不单独设 multimodal 类型，避免脱离语言模型的对话调度链。
     */
    public function isMultimodal(): bool
    {
        return $this->type === self::TYPE_LANGUAGE && $this->can('vision');
    }

    /**
     * 类型中文名
     */
    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /**
     * 单价（每千 token），用于费用估算
     */
    public function pricePer(string $channel): float
    {
        $pricing = $this->pricing ?? [];

        return (float) ($pricing[$channel] ?? 0);
    }

    public function scopeEnabled($query)
    {
        return $query->where('status', 1);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }
}