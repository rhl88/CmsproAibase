<?php

namespace App\Apps\CmsproAibase\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 会话消息
 *
 * 同时兼容两种表达：
 * - content：纯文本正文，工具结果与简单对话用
 * - parts：结构化片段（UI Message 协议），承载多模态图片/文件与工具调用块
 */
class Message extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    public const ROLE_SYSTEM = 'system';
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_TOOL = 'tool';

    protected $table = 'app_cmspro_aibase_messages';

    protected $fillable = [
        'conversation_id', 'role', 'content', 'parts', 'tool_calls', 'tool_call_id',
        'tool_name', 'reasoning', 'usage', 'finish_reason', 'status', 'error_message', 'sort',
    ];

    protected $casts = [
        'parts' => 'array',
        'tool_calls' => 'array',
        'reasoning' => 'array',
        'usage' => 'array',
        'conversation_id' => 'integer',
        'status' => 'integer',
        'sort' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * 转为上游 API 可直接使用的消息结构
     *
     * parts 存在时按片段展开为多模态 content 数组，否则用 content 字符串。
     * 工具角色附带 tool_call_id，助手消息附带 tool_calls。
     */
    public function toApiMessage(): array
    {
        $payload = ['role' => $this->role];

        if (! empty($this->parts)) {
            $payload['content'] = $this->parts;
        } else {
            $payload['content'] = (string) $this->content;
        }

        if ($this->role === self::ROLE_ASSISTANT && ! empty($this->tool_calls)) {
            $payload['tool_calls'] = $this->tool_calls;
            // 部分上游要求 tool_calls 消息的 content 为 null
            if (($payload['content'] ?? '') === '') {
                $payload['content'] = null;
            }
        }

        if ($this->role === self::ROLE_TOOL) {
            $payload['tool_call_id'] = $this->tool_call_id;
        }

        return $payload;
    }
}