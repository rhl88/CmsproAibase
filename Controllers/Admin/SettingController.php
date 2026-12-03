<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Services\ModelResolver;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigItem;
use Illuminate\Http\Request;

/**
 * 基座设置与默认模型
 *
 * 默认模型单独做成可视化页面而非配置项下拉：模型列表会随供应商增删变化，
 * 静态 options 无法表达，因此走 API 动态读取。
 */
class SettingController extends BaseController
{
    /**
     * 设置项白名单（强制）
     *
     * 禁止用 $request->all() 接收，防止篡改其他应用的配置项。
     */
    private const ALLOWED_KEYS = [
        'enabled', 'request_timeout', 'connect_timeout', 'max_retries',
        'log_retention_days', 'record_payload',
        'catalog_remote_enabled', 'catalog_usd_rate',
        'api_enabled', 'api_key',
    ];

    public function __construct(
        protected SettingService $settings,
        protected ModelResolver $resolver,
    ) {
    }

    /**
     * 设置页
     *
     * Go 通道依赖「本地服务」应用（cmspro.localservice）：这里先把它的
     * 安装与运行状态传给视图，让页面能在未就绪时直接给出「去安装」引导，
     * 而不是等管理员开了开关、调了半天才发现服务不存在。
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.settings.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        $localserviceInstalled = $this->isLocalserviceAvailable();
        $localserviceRunning = false;
        $goRelayUrl = null;
        $goModelsUrl = null;

        if ($localserviceInstalled) {
            try {
                $manager = app(\App\Apps\CmsproLocalservice\Services\ServiceManager::class);
                $localserviceRunning = $manager->isRunning();

                // Go 透传路径约定：/open/llm/{应用前缀名}/{版本}/{path}
                $base = $manager->relayBaseUrl() . '/open/llm/aibase/v1';
                $goRelayUrl = $base . '/chat/completions';
                $goModelsUrl = $base . '/models';
            } catch (\Throwable $e) {
                // 类存在但服务不可用（版本不一致等），按「未运行」呈现
                $localserviceRunning = false;
            }
        }

        return view('cmspro.aibase::Admin.settings.index', [
            'localserviceInstalled' => $localserviceInstalled,
            'localserviceRunning' => $localserviceRunning,
            'goRelayUrl' => $goRelayUrl,
            'goModelsUrl' => $goModelsUrl,
            'phpRelayUrl' => url('/api/aibase/v1'),
            'apiKeySet' => app(\App\Apps\CmsproAibase\Services\SettingService::class)->apiKey() !== '',
        ]);
    }

    /**
     * 本地服务应用（cmspro.localservice）是否可用
     *
     * 先查类可加载（未安装时类不存在），再查应用是否已安装启用。
     */
    protected function isLocalserviceAvailable(): bool
    {
        if (! class_exists(\App\Apps\CmsproLocalservice\Services\ServiceManager::class)) {
            return false;
        }

        try {
            return \App\Models\AppModel::where('app_id', 'cmspro.localservice')
                ->installed()
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 默认模型页
     */
    public function defaults()
    {
        if (! $this->hasPermission('cmspro.aibase.default.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.defaults.index', [
            'types' => Model::TYPES,
        ]);
    }

    /**
     * 读取设置
     */
    public function getSettings()
    {
        if (! $this->hasPermission('cmspro.aibase.settings.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $all = $this->settings->all();

        $data = [];
        foreach (self::ALLOWED_KEYS as $key) {
            // 密钥不回传明文：设置页只需要知道「是否已配置」
            if ($key === 'api_key') {
                $data[$key] = '';
                $data['api_key_set'] = $this->settings->apiKey() !== '';
                $data['api_key_masked'] = $this->settings->apiKeyMasked();
                continue;
            }

            $data[$key] = (string) ($all[$key] ?? '');
        }

        return response()->json(ApiResponse::success($data));
    }

    /**
     * 保存设置
     */
    public function update(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.settings.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'enabled' => 'nullable|integer|in:0,1',
            'request_timeout' => 'nullable|integer|min:5|max:600',
            'connect_timeout' => 'nullable|integer|min:3|max:120',
            'max_retries' => 'nullable|integer|min:0|max:5',
            'log_retention_days' => 'nullable|integer|min:0|max:3650',
            'record_payload' => 'nullable|integer|in:0,1',
            'catalog_remote_enabled' => 'nullable|integer|in:0,1',
            'catalog_usd_rate' => 'nullable|numeric|min:1|max:20',
            'api_enabled' => 'nullable|integer|in:0,1',
            'api_key' => 'nullable|string|max:200',
        ]);

        // 开启 API 服务前校验：没有任何启用的语言模型时，对外接口必然 404，
        // 与其让管理员以为「开了就好」，不如在保存时就拒绝并说明原因
        if ((int) ($validated['api_enabled'] ?? 0) === 1) {
            $available = Model::where('status', 1)
                ->where('type', Model::TYPE_LANGUAGE)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->exists();

            if (! $available) {
                return response()->json(ApiResponse::error(
                    40001,
                    '开启 API 服务前请先在「模型管理」中添加并启用至少一个语言模型，否则对外接口没有可用模型'
                ));
            }
        }

        // 只取白名单内的键，其余一律忽略
        $data = array_intersect_key($validated, array_flip(self::ALLOWED_KEYS));

        foreach ($data as $name => $value) {
            // 密钥加密落库；留空表示「不修改」而非「清空」——清空要显式点按钮，
            // 否则管理员只是想改其他设置，一保存密钥就没了
            if ($name === 'api_key') {
                $value = trim((string) $value);

                if ($value === '') {
                    continue;
                }

                if (str_contains($value, '****')) {
                    // 前端回显的是脱敏值，原样提交回来时不能当真密钥存
                    continue;
                }

                $this->writeConfig('api_key', \Illuminate\Support\Facades\Crypt::encryptString($value), 'text');
                continue;
            }

            $this->writeConfig($name, (string) $value);
        }

        $this->settings->forget();
        $this->resolver->flush();

        return response()->json(ApiResponse::success(null, '设置已保存'));
    }

    /**
     * 清空对外 API 密钥
     *
     * 单独接口而非「保存空值」：留空已经约定为「不修改」，
     * 要清空必须有明确动作，避免误操作把线上鉴权关掉。
     */
    public function clearApiKey()
    {
        if (! $this->hasPermission('cmspro.aibase.settings.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $this->writeConfig('api_key', '', 'text');
        $this->settings->forget();

        return response()->json(ApiResponse::success(null, 'API 密钥已清空'));
    }

    /**
     * 读取默认模型配置
     */
    public function getDefaults()
    {
        if (! $this->hasPermission('cmspro.aibase.default.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $data = [];
        foreach (array_keys(Model::TYPES) as $type) {
            $modelId = $this->settings->defaultModelId($type);
            $model = $modelId > 0 ? Model::with('provider')->find($modelId) : null;

            $data[$type] = [
                'model_id' => $modelId,
                'model_name' => $model?->name ?? '',
                'model_key' => $model?->model_key ?? '',
                'provider_name' => $model?->provider?->name ?? '',
                // 默认模型被删除或停用时要如实告知，否则管理员以为仍在生效
                'valid' => $model !== null && $model->status === 1 && ($model->provider?->status === 1),
            ];
        }

        return response()->json(ApiResponse::success($data));
    }

    /**
     * 保存默认模型
     */
    public function updateDefaults(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.default.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $request->validate([
            'language' => 'nullable|integer|min:0',
            'embedding' => 'nullable|integer|min:0',
            'rerank' => 'nullable|integer|min:0',
            'image' => 'nullable|integer|min:0',
        ]);

        $map = [
            'language' => 'default_language_model_id',
            'embedding' => 'default_embedding_model_id',
            'rerank' => 'default_rerank_model_id',
            'image' => 'default_image_model_id',
        ];

        foreach ($map as $type => $configName) {
            if (! array_key_exists($type, $validated)) {
                continue;
            }

            $modelId = (int) $validated[$type];

            // 校验所选模型的类型是否匹配，防止把向量模型设成默认对话模型
            if ($modelId > 0) {
                $model = Model::find($modelId);

                if ($model === null) {
                    return response()->json(ApiResponse::error(40001, '所选模型不存在'));
                }

                if ($model->type !== $type) {
                    return response()->json(ApiResponse::error(
                        40001,
                        "所选模型类型为「{$model->typeLabel()}」，不能设为「" . (Model::TYPES[$type] ?? $type) . '」的默认模型'
                    ));
                }
            }

            $this->writeConfig($configName, (string) $modelId);
        }

        $this->settings->forget();
        $this->resolver->flush();

        return response()->json(ApiResponse::success(null, '默认模型已保存'));
    }

    /**
     * 写入单个配置项
     *
     * group_code 必须与 manifest 中 config_groups[].name 前缀化后一致，
     * 否则会形成脏数据并在升级时触发唯一键冲突。
     */
    protected function writeConfig(string $name, string $value, ?string $type = null): void
    {
        $code = SettingService::CONFIG_PREFIX . $name;

        $group = \App\Models\ConfigGroup::where('code', 'app_cmspro_aibase_settings')->first();

        // 类型影响后台「系统设置」页的渲染控件，必须与实际语义一致
        $type ??= match (true) {
            in_array($name, ['enabled', 'record_payload', 'catalog_remote_enabled', 'api_enabled'], true) => 'switch',
            in_array($name, ['catalog_usd_rate'], true) => 'number',
            $name === 'api_key' => 'text',
            default => 'number',
        };

        ConfigItem::updateOrCreate(
            ['code' => $code],
            [
                'group_id' => $group?->id ?? 0,
                'name' => $name,
                'value' => $value,
                'type' => $type,
            ]
        );
    }
}