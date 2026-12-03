<?php

namespace App\Apps\CmsproAibase\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 远程目录更新的进度跟踪
 *
 * 为什么需要它：
 * models.dev 的 api.json 是 6.5 MB、单次 GET。同步请求期间前端拿不到任何反馈，
 * 管理员只看到按钮转圈 60 秒，无法判断是在下载、在解析，还是已经卡死。
 *
 * 为什么不做 Range 断点续传：
 * 实测 models.dev 响应既无 Accept-Ranges 也无 Content-Length（Cloudflare 代理
 * 且响应被压缩），Range 请求返回 200 全量而非 206。setup.php 那套「前端循环
 * 驱动 2MB 分片 + 断点续传」依赖服务端支持 Range，在这里行不通。
 *
 * 因此改为阶段式进度：把一次长任务拆成可观测的几个阶段，前端轮询读取。
 * 下载阶段用 cURL 的进度回调上报真实字节数，不是估算值。
 */
class CatalogProgress
{
    /** 进度缓存键 */
    protected const KEY = 'cmspro_aibase_catalog_progress';

    /** 进度有效期：任务结束后保留 5 分钟，便于前端取到终态 */
    protected const TTL = 300;

    /** 阶段定义：key => [显示名, 该阶段在整体进度中的权重] */
    public const STAGES = [
        'prepare' => ['准备中', 2],
        'download' => ['下载目录数据', 78],
        'validate' => ['校验数据', 8],
        'snapshot' => ['写入本地快照', 6],
        'index' => ['构建索引', 6],
        'done' => ['完成', 0],
    ];

    /**
     * 开始一次任务
     */
    public static function start(): void
    {
        self::write([
            'status' => 'running',
            'stage' => 'prepare',
            'stage_label' => self::STAGES['prepare'][0],
            'percent' => 0,
            'downloaded' => 0,
            'total' => 0,
            'message' => '正在准备…',
            'started_at' => date('Y-m-d H:i:s'),
            'finished_at' => null,
            'result' => null,
            'error' => null,
        ]);
    }

    /**
     * 更新阶段
     *
     * @param string $stage   STAGES 中的键
     * @param int    $percent 该阶段内部进度 0-100，用于阶段内插值
     * @param array  $extra   额外字段（downloaded/total/message）
     */
    public static function stage(string $stage, int $percent = 0, array $extra = []): void
    {
        $data = self::read() ?? [];

        if (($data['status'] ?? '') !== 'running') {
            // 任务已被取消或不存在，不再覆盖终态
            return;
        }

        $data['stage'] = $stage;
        $data['stage_label'] = self::STAGES[$stage][0] ?? $stage;
        $data['percent'] = self::overallPercent($stage, $percent);
        $data['message'] = $extra['message'] ?? $data['stage_label'];

        if (isset($extra['downloaded'])) {
            $data['downloaded'] = (int) $extra['downloaded'];
        }
        if (isset($extra['total'])) {
            $data['total'] = (int) $extra['total'];
        }

        self::write($data);
    }

    /**
     * 标记完成
     */
    public static function finish(array $result): void
    {
        $data = self::read() ?? [];

        $data['status'] = 'done';
        $data['stage'] = 'done';
        $data['stage_label'] = self::STAGES['done'][0];
        $data['percent'] = 100;
        $data['message'] = $result['message'] ?? '更新完成';
        $data['finished_at'] = date('Y-m-d H:i:s');
        $data['result'] = [
            'providers' => $result['providers'] ?? 0,
            'models' => $result['models'] ?? 0,
            'size_kb' => $result['size_kb'] ?? 0,
            'from' => $result['from'] ?? '',
        ];

        self::write($data);
    }

    /**
     * 标记失败
     */
    public static function fail(string $message): void
    {
        $data = self::read() ?? [];

        $data['status'] = 'error';
        $data['message'] = $message;
        $data['error'] = $message;
        $data['finished_at'] = date('Y-m-d H:i:s');

        self::write($data);
    }

    /**
     * 读取当前进度
     */
    public static function read(): ?array
    {
        $data = Cache::get(self::KEY);

        return is_array($data) ? $data : null;
    }

    /**
     * 清空进度
     */
    public static function clear(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * 是否已有任务在跑
     *
     * 防止管理员连点「手动更新」并发起多个 6.5MB 下载。
     */
    public static function running(): bool
    {
        $data = self::read();

        if (($data['status'] ?? '') !== 'running') {
            return false;
        }

        // 超时保护：任务异常中断（进程被杀）会留下永远 running 的记录，
        // 超过 3 分钟未更新视为失效，允许重新发起
        $started = strtotime((string) ($data['started_at'] ?? ''));

        return $started > 0 && (time() - $started) < 180;
    }

    /**
     * 计算整体百分比
     *
     * 各阶段按权重累加，阶段内按传入的 percent 插值——这样进度条是连续的，
     * 不会在阶段切换时突然跳一大格。
     */
    protected static function overallPercent(string $stage, int $inner): int
    {
        if ($stage === 'done') {
            return 100;
        }

        $acc = 0;

        foreach (self::STAGES as $key => [$label, $weight]) {
            if ($key === $stage) {
                return min(99, (int) round($acc + $weight * (max(0, min(100, $inner)) / 100)));
            }

            $acc += $weight;
        }

        return min(99, (int) round($acc));
    }

    protected static function write(array $data): void
    {
        Cache::put(self::KEY, $data, self::TTL);
    }
}