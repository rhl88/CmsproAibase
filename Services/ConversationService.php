<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Conversation;
use App\Apps\CmsproAibase\Models\Message;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 会话服务
 *
 * 面向需要「多轮对话」的应用：持久化消息、自动拼装上下文、流式下发。
 *
 * 与 AiManager 的分工：AiManager 无状态（一次调用一次结果），
 * 本服务有状态（跨请求累积上下文）。
 */
class ConversationService
{
    /** 单次请求带入上下文的最大历史消息数 */
    protected const MAX_HISTORY = 40;

    public function __construct(
        protected AiManager $ai,
        protected UsageLogger $logger,
    ) {
    }

    /**
     * 创建会话
     */
    public function create(array $attributes = []): Conversation
    {
        return Conversation::create([
            'title' => (string) ($attributes['title'] ?? ''),
            'consumer' => (string) ($attributes['consumer'] ?? ''),
            'scene' => (string) ($attributes['scene'] ?? ''),
            'biz_type' => (string) ($attributes['biz_type'] ?? ''),
            'biz_id' => (int) ($attributes['biz_id'] ?? 0),
            'user_id' => (int) ($attributes['user_id'] ?? 0),
            'model_id' => (int) ($attributes['model_id'] ?? 0),
            'metadata' => (array) ($attributes['metadata'] ?? []),
        ]);
    }

    /**
     * 查找或创建业务关联会话
     *
     * 同一业务对象默认复用一个会话，便于「把某篇文章的 AI 对话挂在文章上」。
     */
    public function findOrCreateForBiz(string $bizType, int $bizId, array $attributes = []): Conversation
    {
        $existing = Conversation::where('biz_type', $bizType)
            ->where('biz_id', $bizId)
            ->when(! empty($attributes['consumer']), fn ($q) => $q->where('consumer', $attributes['consumer']))
            ->orderByDesc('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return $this->create(array_merge($attributes, ['biz_type' => $bizType, 'biz_id' => $bizId]));
    }

    /**
     * 追加用户消息
     */
    public function addUserMessage(Conversation $conversation, string $content, array $parts = []): Message
    {
        $message = $conversation->appendMessage([
            'role' => Message::ROLE_USER,
            'content' => $content,
            'parts' => $parts === [] ? null : $parts,
        ]);

        // 首条用户消息作为会话标题，便于会话列表辨识
        if ($conversation->title === '') {
            $conversation->title = mb_substr(trim($content), 0, 60);
            $conversation->save();
        }

        return $message;
    }

    /**
     * 组装发送给上游的消息列表
     *
     * 只取最近 MAX_HISTORY 条，超出时丢弃最早的历史，
     * 防止长会话无限增长撑爆上下文窗口与费用。
     */
    public function buildMessages(Conversation $conversation, ?string $system = null): array
    {
        $messages = [];

        if ($system !== null && trim($system) !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }

        $history = $conversation->messages()
            ->where('status', 1)
            ->orderByDesc('sort')
            ->limit(self::MAX_HISTORY)
            ->get()
            ->sortBy('sort');

        foreach ($history as $message) {
            $messages[] = $message->toApiMessage();
        }

        return $messages;
    }

    /**
     * 多轮对话（非流式）
     */
    public function send(Conversation $conversation, string $userContent, array $options = []): AiResult
    {
        $this->addUserMessage($conversation, $userContent);

        return $this->generate($conversation, $options);
    }

    /**
     * 基于会话现有消息生成回答（不追加用户消息）
     *
     * send() 与 regenerate() 的公共部分：前者先追加用户消息再生成，
     * 后者复用历史中的用户消息直接生成。
     */
    protected function generate(Conversation $conversation, array $options = []): AiResult
    {
        $messages = $this->buildMessages($conversation, $options['system'] ?? null);

        $result = $this->ai->chat($messages, array_merge($options, [
            'model_id' => $conversation->model_id > 0 ? $conversation->model_id : (int) ($options['model_id'] ?? 0),
            'scene' => $conversation->scene,
            'consumer' => $conversation->consumer,
        ]));

        $this->saveAssistantMessage($conversation, $result);

        return $result;
    }

    /**
     * 多轮对话（流式，SSE 直出）
     *
     * 返回 StreamedResponse，前端按 text/event-stream 消费。
     * 事件格式（与 UI Message Stream 语义对齐）：
     *   event: start      data: {message_id}        开始
     *   event: delta      data: {text, reasoning}   增量文本 / 推理
     *   event: source     data: {type,id,title,url} 来源引用（在文本之前）
     *   event: warning    data: {code,message}      非致命告警（部分设置未生效）
     *   event: done       data: {usage, finish_reason, message_id}
     *   event: abort      data: {message}           调用方主动取消
     *   event: error      data: {message, type}     失败
     */
    public function streamResponse(Conversation $conversation, string $userContent, array $options = []): StreamedResponse
    {
        $userMessage = $this->addUserMessage($conversation, $userContent);
        $messages = $this->buildMessages($conversation, $options['system'] ?? null);

        $chatOptions = array_merge($options, [
            'model_id' => $conversation->model_id > 0 ? $conversation->model_id : (int) ($options['model_id'] ?? 0),
            'scene' => $conversation->scene,
            'consumer' => $conversation->consumer,
        ]);

        return new StreamedResponse(function () use ($conversation, $messages, $chatOptions) {
            // 关闭 PHP 与 Web 服务器的输出缓冲，保证增量即时到达浏览器
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $send = function (string $event, array $data): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            };

            try {
                $result = $this->ai->stream($messages, function (string $text, array $meta) use ($send) {
                    $send('delta', [
                        'text' => $text,
                        'reasoning' => (bool) ($meta['reasoning'] ?? false),
                    ]);
                }, $chatOptions);

                // 来源引用必须在回答文本之前（若本轮做了 RAG 检索）：
                // 前端据此先把引用卡片占好位，避免答案先出、引用后补造成的跳动
                foreach ($result->meta['sources'] ?? [] as $source) {
                    $send('source', $source);
                }

                $message = $this->saveAssistantMessage($conversation, $result);

                // warning 走独立事件，前端可折叠展示「部分设置未生效」
                foreach ($result->warnings as $warning) {
                    $send('warning', $warning);
                }

                $send('done', [
                    'message_id' => $message->id,
                    'usage' => $result->usage->toArray(),
                    'finish_reason' => $result->finishReason,
                ]);
            } catch (AiException $e) {
                // 取消是正常结束而非故障，单独事件让前端优雅收尾
                if ($e->errorType === AiException::TYPE_CANCELLED) {
                    $send('abort', ['message' => $e->getMessage()]);

                    return;
                }

                // 失败也要落一条 assistant 消息，让会话历史如实反映这次失败
                $conversation->appendMessage([
                    'role' => Message::ROLE_ASSISTANT,
                    'content' => '',
                    'status' => 0,
                    'error_message' => mb_substr($e->getMessage(), 0, 500),
                ]);

                $send('error', ['message' => $e->friendlyMessage(), 'type' => $e->errorType]);
            } catch (\Throwable $e) {
                $send('error', ['message' => '生成失败：' . $e->getMessage(), 'type' => 'unknown']);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            // Nginx 反代下关闭缓冲，否则 SSE 会被攒着一次性下发
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 保存助手回复
     */
    protected function saveAssistantMessage(Conversation $conversation, AiResult $result): Message
    {
        return $conversation->appendMessage([
            'role' => Message::ROLE_ASSISTANT,
            'content' => $result->text,
            'tool_calls' => $result->meta['tool_calls'] ?? null,
            'reasoning' => isset($result->meta['reasoning']) ? ['text' => $result->meta['reasoning']] : null,
            'usage' => $result->usage->toArray(),
            'finish_reason' => $result->finishReason,
            'status' => 1,
        ]);
    }

    /**
     * 会话消息列表（供前端渲染历史）
     */
    public function messages(Conversation $conversation): array
    {
        return $conversation->messages()
            ->get()
            ->map(static fn (Message $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'parts' => $message->parts,
                'reasoning' => $message->reasoning['text'] ?? null,
                'finish_reason' => $message->finish_reason,
                'status' => $message->status,
                'create_time' => $message->create_time?->format('Y-m-d H:i:s'),
            ])
            ->all();
    }

    /**
     * 会话列表
     */
    public function list(array $filters = [], int $perPage = 20)
    {
        return Conversation::query()
            ->when(! empty($filters['consumer']), fn ($q) => $q->where('consumer', $filters['consumer']))
            ->when(! empty($filters['biz_type']), fn ($q) => $q->where('biz_type', $filters['biz_type']))
            ->when(! empty($filters['biz_id']), fn ($q) => $q->where('biz_id', (int) $filters['biz_id']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']))
            ->when(! empty($filters['keyword']), fn ($q) => $q->where('title', 'like', '%' . $filters['keyword'] . '%'))
            ->orderByDesc('update_time')
            ->paginate($perPage);
    }

    /**
     * 重新生成上一条回答
     *
     * 对应官方的 `trigger: regenerate-message`。
     *
     * 语义要点：
     * - 删除最后一条 assistant 消息（可能不止一条：失败重试会留下多条）
     * - 保留它之前的用户消息，以之为输入重新生成
     * - 若无用户消息可依附（会话为空或只有 assistant），抛错而不是瞎猜
     *
     * @return array{user_content:string, removed:int}
     */
    public function prepareRegenerate(Conversation $conversation): array
    {
        $messages = $conversation->messages()->orderBy('id')->get();

        if ($messages->isEmpty()) {
            throw AiException::invalid('会话中没有消息，无法重新生成');
        }

        // 从尾部移除连续的 assistant 消息
        $removed = 0;

        foreach ($messages->reverse() as $message) {
            if ($message->role !== Message::ROLE_ASSISTANT) {
                break;
            }

            $message->delete();
            $removed++;
        }

        if ($removed === 0) {
            throw AiException::invalid('最后一条消息不是 AI 回答，无需重新生成');
        }

        // 新的末条应是用户消息
        $last = $conversation->messages()->orderByDesc('id')->first();

        if ($last === null || $last->role !== Message::ROLE_USER) {
            throw AiException::invalid('找不到对应用户提问，无法重新生成');
        }

        // 同步会话的消息计数，避免统计与实际不符
        $remaining = $conversation->messages()->count();
        $conversation->forceFill(['message_count' => $remaining])->save();

        return [
            'user_content' => (string) $last->content,
            'removed' => $removed,
        ];
    }

    /**
     * 重新生成（非流式）
     *
     * 会先清掉末尾的 AI 回答，再基于原用户提问重新生成。
     */
    public function regenerate(Conversation $conversation, array $options = []): AiResult
    {
        $prepared = $this->prepareRegenerate($conversation);

        // 用户消息已在历史中，直接基于既有消息续生成，
        // 不能再 appendMessage（否则会重复一条用户提问）
        return $this->generate($conversation, $options);
    }

    /**
     * 删除会话及其消息
     */
    public function delete(Conversation $conversation): bool
    {
        $conversation->messages()->delete();

        return (bool) $conversation->delete();
    }

    /**
     * 生成消息 ID（前端用于乐观更新占位）
     */
    public function newMessageId(): string
    {
        return (string) Str::uuid();
    }
}