<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\Provider;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 多 KEY 调度策略管理
 *
 * 页面弹窗形式打开（列表 + 增删改），不占左侧菜单：策略只在多 KEY
 * 场景有用，单独开一页会让只用单密钥的管理员多一份困惑。
 */
class PolicyController extends BaseController
{
    /**
     * 策略管理弹窗页
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.policies.index');
    }

    /**
     * 策略列表
     */
    public function list(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $query = Policy::query();

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->orWhere('remark', 'like', '%' . $keyword . '%');
            });
        }

        $perPage = max(1, min(100, (int) ($request->query('per_page') ?: $request->query('limit', 15))));
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->orderBy('sort')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);

        // 统计每条策略被多少供应商引用：删除前能看出影响面
        $policyIds = $paginator->pluck('id')->all();
        $usedCounts = empty($policyIds)
            ? []
            : Provider::whereIn('key_policy_id', $policyIds)
                ->selectRaw('key_policy_id, count(*) as total')
                ->groupBy('key_policy_id')
                ->pluck('total', 'key_policy_id')
                ->all();

        $items = $paginator->getCollection()->map(fn (Policy $policy) => [
            'id' => $policy->id,
            'name' => $policy->name,
            'algorithm' => $policy->algorithm,
            'algorithm_label' => $policy->algorithmLabel(),
            'switch_on_fail' => $policy->switch_on_fail,
            'cooldown_seconds' => $policy->cooldown_seconds,
            'status' => $policy->status,
            'sort' => $policy->sort,
            'remark' => $policy->remark,
            'used_count' => (int) ($usedCounts[$policy->id] ?? 0),
            'create_time' => $policy->create_time?->format('Y-m-d H:i:s'),
        ])->all();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $items,
            'count' => $paginator->total(),
        ]);
    }

    /**
     * 策略详情（编辑回显）
     */
    public function show($id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $policy = Policy::find((int) $id);

        if ($policy === null) {
            return response()->json(ApiResponse::error(40401, '策略不存在'));
        }

        return response()->json(ApiResponse::success($this->toArray($policy)));
    }

    /**
     * 新增策略
     */
    public function store(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $validated = $this->validatePayload($request);

        $policy = Policy::create($validated);

        return response()->json(ApiResponse::success(['id' => $policy->id], '策略已创建'));
    }

    /**
     * 更新策略
     */
    public function update(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $policy = Policy::find((int) $id);

        if ($policy === null) {
            return response()->json(ApiResponse::error(40401, '策略不存在'));
        }

        $policy->fill($this->validatePayload($request, (int) $id))->save();

        return response()->json(ApiResponse::success(['id' => $policy->id], '策略已更新'));
    }

    /**
     * 删除策略
     *
     * 仍有供应商在用时拒绝删除：否则这些供应商会静默退回内置默认策略，
     * 调度行为在管理员不知情的情况下改变。
     */
    public function destroy($id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $policy = Policy::find((int) $id);

        if ($policy === null) {
            return response()->json(ApiResponse::error(40401, '策略不存在'));
        }

        $used = Provider::where('key_policy_id', $policy->id)->count();

        if ($used > 0) {
            return response()->json(ApiResponse::error(
                40001,
                "该策略正被 {$used} 家供应商使用，请先在供应商表单中改用其他策略"
            ));
        }

        $policy->delete();

        return response()->json(ApiResponse::success(null, '策略已删除'));
    }

    /**
     * 启用/禁用
     */
    public function updateStatus(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $policy = Policy::find((int) $id);

        if ($policy === null) {
            return response()->json(ApiResponse::error(40401, '策略不存在'));
        }

        $policy->status = (int) $request->input('status', 0) === 1 ? 1 : 0;
        $policy->save();

        return response()->json(ApiResponse::success(
            ['status' => $policy->status],
            $policy->status === 1 ? '已启用' : '已禁用'
        ));
    }

    /**
     * 下拉选项（供应商表单选策略用）
     *
     * 只返回启用中的策略：禁用中的策略对新建调用无意义，列出来只会选错。
     */
    public function options()
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $items = Policy::where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'algorithm'])
            ->map(fn (Policy $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'algorithm_label' => $p->algorithmLabel(),
            ])
            ->all();

        return response()->json(ApiResponse::success($items));
    }

    protected function toArray(Policy $policy): array
    {
        return [
            'id' => $policy->id,
            'name' => $policy->name,
            'algorithm' => $policy->algorithm,
            'switch_on_fail' => $policy->switch_on_fail,
            'cooldown_seconds' => $policy->cooldown_seconds,
            'status' => $policy->status,
            'sort' => $policy->sort,
            'remark' => $policy->remark,
        ];
    }

    protected function validatePayload(Request $request, int $ignoreId = 0): array
    {
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                // 同名策略在表单下拉里无法区分，直接禁止
                Rule::unique('app_cmspro_aibase_policies', 'name')->ignore($ignoreId),
            ],
            'algorithm' => ['required', 'string', Rule::in(array_keys(Policy::ALGORITHMS))],
            'switch_on_fail' => 'nullable|integer|in:0,1',
            'cooldown_seconds' => 'nullable|integer|min:0|max:86400',
            'status' => 'nullable|integer|in:0,1',
            'sort' => 'nullable|integer|min:0|max:9999',
            'remark' => 'nullable|string|max:255',
        ], [
            'name.required' => '请填写策略名称',
            'name.unique' => '已存在同名策略',
            'algorithm.required' => '请选择调度算法',
            'algorithm.in' => '不支持的调度算法',
        ]);

        $validated['switch_on_fail'] = (int) ($validated['switch_on_fail'] ?? 1);
        $validated['cooldown_seconds'] = (int) ($validated['cooldown_seconds'] ?? 60);
        $validated['status'] = (int) ($validated['status'] ?? 1);
        $validated['sort'] = (int) ($validated['sort'] ?? 0);

        return $validated;
    }
}