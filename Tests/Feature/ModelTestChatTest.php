<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 模型列表「测试」按钮的对话接口
 *
 * 走真实路由与 SSE 响应。重点验证三件事：
 * 1. 只接受语言模型，其他类型要给出可读提示而不是让上游 404
 * 2. 消息数组按顺序进入请求体（多轮上下文要靠它）
 * 3. 上游错误被转成 error 事件，而不是 500 让前端白屏
 */
class ModelTestChatTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected ?MockHandler $mockHandler = null;

    /** @var array<int, array> 实际发出的请求体 */
    protected array $sentPayloads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAdminTables();
        $this->bindAdmin();
        $this->sentPayloads = [];
        $this->mockHandler = new MockHandler([]);
        $this->bindMockedDriver();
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

    protected function bindAdmin(): void
    {
        $this->admin = AdminUser::create([
            'username' => 'model_test_admin',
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

    public function mockClient(): Client
    {
        $stack = HandlerStack::create($this->mockHandler);

        $stack->push(\GuzzleHttp\Middleware::mapRequest(function ($request) {
            $this->sentPayloads[] = json_decode((string) $request->getBody(), true);

            return $request;
        }));

        return new Client(['handler' => $stack]);
    }

    protected function bindMockedDriver(): void
    {
        $test = $this;

        $this->app->bind(\App\Apps\CmsproAibase\Adapters\OpenAiDriver::class, function () use ($test) {
            return new class($test) extends \App\Apps\CmsproAibase\Adapters\OpenAiDriver {
                public function __construct(protected $test)
                {
                }

                protected function makeClient(\App\Apps\CmsproAibase\Models\Provider $provider): Client
                {
                    return $this->test->mockClient();
                }
            };
        });

        $this->app->forgetInstance(\App\Apps\CmsproAibase\Adapters\DriverRegistry::class);
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\ModelResolver::class);
        $this->app->forgetInstance(AiManager::class);
    }

    protected function seedModel(array $modelAttrs = []): Model
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            'api_key' => 'sk-mock-key',
            'connect_timeout' => 10,
            'request_timeout' => 60,
        ]);

        return $this->makeModel($provider, array_merge([
            'model_key' => 'gpt-4o-mini',
            'name' => '测试对话模型',
        ], $modelAttrs));
    }

    /**
     * 追加一条 SSE 流式响应
     */
    protected function pushSseResponse(array $texts): void
    {
        $body = '';

        foreach ($texts as $text) {
            $body .= 'data: ' . json_encode([
                'id' => 'chatcmpl-mock',
                'object' => 'chat.completion.chunk',
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'index' => 0,
                    'delta' => ['content' => $text],
                    'finish_reason' => null,
                ]],
            ], JSON_UNESCAPED_UNICODE) . "\n\n";
        }

        $body .= 'data: ' . json_encode([
            'id' => 'chatcmpl-mock',
            'object' => 'chat.completion.chunk',
            'model' => 'gpt-4o-mini',
            'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ], JSON_UNESCAPED_UNICODE) . "\n\n";

        $body .= "data: [DONE]\n\n";

        $this->mockHandler->append(new Response(
            200,
            ['Content-Type' => 'text/event-stream'],
            Utils::streamFor($body)
        ));
    }

    /**
     * 取流式响应正文
     *
     * Laravel 的 TestResponse 对 StreamedResponse 会把内容写入 php://output，
     * 这里用 capture 拿到完整事件流再断言。
     */
    protected function streamedBody($response): string
    {
        return $response->streamedContent();
    }

    /* ─────────── 正常路径 ─────────── */

    public function test_语言模型可以流式测试并收到增量(): void
    {
        $model = $this->seedModel();

        $this->pushSseResponse(['你好', '，', '世界']);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [['role' => 'user', 'content' => '打个招呼']],
            ]);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/event-stream; charset=utf-8');

        $body = $this->streamedBody($response);

        $this->assertStringContainsString('event: meta', $body);
        $this->assertStringContainsString('event: delta', $body);
        $this->assertStringContainsString('event: done', $body);
        $this->assertStringContainsString('你好', $body);
        $this->assertStringContainsString('世界', $body);
    }

    public function test_消息数组按顺序进入上游请求(): void
    {
        $model = $this->seedModel();
        $this->pushSseResponse(['收到']);

        // 必须消费流式响应：StreamedResponse 的回调是懒执行的，
        // 不 streamedContent() 的话上游请求根本不会发出，断言必然拿到空数组
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [
                    ['role' => 'system', 'content' => '你是助手'],
                    ['role' => 'user', 'content' => '第一问'],
                    ['role' => 'assistant', 'content' => '第一答'],
                    ['role' => 'user', 'content' => '第二问'],
                ],
            ])->streamedContent();

        $this->assertCount(1, $this->sentPayloads);

        $messages = $this->sentPayloads[0]['messages'];

        $this->assertSame('system', $messages[0]['role']);
        $this->assertSame('你是助手', $messages[0]['content']);
        $this->assertSame('第一问', $messages[1]['content']);
        $this->assertSame('assistant', $messages[2]['role']);
        $this->assertSame('第二问', $messages[3]['content']);
    }

    public function test_meta事件带回模型与供应商信息(): void
    {
        $model = $this->seedModel();
        $this->pushSseResponse(['ok']);

        $body = $this->streamedBody(
            $this->actingAs($this->admin, 'admin')
                ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                    'model_id' => $model->id,
                    'messages' => [['role' => 'user', 'content' => 'hi']],
                ])
        );

        $this->assertStringContainsString('"model_key":"gpt-4o-mini"', $body);
        $this->assertStringContainsString('"provider_name"', $body);
    }

    /* ─────────── 参数校验 ─────────── */

    public function test_非语言模型被拒绝(): void
    {
        $model = $this->seedModel(['type' => Model::TYPE_EMBEDDING, 'capability' => 'embedding']);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [['role' => 'user', 'content' => 'hi']],
            ]);

        $this->assertNotSame(0, $response->json('code'));
        $this->assertStringContainsString('不支持对话测试', (string) $response->json('message'));
        $this->assertCount(0, $this->sentPayloads, '不应发起上游请求');
    }

    public function test_缺少模型id时校验失败(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'messages' => [['role' => 'user', 'content' => 'hi']],
            ]);

        // model_id 改为可空后，model_id 与 provider_id+model_key 双缺省
        // 由 resolveTestModel 统一拒绝（40001），不再走字段校验错误
        $this->assertSame(40001, $response->json('code'));
        $this->assertStringContainsString('缺少模型 ID', (string) $response->json('message'));
        $this->assertCount(0, $this->sentPayloads, '不应发起上游请求');
    }

    public function test_未导入模型可按provider与model_key临时测试(): void
    {
        // 自动发现弹窗对未导入模型的测试：不创建模型记录，直接以
        // provider_id + model_key 构造临时模型驱动上游
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            'api_key' => 'sk-mock-key',
            'connect_timeout' => 10,
            'request_timeout' => 60,
        ]);

        $this->pushSseResponse(['临时']);

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'provider_id' => $provider->id,
                'model_key' => 'sapiens-unimported',
                'messages' => [['role' => 'user', 'content' => '临时测试']],
            ]);

        $response->assertOk();
        $body = $this->streamedBody($response);

        $this->assertStringContainsString('event: meta', $body);
        $this->assertStringContainsString('event: done', $body);
        $this->assertStringContainsString('临时', $body);

        // 上游请求体应使用临时 model_key，且本地未产生模型记录
        $this->assertNotEmpty($this->sentPayloads);
        $this->assertSame('sapiens-unimported', $this->sentPayloads[0]['model'] ?? null);
        $this->assertSame(0, Model::where('provider_id', $provider->id)->count());
    }

    public function test_空消息列表被拒绝(): void
    {
        $model = $this->seedModel();

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [],
            ]);

        $this->assertArrayHasKey('messages', $response->json('data') ?? []);
    }

    public function test_非法角色被拒绝(): void
    {
        $model = $this->seedModel();

        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [['role' => 'hacker', 'content' => 'hi']],
            ]);

        $errors = $response->json('data') ?? [];
        $this->assertTrue(
            isset($errors['messages.0.role']) || isset($errors['messages']),
            '非法角色应触发校验错误，实际：' . json_encode($errors, JSON_UNESCAPED_UNICODE)
        );
    }

    public function test_模型不存在时返回业务错误(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => 99999,
                'messages' => [['role' => 'user', 'content' => 'hi']],
            ]);

        $this->assertNotSame(0, $response->json('code'));
    }

    /* ─────────── 上游错误 ─────────── */

    public function test_上游鉴权失败转成error事件(): void
    {
        $model = $this->seedModel();

        $this->mockHandler->append(new Response(
            401,
            ['Content-Type' => 'application/json'],
            json_encode(['error' => ['message' => 'Invalid API key']])
        ));

        $body = $this->streamedBody(
            $this->actingAs($this->admin, 'admin')
                ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                    'model_id' => $model->id,
                    'messages' => [['role' => 'user', 'content' => 'hi']],
                ])
        );

        $this->assertStringContainsString('event: error', $body);
        $this->assertStringContainsString('鉴权失败', $body);
        $this->assertStringContainsString('"type":"auth"', $body);
    }

    public function test_上游错误也带回原始错误详情(): void
    {
        $model = $this->seedModel();

        $this->mockHandler->append(new Response(
            400,
            ['Content-Type' => 'application/json'],
            json_encode(['error' => ['message' => 'model_not_found: gpt-4o-mini']])
        ));

        $body = $this->streamedBody(
            $this->actingAs($this->admin, 'admin')
                ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                    'model_id' => $model->id,
                    'messages' => [['role' => 'user', 'content' => 'hi']],
                ])
        );

        $this->assertStringContainsString('event: error', $body);
        // 原始错误必须保留，否则管理员无法判断是模型名写错还是参数不合法
        $this->assertStringContainsString('model_not_found', $body);
    }

    /* ─────────── 使用记录 ─────────── */

    public function test_测试调用写入调用日志(): void
    {
        $model = $this->seedModel();
        $this->pushSseResponse(['ok']);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/cmspro/aibase/api/models/test-chat', [
                'model_id' => $model->id,
                'messages' => [['role' => 'user', 'content' => 'hi']],
            ])->streamedContent();

        $log = DB::table('app_cmspro_aibase_logs')->where('consumer', 'model.test')->first();

        $this->assertNotNull($log, '测试调用应留下日志，便于核对是否有额外消耗');
    }
}