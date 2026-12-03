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
    ];

    public function __construct(
        protected SettingService $settings,
        protected ModelResolver $resolver,
    ) {
    }

    /**
     * 设置页
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.settings.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.settings.index');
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
        ]);

        // 只取白名单内的键，其余一律忽略
        $data = array_intersect_key($validated, array_flip(self::ALLOWED_KEYS));

        foreach ($data as $name => $value) {
            $this->writeConfig($name, (string) $value);
        }

        $this->settings->forget();
        $this->resolver->flush();

        return response()->json(ApiResponse::success(null, '设置已保存'));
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
    protected function writeConfig(string $name, string $value): void
    {
        $code = SettingService::CONFIG_PREFIX . $name;

        $group = \App\Models\ConfigGroup::where('code', 'app_cmspro_aibase_settings')->first();

        ConfigItem::updateOrCreate(
            ['code' => $code],
            [
                'group_id' => $group?->id ?? 0,
                'name' => $name,
                'value' => $value,
                'type' => in_array($name, ['enabled', 'record_payload'], true) ? 'switch' : 'number',
            ]
        );
    }
}