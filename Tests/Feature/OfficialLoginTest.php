<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\OfficialAccount;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * CMSPRO 官方登录授权（站点 OAuth）
 *
 * 覆盖「模型管理页 → 从 CMSPRO 获取模型」的登录态链路：
 * 未登录时给授权地址、回跳消费 state 换令牌落库、登录后用 status 展示套餐与模型，
 * 以及断开登录、保存官网地址、无权限被拒。
 */
class OfficialLoginTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected array $meBody = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAdminTables();
        $this->admin = AdminUser::create([
            'username' => 'official_login_admin',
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

        $this->meBody = [
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'client_id' => 'aibase_test_site',
                'official_uid' => '1001',
                'official_nickname' => '张三',
                'bound' => true,
                'subscription' => [
                    'plan_name' => '体验版',
                    'is_default' => 1,
                    'remaining_tokens' => 500000,
                    'remaining_sessions' => 200,
                ],
            ],
        ];

        // 单一通配 stub：按 URL 分派，避免多组 fake 追加时先注册者优先命中
        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (str_contains($url, '/api/tokenplan/site/register')) {
                return Http::response(['code' => 0, 'message' => 'ok', 'data' => ['site_id' => 'aibase_test_site']]);
            }

            if (str_contains($url, '/api/tokenplan/site/handoff')) {
                return Http::response(['code' => 0, 'message' => 'ok', 'data' => [
                    'authorize_url' => 'https://v5.cmspro.cn/sso/authorize?site=aibase_test_site',
                ]]);
            }

            if (str_contains($url, '/api/tokenplan/site/token')) {
                return Http::response(['code' => 0, 'message' => 'ok', 'data' => [
                    'access_token' => 'site-token-abcdef',
                    'expires_in' => 3600,
                ]]);
            }

            if (str_contains($url, '/api/tokenplan/me')) {
                return Http::response($this->meBody);
            }

            if (str_contains($url, '/api/tokenplan/models')) {
                return Http::response(['code' => 0, 'message' => 'ok', 'data' => ['object' => 'list', 'data' => [
                    ['id' => 'deepseek-v4.1-flash', 'x_multiplier' => 0, 'x_is_free' => true, 'x_available' => true],
                    ['id' => 'qwen3.8-max', 'x_multiplier' => 0.05, 'x_is_free' => false, 'x_available' => true],
                    ['id' => 'xing4.1-preview', 'object' => 'model', 'x_multiplier' => 0, 'x_is_free' => true, 'x_available' => false],
                ]]]);
            }

            return Http::response(['code' => 0, 'message' => 'ok', 'data' => []]);
        });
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

    /* ─────────── 未登录 ─────────── */

    public function test_未登录时状态为未连接且无套餐(): void
    {
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/status')
            ->assertOk();

        $this->assertSame(0, $res->json('code'));
        $this->assertFalse($res->json('data.logged_in'));
        $this->assertSame([], $res->json('data.remote_models'));
        $this->assertSame('https://v5.cmspro.cn', $res->json('data.official_base'), '未登录也应回官网默认地址');
    }

    public function test_未登录时可以取到官方授权地址并生成站点身份(): void
    {
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/connect-url?sid=s1')
            ->assertOk();

        $this->assertSame(0, $res->json('code'));
        $this->assertStringContainsString('sso/authorize', (string) $res->json('data.url'));

        $account = OfficialAccount::current();
        $this->assertNotNull($account, '取授权地址时应生成站点身份');
        $this->assertStringStartsWith(\App\Apps\CmsproAibase\Support\SiteIdentity::PREFIX, (string) $account->client_id);
        $this->assertNotSame('', $account->getClientSecret());
        $this->assertSame(OfficialAccount::STATUS_DISCONNECTED, (int) $account->status);

        // 必须声明基座的回跳路径，否则官网会跳回 AI 开发助手的地址；并带上本次完整回调地址
        Http::assertSent(function ($request) {
            return str_contains((string) $request->url(), '/api/tokenplan/site/handoff')
                && ($request['return_path'] ?? '') === '/admin/cmspro/aibase/official/callback'
                && ($request['callback_url'] ?? '') === url('/admin/cmspro/aibase/official/callback');
        });
    }

    /* ─────────── 回跳与落库 ─────────── */

    public function test_回跳兑换令牌后登录态生效并展示套餐与模型(): void
    {
        // 先走一次授权地址（真实流程里 callback 只会发生在已有站点身份之后）
        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/connect-url?sid=s1')
            ->assertOk()
            ->assertJsonPath('code', 0);

        Cache::put('cmspro_aibase_official_state:state_ok', ['sid' => 's1'], 600);

        $res = $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/aibase/official/callback?state=state_ok&ticket=ticket_ok');

        $res->assertRedirect();
        $this->assertStringContainsString('/admin/cmspro/aibase/official/done?ok=1', (string) $res->headers->get('Location'));
        $this->assertStringContainsString('sid=s1', (string) $res->headers->get('Location'));

        $account = OfficialAccount::current();
        $this->assertSame(OfficialAccount::STATUS_CONNECTED, (int) $account->status);
        $this->assertSame('site-token-abcdef', $account->getAccessToken(), '令牌应加密落库并可解密读出');
        $this->assertSame('张三', $account->official_nickname);
        $this->assertSame('1001', $account->official_uid);

        $status = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/status')
            ->assertOk();

        $this->assertTrue($status->json('data.logged_in'));
        $this->assertSame('张三', $status->json('data.account.nickname'));
        $this->assertSame('体验版', $status->json('data.subscription.plan_name'));
        $this->assertSame(1, $status->json('data.subscription.is_default'));
        $this->assertSame(500000, $status->json('data.subscription.remaining_tokens'));
        $this->assertCount(3, $status->json('data.remote_models'));
        $this->assertTrue($status->json('data.remote_models.0.is_free'));
        $this->assertSame(0.05, $status->json('data.remote_models.1.multiplier'));
        $this->assertFalse($status->json('data.remote_models.2.available'));
    }

    public function test_state_失效时不落令牌并带原因回结果页(): void
    {
        $res = $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/aibase/official/callback?state=not_exists&ticket=ticket_ok');

        $res->assertRedirect();
        $this->assertStringContainsString('ok=0', (string) $res->headers->get('Location'));

        $account = OfficialAccount::current();
        $this->assertNull($account, 'state 无效时不应生成或改动连接记录');
    }

    public function test_state_只能使用一次(): void
    {
        Cache::put('cmspro_aibase_official_state:state_once', ['sid' => ''], 600);

        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/aibase/official/callback?state=state_once&ticket=ticket_ok')
            ->assertRedirect();

        $second = $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/aibase/official/callback?state=state_once&ticket=ticket_ok');

        $second->assertRedirect();
        $this->assertStringContainsString('ok=0', (string) $second->headers->get('Location'));
    }

    /* ─────────── 断开与地址 ─────────── */

    public function test_断开登录后回到未登录且保留站点身份(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/connect-url')
            ->assertOk()
            ->assertJsonPath('code', 0);

        Cache::put('cmspro_aibase_official_state:state_dc', ['sid' => ''], 600);

        $this->actingAs($this->admin, 'admin')
            ->get('/admin/cmspro/aibase/official/callback?state=state_dc&ticket=ticket_ok')
            ->assertRedirect();

        $siteId = (string) OfficialAccount::current()->client_id;

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/official/disconnect')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $account = OfficialAccount::current();
        $this->assertSame(OfficialAccount::STATUS_DISCONNECTED, (int) $account->status);
        $this->assertSame('', $account->getAccessToken());
        $this->assertSame($siteId, (string) $account->client_id, '断开只清令牌，站点身份保留');

        $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/status')
            ->assertOk()
            ->assertJsonPath('data.logged_in', false);
    }

    public function test_弹层不展示官网地址与站点标识(): void
    {
        $html = view('cmspro.aibase::Admin.models.index', [
            'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
            'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
        ])->render();

        $this->assertStringNotContainsString('官网地址：', $html, '官方登录弹层不应展示官网地址');
        $this->assertStringNotContainsString('站点标识：', $html, '官方登录弹层不应展示站点标识');
        $this->assertStringNotContainsString("OFFICIAL_API + '/base'", $html, '地址已固定为官方站，不再提供修改入口');
        $this->assertStringContainsString("OFFICIAL_API + '/connect-url'", $html, '登录入口应保留');
    }

    /* ─────────── 权限 ─────────── */

    public function test_无权限管理员不能发起登录与断开(): void
    {
        $plain = AdminUser::create([
            'username' => 'plain_login_admin',
            'password' => bcrypt('secret'),
            'name' => '普通管理员',
            'status' => 1,
        ]);

        $this->actingAs($plain, 'admin')
            ->getJson('/admin/cmspro/aibase/api/official/connect-url')
            ->assertOk()
            ->assertJsonPath('code', 40301);

        $this->actingAs($plain, 'admin')
            ->postJson('/admin/cmspro/aibase/api/official/disconnect')
            ->assertOk()
            ->assertJsonPath('code', 40301);

        $this->actingAs($plain, 'admin')
            ->get('/admin/cmspro/aibase/official/done?ok=1')
            ->assertStatus(403);
    }
}
