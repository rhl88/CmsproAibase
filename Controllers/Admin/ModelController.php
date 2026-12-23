<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\ModelResolver;
use App\Apps\CmsproAibase\Services\CatalogProgress;
use App\Apps\CmsproAibase\Services\RemoteCatalog;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\ModelCatalog;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 模型管理
 *
 * 模型是基座的路由终点：供应商提供通道，模型定义「能用哪个模型标识、
 * 具备哪些能力、多少钱」。能力标记直接决定请求体里带不带 tools 等字段，
 * 因此这里的配置准确度直接影响调用成功率。
 */
class ModelController extends BaseController
{
    public function __construct(
        protected ModelResolver $resolver,
        protected AiManager $ai,
    ) {
    }

    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.models.index', [
            'types' => Model::TYPES,
            'capabilities' => Model::CAPABILITIES,
            'aidevTokenplanUrl' => $this->aidevTokenplanUrl(),
        ]);
    }

    /**
     * 「订阅与额度」入口地址
     *
     * 本应用只提供模型与对话，额度/套餐/购买都在「AI 开发助手」那一页（同一套站点
     * 登录态）。装了它就内嵌该页面，没装则回退到官网公开价目页，保证入口不消失。
     */
    protected function aidevTokenplanUrl(): ?string
    {
        try {
            $installed = \Illuminate\Support\Facades\DB::table('apps')
                ->where('app_id', 'cmspro.aidev')
                ->where('status', 1)
                ->exists();
        } catch (\Throwable $e) {
            $installed = false;
        }

        return $installed ? url('/admin/cmspro/aidev/tokenplan') : null;
    }

    public function form(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.models.form', [
            'id' => (int) $request->query('id', 0),
            'types' => Model::TYPES,
            'capabilities' => Model::CAPABILITIES,
            'providers' => Provider::orderBy('sort')->orderBy('id')->get(['id', 'name', 'driver', 'status'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'driver' => $p->driver, 'status' => $p->status])
                ->all(),
        ]);
    }

    /**
     * 列表数据
     */
    public function list(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $query = Model::with('provider');

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('model_key', 'like', '%' . $keyword . '%');
            });
        }

        foreach (['type' => 'type', 'capability' => 'capability'] as $param => $column) {
            $value = (string) $request->query($param, '');
            if ($value !== '') {
                $query->where($column, $value);
            }
        }

        $providerId = (int) $request->query('provider_id', 0);
        if ($providerId > 0) {
            $query->where('provider_id', $providerId);
        }

        $status = $request->query('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        $perPage = max(1, min(100, (int) ($request->query('per_page') ?: $request->query('limit', 15))));
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->orderBy('sort')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        // 默认模型打标，列表里一眼看出哪些是当前生效的默认项
        $settings = app(\App\Apps\CmsproAibase\Services\SettingService::class);
        $defaults = [
            'language' => $settings->defaultModelId(Model::TYPE_LANGUAGE),
            'embedding' => $settings->defaultModelId(Model::TYPE_EMBEDDING),
            'rerank' => $settings->defaultModelId(Model::TYPE_RERANK),
            'image' => $settings->defaultModelId(Model::TYPE_IMAGE),
        ];

        $items = $paginator->getCollection()->map(function (Model $model) use ($defaults) {
            return [
                'id' => $model->id,
                'provider_id' => $model->provider_id,
                'provider_name' => $model->provider?->name ?? '（供应商已删除）',
                'provider_status' => (int) ($model->provider?->status ?? 0),
                'model_key' => $model->model_key,
                'name' => $model->name,
                'type' => $model->type,
                'type_label' => $model->typeLabel(),
                'is_multimodal' => $model->isMultimodal(),
                'capability' => $model->capability,
                'capability_label' => Model::CAPABILITIES[$model->capability] ?? $model->capability,
                'abilities' => $model->abilities ?? [],
                'context_window' => $model->context_window,
                'max_output' => $model->max_output,
                'dimensions' => $model->dimensions,
                'pricing' => $model->pricing ?? [],
                'status' => $model->status,
                'sort' => $model->sort,
                'is_default' => ($defaults[$model->type] ?? 0) === $model->id,
                'remark' => $model->remark,
                'create_time' => $model->create_time?->format('Y-m-d H:i:s'),
            ];
        })->all();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $items,
            'count' => $paginator->total(),
        ]);
    }

    /**
     * 可选模型（下拉用）
     */
    public function options(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $type = (string) $request->query('type', '');

        $query = Model::with('provider')->where('status', 1)
            ->whereHas('provider', fn ($q) => $q->where('status', 1));

        if ($type !== '') {
            $query->where('type', $type);
        }

        $items = $query->orderBy('sort')->orderBy('id')->get()->map(static fn (Model $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'model_key' => $m->model_key,
            'type' => $m->type,
            'type_label' => $m->typeLabel(),
            'provider_name' => $m->provider?->name ?? '',
        ])->all();

        return response()->json(ApiResponse::success($items));
    }

    /**
     * 详情
     */
    public function show(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $model = Model::find((int) $id);

        if ($model === null) {
            return response()->json(ApiResponse::error(40401, '模型不存在'));
        }

        return response()->json(ApiResponse::success([
            'id' => $model->id,
            'provider_id' => $model->provider_id,
            'model_key' => $model->model_key,
            'name' => $model->name,
            'type' => $model->type,
            'capability' => $model->capability,
            'abilities' => $model->abilities ?? [],
            'params' => $model->params ?? [],
            'param_map' => $model->param_map ?? [],
            'unsupported_params' => $model->unsupported_params ?? [],
            'context_window' => $model->context_window,
            'max_output' => $model->max_output,
            'dimensions' => $model->dimensions,
            'pricing' => $model->pricing ?? [],
            'status' => $model->status,
            'sort' => $model->sort,
            'remark' => $model->remark,
        ]));
    }

    /**
     * 新增
     */
    public function store(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $this->validatePayload($request);

        $model = Model::create($validated);

        $this->resolver->flush();

        return response()->json(ApiResponse::success(['id' => $model->id], '模型已创建'));
    }

    /**
     * 更新
     */
    public function update(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $model = Model::find((int) $id);

        if ($model === null) {
            return response()->json(ApiResponse::error(40401, '模型不存在'));
        }

        $validated = $this->validatePayload($request, (int) $id);

        $model->fill($validated)->save();

        $this->resolver->flush();

        return response()->json(ApiResponse::success(['id' => $model->id], '模型已更新'));
    }

    /**
     * 删除
     */
    public function destroy(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $model = Model::find((int) $id);

        if ($model === null) {
            return response()->json(ApiResponse::error(40401, '模型不存在'));
        }

        $settings = app(\App\Apps\CmsproAibase\Services\SettingService::class);

        // 删除的是当前默认模型时提示，避免管理员删完发现调用链路断了
        if ($settings->defaultModelId($model->type) === $model->id) {
            return response()->json(ApiResponse::error(
                40002,
                '该模型是当前「' . $model->typeLabel() . '」的默认模型，请先在「默认模型」中更换后再删除'
            ));
        }

        $model->delete();
        $this->resolver->flush();

        return response()->json(ApiResponse::success(null, '模型已删除'));
    }

    /**
     * 批量删除
     *
     * 与单条删除共用同一套前置校验：批次中只要含「当前默认模型」就整批拒绝，
     * 不做删一半留一半的部分成功，避免管理员误以为全部删完。
     */
    public function batchDestroy(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|min:1',
        ], [
            'ids.required' => '请先勾选要删除的模型',
            'ids.*.integer' => '模型 ID 非法',
        ]);

        // 去重后再查，避免前端重复勾选或重复提交造成同一行被删两次
        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $models = Model::whereIn('id', $ids)->get();

        if ($models->isEmpty()) {
            return response()->json(ApiResponse::error(40401, '所选模型已不存在，请刷新列表'));
        }

        $settings = app(\App\Apps\CmsproAibase\Services\SettingService::class);

        $blocked = $models->filter(
            fn (Model $model) => $settings->defaultModelId($model->type) === $model->id
        );

        if ($blocked->isNotEmpty()) {
            return response()->json(ApiResponse::error(
                40002,
                '以下模型是当前默认模型，请先在「默认模型」中更换后再删除：'
                . $blocked->map(fn (Model $model) => $model->name)->implode('、')
            ));
        }

        $deleted = Model::whereIn('id', $models->pluck('id')->all())->delete();

        $this->resolver->flush();

        return response()->json(ApiResponse::success(
            ['deleted' => $deleted],
            '已删除 ' . $deleted . ' 个模型'
        ));
    }

    /**
     * 启用/停用
     */
    public function updateStatus(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $model = Model::find((int) $id);

        if ($model === null) {
            return response()->json(ApiResponse::error(40401, '模型不存在'));
        }

        $model->status = (int) $request->input('status', 0) === 1 ? 1 : 0;
        $model->save();

        $this->resolver->flush();

        return response()->json(ApiResponse::success(
            ['status' => $model->status],
            $model->status === 1 ? '已启用' : '已停用'
        ));
    }

    /**
     * 从能力目录查询模型规格
     *
     * 表单里填好模型标识后点「自动补全」，避免逐项手查上下文与价格。
     * 查找顺序：内置目录 → 远程目录（需在设置中开启）。
     */
    public function catalog(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $modelKey = trim((string) $request->query('model_key', ''));
        $type = (string) $request->query('type', Model::TYPE_LANGUAGE);
        $providerId = (int) $request->query('provider_id', 0);

        if ($modelKey === '') {
            return response()->json(ApiResponse::error(40001, '请先填写模型标识'));
        }

        $provider = $providerId > 0 ? Provider::find($providerId) : null;
        $remote = app(RemoteCatalog::class);

        $result = $remote->enrich($provider, $modelKey, $type);

        if ($result['source'] === 'none') {
            $hint = $remote->enabled()
                ? '内置与远程目录均未收录该模型，请手动填写上下文窗口与定价'
                : '内置目录未收录该模型。可在「基座设置」开启「启用远程目录」后再试，或手动填写';

            return response()->json(ApiResponse::error(40402, $hint));
        }

        $message = $result['source'] === 'builtin'
            ? '已从内置目录补全规格，请确认后保存'
            : '已从远程目录补全规格，请确认后保存';

        // 远程低置信度时必须明确告知价格不可信，否则管理员会误以为抓到了准确价
        $warnings = [];

        if ($result['source'] === 'remote') {
            $matched = $result['remote'];

            if ($result['confidence'] === 'low') {
                $warnings[] = '未能锁定到对应供应商，仅补全了上下文与能力，'
                    . '价格需手动填写（不同渠道价格可能差异很大）';
            }

            if ($matched['pricing_raw']['input'] !== null) {
                $warnings[] = sprintf(
                    '目录原价 $%s / $%s（每百万 token），已按汇率换算',
                    $matched['pricing_raw']['input'],
                    $matched['pricing_raw']['output']
                );
            }

            if (($matched['status'] ?? '') === 'deprecated') {
                $warnings[] = '该模型在目录中标记为「已弃用」，建议确认是否仍可用';
            }
        }

        return response()->json(ApiResponse::success([
            'context_window' => $result['context_window'],
            'max_output' => $result['max_output'],
            'dimensions' => 0,
            'pricing' => $result['pricing'],
            'abilities' => $result['abilities'],
            'source' => $result['source'],
            'confidence' => $result['confidence'],
            'remote_provider' => $result['remote']['remote_provider'] ?? null,
            'canonical_model_id' => $result['remote']['canonical_model_id'] ?? null,
            'modalities' => $result['remote']['modalities'] ?? null,
            'warnings' => $warnings,
        ], $message));
    }

    /**
     * 模型对话测试（SSE 流式）
     *
     * 从模型列表的操作列直接发起，不必先跳到测试工作台再手选模型——
     * 排查「这个模型到底能不能用」时，多两步操作就足以让人放弃验证。
     *
     * 与工作台的区别：这里锁定当前行的模型（model_id 必填），并支持
     * 多轮消息（messages 数组），便于验证上下文是否正常。
     */
    public function testChat(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'messages' => 'required|array|min:1|max:50',
            'messages.*.role' => 'required|string|in:system,user,assistant',
            'messages.*.content' => 'required|string|max:20000',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'max_tokens' => 'nullable|integer|min:1|max:100000',
        ], [
            'messages.required' => '请输入测试内容',
        ]);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_LANGUAGE);

        if ($error !== null) {
            return $error;
        }

        // 非语言模型没有对话接口，提前拦下比让上游返回 404 更好定位
        if ($model->type !== Model::TYPE_LANGUAGE) {
            return response()->json(ApiResponse::error(
                40001,
                '该模型类型为「' . $model->typeLabel() . '」，不支持对话测试'
            ));
        }

        $messages = [];
        foreach ($validated['messages'] as $message) {
            $messages[] = [
                'role' => $message['role'],
                'content' => $message['content'],
            ];
        }

        $options = $this->testAiOptions($model, [
            'consumer' => 'model.test',
            'scene' => 'model.test',
        ]);

        if (isset($validated['temperature'])) {
            $options['temperature'] = (float) $validated['temperature'];
        }

        if (! empty($validated['max_tokens'])) {
            $options['max_tokens'] = (int) $validated['max_tokens'];
        }

        $provider = $model->provider;

        return new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($messages, $options, $model, $provider) {
            @ini_set('zlib.output_compression', '0');
            $this->flushOutputBuffers();

            $send = function (string $event, array $data): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            };

            // 先告知前端这次实际打到哪个供应商/模型，密钥错误时便于对照
            $send('meta', [
                'model_id' => $model->id,
                'model_key' => $model->model_key,
                'model_name' => $model->name,
                'provider_name' => $provider?->name ?? '',
                'multi_key' => $provider?->multiKeyEnabled() ?? false,
            ]);

            $started = microtime(true);
            $chunks = 0;

            try {
                $result = $this->ai->stream(
                    $messages,
                    function (string $text, array $meta) use ($send, &$chunks) {
                        $chunks++;
                        $send('delta', [
                            'text' => $text,
                            'reasoning' => (bool) ($meta['reasoning'] ?? false),
                        ]);
                    },
                    $options
                );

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
                    'detail' => $e->getMessage(),
                    'type' => $e->errorType,
                ]);
            } catch (\Throwable $e) {
                $send('error', [
                    'message' => '测试失败：' . $e->getMessage(),
                    'type' => 'unknown',
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 关闭已有的输出缓冲
     *
     * 测试环境下必须跳过：PHPUnit 用自己的缓冲捕获输出，驱动强制
     * ob_end_flush() 会把它的缓冲一并关掉，随后框架的清理就报
     * "No buffer to delete"，用例全部失败。线上不存在这个问题，
     * 但为了用例能真实跑到响应体，这里按运行环境分流。
     */
    protected function flushOutputBuffers(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }
    }

    /**
     * 向量模型测试
     *
     * 一次算两段文本并给出相似度：只看维度无法判断模型是否真的在算语义
     * （配错模型时维度可能恰好对得上，相似度却恒定不变）。
     */
    public function testEmbed(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'text_a' => 'required|string|max:5000',
            'text_b' => 'nullable|string|max:5000',
        ], ['text_a.required' => '请输入需要向量化的文本']);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_EMBEDDING);

        if ($error !== null) {
            return $error;
        }

        $guard = $this->guardModelType($model, Model::TYPE_EMBEDDING, '向量');

        if ($guard !== null) {
            return $guard;
        }

        return $this->respond(function () use ($validated, $model) {
            $inputs = [$validated['text_a']];

            if (! empty($validated['text_b'])) {
                $inputs[] = $validated['text_b'];
            }

            $started = microtime(true);

            $vectors = $this->ai->embed($inputs, $this->testAiOptions($model, [
                'consumer' => 'model.test',
                'scene' => 'model.test.embed',
            ]));

            $similarity = null;

            if (count($vectors) === 2) {
                // 复用 RAG 的余弦实现，避免两处算法漂移
                $similarity = round(app(\App\Apps\CmsproAibase\Services\RagService::class)->cosine($vectors[0], $vectors[1]), 6);
            }

            return [
                'count' => count($vectors),
                'dimensions' => isset($vectors[0]) ? count($vectors[0]) : 0,
                'similarity' => $similarity,
                'preview' => isset($vectors[0]) ? array_slice($vectors[0], 0, 8) : [],
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        });
    }

    /**
     * 重排模型测试
     *
     * 候选文档按行输入；结果按得分降序返回，便于判断排序是否符合直觉。
     */
    public function testRerank(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'query' => 'required|string|max:2000',
            'documents' => 'required|string|max:20000',
        ], [
            'query.required' => '请输入查询语句',
            'documents.required' => '请输入候选文档',
        ]);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_RERANK);

        if ($error !== null) {
            return $error;
        }

        $guard = $this->guardModelType($model, Model::TYPE_RERANK, '重排');

        if ($guard !== null) {
            return $guard;
        }

        return $this->respond(function () use ($validated, $model) {
            $documents = array_values(array_filter(array_map(
                'trim',
                preg_split('/\n+/u', $validated['documents']) ?: []
            )));

            if (count($documents) < 2) {
                throw AiException::invalid('请至少输入两行候选文档，单行无法体现排序效果');
            }

            $started = microtime(true);

            $results = $this->ai->rerank($validated['query'], $documents, $this->testAiOptions($model, [
                'consumer' => 'model.test',
                'scene' => 'model.test.rerank',
            ]));

            $items = [];
            foreach ($results as $item) {
                $items[] = [
                    'index' => $item['index'],
                    'score' => $item['score'],
                    'document' => $documents[$item['index']] ?? '',
                ];
            }

            return [
                'items' => $items,
                'count' => count($documents),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        });
    }

    /**
     * 图像模型测试
     *
     * 返回上游给的 url 或 b64，前端直接渲染。b64 统一补成 data URL，
     * 否则前端还得自己判断格式。
     */
    public function testImage(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'prompt' => 'required|string|max:2000',
            'size' => 'nullable|string|max:20',
        ], ['prompt.required' => '请输入图像描述']);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_IMAGE);

        if ($error !== null) {
            return $error;
        }

        $guard = $this->guardModelType($model, Model::TYPE_IMAGE, '图像');

        if ($guard !== null) {
            return $guard;
        }

        return $this->respond(function () use ($validated, $model) {
            $options = $this->testAiOptions($model, [
                'consumer' => 'model.test',
                'scene' => 'model.test.image',
            ]);

            if (! empty($validated['size'])) {
                $options['size'] = $validated['size'];
            }

            $started = microtime(true);

            $result = $this->ai->image($validated['prompt'], $options);

            $images = [];

            foreach ((array) ($result->data['images'] ?? []) as $image) {
                $item = [];

                if (! empty($image['url'])) {
                    $item['url'] = (string) $image['url'];
                }

                if (! empty($image['b64'])) {
                    // 前端 <img src> 需要 data URL，纯 b64 不能直接用
                    $b64 = (string) $image['b64'];
                    $item['url'] = str_starts_with($b64, 'data:')
                        ? $b64
                        : 'data:image/png;base64,' . $b64;
                }

                if ($item !== []) {
                    $images[] = $item;
                }
            }

            return [
                'images' => $images,
                'count' => count($images),
                'usage' => $result->usage->toArray(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'warnings' => $result->warnings,
            ];
        });
    }

    /**
     * 测试模型定位
     *
     * 支持两种入参：
     * 1. model_id —— 已导入模型，按库记录定位（主列表与发现弹窗的已导入项）
     * 2. provider_id + model_key —— 未导入模型：构造「未落库」的临时模型对象
     *    直接驱动上游完成测试，不产生模型记录（先测再决定是否导入）；
     *    调用日志以 model_id=0 + 真实 model_key / provider 记录，可正常追溯
     *
     * @return array{0: Model, 1: \Illuminate\Http\JsonResponse|null} 模型与错误响应二选一
     */
    protected function resolveTestModel(array $validated, string $type): array
    {
        $modelId = (int) ($validated['model_id'] ?? 0);

        if ($modelId > 0) {
            $model = Model::with('provider')->find($modelId);

            if ($model === null) {
                return [null, response()->json(ApiResponse::error(40401, '模型不存在'))];
            }

            return [$model, null];
        }

        $providerId = (int) ($validated['provider_id'] ?? 0);
        $modelKey = trim((string) ($validated['model_key'] ?? ''));

        if ($providerId <= 0 || $modelKey === '') {
            return [null, response()->json(ApiResponse::error(40001, '缺少模型 ID，或供应商 ID / 模型标识不完整'))];
        }

        $provider = Provider::find($providerId);

        if ($provider === null) {
            return [null, response()->json(ApiResponse::error(40401, '供应商不存在'))];
        }

        $model = new Model([
            'provider_id' => $provider->id,
            'model_key' => $modelKey,
            'name' => $modelKey,
            'type' => $type,
            'capability' => 'chat',
            'context_window' => 0,
            'dimensions' => 0,
            'status' => 1,
        ]);
        $model->setRelation('provider', $provider);

        return [$model, null];
    }

    /**
     * 测试调用的基座选项
     *
     * 已落库模型按 model_id 走解析器（保持原校验语义不变）；
     * 临时模型（未导入）没有可用 ID，直接把对象注入基座绕过解析。
     */
    protected function testAiOptions(Model $model, array $base = []): array
    {
        if ((int) $model->id > 0) {
            $base['model_id'] = (int) $model->id;
        } else {
            $base['_model'] = $model;
        }

        return $base;
    }

    /**
     * 视频模型测试
     *
     * 上游多为异步任务，耗时以分钟计：放开执行时限并给前端更大的
     * AJAX 超时，轮询由驱动内部完成。
     */
    public function testVideo(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'prompt' => 'required|string|max:2000',
            'size' => 'nullable|string|max:30',
            // 0=未指定时长：前端 parseInt 空输入会得到 0，校验需放行
            'seconds' => 'nullable|integer|min:0|max:60',
            // 生成模式：部分上游（如 mode is required 的 agnes 等）必填，留空不透传
            'mode' => 'nullable|string|max:30',
        ], ['prompt.required' => '请输入视频描述']);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_VIDEO);

        if ($error !== null) {
            return $error;
        }

        $guard = $this->guardModelType($model, Model::TYPE_VIDEO, '视频');

        if ($guard !== null) {
            return $guard;
        }

        @set_time_limit(0);

        return $this->respond(function () use ($validated, $model) {
            $options = $this->testAiOptions($model, [
                'consumer' => 'model.test',
                'scene' => 'model.test.video',
            ]);

            if (! empty($validated['size'])) {
                $options['size'] = $validated['size'];
            }

            if (! empty($validated['seconds'])) {
                $options['seconds'] = (int) $validated['seconds'];
            }

            if (! empty($validated['mode'])) {
                $options['mode'] = $validated['mode'];
            }

            $started = microtime(true);

            $result = $this->ai->video($validated['prompt'], $options);

            return [
                'videos' => $result->data['videos'] ?? [],
                // 上游任务 ID：轮询超时/失败后可凭此到上游人工查询
                'task_id' => $result->data['task_id'] ?? null,
                'usage' => $result->usage->toArray(),
                'warnings' => $result->warnings,
            ];
        });
    }

    /**
     * 音频模型测试（语音合成）
     */
    public function testAudio(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'model_id' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer|min:1',
            'model_key' => 'nullable|string|max:300',
            'input' => 'required|string|max:3000',
            'voice' => 'nullable|string|max:50',
            'speed' => 'nullable|numeric|min:0.25|max:4',
        ], ['input.required' => '请输入需要合成的文本']);

        [$model, $error] = $this->resolveTestModel($validated, Model::TYPE_AUDIO);

        if ($error !== null) {
            return $error;
        }

        $guard = $this->guardModelType($model, Model::TYPE_AUDIO, '音频');

        if ($guard !== null) {
            return $guard;
        }

        return $this->respond(function () use ($validated, $model) {
            $options = $this->testAiOptions($model, [
                'consumer' => 'model.test',
                'scene' => 'model.test.audio',
            ]);

            if (! empty($validated['voice'])) {
                $options['voice'] = $validated['voice'];
            }

            if (! empty($validated['speed'])) {
                $options['speed'] = (float) $validated['speed'];
            }

            $result = $this->ai->audio($validated['input'], $options);

            return [
                'audio' => $result->data['audio'] ?? [],
                'usage' => $result->usage->toArray(),
                'warnings' => $result->warnings,
            ];
        });
    }

    /**
     * 类型守卫：测试端点只接受自己那类模型
     *
     * 让错误在后端就被明确拒绝，而不是把对话请求发给 /embeddings
     * 换来一个语焉不详的 400。
     */
    protected function guardModelType(?Model $model, string $expectedType, string $label)
    {
        if ($model === null) {
            return response()->json(ApiResponse::error(40401, '模型不存在'));
        }

        if ($model->type !== $expectedType) {
            return response()->json(ApiResponse::error(
                40001,
                '该模型类型为「' . $model->typeLabel() . '」，不能用于' . $label . '测试'
            ));
        }

        return null;
    }

    /**
     * 统一响应包装
     *
     * 与工作台保持一致的错误码映射，让「密钥错」「限流」「模型不支持」
     * 在前端能被分别提示。
     */
    protected function respond(callable $callback)
    {
        $started = microtime(true);

        try {
            $data = $callback();

            $data['duration_ms'] = $data['duration_ms'] ?? (int) round((microtime(true) - $started) * 1000);

            return response()->json(ApiResponse::success($data, '测试完成'));
        } catch (AiException $e) {
            return response()->json(ApiResponse::error(
                $this->errorCode($e->errorType),
                $e->friendlyMessage(),
                ['error_type' => $e->errorType, 'http_status' => $e->httpStatus, 'detail' => $e->getMessage()]
            ));
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(50001, '测试失败：' . $e->getMessage()));
        }
    }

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
     * 远程目录状态、刷新与进度
     *
     * 三个动作：
     * - status   读取目录状态（默认）
     * - refresh  同步执行一次更新，返回最终结果
     * - progress 读取更新进度（前端在 refresh 进行中轮询）
     *
     * 为什么 refresh 仍是同步的：PHP-FPM 下没有「后台执行」的标准能力，
     * 队列与常驻进程都要额外基础设施。这里用「同步执行 + 并发轮询」——
     * 前端一边等 refresh，一边每 500ms 拉 progress，两侧各占一个 worker，
     * 常规 FPM 配置（pm.max_children ≥ 5）完全够用。
     * 轮询拿不到响应时前端自动退化为「只等结果」，不影响功能。
     */
    public function remoteCatalog(Request $request)
    {
        $remote = app(RemoteCatalog::class);
        $action = (string) $request->query('action', 'status');

        if ($action === 'progress') {
            return response()->json(ApiResponse::success([
                'progress' => CatalogProgress::read(),
                'running' => CatalogProgress::running(),
            ]));
        }

        if ($action === 'refresh') {
            // 连点保护：已有任务在跑时直接返回当前进度，不重复发起 6.5MB 下载
            if (CatalogProgress::running()) {
                return response()->json(ApiResponse::error(40009, '更新正在进行中，请稍候'));
            }

            CatalogProgress::start();

            try {
                $result = $remote->refresh(true);

                if ($result['ok']) {
                    CatalogProgress::finish($result);

                    return response()->json(ApiResponse::success($remote->stats(), $result['message']));
                }

                CatalogProgress::fail($result['message']);

                return response()->json(ApiResponse::error(40003, $result['message']));
            } catch (\Throwable $e) {
                CatalogProgress::fail('更新失败：' . $e->getMessage());

                return response()->json(ApiResponse::error(50001, '更新失败：' . $e->getMessage()));
            }
        }

        return response()->json(ApiResponse::success($remote->stats()));
    }

    /**
     * 校验提交数据
     */
    protected function validatePayload(Request $request, int $ignoreId = 0): array
    {
        $validated = $request->validate([
            'provider_id' => 'required|integer|min:1',
            'model_key' => 'required|string|max:150',
            'name' => 'required|string|max:100',
            // 类型枚举直接取类型常量派生，避免新增类型时校验清单漏改（video 曾在此被 40201 拦截）
            'type' => 'required|string|in:' . implode(',', array_keys(Model::TYPES)),
            'capability' => 'nullable|string|max:20',
            'abilities' => 'nullable|array',
            'params' => 'nullable|array',
            'param_map' => 'nullable|array',
            'unsupported_params' => 'nullable|array',
            'context_window' => 'nullable|integer|min:0',
            'max_output' => 'nullable|integer|min:0',
            'dimensions' => 'nullable|integer|min:0',
            'pricing' => 'nullable|array',
            'status' => 'nullable|integer|in:0,1',
            'sort' => 'nullable|integer|min:0|max:9999',
            'remark' => 'nullable|string|max:500',
        ], [
            'provider_id.required' => '请选择所属供应商',
            'model_key.required' => '请填写模型标识',
            'name.required' => '请填写模型名称',
            'type.required' => '请选择模型类型',
        ]);

        if (! Provider::where('id', $validated['provider_id'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'provider_id' => '所选供应商不存在',
            ]);
        }

        // 同供应商同标识同类型唯一，重复会导致解析器取错行
        $duplicate = Model::where('provider_id', $validated['provider_id'])
            ->where('model_key', $validated['model_key'])
            ->where('type', $validated['type'])
            ->when($ignoreId > 0, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'model_key' => '该供应商下已存在同名同类型的模型',
            ]);
        }

        $validated['capability'] = $validated['capability'] ?? 'chat';
        $validated['context_window'] = (int) ($validated['context_window'] ?? 0);
        $validated['max_output'] = (int) ($validated['max_output'] ?? 0);
        $validated['dimensions'] = (int) ($validated['dimensions'] ?? 0);
        $validated['status'] = (int) ($validated['status'] ?? 1);
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        // 数值型字段清空后统一置 0，避免 null 与 0 两套语义
        foreach (['abilities', 'params', 'param_map', 'pricing', 'unsupported_params'] as $field) {
            if (isset($validated[$field]) && $validated[$field] === []) {
                $validated[$field] = null;
            }
        }

        // 不支持参数只保留字符串项，防止前端传入嵌套结构导致 JSON 无法按预期消费
        if (! empty($validated['unsupported_params'])) {
            $validated['unsupported_params'] = array_values(array_filter(
                array_map(static fn ($v) => is_string($v) ? trim($v) : '', $validated['unsupported_params']),
                static fn ($v) => $v !== ''
            ));

            if ($validated['unsupported_params'] === []) {
                $validated['unsupported_params'] = null;
            }
        }

        return $validated;
    }
}