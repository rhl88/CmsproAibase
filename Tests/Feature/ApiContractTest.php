<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Schema;

/**
 * API 响应契约与权限拦截
 *
 * 覆盖两件事（对应验收问题 F61/F62/F50）：
 *
 * 1. **普通 post（不带 Accept: application/json）校验失败不得返回 3xx**
 *    历史问题：validate() 失败时 expectsJson() 为 false，异常被转成 302
 *    重定向，前端 fetch 拿到 HTML 导致 JSON 解析失败。现有用例全部用
 *    postJson（自带 Accept 头），永远走 JSON 分支，暴露不了这个问题。
 *
 * 2. **权限拦截真实生效**
 *    manifest 声明了权限码但控制器曾完全没有校验，任何后台账号都能
 *    读写全部供应商密钥。这里用「无角色用户」验证 40301 拦截。
 */
class ApiContractTest extends AibaseTestCase
{
    protected AdminUser $plainUser;

    protected AdminUser $superUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAuthTables();

        $this->plainUser = AdminUser::create([
            'username' => 'plain_user',
            'password' => bcrypt('secret'),
            'name' => '普通管理员',
            'status' => 1,
        ]);

        $this->superUser = AdminUser::create([
            'username' => 'super_user',
            'password' => bcrypt('secret'),
            'name' => '超级管理员',
            'status' => 1,
        ]);

        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => '超级管理员',
            'code' => 'super_admin',
            'status' => 1,
        ]);

        DB::table('admin_user_roles')->insert([
            'user_id' => $this->superUser->id,
            'role_id' => $roleId,
        ]);
    }

    /**
     * 补建后台认证与权限相关表
     */
    protected function createAuthTables(): void
    {
        if (! Schema::hasTable('admin_users')) {
            Schema::create('admin_users', function ($table) {
                $table->bigIncrements('id');
                $table->string('username', 50)->unique();
                $table->string('password', 255);
                $table->string('name', 50)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('admin_roles')) {
            Schema::create('admin_roles', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 50);
                $table->string('code', 50)->unique();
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
            });
        }

        if (! Schema::hasTable('admin_permissions')) {
            Schema::create('admin_permissions', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100)->nullable();
                $table->string('code', 100)->unique();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('admin_role_permissions')) {
            Schema::create('admin_role_permissions', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('permission_id');
            });
        }
    }

    /* ─────────── 普通 post 不得重定向（F61/F62） ─────────── */

    /**
     * 写接口 + 空载荷 + 普通 post（无 JSON Accept 头）的组合清单
     *
     * 每个写接口都要覆盖：这是历史问题的直接复现路径。
     */
    public static function writeEndpointProvider(): array
    {
        return [
            '供应商新增' => ['post', '/admin/cmspro/aibase/api/providers'],
            '模型新增' => ['post', '/admin/cmspro/aibase/api/models'],
            '设置保存' => ['put', '/admin/cmspro/aibase/api/settings'],
            '默认模型保存' => ['put', '/admin/cmspro/aibase/api/settings/defaults'],
            '工作台对话' => ['post', '/admin/cmspro/aibase/api/workbench/chat'],
            '工作台嵌入' => ['post', '/admin/cmspro/aibase/api/workbench/embed'],
            '工作台重排' => ['post', '/admin/cmspro/aibase/api/workbench/rerank'],
            '工作台图像' => ['post', '/admin/cmspro/aibase/api/workbench/image'],
        ];
    }

    /**
     * 更新类接口单独一组：需先造真实记录，
     * 否则会先命中「记录不存在」(40401) 而不是参数校验失败
     */
    public static function updateEndpointProvider(): array
    {
        return [
            '供应商更新' => ['put', 'providers'],
            '模型更新' => ['put', 'models'],
        ];
    }

    #[DataProvider('writeEndpointProvider')]
    public function test_普通post校验失败不返回重定向(string $method, string $uri): void
    {
        // 关键：用 post()/put() 而不是 postJson()，不携带 Accept: application/json
        $response = $this->actingAs($this->superUser, 'admin')->{$method}($uri, []);

        $status = $response->getStatusCode();

        // 核心：只要不是 3xx 重定向即可（422 校验失败 / 200 业务处理 都是合法 JSON）
        $this->assertFalse(
            $status >= 300 && $status < 400,
            "{$method} {$uri} 返回了 {$status} 重定向——必须返回 JSON"
        );

        $body = json_decode($response->getContent(), true);

        $this->assertIsArray($body, "{$method} {$uri} 响应体不是合法 JSON（前端将解析失败）");
        $this->assertArrayHasKey('code', $body, '响应应包含统一业务码');
    }

    /**
     * 有必填字段的接口：空载荷必须 422
     *
     * 设置类接口没有必填项（空载荷等于「全用默认值」），不适用本条，
     * 单独用 test_设置接口空载荷返回统一JSON 覆盖。
     */
    public static function requiredFieldEndpointProvider(): array
    {
        return [
            '供应商新增' => ['post', '/admin/cmspro/aibase/api/providers'],
            '模型新增' => ['post', '/admin/cmspro/aibase/api/models'],
            '工作台对话' => ['post', '/admin/cmspro/aibase/api/workbench/chat'],
            '工作台嵌入' => ['post', '/admin/cmspro/aibase/api/workbench/embed'],
            '工作台重排' => ['post', '/admin/cmspro/aibase/api/workbench/rerank'],
            '工作台图像' => ['post', '/admin/cmspro/aibase/api/workbench/image'],
        ];
    }

    #[DataProvider('requiredFieldEndpointProvider')]
    public function test_有必填字段的接口空载荷返回422(string $method, string $uri): void
    {
        $response = $this->actingAs($this->superUser, 'admin')->{$method.'Json'}($uri, []);

        $this->assertSame(
            422,
            $response->getStatusCode(),
            "{$method} {$uri} 空载荷应返回 422"
        );

        $body = json_decode($response->getContent(), true);
        $this->assertIsArray($body, '校验失败响应必须是合法 JSON');
    }

    /**
     * 设置类接口无必填项，空载荷应按「全默认」处理，返回统一 JSON 结构
     */
    public function test_设置接口空载荷返回统一JSON(): void
    {
        foreach (['/admin/cmspro/aibase/api/settings', '/admin/cmspro/aibase/api/settings/defaults'] as $uri) {
            $response = $this->actingAs($this->superUser, 'admin')->putJson($uri, []);

            $body = json_decode($response->getContent(), true);

            $this->assertIsArray($body, "{$uri} 响应应为合法 JSON");
            $this->assertArrayHasKey('code', $body, "{$uri} 应含统一业务码");
            $this->assertFalse(
                $response->getStatusCode() >= 300 && $response->getStatusCode() < 400,
                "{$uri} 不得重定向"
            );
        }
    }

    /* ─────────── 权限拦截（F50） ─────────── */

    public function test_无权限用户被拒绝写供应商(): void
    {
        $response = $this->actingAs($this->plainUser, 'admin')->postJson(
            '/admin/cmspro/aibase/api/providers',
            ['name' => 'X', 'driver' => 'openai', 'base_url' => 'https://x.local']
        );

        $body = $response->json();

        $this->assertSame(40301, $body['code'] ?? null, '无权限用户应被拦截');
        $this->assertDatabaseMissing('app_cmspro_aibase_providers', ['name' => 'X']);
    }

    public function test_无权限用户被拒绝读供应商列表(): void
    {
        $response = $this->actingAs($this->plainUser, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers');

        $body = $response->json();

        $this->assertSame(40301, $body['code'] ?? null, '读接口同样需要权限');
    }

    public function test_无权限用户被拒绝访问设置(): void
    {
        $response = $this->actingAs($this->plainUser, 'admin')
            ->putJson('/admin/cmspro/aibase/api/settings', ['enabled' => 0]);

        $this->assertSame(40301, $response->json('code'), '设置接口需 settings.manage 权限');
    }

    public function test_无权限用户被拒绝访问工作台(): void
    {
        $response = $this->actingAs($this->plainUser, 'admin')->postJson(
            '/admin/cmspro/aibase/api/workbench/chat',
            ['prompt' => 'hi']
        );

        $this->assertSame(40301, $response->json('code'), '工作台需 workbench.use 权限');
    }

    public function test_超管不受权限限制(): void
    {
        // 超管应通过权限层，进入参数校验（空载荷 → 422）
        $response = $this->actingAs($this->superUser, 'admin')
            ->postJson('/admin/cmspro/aibase/api/providers', []);

        $this->assertNotSame(40301, $response->json('code'), '超管不应被权限拦截');
        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_未登录访问受保护接口不应穿透到控制器(): void
    {
        $response = $this->post('/admin/cmspro/aibase/api/providers', []);

        // 未登录时 auth:admin 中间件会引导登录（页面型重定向属框架既定行为），
        // 这里只断言「没有真的写入数据」，不强制要求 401——
        // 前端在已登录态下才调用这些接口，未登录的 302 到登录页是可接受的。
        $this->assertDatabaseCount('app_cmspro_aibase_providers', 0);
    }

    /**
     * 更新接口：先造记录，确保走到参数校验而非「记录不存在」
     */
    #[DataProvider('updateEndpointProvider')]
    public function test_更新接口普通post校验失败不返回重定向(string $method, string $resource): void
    {
        $id = $this->seedResource($resource);

        $response = $this->actingAs($this->superUser, 'admin')
            ->{$method}("/admin/cmspro/aibase/api/{$resource}/{$id}", []);

        $status = $response->getStatusCode();
        $this->assertFalse(
            $status >= 300 && $status < 400,
            "{$method} {$resource} 返回了 {$status} 重定向——必须返回 JSON"
        );

        $body = json_decode($response->getContent(), true);
        $this->assertIsArray($body, '响应体应为合法 JSON');
        $this->assertArrayHasKey('code', $body);
    }

    #[DataProvider('updateEndpointProvider')]
    public function test_更新接口json请求校验失败返回422(string $method, string $resource): void
    {
        $id = $this->seedResource($resource);

        $response = $this->actingAs($this->superUser, 'admin')
            ->{$method . 'Json'}("/admin/cmspro/aibase/api/{$resource}/{$id}", []);

        $this->assertSame(422, $response->getStatusCode(), "{$method} {$resource} 空载荷应返回 422");
    }

    /**
     * 造一条可更新的记录，返回其 ID
     */
    protected function seedResource(string $resource): int
    {
        $provider = $this->makeProvider(['name' => '契约测试供应商']);

        if ($resource === 'providers') {
            return $provider->id;
        }

        $model = $this->makeModel($provider, ['model_key' => 'contract-model']);

        return $model->id;
    }
}