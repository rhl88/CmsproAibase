<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;

/**
 * 向量片段
 *
 * 向量以 JSON 文本存储，避免强依赖 MySQL 8 的 VECTOR 类型或额外扩展。
 * 检索在 PHP 侧计算余弦相似度，面向中小规模知识库（万级片段）足够；
 * 片段量级更大时应引入专用向量库，届时替换 RagService 的检索实现即可。
 */
class Vector extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aibase_vectors';

    protected $fillable = [
        'collection', 'consumer', 'biz_type', 'biz_id', 'document_key',
        'title', 'content', 'model_id', 'dimensions', 'embedding', 'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'biz_id' => 'integer',
        'model_id' => 'integer',
        'dimensions' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 当前片段注入上下文时的文本
     *
     * 有标题时带上标题，便于模型理解片段来源。
     */
    public function toContextText(): string
    {
        $title = trim((string) $this->title);

        return $title === '' ? (string) $this->content : $title . "\n" . $this->content;
    }

    public function scopeInCollection($query, string $collection)
    {
        return $query->where('collection', $collection);
    }
}