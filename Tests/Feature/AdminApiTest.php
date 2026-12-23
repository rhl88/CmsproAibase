<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Log;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\Schema;

/**
 * 后台接口测试
 *
 * 覆盖路由注册、参数校验、权限边界与关键业务规则（如默认模型不可直接删除）。
 * 用真实 HTTP 请求走完整中间件栈，确保控制器与路由挂载无误。
 */
class AdminApiTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAdminTables();

        $this->admin = AdminUser::create([
            'username' => 'aibase_admin',
            'password' => bcrypt('secret'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        // 绑定超管角色：这些用例验证的是业务逻辑（参数校验、数据一致性），
        // 权限拦截由 ApiContractTest 单独覆盖，不在这里重复干扰。
        $roleId = \Illuminate\Support\Facades\DB::table('admin_roles')->insertGetId([
            'name' => '超级管理员',
            'code' => 'super_admin',
            'status' => 1,
        ]);
        \Illuminate\Support\Facades\DB::table('admin_user_roles')->insert([
            'user_id' => $this->admin->id,
            'role_id' => $roleId,
        ]);

        // 标记应用已启用，供 Ai::installed() 之类的探测通过
        \Illuminate\Support\Facades\DB::table('apps')->insert([
            'app_id' => 'cmspro.aibase',
            'name' => 'AI基座',
            'status' => 1,
        ]);
    }

    /**
     * 补建后台认证所需表
     */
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

    /* ─────────── 页面路由 ─────────── */

    /**
     * 断言某个字段有校验错误
     *
     * 框架在 bootstrap/app.php 里把 ValidationException 统一包装为
     * ApiResponse::error(40201, ..., $e->errors())，因此错误明细位于
     * data 下面，不是 Laravel 默认的顶层 errors 键。
     */
    protected function assertValidationError($response, string $field): void
    {
        $errors = $response->json('data') ?? [];

        $this->assertArrayHasKey($field, $errors, "响应中应包含字段 {$field} 的校验错误，实际：" . json_encode($errors, JSON_UNESCAPED_UNICODE));
    }

    public function test_后台页面均可访问(): void
    {
        $pages = [
            '/admin/cmspro/aibase',
            '/admin/cmspro/aibase/dashboard',
            '/admin/cmspro/aibase/providers',
            '/admin/cmspro/aibase/providers/form',
            '/admin/cmspro/aibase/models',
            '/admin/cmspro/aibase/models/form',
            '/admin/cmspro/aibase/defaults',
            '/admin/cmspro/aibase/workbench',
            '/admin/cmspro/aibase/usage',
            '/admin/cmspro/aibase/logs',
            '/admin/cmspro/aibase/api-test',
            '/admin/cmspro/aibase/settings',
        ];

        foreach ($pages as $url) {
            $response = $this->actingAs($this->admin, 'admin')->get($url);

            $this->assertSame(200, $response->getStatusCode(), "页面 {$url} 应可访问");
        }
    }

    public function test_未登录访问后台页面被拦截(): void
    {
        $response = $this->get('/admin/cmspro/aibase/dashboard');

        $this->assertNotSame(200, $response->getStatusCode(), '未登录不应能访问后台页面');
    }

    /**
     * 接口测试页（调用日志下的新增菜单）
     *
     * 页面由 ApiTestController 渲染，标题与左栏「接口配置」卡都在响应里。
     */
    public function test_接口测试页可访问且包含页面标识(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->get('/admin/cmspro/aibase/api-test');

        $this->assertSame(200, $response->getStatusCode(), '接口测试页应可访问');
        $this->assertStringContainsString('接口测试', $response->getContent());
        // 「接口配置」必须是标题行左侧的标题元素，不是页面上任意出现的字样
        $this->assertStringContainsString(
            '<span class="test-card-head-title">接口配置</span>',
            $response->getContent(),
            '接口配置标题应位于卡片标题行左侧'
        );
    }

    /**
     * 无权限用户访问接口测试页应被拦截
     *
     * 接口测试页与测试工作台共用 workbench.use 权限，
     * 不绑定任何角色的账号应拿到 403 提示页而非页面内容。
     */
    public function test_无权限用户访问接口测试页被拒绝(): void
    {
        $plain = AdminUser::create([
            'username' => 'aibase_no_role',
            'password' => bcrypt('secret'),
            'name' => '无角色管理员',
            'status' => 1,
        ]);

        $response = $this->actingAs($plain, 'admin')->get('/admin/cmspro/aibase/api-test');

        $this->assertSame(403, $response->getStatusCode(), '无权限用户访问接口测试页应返回 403');
        $this->assertStringNotContainsString('接口配置', $response->getContent(), '403 提示页不应渲染页面内容');
    }

    /* ─────────── 供应商接口 ─────────── */

    public function test_创建供应商(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/providers', [
            'name' => 'DeepSeek',
            'driver' => 'openai',
            'base_url' => 'https://api.deepseek.com/v1/',
            'api_key' => 'sk-test-123456',
            'connect_timeout' => 10,
            'request_timeout' => 90,
        ]);

        $response->assertJsonPath('code', 0);

        $provider = Provider::first();
        $this->assertSame('DeepSeek', $provider->name);
        $this->assertSame('https://api.deepseek.com/v1', $provider->base_url, '末尾斜杠应被去除');
        $this->assertSame('sk-test-123456', $provider->api_key, '密钥应能正确解密读回');
    }

    public function test_创建供应商缺少必填项返回校验错误(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/providers', [
            'name' => '',
            'driver' => '',
        ]);

        $response->assertStatus(422);
        $this->assertValidationError($response, 'name');
        $this->assertValidationError($response, 'driver');
        $this->assertValidationError($response, 'base_url');
    }

    public function test_创建供应商拒绝未知驱动(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/providers', [
            'name' => '非法协议',
            'driver' => 'not-a-real-driver',
            'base_url' => 'https://x.com/v1',
        ]);

        $response->assertStatus(422);
        $this->assertValidationError($response, 'driver');
    }

    public function test_供应商列表不泄漏完整密钥(): void
    {
        $this->makeProvider(['api_key' => 'sk-very-secret-key-value']);

        $response = $this->actingAs($this->admin, 'admin')->getJson('/admin/cmspro/aibase/api/providers');

        $body = $response->getContent();

        $this->assertStringNotContainsString('sk-very-secret-key-value', $body, '列表接口不得返回完整密钥');
        $this->assertStringContainsString('sk-v****alue', $body, '应返回脱敏值');
    }

    /**
     * 详情接口返回明文密钥（表单明文显示需求）
     *
     * 列表页仍脱敏（防肩窥），但编辑表单要让管理员看到并复制完整密钥——
     * 脱敏值复制出来不可用。两者是有意区别，不是遗漏。
     */
    public function test_供应商详情返回明文密钥供编辑回填(): void
    {
        $provider = $this->makeProvider(['api_key' => 'sk-full-key-for-copy-9988']);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers/' . $provider->id);

        $data = $response->json('data');

        $this->assertSame('sk-full-key-for-copy-9988', $data['api_key'], '详情应返回明文密钥');
        $this->assertTrue($data['api_key_set']);
        // 脱敏字段仍保留，供其他场景使用
        $this->assertSame('sk-f****9988', $data['api_key_masked']);
    }

    /**
     * 列表接口仍脱敏（与详情接口的明文形成对照）
     */
    public function test_列表与详情的密钥显隐策略不同(): void
    {
        $provider = $this->makeProvider(['api_key' => 'sk-policy-check-4321']);

        $listBody = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers')->getContent();

        $detailBody = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers/' . $provider->id)->getContent();

        $this->assertStringNotContainsString('sk-policy-check-4321', $listBody, '列表应脱敏');
        $this->assertStringContainsString('sk-policy-check-4321', $detailBody, '详情应明文');
    }

    /**
     * 表单回填明文后原样提交，密钥不应被破坏
     *
     * 编辑页现在把明文填进输入框，用户只改名称时会把同一串密钥再提交一次。
     * 加密是幂等的（解密后再加密），值必须保持一致，否则用户改个名字
     * 就把密钥搞坏了，下次调用全部 401。
     */
    public function test_回填明文后原样提交密钥不变(): void
    {
        $provider = $this->makeProvider(['api_key' => 'sk-roundtrip-7788']);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/providers/' . $provider->id, [
            'name' => '只改了名称',
            'driver' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'api_key' => 'sk-roundtrip-7788', // 表单回填的明文原样提交
        ])->assertOk();

        $fresh = \App\Apps\CmsproAibase\Models\Provider::find($provider->id);

        $this->assertSame('sk-roundtrip-7788', $fresh->api_key, '密钥应仍可正确解密');
        $this->assertSame('只改了名称', $fresh->name);
    }

    public function test_编辑供应商时不填密钥保留原值(): void
    {
        $provider = $this->makeProvider(['api_key' => 'sk-original-key-123']);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/providers/' . $provider->id, [
            'name' => '改名后的供应商',
            'driver' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'api_key' => '',
        ])->assertJsonPath('code', 0);

        $fresh = Provider::find($provider->id);
        $this->assertSame('改名后的供应商', $fresh->name);
        $this->assertSame('sk-original-key-123', $fresh->api_key, '留空密钥不应覆盖原值');
    }

    public function test_供应商下有模型时拒绝删除(): void
    {
        $provider = $this->makeProvider();
        $this->makeModel($provider);

        $response = $this->actingAs($this->admin, 'admin')
            ->deleteJson('/admin/cmspro/aibase/api/providers/' . $provider->id);

        $response->assertJsonPath('code', 40001);
        $this->assertSame(1, Provider::count(), '应拒绝删除而非留下孤儿模型');
    }

    public function test_供应商无模型时可删除(): void
    {
        $provider = $this->makeProvider();

        $this->actingAs($this->admin, 'admin')
            ->deleteJson('/admin/cmspro/aibase/api/providers/' . $provider->id)
            ->assertJsonPath('code', 0);

        $this->assertSame(0, Provider::count());
    }

    /* ─────────── 模型接口 ─────────── */

    public function test_创建模型(): void
    {
        $provider = $this->makeProvider();

        $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/models', [
            'provider_id' => $provider->id,
            'model_key' => 'deepseek-chat',
            'name' => 'DeepSeek 对话',
            'type' => 'language',
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true],
            'context_window' => 65536,
            'pricing' => ['input' => 0.001, 'output' => 0.002],
        ])->assertJsonPath('code', 0);

        $model = Model::first();
        $this->assertSame('deepseek-chat', $model->model_key);
        $this->assertTrue($model->can('tools'));
        $this->assertSame(65536, $model->context_window);
    }

    public function test_列表为图文多模态模型添加多模态标记(): void
    {
        $provider = $this->makeProvider();

        $multimodal = $this->makeModel($provider, [
            'model_key' => 'gpt-4o',
            'name' => 'GPT-4o',
            'type' => 'language',
            'abilities' => ['stream' => true, 'vision' => true],
        ]);
        $textOnly = $this->makeModel($provider, [
            'model_key' => 'deepseek-chat',
            'name' => 'DeepSeek 对话',
            'type' => 'language',
            'abilities' => ['stream' => true, 'vision' => false],
        ]);

        $this->assertTrue($multimodal->isMultimodal());
        $this->assertFalse($textOnly->isMultimodal());

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/models');
        $response->assertJsonPath('code', 0);

        $items = collect($response->json('data'))->keyBy('id');
        $this->assertTrue($items[$multimodal->id]['is_multimodal']);
        $this->assertFalse($items[$textOnly->id]['is_multimodal']);
    }

    public function test_模型类型非法被拒绝(): void
    {
        $provider = $this->makeProvider();

        $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/models', [
            'provider_id' => $provider->id,
            'model_key' => 'x',
            'name' => 'X',
            'type' => 'unknown-type',
        ])->assertStatus(422);
    }

    public function test_同一供应商下重复模型被拒绝(): void
    {
        $provider = $this->makeProvider();
        $this->makeModel($provider, ['model_key' => 'dup-model']);

        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/models', [
            'provider_id' => $provider->id,
            'model_key' => 'dup-model',
            'name' => '重复',
            'type' => 'language',
        ]);

        $response->assertStatus(422);
        $this->assertValidationError($response, 'model_key');
    }

    public function test_不同供应商可使用相同模型标识(): void
    {
        $providerA = $this->makeProvider(['name' => 'A']);
        $providerB = $this->makeProvider(['name' => 'B']);

        $this->makeModel($providerA, ['model_key' => 'same']);

        $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/models', [
            'provider_id' => $providerB->id,
            'model_key' => 'same',
            'name' => '同名模型',
            'type' => 'language',
        ])->assertJsonPath('code', 0);

        $this->assertSame(2, Model::where('model_key', 'same')->count());
    }

    public function test_默认模型不可直接删除(): void
    {
        $provider = $this->makeProvider();
        $model = $this->makeModel($provider);

        // 设为默认
        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings/defaults', [
            'language' => $model->id,
        ])->assertJsonPath('code', 0);

        $response = $this->actingAs($this->admin, 'admin')
            ->deleteJson('/admin/cmspro/aibase/api/models/' . $model->id);

        $response->assertJsonPath('code', 40002);
        $this->assertSame(1, Model::count(), '应提示先更换默认模型而非直接删除');
    }

    /* ─────────── 批量删除 ─────────── */

    public function test_批量删除多个模型(): void
    {
        $provider = $this->makeProvider();
        $models = [
            $this->makeModel($provider, ['model_key' => 'batch-a', 'name' => '批量A']),
            $this->makeModel($provider, ['model_key' => 'batch-b', 'name' => '批量B']),
        ];
        // 不在勾选范围内的模型必须保留
        $keep = $this->makeModel($provider, ['model_key' => 'keep-me', 'name' => '保留']);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/batch-delete',
            ['ids' => [$models[0]->id, $models[1]->id]]
        );

        $response->assertJsonPath('code', 0);
        $this->assertSame(2, $response->json('data.deleted'), '返回的删除条数应与勾选一致');
        $this->assertSame(1, Model::count());
        $this->assertSame($keep->id, Model::first()->id);
    }

    public function test_批量删除含默认模型时整批拒绝(): void
    {
        $provider = $this->makeProvider();
        $normal = $this->makeModel($provider, ['model_key' => 'normal', 'name' => '普通模型']);
        $default = $this->makeModel($provider, ['model_key' => 'default-one', 'name' => '默认模型']);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings/defaults', [
            'language' => $default->id,
        ])->assertJsonPath('code', 0);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/batch-delete',
            ['ids' => [$normal->id, $default->id]]
        );

        $response->assertJsonPath('code', 40002);
        $this->assertStringContainsString('默认模型', $response->json('message'));
        $this->assertSame(2, Model::count(), '整批拒绝时不得删掉任何一条');
    }

    public function test_批量删除空勾选返回校验错误(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/batch-delete', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonPath('code', 40201);
    }

    public function test_批量删除已不存在的模型返回40401(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/batch-delete', ['ids' => [99999]])
            ->assertJsonPath('code', 40401);
    }

    public function test_批量删除去重后只删一次(): void
    {
        $provider = $this->makeProvider();
        $model = $this->makeModel($provider, ['model_key' => 'dup-id']);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/batch-delete',
            ['ids' => [$model->id, $model->id]]
        );

        $response->assertJsonPath('code', 0);
        $this->assertSame(1, $response->json('data.deleted'), '重复 ID 应去重');
        $this->assertSame(0, Model::count());
    }

    /* ─────────── 默认模型接口 ─────────── */

    public function test_默认模型类型不匹配时拒绝(): void
    {
        $provider = $this->makeProvider();
        $embedding = $this->makeModel($provider, [
            'model_key' => 'embed',
            'type' => Model::TYPE_EMBEDDING,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings/defaults', [
            'language' => $embedding->id,
        ]);

        $response->assertJsonPath('code', 40001);
    }

    public function test_默认模型保存后可读回(): void
    {
        $provider = $this->makeProvider();
        $model = $this->makeModel($provider);

        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings/defaults', [
            'language' => $model->id,
        ])->assertJsonPath('code', 0);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/settings/defaults');

        $response->assertJsonPath('code', 0);
        $this->assertSame($model->id, $response->json('data.language.model_id'));
        $this->assertTrue($response->json('data.language.valid'));
    }

    /* ─────────── 设置接口 ─────────── */

    public function test_保存基座设置(): void
    {
        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings', [
            'enabled' => 1,
            'request_timeout' => 180,
            'connect_timeout' => 20,
            'max_retries' => 3,
            'log_retention_days' => 14,
            'record_payload' => 0,
        ])->assertJsonPath('code', 0);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/settings');

        $this->assertSame('180', $response->json('data.request_timeout'));
        $this->assertSame('14', $response->json('data.log_retention_days'));
    }

    public function test_设置接口忽略白名单外的键(): void
    {
        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings', [
            'enabled' => 1,
            // 试图篡改其他应用配置
            'evil_key' => 'hacked',
        ])->assertJsonPath('code', 0);

        $this->assertSame(
            0,
            \App\Models\ConfigItem::where('code', 'app_cmspro_aibase_evil_key')->count(),
            '白名单外的键必须被忽略'
        );
    }

    public function test_设置项超出范围被拒绝(): void
    {
        $this->actingAs($this->admin, 'admin')->putJson('/admin/cmspro/aibase/api/settings', [
            'request_timeout' => 99999,
        ])->assertStatus(422);
    }

    /* ─────────── 概览与统计 ─────────── */

    public function test_概览返回配置检查项(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/stats');

        $response->assertJsonPath('code', 0);

        $checklist = $response->json('data.checklist');
        $this->assertIsArray($checklist);
        $this->assertNotEmpty($checklist);

        foreach ($checklist as $item) {
            $this->assertArrayHasKey('label', $item);
            $this->assertArrayHasKey('done', $item);
            $this->assertArrayHasKey('url', $item);
        }
    }

    public function test_概览统计反映真实数据(): void
    {
        $provider = $this->makeProvider();
        $model = $this->makeModel($provider);

        Log::create([
            'request_id' => 'test-req',
            'consumer' => 'cmspro.test',
            'operation' => 'chat',
            'provider_id' => $provider->id,
            'provider_name' => $provider->name,
            'model_id' => $model->id,
            'model_key' => $model->model_key,
            'total_tokens' => 100,
            'status' => 1,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/stats');

        $this->assertSame(1, $response->json('data.providers.total'));
        $this->assertSame(1, $response->json('data.models.by_type.language'));
        $this->assertSame(1, $response->json('data.recent.calls'));
        $this->assertSame(100, $response->json('data.recent.tokens'));
    }

    public function test_用量按调用方分组(): void
    {
        foreach ([['cmspro.aicontent', 100], ['cmspro.aicontent', 50], ['cmspro.blog', 30]] as $i => $item) {
            Log::create([
                'request_id' => 'req-' . $i,
                'consumer' => $item[0],
                'operation' => 'chat',
                'total_tokens' => $item[1],
                'status' => 1,
            ]);
        }

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/usage/breakdown?dimension=consumer');

        $items = $response->json('data.items');

        $this->assertSame('cmspro.aicontent', $items[0]['name']);
        $this->assertSame(2, $items[0]['calls']);
        $this->assertSame(150, $items[0]['tokens']);
    }

    public function test_补收接口拒绝非处理中日志(): void
    {
        $log = Log::create([
            'request_id' => 'collect-req-1',
            'operation' => 'video',
            'model_key' => 'some-video',
            'status' => 1,
            'response_payload' => json_encode(['videos' => [], 'task_id' => 'video-1']),
        ]);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/usage/logs/' . $log->id . '/collect')
            ->assertStatus(400)
            ->assertJsonPath('code', 40901);
    }

    public function test_补收接口返回404当日志不存在(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/usage/logs/999999/collect')
            ->assertStatus(404)
            ->assertJsonPath('code', 40401);
    }

    public function test_日志列表支持按状态筛选(): void
    {
        Log::create(['request_id' => 'ok-1', 'operation' => 'chat', 'status' => 1, 'total_tokens' => 10]);
        Log::create([
            'request_id' => 'fail-1',
            'operation' => 'chat',
            'status' => 0,
            'error_type' => 'auth',
            'error_message' => '密钥无效',
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/usage/logs?status=0');

        $this->assertSame(1, $response->json('count'));
        $this->assertSame('fail-1', $response->json('data.0.request_id'));
    }

    public function test_日志详情可查看(): void
    {
        $log = Log::create([
            'request_id' => 'detail-1',
            'operation' => 'chat',
            'status' => 1,
            'total_tokens' => 20,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/usage/logs/' . $log->id);

        $response->assertJsonPath('code', 0);
        $this->assertSame('detail-1', $response->json('data.request_id'));
    }

    public function test_不存在的日志返回404业务码(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/usage/logs/99999');

        $response->assertJsonPath('code', 40401);
    }

    /**
     * 接口测试代理端点（对接任意 OpenAI 兼容上游）
     *
     * 守卫用例：参数校验与权限边界。上游 HTTP 转发逻辑不做集成测试。
     */

    /* ─────────── 接口测试代理 ─────────── */

    public function test_接口测试代理缺base_url返回校验错误(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/api-test/chat', [
            'model' => 'gpt-test',
            'messages' => [['role' => 'user', 'content' => '你好']],
        ]);

        $response->assertStatus(422);
        $this->assertValidationError($response, 'base_url');
    }

    public function test_接口测试模型列表缺base_url返回校验错误(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/api-test/models', []);

        $response->assertStatus(422);
        $this->assertValidationError($response, 'base_url');

        // 地址必须 http/https 开头（SSRF 基础防线）
        $invalid = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/api-test/models', [
            'base_url' => 'ftp://internal-server/files',
        ]);

        $invalid->assertStatus(422);
        $this->assertValidationError($invalid, 'base_url');
    }

    /**
     * 无权限用户访问接口测试代理应被拒绝
     *
     * 代理端点与接口测试页共用 workbench.use 权限：
     * 不绑定任何角色的账号应拿到 40301 业务码（HTTP 200 JSON）而非转发上游。
     */
    public function test_无权限用户访问接口测试代理被拒绝(): void
    {
        $plain = AdminUser::create([
            'username' => 'aibase_proxy_no_role',
            'password' => bcrypt('secret'),
            'name' => '无角色代理管理员',
            'status' => 1,
        ]);

        $response = $this->actingAs($plain, 'admin')->postJson('/admin/cmspro/aibase/api/api-test/chat', [
            'base_url' => 'https://api.example.com/v1',
            'model' => 'gpt-test',
            'messages' => [['role' => 'user', 'content' => '你好']],
        ]);

        $this->assertSame(40301, $response->json('code'), '无权限用户应拿到 40301 业务码');
    }

    /* ─────────── 工作台错误处理 ─────────── */

    public function test_工作台未配置模型时返回可操作提示(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/workbench/chat', [
            'prompt' => '你好',
        ]);

        // 未配置模型时应是业务错误码而非 500
        $this->assertSame(40010, $response->json('code'));
        $this->assertStringContainsString('供应商', $response->json('message'));
    }

    public function test_工作台空提示词被拒绝(): void
    {
        $this->actingAs($this->admin, 'admin')->postJson('/admin/cmspro/aibase/api/workbench/chat', [
            'prompt' => '',
        ])->assertStatus(422);
    }

    /**
     * 配置项标签长度（U58）
     *
     * 设置页标签直接取 manifest 的 title，超长会在 80px 宽的
     * layui-form-label 里换行，把整行表单撑高错位。
     */
    public function test_配置项标签不超过五个汉字(): void
    {
        $manifest = json_decode(
            file_get_contents(base_path('app/Apps/CmsproAibase/manifest.json')),
            true
        );

        $this->assertIsArray($manifest, 'manifest.json 应可解析');

        $violations = [];

        foreach ($manifest['config_groups'] ?? [] as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $title = (string) ($item['title'] ?? '');
                $length = mb_strlen($title, 'UTF-8');

                if ($length > 5) {
                    $violations[] = "{$item['name']} = 「{$title}」({$length} 字)";
                }

                $this->assertNotSame('', $title, "{$item['name']} 缺少 title");
            }
        }

        $this->assertSame([], $violations, "以下配置项标签超过 5 个汉字：\n" . implode("\n", $violations));
    }
}