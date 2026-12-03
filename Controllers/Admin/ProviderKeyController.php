<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Services\KeyScheduler;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 供应商多 KEY 管理
 *
 * 一个页面（弹窗）+ 一组 JSON 接口。列表里直接暴露冷却状态与失败次数，
 * 因为「为什么某个 KEY 一直没被用上」是多 KEY 场景最常见的疑问。
 */
class ProviderKeyController extends BaseController
{
    public function __construct(protected KeyScheduler $scheduler)
    {
    }

    /**
     * KEY 管理弹窗页
     */
    public function index(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        $providerId = (int) $request->query('provider_id', 0);
        $provider = Provider::find($providerId);

        if ($provider === null) {
            return $this->denyPage('供应商不存在');
        }

        return view('cmspro.aibase::Admin.provider-keys.index', [
            'provider' => $provider,
            'policy' => $this->scheduler->policyFor($provider),
        ]);
    }

    /**
     * 新增/编辑表单页
     */
    public function form(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyPage('无权限操作此功能');
        }

        $id = (int) $request->query('id', 0);
        $providerId = (int) $request->query('provider_id', 0);

        $key = null;

        if ($id > 0) {
            $key = ProviderKey::find($id);

            if ($key === null) {
                return $this->denyPage('密钥不存在');
            }

            $providerId = (int) $key->provider_id;
        }

        $provider = Provider::find($providerId);

        if ($provider === null) {
            return $this->denyPage('供应商不存在');
        }

        return view('cmspro.aibase::Admin.provider-keys.form', [
            'id' => $id,
            'provider' => $provider,
            'key' => $key,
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

        $providerId = (int) $request->query('provider_id', 0);

        if ($providerId <= 0) {
            return response()->json(ApiResponse::error(40001, '缺少供应商 ID'));
        }

        $query = ProviderKey::where('provider_id', $providerId);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where('name', 'like', '%' . $keyword . '%');
        }

        $status = $request->query('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        $perPage = max(1, min(100, (int) ($request->query('per_page') ?: $request->query('limit', 15))));
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->orderByDesc('weight')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(fn (ProviderKey $key) => [
            'id' => $key->id,
            'name' => $key->name,
            // 明文密钥：密钥池页面本身就是给管理员核对与排障用的，
            // 脱敏后还得进编辑页才能看到真值，反而增加误操作。
            // 该接口受 provider.manage 权限保护，与详情接口同级别。
            'api_key' => $key->api_key,
            'api_key_masked' => $key->api_key_masked,
            'weight' => $key->weight,
            'status' => $key->status,
            'fail_count' => $key->fail_count,
            'cooling' => $key->isCooling(),
            'cold_until' => $key->cold_until?->format('Y-m-d H:i:s'),
            'last_error' => $key->last_error,
            'last_used_at' => $key->last_used_at?->format('Y-m-d H:i:s'),
            'create_time' => $key->create_time?->format('Y-m-d H:i:s'),
        ])->all();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $items,
            'count' => $paginator->total(),
        ]);
    }

    /**
     * 详情（编辑回显，含明文密钥）
     *
     * 与供应商详情一致：编辑要能核对完整密钥，脱敏值复制出来不可用。
     */
    public function show($id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $key = ProviderKey::find((int) $id);

        if ($key === null) {
            return response()->json(ApiResponse::error(40401, '密钥不存在'));
        }

        return response()->json(ApiResponse::success([
            'id' => $key->id,
            'provider_id' => $key->provider_id,
            'api_key' => $key->api_key,
            'name' => $key->name,
            'weight' => $key->weight,
            'status' => $key->status,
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

        $validated = $this->validatePayload($request, true);

        $provider = Provider::find($validated['provider_id']);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $key = ProviderKey::create($validated);

        $this->flush();

        return response()->json(ApiResponse::success(['id' => $key->id], '密钥已添加'));
    }

    /**
     * 批量导入密钥（TXT，每行「名称,Key」）
     *
     * 兼容 CmsproKylinidproxy「导出KEY」的 TXT 文件格式：
     * 每行「账号名称,Token API Key」，逗号分隔；名称可能含逗号，
     * 故按「最后一个逗号」切分（sk-xxx Key 本身不含逗号）。
     * 已存在的密钥（同 provider 下 api_key 重复）自动跳过，不覆盖。
     */
    public function importKeys(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $providerId = (int) $request->input('provider_id', 0);
        $provider = Provider::find($providerId);

        if ($provider === null) {
            return response()->json(ApiResponse::error(40401, '供应商不存在'));
        }

        $content = (string) $request->input('content', '');

        if (trim($content) === '') {
            return response()->json(ApiResponse::error(40001, '导入内容为空，请选择 TXT 文件或粘贴内容'));
        }

        // 防御超长内容：单次导入按 5000 行、每行最长 2000 字符估算上限
        if (mb_strlen($content) > 200000) {
            return response()->json(ApiResponse::error(40001, '导入内容过长，请分批导入'));
        }

        // 去掉 UTF-8 BOM 并统一换行符后逐行解析
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', $content);

        // 同 provider 下已存在的明文密钥集合（属性访问自动解密），用于跳过重复
        $existingKeys = ProviderKey::where('provider_id', $providerId)
            ->pluck('api_key')
            ->flip()
            ->all();

        $imported = 0;
        $skipped = 0;
        $invalid = 0;

        DB::transaction(function () use ($lines, $providerId, &$existingKeys, &$imported, &$skipped, &$invalid) {
            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '' || $line === ',') {
                    continue;
                }

                // 按「最后一个逗号」切分：名称含逗号不影响 Key 提取
                $pos = strrpos($line, ',');
                if ($pos === false) {
                    $invalid++;
                    continue;
                }

                $name = trim(mb_substr(substr($line, 0, $pos), 0, 100));
                $apiKey = trim(substr($line, $pos + 1));

                if ($apiKey === '') {
                    $invalid++;
                    continue;
                }

                if (isset($existingKeys[$apiKey])) {
                    $skipped++;
                    continue;
                }

                ProviderKey::create([
                    'provider_id' => $providerId,
                    'api_key' => $apiKey,
                    'name' => $name,
                    'weight' => 1,
                    'status' => 1,
                ]);
                $existingKeys[$apiKey] = true;
                $imported++;
            }
        });

        // 日志只记数量，不落密钥明文
        Log::info('Aibase 批量导入供应商密钥', [
            'admin_id' => auth('admin')->id(),
            'provider_id' => $providerId,
            'imported' => $imported,
            'skipped' => $skipped,
            'invalid' => $invalid,
        ]);

        $this->flush();

        return response()->json(ApiResponse::success(
            ['imported' => $imported, 'skipped' => $skipped, 'invalid' => $invalid],
            "导入完成：新增 {$imported} 把，跳过已存在 {$skipped} 把，无效行 {$invalid} 行"
        ));
    }

    /**
     * 更新
     */
    public function update(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $key = ProviderKey::find((int) $id);

        if ($key === null) {
            return response()->json(ApiResponse::error(40401, '密钥不存在'));
        }

        $validated = $this->validatePayload($request, false);

        // 未填密钥 = 不修改，避免编辑其他字段时把密钥清空
        if (($validated['api_key'] ?? '') === '') {
            unset($validated['api_key']);
        }

        unset($validated['provider_id']);

        $key->fill($validated)->save();

        $this->flush();

        return response()->json(ApiResponse::success(['id' => $key->id], '密钥已更新'));
    }

    /**
     * 删除
     */
    public function destroy($id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $key = ProviderKey::find((int) $id);

        if ($key === null) {
            return response()->json(ApiResponse::error(40401, '密钥不存在'));
        }

        $key->delete();

        $this->flush();

        return response()->json(ApiResponse::success(null, '密钥已删除'));
    }

    /**
     * 启用/禁用
     */
    public function updateStatus(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $key = ProviderKey::find((int) $id);

        if ($key === null) {
            return response()->json(ApiResponse::error(40401, '密钥不存在'));
        }

        $key->status = (int) $request->input('status', 0) === 1 ? 1 : 0;
        $key->save();

        $this->flush();

        return response()->json(ApiResponse::success(
            ['status' => $key->status],
            $key->status === 1 ? '已启用' : '已禁用'
        ));
    }

    /**
     * 解除冷却
     *
     * 上游恢复后不必等冷却自然到期；也用于管理员确认「这把密钥其实没问题」。
     */
    public function resetCooldown($id)
    {
        if (! $this->hasPermission('cmspro.aibase.provider.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $key = ProviderKey::find((int) $id);

        if ($key === null) {
            return response()->json(ApiResponse::error(40401, '密钥不存在'));
        }

        $key->forceFill([
            'cold_until' => null,
            'fail_count' => 0,
            'last_error' => null,
        ])->save();

        return response()->json(ApiResponse::success(null, '已解除冷却'));
    }

    protected function validatePayload(Request $request, bool $requireKey): array
    {
        $rules = [
            'api_key' => ($requireKey ? 'required' : 'nullable') . '|string|max:2000',
            'name' => 'nullable|string|max:100',
            'weight' => 'nullable|integer|min:1|max:10000',
            'status' => 'nullable|integer|in:0,1',
        ];

        if ($requireKey) {
            $rules['provider_id'] = 'required|integer|min:1';
        }

        $validated = $request->validate($rules, [
            'api_key.required' => '请填写 API Key',
            'provider_id.required' => '缺少供应商 ID',
        ]);

        $validated['weight'] = (int) ($validated['weight'] ?? 1);
        $validated['status'] = (int) ($validated['status'] ?? 1);

        return $validated;
    }

    /**
     * 密钥变动后清设置缓存
     *
     * 供应商的 has_key / 列表展示依赖设置缓存与模型解析缓存，
     * 不清会让列表页停留在「未配置」直到缓存过期。
     */
    protected function flush(): void
    {
        Cache::forget('cmspro_aibase_settings');

        try {
            app(\App\Apps\CmsproAibase\Services\ModelResolver::class)->flush();
        } catch (\Throwable $e) {
            // 解析器尚未装配时忽略
        }
    }
}