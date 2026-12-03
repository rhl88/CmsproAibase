<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Adapters\DriverRegistry;
use App\Apps\CmsproAibase\Contracts\DriverInterface;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiException;

/**
 * 模型解析器
 *
 * 把「调用方给的线索」（模型 ID / 模型标识 / 类型 / 留空）解析为
 * 可执行的「供应商 + 模型 + 驱动」三元组，是整条调用链的路由中枢。
 *
 * 解析优先级：
 * 1. 显式 model_id
 * 2. 显式 model 标识（按 model_key 匹配，同标识多供应商时按 sort 取首个可用）
 * 3. 类型默认模型（设置中的 default_*_model_id）
 * 4. 该类型下首个可用模型（保证「配好就能用」，不必先设默认）
 *
 * 任一环节都会校验模型与供应商均为启用状态，避免调用到已停用的配置。
 */
class ModelResolver
{
    /** 请求内缓存已解析的模型，避免同一请求多次查库 */
    protected array $resolved = [];

    public function __construct(
        protected DriverRegistry $drivers,
        protected SettingService $settings,
    ) {
    }

    /**
     * 解析模型
     *
     * @param string $type      模型类型 language/embedding/rerank/image
     * @param int    $modelId   显式模型 ID，0 表示未指定
     * @param string $modelKey  显式模型标识，空表示未指定
     */
    public function resolve(string $type = Model::TYPE_LANGUAGE, int $modelId = 0, string $modelKey = ''): Model
    {
        $cacheKey = $type . '|' . $modelId . '|' . $modelKey;

        if (isset($this->resolved[$cacheKey])) {
            return $this->resolved[$cacheKey];
        }

        $model = $this->doResolve($type, $modelId, $modelKey);

        if (! $model instanceof Model) {
            throw AiException::notConfigured($this->missingMessage($type, $modelId, $modelKey));
        }

        return $this->resolved[$cacheKey] = $model;
    }

    /**
     * 尝试解析，失败返回 null（供可选能力探测使用）
     */
    public function tryResolve(string $type = Model::TYPE_LANGUAGE, int $modelId = 0, string $modelKey = ''): ?Model
    {
        try {
            return $this->resolve($type, $modelId, $modelKey);
        } catch (AiException $e) {
            return null;
        }
    }

    protected function doResolve(string $type, int $modelId, string $modelKey): ?Model
    {
        // 基座停用时直接拒绝：否则调用方会「解析成功 → 请求照发」，
        // 停用开关形同虚设，仍会消耗上游配额与费用。
        if (! $this->settings->enabled()) {
            return null;
        }

        // 1. 显式 ID
        if ($modelId > 0) {
            return Model::with('provider')
                ->where('id', $modelId)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->first();
        }

        // 2. 显式模型标识
        if ($modelKey !== '') {
            $found = $this->ordered(Model::with('provider')
                ->where('model_key', $modelKey)
                ->where('type', $type)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1)))
                ->first();

            if ($found !== null) {
                return $found;
            }

            // 标识存在但类型不符时，退化为按标识不限类型匹配，
            // 让调用方只关心模型名而不必区分类型（如传 deepseek-chat 做对话）。
            // 不用 FIELD() 排序：那是 MySQL 专有函数，SQLite 测试库会直接报错。
            return $this->ordered(Model::with('provider')
                ->where('model_key', $modelKey)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1)))
                ->first();
        }

        // 3. 类型默认模型
        $defaultId = $this->settings->defaultModelId($type);

        if ($defaultId > 0) {
            $model = Model::with('provider')
                ->where('id', $defaultId)
                ->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->first();

            // 默认模型被停用或删除时继续往下走，而不是直接报错，
            // 避免管理员误停用导致全部业务突然不可用
            if ($model !== null) {
                return $model;
            }
        }

        // 4. 类型下首个可用模型
        return $this->ordered(Model::with('provider')
            ->where('type', $type)
            ->where('status', 1)
            ->whereHas('provider', fn ($q) => $q->where('status', 1)))
            ->first();
    }

    /**
     * 按调度优先级排序
     *
     * 先比供应商 sort，再比模型 sort：供应商排序代表「同一模型优先走哪家」，
     * 模型排序代表「同一供应商内优先用哪个模型」。两者都参与才能让管理员
     * 通过排序真正控制路由结果。
     *
     * 用关联子查询取供应商 sort，避免 join 引起的列名冲突，
     * 且 MySQL / SQLite 均适用。
     */
    protected function ordered($query)
    {
        return $query
            ->orderBy(
                Provider::select('sort')
                    ->whereColumn('app_cmspro_aibase_providers.id', 'app_cmspro_aibase_models.provider_id'),
                'asc'
            )
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * 解析驱动实例
     */
    public function driverFor(Model $model): DriverInterface
    {
        $provider = $model->provider;

        if (! $provider instanceof Provider) {
            throw AiException::notConfigured('模型未关联有效供应商，请在「模型管理」中检查配置');
        }

        if ($provider->status !== 1) {
            throw AiException::notConfigured("供应商「{$provider->name}」已停用");
        }

        return $this->drivers->make($provider->driver);
    }

    /**
     * 未配置时的引导文案
     *
     * 规范第二十章第 19 条：依赖外部服务必须给出可操作的提示。
     */
    protected function missingMessage(string $type, int $modelId, string $modelKey): string
    {
        $typeLabel = Model::TYPES[$type] ?? $type;

        if (! $this->settings->enabled()) {
            return 'AI 基座未启用，请在「AI基座 - 基座设置」中开启';
        }

        if ($modelId > 0) {
            return "指定的{$typeLabel}（ID {$modelId}）不存在或已停用，请在「AI基座 - 模型管理」中检查";
        }

        if ($modelKey !== '') {
            return "未找到名为「{$modelKey}」的可用{$typeLabel}，请先在「AI基座 - 模型管理」中添加该模型";
        }

        return "尚未配置可用的{$typeLabel}，请先在「AI基座 - 供应商」添加供应商，再到「模型管理」添加模型";
    }

    /**
     * 清空请求内缓存
     */
    public function flush(): void
    {
        $this->resolved = [];
    }
}