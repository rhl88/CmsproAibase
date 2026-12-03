<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Services\KeyScheduler;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;

/**
 * 多 KEY 调度器测试
 *
 * 重点覆盖「调度是否真的按策略走」与「失败是否被记到正确的位置」，
 * 这两点决定了多 KEY 是降低故障率还是制造随机故障。
 */
class KeySchedulerTest extends AibaseTestCase
{
    protected KeyScheduler $scheduler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scheduler = new KeyScheduler();
    }

    protected function makeMultiKeyProvider(array $attributes = []): Provider
    {
        return $this->makeProvider(array_merge([
            'multi_key' => 1,
            'key_policy_id' => 0,
        ], $attributes));
    }

    protected function addKey(Provider $provider, array $attributes = []): ProviderKey
    {
        return ProviderKey::create(array_merge([
            'provider_id' => $provider->id,
            'api_key' => 'sk-key-' . uniqid(),
            'weight' => 1,
            'status' => 1,
        ], $attributes));
    }

    /* ─────────── 选择行为 ─────────── */

    public function test_未指定策略时使用内置默认(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $policy = $this->scheduler->policyFor($provider);

        $this->assertSame(Policy::ALGO_ROUND_ROBIN, $policy->algorithm);
        $this->assertSame(1, $policy->switch_on_fail);
        $this->assertSame(60, $policy->cooldown_seconds);
    }

    public function test_轮询优先选最久未使用的密钥(): void
    {
        $provider = $this->makeMultiKeyProvider();

        // 一把刚用过、一把从未用过：应挑从未用过的那把
        $used = $this->addKey($provider, ['last_used_at' => now()]);
        $fresh = $this->addKey($provider);

        $picked = $this->scheduler->pick($provider);

        $this->assertSame($fresh->id, $picked->id);
        $this->assertNotSame($used->id, $picked->id);
    }

    public function test_轮询在多次调用间轮换(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $a = $this->addKey($provider);
        $b = $this->addKey($provider);

        $first = $this->scheduler->pick($provider);
        $this->scheduler->markUsed($first);

        $second = $this->scheduler->pick($provider);

        $this->assertNotSame($first->id, $second->id, '用过一把后应轮换到另一把');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], [$first->id, $second->id]);
    }

    public function test_故障转移优先选权重最大的(): void
    {
        $policy = Policy::create([
            'name' => '主备切换测试',
            'algorithm' => Policy::ALGO_FALLBACK,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $provider = $this->makeMultiKeyProvider(['key_policy_id' => $policy->id]);

        $this->addKey($provider, ['weight' => 1]);
        $primary = $this->addKey($provider, ['weight' => 9]);

        $this->assertSame($primary->id, $this->scheduler->pick($provider)->id);
    }

    public function test_加权随机只会挑到范围内的密钥(): void
    {
        $policy = Policy::create([
            'name' => '随机测试',
            'algorithm' => Policy::ALGO_RANDOM,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 10,
            'status' => 1,
        ]);

        $provider = $this->makeMultiKeyProvider(['key_policy_id' => $policy->id]);

        $ids = [
            $this->addKey($provider)->id,
            $this->addKey($provider)->id,
        ];

        // 权重全为 0 也不应除零或返回 null
        ProviderKey::where('provider_id', $provider->id)->update(['weight' => 0]);

        for ($i = 0; $i < 20; $i++) {
            $picked = $this->scheduler->pick($provider);
            $this->assertNotNull($picked);
            $this->assertContains($picked->id, $ids);
        }
    }

    public function test_冷却中的密钥不被选中(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $this->addKey($provider, ['cold_until' => now()->addMinutes(5)]);
        $healthy = $this->addKey($provider);

        $this->assertSame($healthy->id, $this->scheduler->pick($provider)->id);
    }

    public function test_全部冷却时退回最早解冻的密钥(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $later = $this->addKey($provider, ['cold_until' => now()->addMinutes(10)]);
        $sooner = $this->addKey($provider, ['cold_until' => now()->addMinutes(2)]);

        // 宁可复用一把快解冻的，也不要让整家供应商不可用
        $picked = $this->scheduler->pick($provider);

        $this->assertSame($sooner->id, $picked->id);
        $this->assertNotSame($later->id, $picked->id);
    }

    public function test_禁用的密钥不参与调度(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $this->addKey($provider, ['status' => 0]);
        $active = $this->addKey($provider);

        $this->assertSame($active->id, $this->scheduler->pick($provider)->id);
    }

    public function test_没有启用密钥时返回null(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $this->addKey($provider, ['status' => 0]);

        $this->assertNull($this->scheduler->pick($provider));
    }

    /* ─────────── 失败记录 ─────────── */

    public function test_鉴权失败会冷却该密钥并累加失败次数(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider);

        $policy = $this->scheduler->policyFor($provider);
        $changed = $this->scheduler->markFailed(
            $key,
            new AiException('invalid api key', AiException::TYPE_AUTH, 401),
            $policy
        );

        $this->assertTrue($changed);

        $key->refresh();
        $this->assertSame(1, $key->fail_count);
        $this->assertTrue($key->isCooling());
        $this->assertStringContainsString('密钥', (string) $key->last_error);
    }

    public function test_限流失败同样冷却(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider);

        $this->scheduler->markFailed(
            $key,
            new AiException('rate limited', AiException::TYPE_RATE_LIMIT, 429),
            $this->scheduler->policyFor($provider)
        );

        $this->assertTrue($key->refresh()->isCooling());
    }

    public function test_网络错误不冷却密钥(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider);

        // 上游整体故障时换密钥解决不了问题，冷却它只会拖垮整池
        $changed = $this->scheduler->markFailed(
            $key,
            new AiException('timeout', AiException::TYPE_TIMEOUT, 0),
            $this->scheduler->policyFor($provider)
        );

        $this->assertFalse($changed);

        $key->refresh();
        $this->assertSame(0, $key->fail_count);
        $this->assertFalse($key->isCooling());
    }

    public function test_成功使用会清零失败次数(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider, ['fail_count' => 3, 'last_error' => '旧错误']);

        $this->scheduler->markUsed($key);

        $key->refresh();
        $this->assertSame(0, $key->fail_count);
        $this->assertNull($key->last_error);
        $this->assertNotNull($key->last_used_at);
    }

    public function test_冷却秒数为零时不写冷却时间(): void
    {
        $policy = Policy::create([
            'name' => '不冷却测试',
            'algorithm' => Policy::ALGO_ROUND_ROBIN,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 0,
            'status' => 1,
        ]);

        $provider = $this->makeMultiKeyProvider(['key_policy_id' => $policy->id]);
        $key = $this->addKey($provider);

        $this->scheduler->markFailed(
            $key,
            new AiException('invalid', AiException::TYPE_AUTH, 401),
            $policy
        );

        $key->refresh();
        $this->assertNull($key->cold_until);
        $this->assertFalse($key->isCooling());
    }

    /* ─────────── 密钥池概况 ─────────── */

    public function test_密钥池概况统计正确(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $this->addKey($provider);
        $this->addKey($provider, ['status' => 0]);
        $this->addKey($provider, ['cold_until' => now()->addMinutes(5)]);

        $summary = $this->scheduler->summary($provider);

        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['enabled']);
        $this->assertSame(1, $summary['cooling']);
        $this->assertSame(1, $summary['available']);
    }

    /* ─────────── 供应商模型联动 ─────────── */

    public function test_多key模式下hasApiKey看密钥池(): void
    {
        $provider = $this->makeMultiKeyProvider(['api_key' => '']);

        $this->assertFalse($provider->hasApiKey(), '池为空时应视为未配置');

        $this->addKey($provider);
        $provider->refresh();

        $this->assertTrue($provider->hasApiKey());
    }

    public function test_单key模式仍读api_key字段(): void
    {
        $provider = $this->makeProvider(['multi_key' => 0, 'api_key' => 'sk-single-key']);

        $this->assertTrue($provider->hasApiKey());
        $this->assertTrue($provider->multiKeyEnabled() === false);
    }

    public function test_密钥值加密存储且可解密回原文(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider, ['api_key' => 'sk-plain-secret-1234']);

        $raw = \Illuminate\Support\Facades\DB::table('app_cmspro_aibase_provider_keys')
            ->where('id', $key->id)->value('api_key');

        $this->assertNotSame('sk-plain-secret-1234', $raw, '落库必须是密文');
        $this->assertSame('sk-plain-secret-1234', $key->refresh()->api_key);
    }

    public function test_密钥脱敏保留首四末四(): void
    {
        $provider = $this->makeMultiKeyProvider();
        $key = $this->addKey($provider, ['api_key' => 'sk-abcdefghijklmnop']);

        $this->assertSame('sk-a****mnop', $key->refresh()->api_key_masked);
    }
}