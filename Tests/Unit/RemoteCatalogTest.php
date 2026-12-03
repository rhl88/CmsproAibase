<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Services\RemoteCatalog;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Support\ModelCatalog;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use Illuminate\Support\Facades\File;

/**
 * 远程目录测试
 *
 * 核心验证两个容易出错的点：
 * 1. 供应商锁定——绝不做「按模型 ID 全局搜索并采信价格」
 * 2. 优先级——远程精确值必须能覆盖内置的泛化推测值
 *
 * 用固定的小样本快照，不依赖外网，保证测试稳定可重复。
 */
class RemoteCatalogTest extends AibaseTestCase
{
    protected string $snapshot;

    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        // 关键：测试必须用独立快照路径，绝不能写到真实生产快照
        // （真实踩过：用例把 6.4MB 的生产快照覆盖成 892 字节）
        $this->tempDir = storage_path('framework/testing/remote_catalog_' . uniqid());
        if (! File::isDirectory($this->tempDir)) {
            File::makeDirectory($this->tempDir, 0755, true);
        }

        $this->snapshot = $this->tempDir . '/models_dev.json';

        // 顺序：先指定路径，再写文件，最后清缓存
        $this->newCatalog()->setSnapshotPath($this->snapshot);

        File::put($this->snapshot, json_encode([
            'deepseek' => [
                'id' => 'deepseek',
                'name' => 'DeepSeek',
                'api' => 'https://api.deepseek.com',
                'models' => [
                    'deepseek-v4-flash' => [
                        'id' => 'deepseek-v4-flash',
                        'name' => 'DeepSeek V4 Flash',
                        'tool_call' => true,
                        'structured_output' => true,
                        'reasoning' => true,
                        'limit' => ['context' => 1048576, 'output' => 393216],
                        'cost' => ['input' => 0.15, 'output' => 0.6],
                        'modalities' => ['input' => ['text', 'image'], 'output' => ['text']],
                        'status' => 'active',
                    ],
                    // 与内置目录有精确条目冲突的模型，用于验证优先级
                    'gpt-4o' => [
                        'id' => 'gpt-4o',
                        'name' => 'GPT-4o (via reseller)',
                        'tool_call' => true,
                        'structured_output' => true,
                        'limit' => ['context' => 999, 'output' => 1],
                        'cost' => ['input' => 99, 'output' => 99],
                        'modalities' => ['input' => ['text'], 'output' => ['text']],
                    ],
                ],
            ],
            'relay-x' => [
                'id' => 'relay-x',
                'name' => 'Relay X',
                'api' => 'https://relay.example.com',
                'models' => [
                    // 同 ID 不同价，验证「全局匹配不采信价格」
                    'brand-new-model' => [
                        'id' => 'brand-new-model',
                        'name' => 'Brand New',
                        'tool_call' => false,
                        'limit' => ['context' => 200000, 'output' => 8000],
                        'cost' => ['input' => 50, 'output' => 150],
                        'modalities' => ['input' => ['text'], 'output' => ['text']],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));

        $this->newCatalog()->clear();
    }

    protected function tearDown(): void
    {
        // 清理本次用例的临时目录
        if (File::isDirectory($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    /**
     * 写入快照并让缓存失效
     *
     * 必须显式清缓存：setSnapshotPath 之后又改了文件内容，
     * 不清会让索引停留在旧内容上（测试里表现为「改了文件却没生效」）。
     */
    protected function writeSnapshot(string $content): void
    {
        File::put($this->snapshot, $content);
        $this->newCatalog()->clear();
    }


    /**
     * 每次返回全新实例
     *
     * RemoteCatalog 在容器里是单例，跨用例会残留 indexMemo/rawMemo，
     * 导致「换了快照路径却仍读到旧数据」。测试里统一用独立实例。
     */
    protected function newCatalog(): RemoteCatalog
    {
        $catalog = new RemoteCatalog();

        // 新实例必须同样指向测试快照，否则会去读真实生产快照，
        // 表现为「明明写了测试数据却查不到」
        $catalog->setSnapshotPath($this->snapshot);

        return $catalog;
    }

    protected function enableRemote(bool $enabled = true): void
    {
        \App\Models\ConfigItem::updateOrCreate(
            ['code' => SettingService::CONFIG_PREFIX . 'catalog_remote_enabled'],
            ['group_id' => 0, 'name' => '启用远程目录', 'type' => 'switch', 'value' => $enabled ? '1' : '0']
        );

        app(SettingService::class)->forget();
        $this->newCatalog()->clear();
    }

    protected function makeDsProvider(): Provider
    {
        return new Provider([
            'name' => 'DeepSeek 官方',
            'base_url' => 'https://api.deepseek.com/v1',
            'driver' => 'openai',
        ]);
    }

    protected function makeUnknownProvider(): Provider
    {
        return new Provider([
            'name' => '某中转站',
            'base_url' => 'https://my-relay.example.com/v1',
            'driver' => 'openai',
        ]);
    }

    /* ─────────── 开关 ─────────── */

    public function test_默认关闭(): void
    {
        $this->assertFalse($this->newCatalog()->enabled(), '远程目录必须默认关闭');
    }

    public function test_关闭时不查询远程(): void
    {
        $this->enableRemote(false);

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'brand-new-model');

        $this->assertSame('none', $result['source'], '关闭时不应触碰远程数据');
    }

    /* ─────────── 供应商映射 ─────────── */

    public function test_按接口域名映射供应商(): void
    {
        $this->enableRemote();

        $this->assertSame('deepseek', $this->newCatalog()->mapProvider($this->makeDsProvider()));
    }

    public function test_无法映射时返回null(): void
    {
        $this->enableRemote();

        $this->assertNull(
            $this->newCatalog()->mapProvider($this->makeUnknownProvider()),
            '未知域名不应瞎匹配，否则会把别家价格套到自己头上'
        );
    }

    public function test_备注可强制指定远程供应商(): void
    {
        $this->enableRemote();

        $provider = new Provider([
            'name' => '我的中转',
            'base_url' => 'https://my-relay.example.com/v1',
            'driver' => 'openai',
            'remark' => '内部中转，实际走 deepseek（modelsdev:deepseek）',
        ]);

        $this->assertSame('deepseek', $this->newCatalog()->mapProvider($provider), '备注中的 modelsdev: 应可覆盖自动映射');
    }

    /* ─────────── 置信度与价格 ─────────── */

    public function test_锁定供应商时走高置信度并采信价格(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'deepseek-v4-flash');

        $this->assertSame('remote', $result['source']);
        $this->assertSame('high', $result['confidence']);
        $this->assertSame(1048576, $result['context_window']);
        $this->assertNotNull($result['pricing'], '锁定供应商时应采信价格');
        $this->assertGreaterThan(0, $result['pricing']['input']);
    }

    public function test_价格按汇率换算为元每千token(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'deepseek-v4-flash');

        // 原价 0.15 USD/百万 token，汇率 7.3 → 0.15 * 7.3 / 1000 ≈ 0.001095 元/千
        $this->assertEqualsWithDelta(0.001095, $result['pricing']['input'], 0.000001);
        $this->assertEqualsWithDelta(0.00438, $result['pricing']['output'], 0.00001);
    }

    public function test_未锁定供应商时走低置信度且不采信价格(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeUnknownProvider(), 'brand-new-model');

        $this->assertSame('remote', $result['source']);
        $this->assertSame('low', $result['confidence'], '未锁定供应商只能是低置信度');
        $this->assertSame(200000, $result['context_window'], '上下文这类模型属性仍可采用');
        $this->assertNull($result['pricing'], '未锁定供应商时绝不能采信价格');
    }

    /* ─────────── 优先级 ─────────── */

    public function test_远程精确值覆盖内置泛化值(): void
    {
        $this->enableRemote();

        // 内置的 'deepseek' 是泛化条目，会把 v4-flash 误标为 65536
        $builtin = ModelCatalog::guessSpecs('deepseek-v4-flash');
        $this->assertTrue($builtin['generic'], '前提：内置只命中泛化条目');

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'deepseek-v4-flash');

        $this->assertSame(1048576, $result['context_window'], '远程精确值应覆盖内置泛化推测值');
        $this->assertNotSame($builtin['context_window'], $result['context_window']);
    }

    public function test_内置精确条目优先于远程(): void
    {
        $this->enableRemote();

        // 快照里的 gpt-4o 是「渠道转售」数据（ctx=999），内置是人工核对过的 128000
        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'gpt-4o');

        $this->assertSame('builtin', $result['source'], '内置精确条目应胜出');
        $this->assertSame(128000, $result['context_window']);
    }

    public function test_未收录时返回none(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'totally-unknown-model-xyz');

        $this->assertSame('none', $result['source']);
        $this->assertSame(0, $result['context_window']);
        $this->assertNull($result['pricing']);
    }

    /* ─────────── 能力 ─────────── */

    public function test_远程能力标记被正确解析(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'deepseek-v4-flash');

        $this->assertTrue($result['abilities']['tools'], 'tool_call=true 应映射为 tools');
        $this->assertTrue($result['abilities']['json'], 'structured_output=true 应映射为 json');
        $this->assertTrue($result['abilities']['reasoning']);
        $this->assertTrue($result['abilities']['vision'], 'modalities 含 image 应映射为 vision');
    }

    public function test_能力取并集不降低已有判断(): void
    {
        $this->enableRemote();

        $result = $this->newCatalog()->enrich($this->makeDsProvider(), 'deepseek-v4-flash');
        $builtin = ModelCatalog::guessAbilities('deepseek-v4-flash');

        foreach ($builtin as $key => $value) {
            if ($value === true) {
                $this->assertTrue($result['abilities'][$key] ?? false, "内置标记的支持能力 {$key} 不应被远程抹掉");
            }
        }
    }

    /* ─────────── 数据健壮性 ─────────── */

    public function test_坏数据不会被当作有效目录(): void
    {
        $this->writeSnapshot('这不是 JSON');

        $this->assertNull(
            $this->newCatalog()->lookup($this->makeDsProvider(), 'deepseek-v4-flash'),
            '非法 JSON 应视为无数据，而不是崩溃'
        );
    }

    public function test_残缺数据被拒绝(): void
    {
        // 直接验证「数据量校验」这一判定逻辑本身：
        // 2 家供应商 / 3 个模型远低于正常规模，必须被识别为残缺
        $reflection = new \ReflectionClass(RemoteCatalog::class);
        $method = $reflection->getMethod('validate');
        $method->setAccessible(true);

        $tiny = json_encode([
            'a' => ['models' => ['m1' => []]],
            'b' => ['models' => ['m2' => [], 'm3' => []]],
        ]);

        [$ok, $providers, $models, $message] = $method->invoke($this->newCatalog(), $tiny);

        $this->assertFalse($ok, '残缺数据必须被拒绝');
        $this->assertSame(2, $providers);
        $this->assertSame(3, $models);
        $this->assertStringContainsString('残缺', $message);
    }

    public function test_合法数据通过校验(): void
    {
        $reflection = new \ReflectionClass(RemoteCatalog::class);
        $method = $reflection->getMethod('validate');
        $method->setAccessible(true);

        // 造一份规模达标的数据
        $providers = [];
        for ($i = 0; $i < 15; $i++) {
            $models = [];
            for ($j = 0; $j < 10; $j++) {
                $models['model-' . $i . '-' . $j] = ['id' => 'x'];
            }
            $providers['provider-' . $i] = ['models' => $models];
        }

        [$ok, $count, $modelCount] = $method->invoke(
            $this->newCatalog(),
            json_encode($providers)
        );

        $this->assertTrue($ok);
        $this->assertSame(15, $count);
        $this->assertSame(150, $modelCount);
    }

    public function test_非法JSON被拒绝(): void
    {
        $reflection = new \ReflectionClass(RemoteCatalog::class);
        $method = $reflection->getMethod('validate');
        $method->setAccessible(true);

        [$ok, , , $message] = $method->invoke($this->newCatalog(), '这不是JSON');

        $this->assertFalse($ok);
        $this->assertStringContainsString('格式异常', $message);
    }

    public function test_残缺快照不会被采信为有效缓存(): void
    {
        // 快照只有 2 家供应商 / 3 个模型，远低于正常规模
        $this->newCatalog()->clear();

        // 允许快照回退，但数据量校验应把它拦下
        $result = $this->newCatalog()->refresh(true, true);

        if ($result['from'] === 'snapshot') {
            $this->assertFalse($result['ok'], '残缺快照应被识别并拒绝');
        } else {
            // 环境可联网时走远程，此用例不适用
            $this->assertTrue($result['from'] === 'remote' && $result['ok']);
        }
    }

    public function test_统计信息可展示(): void
    {
        $this->enableRemote();

        $stats = $this->newCatalog()->stats();

        $this->assertTrue($stats['enabled']);
        $this->assertTrue($stats['snapshot_exists']);
        $this->assertGreaterThan(0, $stats['snapshot_kb']);
        $this->assertGreaterThan(0, $stats['builtin_size']);
    }

    /**
     * 缓存丢失但快照还在时，不能报告「已加载」
     *
     * 线上真实表现：设置页显示「已加载 0 家供应商 / 0 个模型（6556 KB）」——
     * 6.5MB 数据在磁盘上，却统计出 0。根因是缓存过期后 meta() 退化成占位
     * 信息（数字全 0），而 stats() 只看 meta 是否存在就判定 loaded=true。
     *
     * 这种状态下按供应商查模型是查不到的，必须让前端能区分出来，
     * 否则用户会以为目录本身就是空的，也不会想到要去点刷新。
     */
    public function test_缓存丢失时不应报告为已加载(): void
    {
        $this->enableRemote();
        $catalog = $this->newCatalog();

        // 先确保有快照
        $catalog->refresh(true);

        // 模拟缓存丢失（快照文件保留）
        \Illuminate\Support\Facades\Cache::forget('cmspro_aibase_remote_catalog');
        \Illuminate\Support\Facades\Cache::forget('cmspro_aibase_remote_catalog_data');

        $fresh = $this->newCatalog();
        $stats = $fresh->stats();

        $this->assertTrue($stats['enabled']);
        $this->assertTrue($stats['snapshot_exists'], '快照文件应仍在磁盘上');
        $this->assertGreaterThan(0, $stats['snapshot_kb']);

        $this->assertFalse($stats['loaded'], '缓存丢失时 loaded 必须为 false，否则会显示成「已加载 0 家」');
        $this->assertTrue($stats['stale'], '应标记 stale，供前端提示「索引已失效」');
    }

    /**
     * 缓存有效时透传真实统计
     *
     * 用匿名子类覆写 meta() 直接给定值，绕开「测试环境的假快照会被
     * refresh() 判为残缺数据」和「用例间 Cache::flush() 清掉夹具」两个干扰，
     * 专注验证 stats() 的映射与 stale 判定逻辑本身。
     */
    public function test_缓存有效时报告真实统计(): void
    {
        $catalog = new class extends RemoteCatalog {
            public function meta(): ?array
            {
                return [
                    'providers' => 326,
                    'models' => 9812,
                    'size_kb' => 6556,
                    'fetched_at' => '2026-12-03 11:21:08',
                    'duration_ms' => 1200,
                ];
            }
        };

        $stats = $catalog->stats();

        $this->assertTrue($stats['loaded'], '缓存有效时应为已加载');
        $this->assertFalse($stats['stale'], '缓存有效时不应是 stale');
        $this->assertSame(326, $stats['providers'], '供应商数应透传');
        $this->assertSame(9812, $stats['models'], '模型数应透传');
        $this->assertSame('2026-12-03 11:21:08', $stats['fetched_at']);
    }

    /**
     * 占位 meta（stale）不得被当成已加载
     */
    public function test_占位meta不算已加载(): void
    {
        $catalog = new class extends RemoteCatalog {
            public function meta(): ?array
            {
                return [
                    'providers' => 0,
                    'models' => 0,
                    'size_kb' => 6556,
                    'fetched_at' => '2026-12-03 11:21:08',
                    'duration_ms' => 0,
                    'stale' => true,
                ];
            }
        };

        $stats = $catalog->stats();

        $this->assertFalse($stats['loaded'], 'stale 时 loaded 必须为 false');
        $this->assertTrue($stats['stale']);
        $this->assertSame(6556, $stats['size_kb'], '文件大小仍需展示，用户才知道数据还在');
    }
}
