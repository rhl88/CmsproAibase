<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 多 KEY 与策略的后台接口测试
 *
 * 走真实 HTTP 请求，覆盖路由挂载、参数校验、幂等与「有引用时拒绝删除」
 * 这类业务规则。权限边界由 ApiContractTest 统一覆盖，这里用超管身份。
 */
class ProviderKeyApiTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAdminTables();

        $this->admin = AdminUser::create([
            'username' => 'aibase_key_admin',
            'password' => bcrypt('secret'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => '超级管理员',
            'code' => 'super_admin',
            'status' => 1,
        ]);

        DB::table('admin_user_roles')->insert([
            'user_id' => $this->admin->id,
            'role_id' => $roleId,
        ]);
    }

    protected function createAdminTables(): void
    {
        if (! Schema::hasTable('admin_users')) {
            Schema::create('admin_users', function ($table) {
                $table->bigIncrements('id');
                $table->string('username', 50)->unique();
                $table->string('password', 255);
                $table->string('name', 50)->nullable();
                $table->string('email', 100)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('avatar', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('last_login_at')->nullable();
                $table->string('last_login_ip', 45)->nullable();
                $table->unsignedInteger('login_count')->default(0);
                $table->timestamp('password_changed_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('admin_roles')) {
            Schema::create('admin_roles', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 50);
                $table->string('code', 50)->unique();
                $table->string('description', 255)->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('admin_user_roles')) {
            Schema::create('admin_user_roles', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('role_id');
                $table->timestamp('create_time')->nullable();
            });
        }
    }

    protected function makeMultiKeyProvider(): Provider
    {
        return $this->makeProvider(['multi_key' => 1, 'key_policy_id' => 0]);
    }

    /* ─────────── KEY 接口 ─────────── */

    public function test_新增密钥并出现在列表中(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/provider-keys',
            [
                'provider_id' => $provider->id,
                'api_key' => 'sk-api-test-12345678',
                'name' => '主Key',
                'weight' => 3,
                'status' => 1,
            ]
        );

        $response->assertOk()->assertJson(['code' => 0]);

        $list = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/provider-keys?provider_id=' . $provider->id
        );

        $list->assertOk()->assertJson(['code' => 0, 'count' => 1]);

        $row = $list->json('data.0');
        $this->assertSame('主Key', $row['name']);
        $this->assertSame(3, $row['weight']);
        // 密钥池列表按需求返回明文：该页面用途就是核对与排障，
        // 脱敏会强迫管理员逐个进编辑页取值。接口受 provider.manage 保护
        $this->assertSame('sk-api-test-12345678', $row['api_key']);
        // 同时保留脱敏值，供只需要「是否已配置」的场景使用
        $this->assertSame('sk-a****5678', $row['api_key_masked']);
    }

    public function test_缺少密钥时校验失败(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/provider-keys',
            ['provider_id' => $provider->id, 'name' => '无密钥']
        );

        $this->assertArrayHasKey('api_key', $response->json('data') ?? []);
    }

    public function test_编辑时留空密钥不会清空原值(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $key = ProviderKey::create([
            'provider_id' => $provider->id,
            'api_key' => 'sk-keep-me-0001',
            'name' => '原名称',
            'weight' => 1,
            'status' => 1,
        ]);

        $this->actingAs($this->admin, 'admin')->putJson(
            '/admin/cmspro/aibase/api/provider-keys/' . $key->id,
            ['api_key' => '', 'name' => '改名', 'weight' => 5, 'status' => 1]
        )->assertOk()->assertJson(['code' => 0]);

        $key->refresh();
        $this->assertSame('改名', $key->name);
        $this->assertSame(5, $key->weight);
        $this->assertSame('sk-keep-me-0001', $key->api_key, '密钥不应被清空');
    }

    public function test_详情返回明文密钥(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $key = ProviderKey::create([
            'provider_id' => $provider->id,
            'api_key' => 'sk-plain-visible-9',
            'weight' => 1,
            'status' => 1,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/provider-keys/' . $key->id
        );

        $response->assertOk();
        $this->assertSame('sk-plain-visible-9', $response->json('data.api_key'));
    }

    public function test_状态切换(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $key = ProviderKey::create([
            'provider_id' => $provider->id,
            'api_key' => 'sk-toggle',
            'weight' => 1,
            'status' => 1,
        ]);

        $this->actingAs($this->admin, 'admin')->putJson(
            '/admin/cmspro/aibase/api/provider-keys/' . $key->id . '/status',
            ['status' => 0]
        )->assertOk()->assertJson(['code' => 0]);

        $this->assertSame(0, $key->refresh()->status);
    }

    public function test_解除冷却(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $key = ProviderKey::create([
            'provider_id' => $provider->id,
            'api_key' => 'sk-cooling',
            'weight' => 1,
            'status' => 1,
            'cold_until' => now()->addMinutes(10),
            'fail_count' => 2,
            'last_error' => '鉴权失败',
        ]);

        $this->actingAs($this->admin, 'admin')->putJson(
            '/admin/cmspro/aibase/api/provider-keys/' . $key->id . '/reset-cooldown'
        )->assertOk()->assertJson(['code' => 0]);

        $key->refresh();
        $this->assertNull($key->cold_until);
        $this->assertSame(0, $key->fail_count);
        $this->assertNull($key->last_error);
    }

    public function test_删除密钥(): void
    {
        $provider = $this->makeMultiKeyProvider();

        $key = ProviderKey::create([
            'provider_id' => $provider->id,
            'api_key' => 'sk-delete-me',
            'weight' => 1,
            'status' => 1,
        ]);

        $this->actingAs($this->admin, 'admin')->deleteJson(
            '/admin/cmspro/aibase/api/provider-keys/' . $key->id
        )->assertOk()->assertJson(['code' => 0]);

        $this->assertNull(ProviderKey::find($key->id));
    }

    public function test_列表缺少供应商id时报错(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/provider-keys'
        );

        $this->assertNotSame(0, $response->json('code'));
    }

    /* ─────────── 策略接口 ─────────── */

    public function test_策略列表含内置策略(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/policies'
        );

        $response->assertOk()->assertJson(['code' => 0]);

        $names = array_column($response->json('data'), 'name');

        $this->assertContains('轮询均衡', $names, '迁移应预置内置策略');
        $this->assertContains('优先级故障转移', $names);
    }

    public function test_新增策略(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/policies',
            [
                'name' => '接口测试策略',
                'algorithm' => Policy::ALGO_FALLBACK,
                'switch_on_fail' => 1,
                'cooldown_seconds' => 30,
                'sort' => 5,
                'status' => 1,
                'remark' => '用例创建',
            ]
        );

        $response->assertOk()->assertJson(['code' => 0]);

        $policy = Policy::where('name', '接口测试策略')->first();
        $this->assertNotNull($policy);
        $this->assertSame(Policy::ALGO_FALLBACK, $policy->algorithm);
        $this->assertSame(30, $policy->cooldown_seconds);
    }

    public function test_策略名称不可重复(): void
    {
        Policy::create([
            'name' => '重名策略',
            'algorithm' => Policy::ALGO_RANDOM,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/policies',
            ['name' => '重名策略', 'algorithm' => Policy::ALGO_RANDOM]
        );

        $this->assertArrayHasKey('name', $response->json('data') ?? []);
    }

    public function test_不支持的算法被拒绝(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/policies',
            ['name' => '非法算法', 'algorithm' => 'magic']
        );

        $this->assertArrayHasKey('algorithm', $response->json('data') ?? []);
    }

    public function test_仍有供应商引用时拒绝删除策略(): void
    {
        $policy = Policy::create([
            'name' => '被引用策略',
            'algorithm' => Policy::ALGO_ROUND_ROBIN,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $this->makeProvider(['multi_key' => 1, 'key_policy_id' => $policy->id]);

        $response = $this->actingAs($this->admin, 'admin')->deleteJson(
            '/admin/cmspro/aibase/api/policies/' . $policy->id
        );

        $this->assertNotSame(0, $response->json('code'));
        $this->assertNotNull(Policy::find($policy->id), '有引用时不应删除');
    }

    public function test_无人引用时可以删除策略(): void
    {
        $policy = Policy::create([
            'name' => '可删策略',
            'algorithm' => Policy::ALGO_ROUND_ROBIN,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $this->actingAs($this->admin, 'admin')->deleteJson(
            '/admin/cmspro/aibase/api/policies/' . $policy->id
        )->assertOk()->assertJson(['code' => 0]);

        $this->assertNull(Policy::find($policy->id));
    }

    public function test_策略选项只返回启用项(): void
    {
        Policy::create([
            'name' => '停用策略选项',
            'algorithm' => Policy::ALGO_RANDOM,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 0,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/policies/options'
        );

        $response->assertOk();

        $names = array_column($response->json('data'), 'name');
        $this->assertNotContains('停用策略选项', $names);
    }

    /* ─────────── 供应商表单联动 ─────────── */

    public function test_保存供应商时可开启多key并绑定策略(): void
    {
        $policy = Policy::create([
            'name' => '绑定测试策略',
            'algorithm' => Policy::ALGO_FALLBACK,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/providers',
            [
                'name' => '多KEY供应商',
                'driver' => 'openai',
                'base_url' => 'https://api.example.com/v1',
                'multi_key' => 1,
                'key_policy_id' => $policy->id,
            ]
        );

        $response->assertOk()->assertJson(['code' => 0]);

        $provider = Provider::where('name', '多KEY供应商')->first();
        $this->assertNotNull($provider);
        $this->assertSame(1, $provider->multi_key);
        $this->assertSame($policy->id, $provider->key_policy_id);

        // 详情接口需回传这两个字段，否则编辑页看到的是「单KEY」
        $detail = $this->actingAs($this->admin, 'admin')->getJson(
            '/admin/cmspro/aibase/api/providers/' . $provider->id
        );

        $this->assertSame(1, $detail->json('data.multi_key'));
        $this->assertSame($policy->id, $detail->json('data.key_policy_id'));
    }

    public function test_列表返回密钥数量与策略名(): void
    {
        $policy = Policy::create([
            'name' => '列表展示策略',
            'algorithm' => Policy::ALGO_RANDOM,
            'switch_on_fail' => 1,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $provider = $this->makeProvider(['multi_key' => 1, 'key_policy_id' => $policy->id]);

        ProviderKey::create(['provider_id' => $provider->id, 'api_key' => 'sk-1', 'weight' => 1, 'status' => 1]);
        ProviderKey::create(['provider_id' => $provider->id, 'api_key' => 'sk-2', 'weight' => 1, 'status' => 0]);

        $row = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers')
            ->json('data.0');

        $this->assertSame(1, $row['multi_key']);
        $this->assertSame(2, $row['key_total']);
        $this->assertSame(1, $row['key_available']);
        $this->assertSame('列表展示策略', $row['key_policy_name']);
    }
}