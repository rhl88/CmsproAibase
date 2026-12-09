<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * CMSPRO 官方模型对接
 *
 * 覆盖「模型管理页 → 对接 CMSPRO 官方」的端到端行为：
 * 令牌校验、供应商与模型落库、重复同步幂等、官网下架后本地停用。
 *
 * 外部请求在 setUp 里注册一次通配 stub（Laravel 的 Http::fake 是「追加」而不是
 * 「替换」，用例内重复调用会让先注册的旧响应继续命中），各用例只改属性控制返回内容。
 */
class OfficialGatewayTest extends AibaseTestCase
{
    protected AdminUser $admin;

    /** 官网返回的模型清单 */
    protected array $remoteModels = [];

    /** 官网 /me 返回状态码 */
    protected int $meStatus = 200;

    /** 官网 /me 返回体 */
    protected array $meBody = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAdminTables();
        $this->createAdmin();

        $this->meBody = [
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'client_id' => 'site_official_01',
                'official_uid' => '1001',
                'official_nickname' => '张三',
                'bound' => true,
                'subscription' => ['plan_name' => '默认套餐', 'remaining_tokens' => 500000],
            ],
        ];

        Http::fake([
            '*/api/tokenplan/me' => fn () => Http::response($this->meBody, $this->meStatus),
            '*/api/tokenplan/models' => fn () => Http::response([
                'code' => 0,
                'message' => 'ok',
                'data' => ['object' => 'list', 'data' => $this->remoteModels],
            ]),
        ]);
    }

    protected function createAdmin(): void
    {
        $this->admin = AdminUser::create([
            'username' => 'official_admin',
            'password' => bcrypt('secret'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => '超级管理员',
            'code' => 'super_admin',
            'status' => 1,
        ]);

        DB::table('admin_user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => $roleId]);

        DB::table('apps')->insert(['app_id' => 'cmspro.aibase', 'name' => 'AI基座', 'status' => 1]);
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

    protected function sync(array $payload = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/official/sync', $payload)
            ->assertOk();
    }

    /* ─────────── 状态 ─────────── */

    public function test_未对接时状态为未连接(): void
    {
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/status')
            ->assertOk();

        $this->assertSame(0, $res->json('code'));
        $this->assertFalse($res->json('data.connected'));
        $this->assertSame('https://v5.cmspro.cn', $res->json('data.base'));
        $this->assertSame(0, $res->json('data.models'));
    }

    /* ─────────── 同步 ─────────── */

    public function test_同步创建官方供应商与模型(): void
    {
        $this->remoteModels = [
            ['id' => 'deepseek-v4.1-flash', 'object' => 'model', 'x_multiplier' => 0, 'x_is_free' => true, 'x_available' => true],
            ['id' => 'qwen3.8-max', 'object' => 'model', 'x_multiplier' => 0.05, 'x_is_free' => false, 'x_available' => true],
            // 官网侧基础模型缺失：本地应落停用，避免线上调用必失败
            ['id' => 'xing4.1-preview', 'object' => 'model', 'x_multiplier' => 0, 'x_is_free' => true, 'x_available' => false],
        ];

        $res = $this->sync([
            'base' => 'https://v5.cmspro.cn',
            'token' => 'site-token-abcdef',
            'site_id' => 'site_official_01',
        ]);

        $this->assertSame(0, $res->json('code'));
        $this->assertSame(3, $res->json('data.stats.added'));
        $this->assertSame(0, $res->json('data.stats.updated'));
        $this->assertSame(3, $res->json('data.total'));

        $provider = Provider::where('name', 'CMSPRO官方')->firstOrFail();

        $this->assertSame('openai', $provider->driver);
        // 对话走官网 Go 通道，管理接口另算，两者不能混
        $this->assertSame('https://v5.cmspro.cn/open/llm/tokenplan/v1', $provider->base_url);
        $this->assertSame('site-token-abcdef', $provider->api_key);
        $this->assertSame('tokenplan', $provider->options['source'] ?? null);
        $this->assertSame('site_official_01', $provider->options['site_id'] ?? null);

        $this->assertSame(3, Model::where('provider_id', $provider->id)->count());

        $free = Model::where('provider_id', $provider->id)->where('model_key', 'deepseek-v4.1-flash')->firstOrFail();
        $this->assertStringContainsString('免费', (string) $free->remark);
        $this->assertSame(1, (int) $free->status);

        $paid = Model::where('provider_id', $provider->id)->where('model_key', 'qwen3.8-max')->firstOrFail();
        $this->assertSame('CMSPRO 官方模型 · ×0.05', $paid->remark);

        $notReady = Model::where('provider_id', $provider->id)->where('model_key', 'xing4.1-preview')->firstOrFail();
        $this->assertSame(0, (int) $notReady->status, '官网未就绪的模型应停用');
    }

    public function test_重复同步幂等且下架模型停用(): void
    {
        $this->remoteModels = [
            ['id' => 'model-a', 'x_multiplier' => 0.02, 'x_is_free' => false, 'x_available' => true],
            ['id' => 'model-b', 'x_multiplier' => 0, 'x_is_free' => true, 'x_available' => true],
        ];

        $this->sync(['token' => 'site-token-abcdef'])->assertJsonPath('data.stats.added', 2);

        // 第二次同样的清单：不该重复建行
        $this->sync(['token' => 'site-token-abcdef'])
            ->assertJsonPath('data.stats.added', 0)
            ->assertJsonPath('data.stats.updated', 2);

        $provider = Provider::where('name', 'CMSPRO官方')->firstOrFail();
        $this->assertSame(2, Model::where('provider_id', $provider->id)->count());

        // 官网下架 model-b：本地置停用但不删除
        $this->remoteModels = [
            ['id' => 'model-a', 'x_multiplier' => 0.02, 'x_is_free' => false, 'x_available' => true],
        ];

        $this->sync(['token' => 'site-token-abcdef'])
            ->assertJsonPath('data.stats.disabled', 1)
            ->assertJsonPath('data.stats.added', 0);

        $this->assertSame(2, Model::where('provider_id', $provider->id)->count(), '下架模型保留记录，仅停用');
        $this->assertSame(0, (int) Model::where('model_key', 'model-b')->value('status'));
    }

    public function test_令牌无效时透传官网错误(): void
    {
        $this->meStatus = 401;
        $this->meBody = ['code' => 40101, 'message' => '令牌无效或已过期', 'data' => null];

        $res = $this->sync(['token' => 'bad-token']);

        $this->assertSame(40002, $res->json('code'));
        $this->assertStringContainsString('令牌无效', (string) $res->json('message'));
        $this->assertNull(Provider::where('name', 'CMSPRO官方')->first(), '校验失败不应建供应商');
    }

    public function test_清单为空时提示检查官网模型策略(): void
    {
        $this->remoteModels = [];

        $res = $this->sync(['token' => 'site-token-abcdef']);

        $this->assertSame(40002, $res->json('code'));
        $this->assertStringContainsString('模型策略', (string) $res->json('message'));
    }

    public function test_令牌留空时沿用上次对接的令牌(): void
    {
        $this->remoteModels = [
            ['id' => 'model-a', 'x_multiplier' => 0.02, 'x_is_free' => false, 'x_available' => true],
        ];

        $this->sync(['token' => 'site-token-abcdef'])->assertJsonPath('code', 0);

        // 第二次只按官网新策略重新同步，不重填令牌
        $this->sync([])->assertJsonPath('code', 0);

        $this->assertSame('site-token-abcdef', Provider::where('name', 'CMSPRO官方')->firstOrFail()->api_key);
    }

    public function test_无权限管理员被拒(): void
    {
        $plain = AdminUser::create([
            'username' => 'plain_admin',
            'password' => bcrypt('secret'),
            'name' => '普通管理员',
            'status' => 1,
        ]);

        $this->actingAs($plain, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/status')
            ->assertOk()
            ->assertJsonPath('code', 40301);

        $this->actingAs($plain, 'admin')
            ->postJson('/admin/cmspro/aibase/api/official/sync', ['token' => 'x'])
            ->assertOk()
            ->assertJsonPath('code', 40301);
    }
}
