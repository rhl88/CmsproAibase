<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Adapters\DriverRegistry;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Support\ModelCatalog;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 供应商管理
 *
 * 页面：供应商列表 / 新增编辑表单
 * API ：增删改查、连通性测试、模型自动发现
 */
class ProviderController extends BaseController
{
    public function __construct(
        protected DriverRegistry $drivers,
        protected AiManager $ai,
    ) {
    }

    /**
     * 列表页
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.providers.index', [
            'drivers' => $this->drivers->options(),
        ]);
    }

    /**
     * 表单页
     */
    public function form(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        $id = (int) $request->query('id', 0);

        return view('cmspro.aibase::Admin.providers.form', [
            'id' => $id,
            'drivers' => $this->drivers->options(),
            'presets' => $this->presets(),
            'policies' => Policy::where('status', 1)
                ->orderBy('sort')->orderBy('id')
                ->get(['id', 'name', 'algorithm'])
                ->map(fn (Policy $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'algorithm_label' => $p->algorithmLabel(),
                ])
                ->all(),
        ]);
    }

    /**
     * 列表数据
     */
    public function list(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $query = Provider::query();

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('base_url', 'like', '%' . $keyword . '%')
                    ->orWhere('remark', 'like', '%' . $keyword . '%');
            });
        }

        $driver = (string) $request->query('driver', '');
        if ($driver !== '') {
            $query->where('driver', $driver);
        }

        $status = $request->query('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        $perPage = max(1, min(100, (int) ($request->query('per_page') ?: $request->query('limit', 15))));
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->orderBy('sort')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        // 附带模型数量，列表里直接看出一家供应商挂了几个模型
        $providerIds = $paginator->pluck('id')->all();
        $modelCounts = empty($providerIds)
            ? []
            : Model::whereIn('provider_id', $providerIds)
                ->selectRaw('provider_id, count(*) as total')
                ->groupBy('provider_id')
                ->pluck('total', 'provider_id')
                ->all();

        // 多 KEY 供应商需要展示密钥数量与可用数量：列表页要能一眼看出
        // 「这家配了 5 把但只剩 1 把可用」，否则只能逐个点进去查
        $keyStats = empty($providerIds)
            ? []
            : ProviderKey::whereIn('provider_id', $providerIds)
                ->get(['provider_id', 'status', 'cold_until'])
                ->groupBy('provider_id')
                ->map(function ($keys) {
                    $enabled = $keys->where('status', 1);

                    return [
                        'total' => $keys->count(),
                        'available' => $enabled->filter(
                            fn (ProviderKey $k) => $k->cold_until === null || $k->cold_until->isPast()
                        )->count(),
                    ];
                })
                ->all();

        // 策略名一次性取出，避免列表里逐行查库
        $policyNames = Policy::pluck('name', 'id')->all();

        $items = $paginator->getCollection()->map(function (Provider $provider) use ($modelCounts, $keyStats, $policyNames) {
            $multi = $provider->multiKeyEnabled();
            $stats = $keyStats[$provider->id] ?? ['total' => 0, 'available' => 0];

            return [
                'id' => $provider->id,
                'name' => $provider->name,
                'driver' => $provider->driver,
                'driver_label' => $this->drivers->options()[$provider->driver] ?? $provider->driver,
                'base_url' => $provider->base_url,
                'api_key_masked' => $provider->api_key_masked,
                // 多 KEY 是否有可用密钥已在上面按页聚合（$keyStats），
                // 这里不再调 hasApiKey()——它会为每行单独查一次密钥表
                'has_key' => $multi
                    ? ((int) ($stats['available'] ?? 0)) > 0
                    : ($provider->api_key !== ''),
                'multi_key' => $multi ? 1 : 0,
                'key_total' => (int) $stats['total'],
                'key_available' => (int) $stats['available'],
                'key_policy_id' => (int) $provider->key_policy_id,
                'key_policy_name' => $multi
                    ? ($policyNames[$provider->key_policy_id] ?? '内置默认')
                    : '',
                'models_endpoint' => $provider->models_endpoint,
                'connect_timeout' => $provider->connect_timeout,
                'request_timeout' => $provider->request_timeout,
                'status' => $provider->status,
                'sort' => $provider->sort,
                'remark' => $provider->remark,
                'model_count' => (int) ($modelCounts[$provider->id] ?? 0),
                'create_time' => $provider->create_time?->format('Y-m-d H:i:s'),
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
     * 详情
     */
    public function show(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $multi = $provider->multiKeyEnabled();
        $keyTotal = $provider->providerKeys()->count();
        $keyAvailable = $provider->providerKeys()->available()->count();
        $policyName = $multi
            ? (Policy::where('id', $provider->key_policy_id)->value('name') ?: '内置默认')
            : '';

        return response()->json(ApiResponse::success([
            'id' => $provider->id,
            'name' => $provider->name,
            'driver' => $provider->driver,
            'driver_label' => $this->drivers->options()[$provider->driver] ?? $provider->driver,
            'base_url' => $provider->base_url,
            'api_key_set' => $provider->hasApiKey(),
            // 详情接口返回明文密钥：编辑时需要让管理员看到并复制完整密钥，
            // 脱敏值复制出来不可用。此接口受 provider.manage 权限保护。
            'api_key' => $provider->api_key,
            'api_key_masked' => $provider->api_key_masked,
            'multi_key' => $multi ? 1 : 0,
            'key_policy_id' => (int) $provider->key_policy_id,
            'key_policy_name' => $policyName,
            'key_total' => $keyTotal,
            'key_available' => $keyAvailable,
            'model_count' => Model::where('provider_id', $provider->id)->count(),
            'headers' => $provider->headers ?? [],
            'options' => $provider->options ?? [],
            'param_map' => $provider->param_map ?? [],
            'default_params' => $provider->default_params ?? [],
            'models_endpoint' => $provider->models_endpoint,
            'connect_timeout' => $provider->connect_timeout,
            'request_timeout' => $provider->request_timeout,
            'status' => $provider->status,
            'sort' => $provider->sort,
            'remark' => $provider->remark,
            'create_time' => $provider->create_time?->format('Y-m-d H:i:s'),
            'update_time' => $provider->update_time?->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * 新增
     */
    public function store(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $this->validatePayload($request);

        $provider = Provider::create($validated);

        Cache::forget('cmspro_aibase_settings');

        return response()->json(ApiResponse::success(['id' => $provider->id], '供应商已创建'));
    }

    /**
     * 更新
     */
    public function update(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $validated = $this->validatePayload($request, (int) $id);

        // 未填写密钥时保留原值（编辑表单会回显完整密钥，清空即「不修改」）
        if (($validated['api_key'] ?? '') === '') {
            unset($validated['api_key']);
        }

        $provider->fill($validated)->save();

        Cache::forget('cmspro_aibase_settings');

        return response()->json(ApiResponse::success(['id' => $provider->id], '供应商已更新'));
    }

    /**
     * 删除
     *
     * 供应商下仍有模型时拒绝删除，避免模型变成孤儿记录（解析器会找不到它）。
     */
    public function destroy(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $modelCount = Model::where('provider_id', $provider->id)->count();

        if ($modelCount > 0) {
            return response()->json(ApiResponse::error(
                40001,
                "该供应商下还有 {$modelCount} 个模型，请先在「模型管理」中删除这些模型"
            ));
        }

        $provider->delete();

        return response()->json(ApiResponse::success(null, '供应商已删除'));
    }

    /**
     * 启用/停用
     */
    public function updateStatus(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $status = (int) $request->input('status', 0);
        $provider->status = $status === 1 ? 1 : 0;
        $provider->save();

        Cache::forget('cmspro_aibase_settings');

        return response()->json(ApiResponse::success(
            ['status' => $provider->status],
            $provider->status === 1 ? '已启用' : '已停用'
        ));
    }

    /**
     * 连通性测试
     *
     * 保存前先验证，避免「配错密钥一路到线上才发现」。
     */
    public function test(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $result = $this->ai->ping($provider->id);

        return response()->json($result['ok']
            ? ApiResponse::success($result, $result['message'])
            : ApiResponse::error(40002, $result['message']));
    }

    /**
     * 自动发现模型
     *
     * 拉取供应商侧可用模型，前端据此批量勾选导入。
     */
    public function discover(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        try {
            $models = $this->ai->listProviderModels($provider->id);
        } catch (\App\Apps\CmsproAibase\Support\AiException $e) {
            return response()->json(ApiResponse::error(40002, $e->friendlyMessage()));
        }

        // 标注哪些已存在于本供应商下，前端就不再重复显示勾选；
        // 同时记录本地模型 ID，供发现列表内直接发起模型测试
        $existingModels = Model::where('provider_id', $provider->id)
            ->get(['id', 'model_key', 'type', 'name', 'status'])
            ->keyBy(static fn ($m) => $m->model_key . '|' . $m->type);

        $items = [];
        foreach ($models as $model) {
            // 优先用上游显式声明的类型，其次才按名称推测
            $declared = is_array($model) ? $model : [];
            $typeGuessed = empty($declared['type']) && empty($declared['capability']);

            $type = $this->guessType((string) $model['key'], $declared);
            $specs = ModelCatalog::guessSpecs((string) $model['key']);

            $existingModel = $existingModels->get((string) $model['key'] . '|' . $type);

            $items[] = [
                'model_key' => $model['key'],
                'name' => (string) ($model['name'] ?? $model['key']),
                'type' => $type,
                'type_label' => Model::TYPES[$type] ?? $type,
                // 类型是按名称猜的，前端应提示管理员复核
                'type_guessed' => $typeGuessed,
                'imported' => $existingModel !== null,
                // 已导入时携带本地模型 ID，测试接口按 model_id 定位模型行
                'model_id' => $existingModel?->id,
                // 目录命中情况，前端展示「已识别上下文/价格」帮助判断
                'catalog_matched' => $specs['matched'],
                'context_window' => $specs['context_window'],
                'pricing' => $specs['pricing'],
            ];
        }

        return response()->json(ApiResponse::success([
            'items' => $items,
            'total' => count($items),
            'catalog_size' => ModelCatalog::size(),
            'remote_enabled' => app(\App\Apps\CmsproAibase\Services\RemoteCatalog::class)->enabled(),
        ]));
    }

    /**
     * 批量导入模型
     */
    public function importModels(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $provider = Provider::find((int) $id);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $items = (array) $request->input('items', []);

        if ($items === []) {
            return response()->json(ApiResponse::error(40001, '请至少选择一个模型'));
        }

        $created = 0;
        $skipped = 0;
        $enriched = 0;
        $fromRemote = 0;

        $remoteCatalog = app(\App\Apps\CmsproAibase\Services\RemoteCatalog::class);

        foreach ($items as $item) {
            $key = trim((string) ($item['model_key'] ?? ''));
            $type = (string) ($item['type'] ?? Model::TYPE_LANGUAGE);

            if ($key === '' || ! isset(Model::TYPES[$type])) {
                $skipped++;
                continue;
            }

            // 幂等：同供应商同标识同类型已存在则跳过
            $exists = Model::where('provider_id', $provider->id)
                ->where('model_key', $key)
                ->where('type', $type)
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            // 规格补全：内置目录优先，未命中且开启远程目录时补一次
            $enrichedResult = $remoteCatalog->enrich($provider, $key, $type);
            $abilities = $enrichedResult['abilities'];

            if ($enrichedResult['source'] !== 'none') {
                $enriched++;
            }

            if ($enrichedResult['source'] === 'remote') {
                $fromRemote++;
            }

            Model::create([
                'provider_id' => $provider->id,
                'model_key' => $key,
                'name' => (string) ($item['name'] ?? $key),
                'type' => $type,
                'capability' => 'chat',
                'abilities' => $abilities,
                'context_window' => $enrichedResult['context_window'],
                'max_output' => $enrichedResult['max_output'],
                'dimensions' => 0,
                'pricing' => $enrichedResult['pricing'],
                'status' => 1,
            ]);

            $created++;
        }

        Cache::forget('cmspro_aibase_settings');

        $message = "成功导入 {$created} 个模型" . ($skipped > 0 ? "，跳过 {$skipped} 个" : '');

        if ($enriched > 0) {
            $message .= "，其中 {$enriched} 个已自动补齐规格";
        }

        if ($fromRemote > 0) {
            $message .= "（{$fromRemote} 个来自远程目录，价格建议复核）";
        }

        return response()->json(ApiResponse::success(
            ['created' => $created, 'skipped' => $skipped, 'enriched' => $enriched, 'from_remote' => $fromRemote],
            $message
        ));
    }

    /**
     * 常见供应商预设
     *
     * 后台表单点选即自动填地址与默认端点，减少手输错误（这一步最容易填错）。
     */
    protected function presets(): array
    {
        return [
            ['name' => 'OpenAI', 'driver' => 'openai', 'base_url' => 'https://api.openai.com/v1'],
            ['name' => 'DeepSeek', 'driver' => 'openai', 'base_url' => 'https://api.deepseek.com/v1'],
            ['name' => '月之暗面 Kimi', 'driver' => 'openai', 'base_url' => 'https://api.moonshot.cn/v1'],
            ['name' => '硅基流动', 'driver' => 'openai', 'base_url' => 'https://api.siliconflow.cn/v1'],
            ['name' => '阿里云百炼', 'driver' => 'openai', 'base_url' => 'https://dashscope.aliyuncs.com/compatible-mode/v1'],
            ['name' => '豆包（火山方舟）', 'driver' => 'openai', 'base_url' => 'https://ark.cn-beijing.volces.com/api/v3'],
            ['name' => '智谱开放平台', 'driver' => 'openai', 'base_url' => 'https://open.bigmodel.cn/api/paas/v4'],
            ['name' => 'MiniMax', 'driver' => 'openai', 'base_url' => 'https://api.minimax.chat/v1'],
            ['name' => 'OpenRouter', 'driver' => 'openai', 'base_url' => 'https://openrouter.ai/api/v1'],
            ['name' => 'AIHubMix', 'driver' => 'openai', 'base_url' => 'https://aihubmix.com/v1'],
            // 以下四家为对齐官方覆盖范围补充
            [
                'name' => '文心一言（百度千帆）',
                'driver' => 'openai',
                'base_url' => 'https://qianfan.baidubce.com/v2',
                'remark' => '百度智能云千帆 OpenAI 兼容接口',
            ],
            [
                'name' => 'Gitee 模力方舟',
                'driver' => 'openai',
                'base_url' => 'https://ai.gitee.com/v1',
                'remark' => 'Gitee AI 模型服务',
            ],
            [
                'name' => '腾讯云 TokenHub',
                'driver' => 'openai',
                'base_url' => 'https://api.lkeap.cloud.tencent.com/v1',
                'remark' => '腾讯云大模型知识引擎 / TokenHub',
            ],
            [
                'name' => 'Xiaomi MiMo',
                'driver' => 'openai',
                'base_url' => 'https://api.mimo.xiaomi.com/v1',
                'remark' => '小米 MiMo 开放平台',
            ],
            ['name' => 'Anthropic Claude', 'driver' => 'anthropic', 'base_url' => 'https://api.anthropic.com/v1'],
            ['name' => 'Google Gemini', 'driver' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta'],
            ['name' => 'Ollama 本地', 'driver' => 'ollama', 'base_url' => 'http://127.0.0.1:11434'],
        ];
    }

    /**
     * 根据模型标识推测类型
     *
     * 注意：这里只是「给个合理默认值」，不作为事实依据。
     * 官方规格明确「不按模型名推断 rerank」，我们的处理是：
     * 1. 上游返回了显式 type/capability 字段时以其为准（优先）
     * 2. 否则按名称给默认值，但在返回结果里标注 `type_guessed=true`，
     *    前端提示管理员确认，避免把对话模型误建成重排模型
     */
    protected function guessType(string $key, array $explicit = []): string
    {
        // 上游显式声明的类型优先级最高
        $declared = strtolower((string) ($explicit['type'] ?? $explicit['capability'] ?? ''));

        if ($declared !== '') {
            $mapped = match (true) {
                str_contains($declared, 'embed') => Model::TYPE_EMBEDDING,
                str_contains($declared, 'rerank') => Model::TYPE_RERANK,
                str_contains($declared, 'image') => Model::TYPE_IMAGE,
                str_contains($declared, 'video') => Model::TYPE_VIDEO,
                str_contains($declared, 'audio'), str_contains($declared, 'tts'), str_contains($declared, 'speech') => Model::TYPE_AUDIO,
                str_contains($declared, 'language'), str_contains($declared, 'chat') => Model::TYPE_LANGUAGE,
                default => '',
            };

            if ($mapped !== '') {
                return $mapped;
            }
        }

        $key = strtolower($key);

        return match (true) {
            str_contains($key, 'embed') => Model::TYPE_EMBEDDING,
            str_contains($key, 'rerank') => Model::TYPE_RERANK,
            str_contains($key, 'dall-e'), str_contains($key, 'flux'),
            str_contains($key, 'stable-diffusion'), str_contains($key, 'imagen'),
            str_contains($key, 'cogview'), str_contains($key, 'seedream') => Model::TYPE_IMAGE,
            str_contains($key, 'video'), str_contains($key, 'sora'), str_contains($key, 'wan2'),
            str_contains($key, 'kling'), str_contains($key, 'cogvideo') => Model::TYPE_VIDEO,
            str_contains($key, 'tts'), str_contains($key, 'speech'), str_contains($key, 'audio'),
            str_contains($key, 'voice'), str_contains($key, 'suno') => Model::TYPE_AUDIO,
            default => Model::TYPE_LANGUAGE,
        };
    }

    /**
     * 校验并归一化提交数据
     *
     * 空字符串统一转 null 是必须的：ConvertEmptyStringsToNull 中间件已把
     * 请求里的空串变成 null，但可选字段若显式写入 null 会覆盖数据库默认值。
     */
    protected function validatePayload(Request $request, int $ignoreId = 0): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'driver' => 'required|string|max:50',
            'base_url' => 'required|string|max:500',
            'api_key' => 'nullable|string|max:2000',
            'multi_key' => 'nullable|integer|in:0,1',
            'key_policy_id' => 'nullable|integer|min:0',
            'models_endpoint' => 'nullable|string|max:200',
            'connect_timeout' => 'nullable|integer|min:3|max:120',
            'request_timeout' => 'nullable|integer|min:5|max:600',
            'status' => 'nullable|integer|in:0,1',
            'sort' => 'nullable|integer|min:0|max:9999',
            'remark' => 'nullable|string|max:500',
            'headers' => 'nullable|array',
            'options' => 'nullable|array',
            'param_map' => 'nullable|array',
            'default_params' => 'nullable|array',
        ], [
            'name.required' => '请填写供应商名称',
            'driver.required' => '请选择协议驱动',
            'base_url.required' => '请填写 API 基础地址',
        ]);

        // 驱动必须已在注册表中，否则保存后调用必失败
        if (! $this->drivers->has($validated['driver'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'driver' => '不支持的协议驱动：' . $validated['driver'],
            ]);
        }

        $validated['base_url'] = rtrim(trim($validated['base_url']), '/');
        $validated['connect_timeout'] = (int) ($validated['connect_timeout'] ?? 15);
        $validated['request_timeout'] = (int) ($validated['request_timeout'] ?? 120);
        $validated['status'] = (int) ($validated['status'] ?? 1);
        $validated['sort'] = (int) ($validated['sort'] ?? 0);
        $validated['models_endpoint'] = $validated['models_endpoint'] ?? null;
        $validated['multi_key'] = (int) ($validated['multi_key'] ?? 0) === 1 ? 1 : 0;
        $validated['key_policy_id'] = max(0, (int) ($validated['key_policy_id'] ?? 0));

        // 请求头做键值过滤，空键或空值的行直接丢弃
        if (isset($validated['headers']) && is_array($validated['headers'])) {
            $validated['headers'] = array_filter(
                $validated['headers'],
                static fn ($v, $k) => is_string($k) && $k !== '' && $v !== null && $v !== '',
                ARRAY_FILTER_USE_BOTH
            );
            if ($validated['headers'] === []) {
                $validated['headers'] = null;
            }
        }

        // 参数映射与默认参数同样丢弃空值行，避免写入 {"temperature":null} 这类脏数据
        foreach (['param_map', 'default_params', 'options'] as $jsonField) {
            if (isset($validated[$jsonField]) && is_array($validated[$jsonField])) {
                $validated[$jsonField] = array_filter(
                    $validated[$jsonField],
                    static fn ($v, $k) => is_string($k) && $k !== '' && $v !== null && $v !== '',
                    ARRAY_FILTER_USE_BOTH
                );
                if ($validated[$jsonField] === []) {
                    $validated[$jsonField] = null;
                }
            }
        }

        return $validated;
    }
}