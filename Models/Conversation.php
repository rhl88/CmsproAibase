<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 会话
 *
 * 供需要多轮对话的应用直接复用：持久化消息、记录用量、绑定业务对象
 * （biz_type + biz_id 让调用方把会话挂到自己的实体上）。
 */
class Conversation extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aibase_conversations';

    protected $fillable = [
        'title', 'consumer', 'scene', 'biz_type', 'biz_id', 'user_id',
        'model_id', 'metadata', 'message_count', 'total_tokens', 'last_message_time',
    ];

    protected $casts = [
        'metadata' => 'array',
        'biz_id' => 'integer',
        'user_id' => 'integer',
        'model_id' => 'integer',
        'message_count' => 'integer',
        'total_tokens' => 'integer',
        'last_message_time' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id')->orderBy('sort');
    }

    /**
     * 追加一条消息并同步会话统计
     *
     * 顺序号由会话内自增，调用方不必关心并发下的序号计算。
     */
    public function appendMessage(array $data): Message
    {
        $sort = (int) $this->messages()->max('sort') + 1;

        /** @var Message $message */
        $message = $this->messages()->create(array_merge($data, ['sort' => $sort]));

        $this->message_count = (int) $this->messages()->count();
        $this->last_message_time = now();

        if (! empty($data['usage']['total_tokens'])) {
            $this->total_tokens = (int) $this->total_tokens + (int) $data['usage']['total_tokens'];
        }

        $this->save();

        return $message;
    }
}