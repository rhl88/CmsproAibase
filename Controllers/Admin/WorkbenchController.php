<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\RagService;
use App\Apps\CmsproAibase\Support\AiException;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * 测试工作台
 *
 * 在后台直接验证各类能力是否可用，不必写代码或去业务页面触发。
 * 覆盖：对话（含流式由前端另行处理）、结构化输出、向量、重排、图像、单轮 RAG。
 *
 * 所有异常都转为统一 JSON 错误（含错误类型与友好文案），
 * 让管理员能判断是「密钥错」还是「模型不支持该能力」。
 */
class WorkbenchController extends BaseController
{
    public function __construct(
        protected AiManager $ai,
        protected RagService $rag,
    ) {
    }

    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.workbench.index');
    }

    /**
     * 对话测试
     */
    public function chat(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            // 多轮对话接口测试页传入 messages 数组；单条测试仍走 prompt，两者二选一
            'prompt' => 'required_without:messages|nullable|string|max:20000',
            'messages' => 'nullable|array|max:200',
            'messages.*.role' => 'required_with:messages|string|max:30',
            'messages.*.content' => 'required_with:messages|string|max:20000',
            'system' => 'nullable|string|max:5000',
            'model_id' => 'nullable|integer|min:0',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:1|max:100000',
            'json_output' => 'nullable|boolean',
        ], [
            'prompt.required_without' => '请输入测试内容',
            'messages.*.role.required_with' => '多轮消息缺少角色（role）',
            'messages.*.content.required_with' => '多轮消息缺少内容（content）',
        ]);

        return $this->respond(function () use ($validated) {
            $result = $this->ai->chat($this->chatInput($validated), $this->options($validated) + ['scene' => 'workbench.chat']);

            return [
                'text' => $result->text,
                'usage' => $result->usage->toArray(),
                'finish_reason' => $result->finishReason,
                'reasoning' => $result->meta['reasoning'] ?? null,
            ];
        });
    }

    /**
     * 结构化输出测试
     */
    public function json(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'prompt' => 'required|string|max:20000',
            'model_id' => 'nullable|integer|min:0',
        ]);

        return $this->respond(function () use ($validated) {
            $result = $this->ai->json($validated['prompt'], [], $this->options($validated) + ['scene' => 'workbench.json']);

            return [
                'data' => $result->data,
                'text' => $result->text,
                'usage' => $result->usage->toArray(),
            ];
        });
    }

    /**
     * 向量测试
     *
     * 同时返回维度与两段文本的相似度，便于判断向量模型是否真的有效
     * （维度异常或相似度恒定往往意味着配错了模型）。
     */
    public function embed(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'text_a' => 'required|string|max:5000',
            'text_b' => 'nullable|string|max:5000',
            'model_id' => 'nullable|integer|min:0',
        ]);

        return $this->respond(function () use ($validated) {
            $inputs = [$validated['text_a']];

            if (! empty($validated['text_b'])) {
                $inputs[] = $validated['text_b'];
            }

            $vectors = $this->ai->embed($inputs, $this->options($validated) + ['scene' => 'workbench.embed']);

            $similarity = null;
            if (count($vectors) === 2) {
                $similarity = round($this->rag->cosine($vectors[0], $vectors[1]), 6);
            }

            return [
                'count' => count($vectors),
                'dimensions' => isset($vectors[0]) ? count($vectors[0]) : 0,
                'similarity' => $similarity,
                'preview' => isset($vectors[0]) ? array_slice($vectors[0], 0, 8) : [],
            ];
        });
    }

    /**
     * 重排测试
     */
    public function rerank(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'query' => 'required|string|max:2000',
            'documents' => 'required|string|max:20000',
            'model_id' => 'nullable|integer|min:0',
        ]);

        return $this->respond(function () use ($validated) {
            // 候选文档按行输入，空行忽略
            $documents = array_values(array_filter(array_map('trim', preg_split('/\n+/u', $validated['documents']) ?: [])));

            if (count($documents) < 2) {
                throw AiException::invalid('请至少输入两行候选文档');
            }

            $results = $this->ai->rerank($validated['query'], $documents, $this->options($validated) + ['scene' => 'workbench.rerank']);

            $items = [];
            foreach ($results as $item) {
                $items[] = [
                    'index' => $item['index'],
                    'score' => $item['score'],
                    'document' => $documents[$item['index']] ?? '',
                ];
            }

            return ['items' => $items, 'count' => count($documents)];
        });
    }

    /**
     * 图像测试
     */
    public function image(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'prompt' => 'required|string|max:2000',
            'model_id' => 'nullable|integer|min:0',
            'size' => 'nullable|string|max:20',
            // 张数：部分上游单次只支持 1 张，AiManager 会按批补齐
            'n' => 'nullable|integer|min:1|max:4',
        ]);

        return $this->respond(function () use ($validated) {
            $options = $this->options($validated) + ['scene' => 'workbench.image'];

            if (! empty($validated['size'])) {
                $options['size'] = $validated['size'];
            }

            if (! empty($validated['n'])) {
                $options['n'] = (int) $validated['n'];
            }

            $result = $this->ai->image($validated['prompt'], $options);

            return [
                'images' => $result->data['images'] ?? [],
                'usage' => $result->usage->toArray(),
            ];
        });
    }

    /**
     * 视频测试
     *
     * 上游多为异步任务，放开执行时限；前端 AJAX 超时需对应放大。
     */
    public function video(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'prompt' => 'required|string|max:2000',
            'model_id' => 'nullable|integer|min:0',
            'size' => 'nullable|string|max:30',
            // 0=未指定时长（部分前端序列化空输入为 0），校验放行后按空值跳过
            'seconds' => 'nullable|integer|min:0|max:60',
            // 生成模式：部分上游必填，留空不透传
            'mode' => 'nullable|string|max:30',
        ]);

        @set_time_limit(0);

        return $this->respond(function () use ($validated) {
            $options = $this->options($validated) + ['scene' => 'workbench.video'];

            if (! empty($validated['size'])) {
                $options['size'] = $validated['size'];
            }

            if (! empty($validated['seconds'])) {
                $options['seconds'] = (int) $validated['seconds'];
            }

            if (! empty($validated['mode'])) {
                $options['mode'] = $validated['mode'];
            }

            $result = $this->ai->video($validated['prompt'], $options);

            return [
                'videos' => $result->data['videos'] ?? [],
                // 上游任务 ID：轮询超时/失败后可凭此到上游人工查询
                'task_id' => $result->data['task_id'] ?? null,
                'usage' => $result->usage->toArray(),
            ];
        });
    }

    /**
     * 音频测试（语音合成）
     */
    public function audio(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'input' => 'required|string|max:3000',
            'model_id' => 'nullable|integer|min:0',
            'voice' => 'nullable|string|max:50',
        ]);

        return $this->respond(function () use ($validated) {
            $options = $this->options($validated) + ['scene' => 'workbench.audio'];

            if (! empty($validated['voice'])) {
                $options['voice'] = $validated['voice'];
            }

            $result = $this->ai->audio($validated['input'], $options);

            return [
                'audio' => $result->data['audio'] ?? [],
                'usage' => $result->usage->toArray(),
            ];
        });
    }

    /**
     * 单轮 RAG 测试
     *
     * 现场写入临时片段再检索，验证「切分 → 向量 → 召回 → 注入」整条链路，
     * 测试完立即清理，不污染业务知识库。
     */
    public function ragAsk(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'question' => 'required|string|max:2000',
            'knowledge' => 'required|string|max:50000',
            // 语言模型：回答用；向量模型：入库与检索用
            'model_id' => 'nullable|integer|min:0',
            'embed_model_id' => 'nullable|integer|min:0',
        ]);

        return $this->respond(function () use ($validated) {
            $collection = 'workbench_' . date('YmdHis');

            $count = $this->rag->ingest($validated['knowledge'], [
                'collection' => $collection,
                'consumer' => 'workbench',
                'title' => '测试知识',
                // 入库向量化走向量模型（embed_model_id），不能透传语言模型 ID
                'model_id' => (int) ($validated['embed_model_id'] ?? 0),
            ]);

            if ($count === 0) {
                throw AiException::invalid('知识内容切分后为空，请检查输入内容');
            }

            try {
                $result = $this->rag->ask($validated['question'], [
                    'collection' => $collection,
                    'limit' => 4,
                    'model_id' => (int) ($validated['model_id'] ?? 0),
                    'embed_model_id' => (int) ($validated['embed_model_id'] ?? 0),
                    'scene' => 'workbench.rag',
                ]);

                return [
                    'answer' => $result->text,
                    'chunks' => $count,
                    'context' => array_map(static fn ($c) => [
                        'title' => $c['title'],
                        'score' => $c['score'],
                        'content' => mb_substr($c['content'], 0, 200),
                    ], $result->meta['context'] ?? []),
                    'usage' => $result->usage->toArray(),
                ];
            } finally {
                // 无论成败都清理测试片段
                \App\Apps\CmsproAibase\Models\Vector::where('collection', $collection)->delete();
            }
        });
    }

    /**
     * 流式对话测试（SSE）
     *
     * 工作台需要能验证流式链路——非流式测试通过不代表流式可用，
     * 两者在 SSE 解析、分片拼接、用量统计上完全不同。
     */
    public function streamChat(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            // 多轮对话接口测试页传入 messages 数组；单条测试仍走 prompt，两者二选一
            'prompt' => 'required_without:messages|nullable|string|max:20000',
            'messages' => 'nullable|array|max:200',
            'messages.*.role' => 'required_with:messages|string|max:30',
            'messages.*.content' => 'required_with:messages|string|max:20000',
            'system' => 'nullable|string|max:5000',
            'model_id' => 'nullable|integer|min:0',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:1|max:100000',
            'json_output' => 'nullable|boolean',
        ], [
            'prompt.required_without' => '请输入测试内容',
            'messages.*.role.required_with' => '多轮消息缺少角色（role）',
            'messages.*.content.required_with' => '多轮消息缺少内容（content）',
        ]);

        $options = $this->options($validated) + ['scene' => 'workbench.stream'];

        return new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($validated, $options) {
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $send = function (string $event, array $data): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            };

            $started = microtime(true);
            $chunks = 0;

            try {
                // 有多轮 messages 用完整上下文，否则退回单条 prompt（向后兼容）
                $input = $this->chatInput($validated);

                $result = $this->ai->stream($input, function (string $text, array $meta) use ($send, &$chunks) {
                    $chunks++;
                    $send('delta', [
                        'text' => $text,
                        'reasoning' => (bool) ($meta['reasoning'] ?? false),
                    ]);
                }, $options);

                foreach ($result->warnings as $warning) {
                    $send('warning', $warning);
                }

                $send('done', [
                    'text' => $result->text,
                    'chunks' => $chunks,
                    'usage' => $result->usage->toArray(),
                    'finish_reason' => $result->finishReason,
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                ]);
            } catch (AiException $e) {
                $send('error', [
                    'message' => $e->friendlyMessage(),
                    'type' => $e->errorType,
                ]);
            } catch (\Throwable $e) {
                $send('error', ['message' => '测试失败：' . $e->getMessage(), 'type' => 'unknown']);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 决策工作台
     */
    public function decision()
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.workbench.decision');
    }

    /**
     * 决策测试
     *
     * 三种决策 API 共用一个入口，用 mode 区分，避免前端拼三个地址。
     */
    public function decisionRun(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'mode' => 'required|string|in:probability,choice,score',
            'question' => 'required|string|max:2000',
            'context' => 'nullable|string|max:20000',
            'options' => 'nullable|string|max:20000',
            'model_id' => 'nullable|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:50',
        ], ['question.required' => '请输入判断问题']);

        return $this->respond(function () use ($validated) {
            $decision = app(\App\Apps\CmsproAibase\Services\DecisionService::class);

            $options = ['consumer' => 'workbench', 'scene' => 'workbench.decision'];

            if (! empty($validated['model_id'])) {
                $options['model_id'] = (int) $validated['model_id'];
            }

            if (! empty($validated['context'])) {
                $options['context'] = $validated['context'];
            }

            $mode = $validated['mode'];

            if ($mode === 'probability') {
                return ['mode' => $mode] + $decision->probability($validated['question'], $options);
            }

            // 选项按行切分，空行忽略
            $lines = array_values(array_filter(array_map(
                'trim',
                preg_split('/\n+/u', (string) ($validated['options'] ?? '')) ?: []
            )));

            if ($lines === []) {
                throw AiException::invalid('请至少输入一个候选项（每行一个）');
            }

            if ($mode === 'choice') {
                return ['mode' => $mode, 'options' => $lines] + $decision->choice($validated['question'], $lines, $options);
            }

            if (! empty($validated['limit'])) {
                $options['limit'] = (int) $validated['limit'];
            }

            return [
                'mode' => $mode,
                'options' => $lines,
                'items' => $decision->score($validated['question'], $lines, $options),
            ];
        });
    }

    /**
     * 统一异常处理
     */
    protected function respond(callable $callback)
    {
        $started = microtime(true);

        try {
            $data = $callback();

            $data['duration_ms'] = (int) round((microtime(true) - $started) * 1000);

            return response()->json(ApiResponse::success($data, '测试完成'));
        } catch (AiException $e) {
            return response()->json(ApiResponse::error(
                $this->errorCode($e->errorType),
                $e->friendlyMessage(),
                array_filter([
                    'error_type' => $e->errorType,
                    'http_status' => $e->httpStatus,
                    // 上游原始错误体（截断）：友好提示不带细节时便于定位是哪个环节、哪家上游
                    'detail' => $e->upstreamBody !== null ? mb_substr($e->upstreamBody, 0, 500) : null,
                ])
            ));
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(50001, '测试失败：' . $e->getMessage()));
        }
    }

    /**
     * 错误类型 → 业务错误码
     */
    protected function errorCode(string $type): int
    {
        return match ($type) {
            AiException::TYPE_NOT_CONFIGURED => 40010,
            AiException::TYPE_AUTH => 40011,
            AiException::TYPE_RATE_LIMIT => 40012,
            AiException::TYPE_TIMEOUT => 40013,
            AiException::TYPE_NETWORK => 40014,
            AiException::TYPE_INVALID => 40015,
            default => 40019,
        };
    }

    /**
     * 组装对话输入
     *
     * 有多轮 messages（[{role, content}]）时使用完整上下文，
     * 否则退回单条 prompt——旧调用方只传 prompt，保持向后兼容。
     */
    protected function chatInput(array $validated): string|array
    {
        $messages = array_values($validated['messages'] ?? []);

        if ($messages !== []) {
            return array_map(static fn (array $message) => [
                'role' => (string) $message['role'],
                'content' => (string) $message['content'],
            ], $messages);
        }

        return (string) ($validated['prompt'] ?? '');
    }

    /**
     * 提取模型选项
     */
    protected function options(array $validated): array
    {
        $options = ['consumer' => 'workbench'];

        if (! empty($validated['model_id'])) {
            $options['model_id'] = (int) $validated['model_id'];
        }
        if (isset($validated['system']) && $validated['system'] !== '' && $validated['system'] !== null) {
            $options['system'] = $validated['system'];
        }
        if (isset($validated['temperature']) && $validated['temperature'] !== null) {
            $options['temperature'] = (float) $validated['temperature'];
        }
        if (isset($validated['max_tokens']) && $validated['max_tokens'] !== null) {
            $options['max_tokens'] = (int) $validated['max_tokens'];
        }
        // JSON 输出开关：强制模型按 json_object 返回（与 AiManager::json 的退化模式一致）
        if (! empty($validated['json_output'])) {
            $options['response_format'] = ['type' => 'json_object'];
        }

        return $options;
    }
}