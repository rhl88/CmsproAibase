<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Log;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * 概览
 *
 * 管理员进入基座的第一屏：配置是否完整、能力是否可用、近期消耗如何。
 * 配置不完整时给出可点击的引导，而不是只显示空白指标。
 */
class DashboardController extends BaseController
{
    public function __construct(protected SettingService $settings)
    {
    }

    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.dashboard.index');
    }

    /**
     * 概览数据
     */
    public function stats(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $providers = Provider::count();
        $enabledProviders = Provider::where('status', 1)->count();
        $models = Model::count();
        $enabledModels = Model::where('status', 1)->count();

        // 各类型的可用模型数，用于判断哪种能力缺失
        $byType = [];
        foreach (array_keys(Model::TYPES) as $type) {
            $byType[$type] = Model::where('type', $type)->where('status', 1)
                ->whereHas('provider', fn ($q) => $q->where('status', 1))
                ->count();
        }

        $defaults = [];
        foreach (array_keys(Model::TYPES) as $type) {
            $modelId = $this->settings->defaultModelId($type);
            $model = $modelId > 0 ? Model::find($modelId) : null;
            $defaults[$type] = [
                'model_id' => $modelId,
                'name' => $model?->name ?? '',
                'valid' => $model !== null && $model->status === 1,
            ];
        }

        // 近 7 天指标
        $since = now()->subDays(7);
        $recent = Log::where('create_time', '>=', $since);

        $calls = (clone $recent)->count();
        $failed = (clone $recent)->where('status', Log::STATUS_FAILED)->count();
        // 处理中：异步任务已提交上游仍在进行，不拉低成功率
        $processing = (clone $recent)->where('status', Log::STATUS_PROCESSING)->count();
        $finished = max(0, $calls - $processing);
        $tokens = (int) (clone $recent)->sum('total_tokens');
        $cost = (float) (clone $recent)->sum('cost');

        // 近 7 天按调用方前 5 名
        $topConsumers = Log::where('create_time', '>=', $since)
            ->where('consumer', '!=', '')
            ->selectRaw('consumer, COUNT(*) as calls, COALESCE(SUM(total_tokens),0) as tokens')
            ->groupBy('consumer')
            ->orderByDesc('calls')
            ->limit(5)
            ->get()
            ->map(static fn ($row) => [
                'consumer' => $row->consumer,
                'calls' => (int) $row->calls,
                'tokens' => (int) $row->tokens,
            ])
            ->all();

        // 最近失败调用，便于快速定位配置问题
        $recentErrors = Log::where('status', Log::STATUS_FAILED)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(static fn (Log $log) => [
                'id' => $log->id,
                'model_key' => $log->model_key,
                'consumer' => $log->consumer,
                'error_type' => $log->error_type,
                'error_message' => mb_substr((string) $log->error_message, 0, 120),
                'create_time' => $log->create_time?->format('Y-m-d H:i:s'),
            ])
            ->all();

        return response()->json(ApiResponse::success([
            'enabled' => $this->settings->enabled(),
            'providers' => ['total' => $providers, 'enabled' => $enabledProviders],
            'models' => ['total' => $models, 'enabled' => $enabledModels, 'by_type' => $byType],
            'defaults' => $defaults,
            'recent' => [
                'calls' => $calls,
                'failed' => $failed,
                'success_rate' => $finished > 0 ? round(($finished - $failed) / $finished * 100, 2) : 0,
                'tokens' => $tokens,
                'cost' => round($cost, 4),
            ],
            'top_consumers' => $topConsumers,
            'recent_errors' => $recentErrors,
            // 引导项：配置缺什么就提示什么
            'checklist' => $this->checklist($providers, $enabledModels, $byType, $defaults),
        ]));
    }

    /**
     * 配置完整性检查
     */
    protected function checklist(int $providers, int $enabledModels, array $byType, array $defaults): array
    {
        $items = [];

        $items[] = [
            'key' => 'provider',
            'label' => '添加至少一个供应商',
            'done' => $providers > 0,
            'hint' => '在「供应商」中添加你使用的 AI 服务，填好地址与密钥',
            'url' => '/admin/cmspro/aibase/providers',
        ];

        $items[] = [
            'key' => 'model',
            'label' => '添加至少一个语言模型',
            'done' => ($byType[Model::TYPE_LANGUAGE] ?? 0) > 0,
            'hint' => '在「模型管理」中添加对话模型，其他应用才能调用 AI',
            'url' => '/admin/cmspro/aibase/models',
        ];

        $items[] = [
            'key' => 'default',
            'label' => '设置默认语言模型',
            'done' => ! empty($defaults[Model::TYPE_LANGUAGE]['model_id']),
            'hint' => '设置默认模型后，业务应用无需指定模型名即可调用',
            'url' => '/admin/cmspro/aibase/defaults',
        ];

        $items[] = [
            'key' => 'verify',
            'label' => '在测试工作台验证一次调用',
            'done' => Log::where('status', Log::STATUS_SUCCESS)->exists(),
            'hint' => '用测试工作台发一次对话，确认密钥与模型都可用',
            'url' => '/admin/cmspro/aibase/workbench',
        ];

        return $items;
    }
}