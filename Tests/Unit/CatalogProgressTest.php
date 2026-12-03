<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Services\CatalogProgress;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use Illuminate\Support\Facades\Cache;

/**
 * 远程目录更新进度跟踪
 *
 * 背景：models.dev 的 api.json 是 6.5MB、单次 GET，且实测不支持 Range
 * （无 Accept-Ranges/Content-Length，Range 请求返回 200 全量而非 206），
 * 无法照搬 setup.php 的分片断点续传。改为阶段式进度 + 前端轮询。
 *
 * 这些用例锁的是「进度语义」而不是 UI：百分比单调递增、阶段可识别、
 * 终态明确，前端才不会显示倒退或永久停在某个值。
 */
class CatalogProgressTest extends AibaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('cmspro_aibase_catalog_progress');
    }

    public function test_开始后处于运行态(): void
    {
        CatalogProgress::start();

        $p = CatalogProgress::read();

        $this->assertSame('running', $p['status']);
        $this->assertSame('prepare', $p['stage']);
        $this->assertSame(0, $p['percent']);
        $this->assertNull($p['finished_at']);
        $this->assertTrue(CatalogProgress::running());
    }

    /**
     * 百分比必须随阶段单调递增，否则前端进度条会倒退
     */
    public function test_百分比随阶段单调递增(): void
    {
        CatalogProgress::start();

        $seen = [CatalogProgress::read()['percent']];

        foreach (['download', 'validate', 'snapshot', 'index'] as $stage) {
            foreach ([0, 30, 60, 100] as $inner) {
                CatalogProgress::stage($stage, $inner);
                $seen[] = CatalogProgress::read()['percent'];
            }
        }

        for ($i = 1; $i < count($seen); $i++) {
            $this->assertGreaterThanOrEqual(
                $seen[$i - 1],
                $seen[$i],
                '进度不得倒退：' . implode(' → ', $seen)
            );
        }

        // 运行中不应到 100%，100% 留给 done，否则前端会提前显示完成
        $this->assertLessThan(100, max($seen), '运行态不应触及 100%');
    }

    public function test_下载阶段带真实字节数(): void
    {
        CatalogProgress::start();

        CatalogProgress::stage('download', 45, [
            'downloaded' => 3400000,
            'total' => 6713922,
            'message' => '已下载 3.2 MB / 6.4 MB',
        ]);

        $p = CatalogProgress::read();

        $this->assertSame('download', $p['stage']);
        $this->assertSame('下载目录数据', $p['stage_label']);
        $this->assertSame(3400000, $p['downloaded']);
        $this->assertSame(6713922, $p['total']);
        $this->assertStringContainsString('3.2 MB', $p['message']);

        // 下载阶段占整体 78% 权重，45% 内部进度约等于整体 37%
        $this->assertGreaterThanOrEqual(35, $p['percent']);
        $this->assertLessThanOrEqual(45, $p['percent']);
    }

    public function test_完成置为100并带结果(): void
    {
        CatalogProgress::start();

        CatalogProgress::finish([
            'message' => '目录已更新：326 家供应商 / 9,812 个模型',
            'providers' => 326,
            'models' => 9812,
            'size_kb' => 6556,
            'from' => 'remote',
        ]);

        $p = CatalogProgress::read();

        $this->assertSame('done', $p['status']);
        $this->assertSame(100, $p['percent']);
        $this->assertNotNull($p['finished_at']);
        $this->assertSame(326, $p['result']['providers']);
        $this->assertSame(9812, $p['result']['models']);
        $this->assertFalse(CatalogProgress::running());
    }

    public function test_失败记录错误信息(): void
    {
        CatalogProgress::start();

        CatalogProgress::fail('无法获取目录：网络不可达且本地无快照');

        $p = CatalogProgress::read();

        $this->assertSame('error', $p['status']);
        $this->assertStringContainsString('网络不可达', $p['error']);
        $this->assertNotNull($p['finished_at']);
        $this->assertFalse(CatalogProgress::running());
    }

    /**
     * 任务已结束时，迟到的阶段上报不得覆盖终态
     *
     * 真实场景：下载完成、finish 已调用，但 cURL 的进度回调可能还在队列里
     * 补最后一次上报。若不拦，前端会看到「完成」又跳回「下载中」。
     */
    public function test_终态不被迟到的阶段上报覆盖(): void
    {
        CatalogProgress::start();
        CatalogProgress::finish(['message' => 'ok', 'providers' => 1, 'models' => 2]);

        CatalogProgress::stage('download', 50);

        $p = CatalogProgress::read();

        $this->assertSame('done', $p['status'], '终态不应被覆盖');
        $this->assertSame(100, $p['percent']);
    }

    /**
     * 异常中断的任务不应永久阻塞
     *
     * 进程被杀会留下永远 running 的记录，若不做过期判断，
     * 「手动更新」会被连点保护永久拒绝。
     */
    public function test_超时的运行态不再视为运行中(): void
    {
        CatalogProgress::start();

        // 手动把开始时间改到 5 分钟前，模拟异常中断
        $p = CatalogProgress::read();
        $p['started_at'] = date('Y-m-d H:i:s', time() - 300);
        Cache::put('cmspro_aibase_catalog_progress', $p, 300);

        $this->assertFalse(
            CatalogProgress::running(),
            '超过 3 分钟未更新的运行态应判定失效，否则无法重新发起'
        );
    }

    public function test_无任务时读取为null(): void
    {
        CatalogProgress::clear();

        $this->assertNull(CatalogProgress::read());
        $this->assertFalse(CatalogProgress::running());
    }
}