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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 模型列表「测试」按钮的向量 / 重排 / 图像三种测试
 *
 * 对话测试由 ModelTestChatTest 覆盖，这里补另外三类：
 * 它们的请求体与返回结构完全不同，共用一个接口必然出错。
 *
 * 重点验证「类型守卫」：把对话请求发给 /embeddings 会得到语焉不详的 400，
 * 必须在后端就明确拒绝并说明原因。
 */
class ModelCapabilityTestTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected ?MockHandler $mockHandler = null;

    /** @var array<int, array> */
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
            'username' => 'cap_test_admin',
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
            $this->sentPayloads[] = [
                'uri' => (string) $request->getUri(),
                'body' => json_decode((string) $request->getBody(), true),
            ];

            return $request;
        }));

        return new Client(['handler' => $stack]);
    }

    protected function bindMockedDriver(): void
    {
        $test = $this;

        foreach ([
            \App\Apps\CmsproAibase\Adapters\OpenAiDriver::class,
        ] as $driverClass) {
            $this->app->bind($driverClass, function () use ($test, $driverClass) {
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
        }

        $this->app->forgetInstance(\App\Apps\CmsproAibase\Adapters\DriverRegistry::class);
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\ModelResolver::class);
        $this->app->forgetInstance(AiManager::class);
    }

    protected function seedModel(string $type, array $attrs = []): Model
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            'api_key' => 'sk-mock',
            'connect_timeout' => 10,
            'request_timeout' => 60,
        ]);

        return $this->makeModel($provider, array_merge([
            'model_key' => $type . '-model',
            'name' => '测试' . $type,
            'type' => $type,
            'capability' => match ($type) {
                Model::TYPE_EMBEDDING => 'embedding',
                Model::TYPE_RERANK => 'rerank',
                Model::TYPE_IMAGE => 'image',
                default => 'chat',
            },
        ], $attrs));
    }

    protected function pushJson(array $body, int $status = 200): void
    {
        $this->mockHandler->append(new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($body)
        ));
    }

    /* ─────────── 向量 ─────────── */

    public function test_向量测试返回维度与相似度(): void
    {
        $model = $this->seedModel(Model::TYPE_EMBEDDING);

        // 两段语义相近文本，相似度应明显偏高
        $this->pushJson([
            'object' => 'list',
            'data' => [
                ['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3, 0.4]],
                ['object' => 'embedding', 'index' => 1, 'embedding' => [0.1, 0.2, 0.3, 0.4]],
            ],
            'usage' => ['prompt_tokens' => 8, 'total_tokens' => 8],
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-embed',
            [
                'model_id' => $model->id,
                'text_a' => '如何重置账号密码',
                'text_b' => '忘记登录密码了怎么找回',
            ]
        );

        $response->assertOk()->assertJsonPath('code', 0);

        $this->assertSame(2, $response->json('data.count'));
        $this->assertSame(4, $response->json('data.dimensions'));
        // 两个向量完全一致时相似度必须是 1
        $this->assertEqualsWithDelta(1.0, $response->json('data.similarity'), 0.0001);
        $this->assertCount(4, $response->json('data.preview'));
    }

    public function test_向量测试支持只传一段文本(): void
    {
        $model = $this->seedModel(Model::TYPE_EMBEDDING);

        $this->pushJson([
            'data' => [['embedding' => [0.5, 0.6]]],
            'usage' => [],
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-embed',
            ['model_id' => $model->id, 'text_a' => '只有一段']
        );

        $response->assertOk();
        $this->assertSame(1, $response->json('data.count'));
        $this->assertNull($response->json('data.similarity'), '单段文本算不出相似度');
    }

    public function test_向量测试拒绝其他类型模型(): void
    {
        $model = $this->seedModel(Model::TYPE_LANGUAGE);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-embed',
            ['model_id' => $model->id, 'text_a' => 'hi']
        );

        $this->assertNotSame(0, $response->json('code'));
        $this->assertStringContainsString('不能用于向量测试', (string) $response->json('message'));
        $this->assertCount(0, $this->sentPayloads, '不应发起上游请求');
    }

    public function test_向量测试缺少文本时校验失败(): void
    {
        $model = $this->seedModel(Model::TYPE_EMBEDDING);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-embed',
            ['model_id' => $model->id]
        );

        $this->assertArrayHasKey('text_a', $response->json('data') ?? []);
    }

    /* ─────────── 重排 ─────────── */

    public function test_重排测试按得分返回排序结果(): void
    {
        $model = $this->seedModel(Model::TYPE_RERANK);

        $this->pushJson([
            'results' => [
                ['index' => 0, 'relevance_score' => 0.93],
                ['index' => 2, 'relevance_score' => 0.41],
                ['index' => 1, 'relevance_score' => 0.02],
            ],
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-rerank',
            [
                'model_id' => $model->id,
                'query' => '如何提高检索准确率',
                'documents' => "使用重排模型对召回结果做精排\n今天天气不错\n向量检索通过语义相似度召回",
            ]
        );

        $response->assertOk()->assertJsonPath('code', 0);

        $items = $response->json('data.items');

        $this->assertCount(3, $items);
        $this->assertSame(0, $items[0]['index']);
        $this->assertSame(0.93, $items[0]['score']);
        // 文档正文要回填，管理员才能判断排序是否合理
        $this->assertStringContainsString('重排模型', $items[0]['document']);
    }

    public function test_重排测试要求至少两行文档(): void
    {
        $model = $this->seedModel(Model::TYPE_RERANK);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-rerank',
            [
                'model_id' => $model->id,
                'query' => '查询',
                'documents' => '只有一行',
            ]
        );

        $this->assertNotSame(0, $response->json('code'));
        $this->assertStringContainsString('两行', (string) $response->json('message'));
    }

    public function test_重排测试拒绝其他类型模型(): void
    {
        $model = $this->seedModel(Model::TYPE_LANGUAGE);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-rerank',
            ['model_id' => $model->id, 'query' => 'q', 'documents' => "a\nb"]
        );

        $this->assertStringContainsString('不能用于重排测试', (string) $response->json('message'));
    }

    /* ─────────── 图像 ─────────── */

    public function test_图像测试返回可渲染的图片地址(): void
    {
        $model = $this->seedModel(Model::TYPE_IMAGE);

        $this->pushJson([
            'data' => [
                ['url' => 'https://cdn.example.com/cat.png'],
            ],
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-image',
            ['model_id' => $model->id, 'prompt' => '一只戴眼镜的橘猫']
        );

        $response->assertOk()->assertJsonPath('code', 0);

        $images = $response->json('data.images');

        $this->assertCount(1, $images);
        $this->assertSame('https://cdn.example.com/cat.png', $images[0]['url']);
    }

    public function test_图像测试把b64补成data_url(): void
    {
        $model = $this->seedModel(Model::TYPE_IMAGE);

        $this->pushJson([
            'data' => [
                ['b64_json' => 'iVBORw0KGgo='],
            ],
        ]);

        $images = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-image',
            ['model_id' => $model->id, 'prompt' => '猫']
        )->json('data.images');

        // 前端 <img src> 不能直接吃裸 base64
        $this->assertStringStartsWith('data:image/png;base64,', $images[0]['url']);
    }

    public function test_图像测试传递尺寸参数(): void
    {
        $model = $this->seedModel(Model::TYPE_IMAGE);

        $this->pushJson(['data' => [['url' => 'https://x/y.png']]]);

        $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-image',
            ['model_id' => $model->id, 'prompt' => '猫', 'size' => '1024x1024']
        )->assertOk();

        $this->assertSame('1024x1024', $this->sentPayloads[0]['body']['size'] ?? null);
    }

    public function test_图像测试拒绝其他类型模型(): void
    {
        $model = $this->seedModel(Model::TYPE_LANGUAGE);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-image',
            ['model_id' => $model->id, 'prompt' => '猫']
        );

        $this->assertStringContainsString('不能用于图像测试', (string) $response->json('message'));
    }

    public function test_图像测试缺少提示词时校验失败(): void
    {
        $model = $this->seedModel(Model::TYPE_IMAGE);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-image',
            ['model_id' => $model->id]
        );

        $this->assertArrayHasKey('prompt', $response->json('data') ?? []);
    }

    /* ─────────── 通用 ─────────── */

    public function test_模型不存在时返回业务错误(): void
    {
        foreach (['test-embed', 'test-rerank', 'test-image'] as $endpoint) {
            $response = $this->actingAs($this->admin, 'admin')->postJson(
                '/admin/cmspro/aibase/api/models/' . $endpoint,
                [
                    'model_id' => 99999,
                    'text_a' => 'a',
                    'query' => 'q',
                    'documents' => "x\ny",
                    'prompt' => 'p',
                ]
            );

            $this->assertNotSame(0, $response->json('code'), "{$endpoint} 应报模型不存在");
            $this->assertStringContainsString('不存在', (string) $response->json('message'));
        }
    }

    public function test_上游错误转成业务错误并带原始详情(): void
    {
        $model = $this->seedModel(Model::TYPE_EMBEDDING);

        $this->pushJson(['error' => ['message' => 'model not found: bad-model']], 400);

        $response = $this->actingAs($this->admin, 'admin')->postJson(
            '/admin/cmspro/aibase/api/models/test-embed',
            ['model_id' => $model->id, 'text_a' => 'hi']
        );

        $this->assertNotSame(0, $response->json('code'));
        // 原始错误必须透出，否则分不清是模型名错还是参数不合法
        $this->assertStringContainsString('bad-model', (string) $response->json('data.detail'));
    }
}