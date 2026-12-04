<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Models\Log;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\MediaArtifactStore;
use App\Apps\CmsproAibase\Support\AiException;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 用量统计与调用日志
 *
 * 维度：调用次数、token、费用、耗时、成功率，可按时间 / 调用方 / 供应商 / 模型分组。
 * 「按调用方」是基座最核心的观测视角——谁在用 AI、用了多少，一目了然。
 */
class UsageController extends BaseController
{
    public function __construct(protected AiManager $ai)
    {
    }

    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.usage.view')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.usage.index');
    }

    public function logs()
    {
        if (! $this->hasPermission('cmspro.aibase.log.view')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.logs.index', [
            'operations' => [
                'chat' => '对话',
                'stream' => '流式对话',
                'json' => '结构化输出',
                'tools' => '工具调用',
                'embed' => '向量化',
                'rerank' => '重排',
                'image' => '图像生成',
                'video' => '视频生成',
                'audio' => '语音合成',
            ],
        ]);
    }

    /**
     * 汇总指标
     */
    public function summary(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.usage.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        [$start, $end] = $this->range($request);

        $base = Log::whereBetween('create_time', [$start, $end]);

        $total = (clone $base)->count();
        $success = (clone $base)->where('status', Log::STATUS_SUCCESS)->count();
        // 处理中：异步任务（视频等）已提交上游仍在进行，既非成功也非失败
        $processing = (clone $base)->where('status', Log::STATUS_PROCESSING)->count();
        $failed = $total - $success - $processing;

        $sums = (clone $base)->selectRaw(
            'COALESCE(SUM(prompt_tokens),0) as prompt_tokens,
             COALESCE(SUM(completion_tokens),0) as completion_tokens,
             COALESCE(SUM(total_tokens),0) as total_tokens,
             COALESCE(SUM(cost),0) as cost,
             COALESCE(AVG(duration_ms),0) as avg_duration'
        )->first();

        return response()->json(ApiResponse::success([
            'total' => $total,
            'success' => $success,
            'processing' => $processing,
            'failed' => $failed,
            // 成功率按已完结调用计算：处理中的调用不拉低成功率
            'success_rate' => ($success + $processing) > 0
                ? round($success / ($success + $processing) * 100, 2)
                : 0,
            'prompt_tokens' => (int) ($sums->prompt_tokens ?? 0),
            'completion_tokens' => (int) ($sums->completion_tokens ?? 0),
            'total_tokens' => (int) ($sums->total_tokens ?? 0),
            'cost' => round((float) ($sums->cost ?? 0), 4),
            'avg_duration_ms' => (int) round((float) ($sums->avg_duration ?? 0)),
        ]));
    }

    /**
     * 按日趋势
     */
    public function trend(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.usage.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        [$start, $end] = $this->range($request, 30);

        $rows = Log::whereBetween('create_time', [$start, $end])
            ->selectRaw("DATE(create_time) as day,
                COUNT(*) as calls,
                COALESCE(SUM(total_tokens),0) as tokens,
                COALESCE(SUM(cost),0) as cost,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as success")
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return response()->json(ApiResponse::success([
            'days' => $rows->pluck('day')->all(),
            'calls' => $rows->pluck('calls')->map(fn ($v) => (int) $v)->all(),
            'tokens' => $rows->pluck('tokens')->map(fn ($v) => (int) $v)->all(),
            'cost' => $rows->pluck('cost')->map(fn ($v) => round((float) $v, 4))->all(),
        ]));
    }

    /**
     * 按调用方 / 供应商 / 模型分组
     */
    public function breakdown(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.usage.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $dimension = (string) $request->query('dimension', 'consumer');
        $valid = ['consumer', 'provider', 'model', 'operation'];
        $dimension = in_array($dimension, $valid, true) ? $dimension : 'consumer';

        [$start, $end] = $this->range($request);

        $column = match ($dimension) {
            'provider' => 'provider_name',
            'model' => 'model_key',
            'operation' => 'operation',
            default => 'consumer',
        };

        $rows = Log::whereBetween('create_time', [$start, $end])
            ->selectRaw("{$column} as name,
                COUNT(*) as calls,
                COALESCE(SUM(total_tokens),0) as tokens,
                COALESCE(SUM(cost),0) as cost,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as success,
                SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) as processing,
                COALESCE(AVG(duration_ms),0) as avg_duration")
            ->groupBy($column)
            ->orderByDesc('calls')
            ->limit(50)
            ->get();

        $items = $rows->map(function ($row) use ($dimension) {
            $name = (string) ($row->name ?? '');
            $calls = (int) $row->calls;
            $success = (int) $row->success;
            $processing = (int) $row->processing;

            // 调用方为空时标注「系统/未知」，否则表格出现空行难以理解
            if ($name === '') {
                $name = $dimension === 'consumer' ? '（未识别调用方）'
                    : ($dimension === 'operation' ? '（未知操作）' : '（未知）');
            }

            return [
                'name' => $name,
                'calls' => $calls,
                'success' => $success,
                'processing' => $processing,
                // 处理中既非成功也非失败，成功率按已完结调用计算
                'failed' => $calls - $success - $processing,
                'success_rate' => ($success + $processing) > 0
                    ? round($success / ($success + $processing) * 100, 2)
                    : 0,
                'tokens' => (int) $row->tokens,
                'cost' => round((float) $row->cost, 4),
                'avg_duration_ms' => (int) round((float) $row->avg_duration),
            ];
        })->all();

        return response()->json(ApiResponse::success(['dimension' => $dimension, 'items' => $items]));
    }

    /**
     * 调用日志列表
     */
    public function logList(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.log.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $query = Log::query();

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('model_key', 'like', '%' . $keyword . '%')
                    ->orWhere('consumer', 'like', '%' . $keyword . '%')
                    ->orWhere('scene', 'like', '%' . $keyword . '%')
                    ->orWhere('error_message', 'like', '%' . $keyword . '%');
            });
        }

        foreach (['consumer', 'operation'] as $field) {
            $value = (string) $request->query($field, '');
            if ($value !== '') {
                $query->where($field, $value);
            }
        }

        $status = $request->query('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', (int) $status);
        }

        $modelId = (int) $request->query('model_id', 0);
        if ($modelId > 0) {
            $query->where('model_id', $modelId);
        }

        [$start, $end] = $this->range($request);
        $query->whereBetween('create_time', [$start, $end]);

        $perPage = max(1, min(200, (int) ($request->query('per_page') ?: $request->query('limit', 20))));
        $page = max(1, (int) $request->query('page', 1));

        $paginator = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(static fn (Log $log) => [
            'id' => $log->id,
            'request_id' => $log->request_id,
            'consumer' => $log->consumer !== '' ? $log->consumer : '（未识别）',
            'scene' => $log->scene,
            'operation' => $log->operation,
            'provider_name' => $log->provider_name,
            'model_key' => $log->model_key,
            'prompt_tokens' => $log->prompt_tokens,
            'completion_tokens' => $log->completion_tokens,
            'total_tokens' => $log->total_tokens,
            'cost' => round((float) $log->cost, 6),
            'duration_ms' => $log->duration_ms,
            'attempts' => $log->attempts,
            'status' => $log->status,
            'error_type' => $log->error_type,
            'error_message' => $log->error_message,
            'http_status' => $log->http_status,
            'client_ip' => $log->client_ip,
            'create_time' => $log->create_time?->format('Y-m-d H:i:s'),
        ])->all();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $items,
            'count' => $paginator->total(),
        ]);
    }

    /**
     * 日志详情（含请求/响应正文，仅在开启记录时存在）
     */
    public function logDetail(Request $request, $id)
    {
        if (! $this->hasPermission('cmspro.aibase.log.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $log = Log::find((int) $id);

        if ($log === null) {
            return response()->json(ApiResponse::error(40401, '日志不存在'));
        }

        return response()->json(ApiResponse::success([
            'id' => $log->id,
            'request_id' => $log->request_id,
            'consumer' => $log->consumer,
            'scene' => $log->scene,
            'operation' => $log->operation,
            'provider_name' => $log->provider_name,
            'model_key' => $log->model_key,
            'usage' => [
                'prompt_tokens' => $log->prompt_tokens,
                'completion_tokens' => $log->completion_tokens,
                'total_tokens' => $log->total_tokens,
            ],
            'cost' => round((float) $log->cost, 6),
            'duration_ms' => $log->duration_ms,
            'attempts' => $log->attempts,
            'status' => $log->status,
            'error_type' => $log->error_type,
            'error_message' => $log->error_message,
            'http_status' => $log->http_status,
            'request_payload' => $log->request_payload,
            'response_payload' => $log->response_payload,
            'client_ip' => $log->client_ip,
            'create_time' => $log->create_time?->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * 回放生成结果工件（图像/视频/音频）
     *
     * 日志详情页的内嵌播放器/预览从该端点取文件；路径严格校验防目录穿越，
     * 文件读取失败按 404 返回 JSON（前端提示已清理）。
     */
    public function logArtifact(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.log.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $file = (string) $request->query('file', '');
        $artifact = MediaArtifactStore::default()->resolve($file);

        if ($artifact === null || ! is_readable($artifact['path'])) {
            return response()->json(ApiResponse::error(40401, '生成结果文件不存在或已被清理'), 404);
        }

        return response()->file($artifact['path'], ['Content-Type' => $artifact['mime']]);
    }

    /**
     * 补收「处理中」视频任务：反查上游任务状态
     *
     * 已完成 → 更新日志为成功并返回可播放结果；上游失败 → 日志改为失败；
     * 仍在进行 → 返回当前进度，日志保持处理中。
     */
    public function logCollect($id)
    {
        if (! $this->hasPermission('cmspro.aibase.log.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $log = Log::find((int) $id);

        if ($log === null) {
            return response()->json(ApiResponse::error(40401, '日志不存在或已被清理'), 404);
        }

        if ($log->status !== Log::STATUS_PROCESSING) {
            return response()->json(ApiResponse::error(40901, '该日志不是「处理中」状态，无需补收'), 400);
        }

        try {
            $data = $this->ai->collectVideoLog($log);
        } catch (AiException $e) {
            return response()->json(ApiResponse::error(50002, $e->getMessage()));
        }

        return response()->json(ApiResponse::success($data));
    }

    /**
     * 调用方下拉（日志筛选用）
     */
    public function consumers()
    {
        if (! $this->hasPermission('cmspro.aibase.usage.view')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $items = Log::where('consumer', '!=', '')
            ->select('consumer')
            ->distinct()
            ->orderBy('consumer')
            ->pluck('consumer')
            ->all();

        return response()->json(ApiResponse::success($items));
    }

    /**
     * 解析时间区间
     *
     * 支持 range 参数（如 "2026-12-01 ~ 2026-12-03"）或 start/end 独立参数，
     * 都缺省时按最近 N 天（默认 7 天）计算。
     */
    protected function range(Request $request, int $defaultDays = 7): array
    {
        $range = trim((string) $request->query('range', ''));

        if ($range !== '' && str_contains($range, '~')) {
            [$from, $to] = array_map('trim', explode('~', $range, 2));

            $start = $this->parseDate($from, now()->subDays($defaultDays)->startOfDay());
            $end = $this->parseDate($to, now()->endOfDay());

            return [$start->startOfDay(), $end->endOfDay()];
        }

        $startParam = (string) $request->query('start', '');
        $endParam = (string) $request->query('end', '');

        $start = $this->parseDate($startParam, now()->subDays($defaultDays)->startOfDay());
        $end = $this->parseDate($endParam, now()->endOfDay());

        return [$start->startOfDay(), $end->endOfDay()];
    }

    /**
     * 解析日期字符串，失败时返回兜底时间
     */
    protected function parseDate(string $value, \Carbon\Carbon $default): \Carbon\Carbon
    {
        if ($value === '') {
            return $default;
        }

        try {
            return \Carbon\Carbon::parse($value);
        } catch (\Throwable $e) {
            return $default;
        }
    }
}