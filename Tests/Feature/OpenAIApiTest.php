<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * 对外 OpenAI 兼容接口测试
 *
 * 重点不是「能不能跑通」，而是三件容易做错的事：
 * 1. 开关关闭时必须 404（不暴露服务存在）
 * 2. 密钥鉴权必须以 hash_equals 比较，且未配置密钥时行为要明确
 * 3. 客户端模型名（别名 / provider/model / 数字 ID）都要能解析到真实模型
 */
class OpenAIApiTest extends AibaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * 写入设置项（绕过控制器，直接落库）
     */
    protected function setConfig(string $name, string $value): void
    {
        DB::table('config_items')->updateOrInsert(
            ['code' => SettingService::CONFIG_PREFIX . $name],
            [
                'group_id' => 0,
                'name' => $name,
                'value' => $value,
                'type' => 'text',
                'sort' => 0,
                'status' => 1,
                'create_time' => now(),
                'update_time' => now(),
            ]
        );

        app(SettingService::class)->forget();
    }

    protected function enableApi(string $key = ''): void
    {
        $this->setConfig('api_enabled', '1');
        $this->setConfig('api_key', $key === '' ? '' : Crypt::encryptString($key));
    }

    protected function seedLanguageModel(array $providerAttrs = [], array $modelAttrs = []): Model
    {
        $provider = $this->makeProvider(array_merge([
            'name' => 'Mock供应商',
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            'api_key' => 'sk-upstream-key',
            'status' => 1,
        ], $providerAttrs));

        return $this->makeModel($provider, array_merge([
            'model_key' => 'gpt-4o-mini',
            'name' => '测试对话模型',
            'type' => Model::TYPE_LANGUAGE,
            'status' => 1,
        ], $modelAttrs));
    }

    /* ─────────── 开关与鉴权 ─────────── */

    public function test_未开启时返回404(): void
    {
        $this->seedLanguageModel();

        $this->getJson('/api/aibase/v1/models')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'invalid_request_error');

        $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ])->assertStatus(404);
    }

    public function test_开启后模型列表可访问(): void
    {
        $model = $this->seedLanguageModel();
        $this->enableApi();

        $response = $this->getJson('/api/aibase/v1/models');

        $response->assertOk()->assertJsonPath('object', 'list');

        $ids = array_column($response->json('data'), 'id');

        $this->assertContains('gpt-4o-mini', $ids);
        // 同时给出 provider/model 形式，便于重名场景精确指定
        $this->assertContains('Mock供应商/gpt-4o-mini', $ids);
        $this->assertSame($model->id, Model::where('model_key', 'gpt-4o-mini')->value('id'));
    }

    public function test_模型列表只含语言模型(): void
    {
        $this->seedLanguageModel();

        // 向量模型不应出现在对话模型列表里，否则客户端选中后必然失败
        $this->makeModel(Provider::first(), [
            'model_key' => 'text-embedding-3',
            'type' => Model::TYPE_EMBEDDING,
            'status' => 1,
        ]);

        $this->enableApi();

        $ids = array_column($this->getJson('/api/aibase/v1/models')->json('data'), 'id');

        $this->assertContains('gpt-4o-mini', $ids);
        $this->assertNotContains('text-embedding-3', $ids);
    }

    public function test_配置密钥后缺少凭证被拒绝(): void
    {
        $this->seedLanguageModel();
        $this->enableApi('sk-client-secret');

        $this->getJson('/api/aibase/v1/models')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'authentication_error');
    }

    public function test_错误密钥被拒绝(): void
    {
        $this->seedLanguageModel();
        $this->enableApi('sk-client-secret');

        $this->getJson('/api/aibase/v1/models', ['Authorization' => 'Bearer sk-wrong'])
            ->assertStatus(401);
    }

    public function test_正确密钥可通过(): void
    {
        $this->seedLanguageModel();
        $this->enableApi('sk-client-secret');

        $this->getJson('/api/aibase/v1/models', ['Authorization' => 'Bearer sk-client-secret'])
            ->assertOk()
            ->assertJsonPath('object', 'list');
    }

    public function test_未配置密钥时不做鉴权(): void
    {
        $this->seedLanguageModel();
        $this->enableApi('');

        // 内网调试场景：留空即不校验（设置页有醒目警告）
        $this->getJson('/api/aibase/v1/models')->assertOk();
    }

    public function test_停用的模型不出现在列表中(): void
    {
        $this->seedLanguageModel([], ['status' => 0]);
        $this->enableApi();

        $this->assertSame([], $this->getJson('/api/aibase/v1/models')->json('data'));
    }

    public function test_停用供应商下的模型不出现(): void
    {
        $this->seedLanguageModel(['status' => 0]);
        $this->enableApi();

        $this->assertSame([], $this->getJson('/api/aibase/v1/models')->json('data'));
    }

    /* ─────────── 对话转发 ─────────── */

    public function test_对话请求转发到上游并回写真实模型标识(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        Http::fake([
            'mock.local/*' => Http::response([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => '你好'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        // 客户端传数字 ID，上游必须收到真实 model_key
        $response = $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => (string) Model::first()->id,
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ]);

        $response->assertOk()->assertJsonPath('choices.0.message.content', '你好');

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://mock.local/v1/chat/completions'
                && $body['model'] === 'gpt-4o-mini'
                && $request->hasHeader('Authorization', 'Bearer sk-upstream-key');
        });
    }

    public function test_不存在的模型返回404(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'not-exist-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ])->assertStatus(404)->assertJsonPath('error.type', 'model_not_found');
    }

    public function test_缺少消息时返回400(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $this->postJson('/api/aibase/v1/chat/completions', ['model' => 'gpt-4o-mini'])
            ->assertStatus(400)
            ->assertJsonPath('error.type', 'invalid_request_error');
    }

    public function test_多key供应商取密钥池中的密钥(): void
    {
        $model = $this->seedLanguageModel(['multi_key' => 1, 'api_key' => 'sk-should-not-use']);

        \App\Apps\CmsproAibase\Models\ProviderKey::create([
            'provider_id' => $model->provider_id,
            'api_key' => 'sk-pool-key',
            'weight' => 1,
            'status' => 1,
        ]);

        $this->enableApi();

        Http::fake(['mock.local/*' => Http::response(['choices' => []], 200)]);

        $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ]);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-pool-key'));
    }

    public function test_上游报错状态码原样返回(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        Http::fake([
            'mock.local/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401),
        ]);

        $response = $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ]);

        $this->assertSame(401, $response->status());
        $this->assertSame('Invalid API key', $response->json('error.message'));
    }

    public function test_流式请求补include_usage(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        Http::fake(['mock.local/*' => Http::response('data: [DONE]', 200)]);

        $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
            'stream' => true,
        ])->streamedContent();

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            // 上游不回 usage 就没法统计消耗，必须自动补
            return ($body['stream_options']['include_usage'] ?? null) === true
                && $request->hasHeader('Accept', 'text/event-stream');
        });
    }

    public function test_客户端自定义stream_options被保留(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        Http::fake(['mock.local/*' => Http::response('data: [DONE]', 200)]);

        $this->postJson('/api/aibase/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
            'stream' => true,
            'stream_options' => ['include_usage' => false],
        ])->streamedContent();

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            // 显式传 false 说明客户端不想要，不能强改
            return ($body['stream_options']['include_usage'] ?? null) === false;
        });
    }

    /* ─────────── Go 通道内部接口 ─────────── */

    public function test_决策接口返回上游地址与凭证(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $response = $this->postJson('/api/aibase/internal/dispatch', [
            'model' => 'gpt-4o-mini',
            'stream' => true,
            'body' => ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'hi']]],
        ], ['X-Cmspro-Dispatch-Path' => 'v1/chat/completions']);

        $response->assertOk()->assertJsonPath('code', 0);

        $data = $response->json('data');

        $this->assertSame('https://mock.local/v1/chat/completions', $data['upstream_url']);
        $this->assertSame('Bearer sk-upstream-key', $data['auth_header']);
        $this->assertArrayHasKey('retry_policy', $data);
        $this->assertStringStartsWith('dp-', $data['dispatch_id']);

        // 改写后的请求体：真实模型标识 + 自动补 usage
        $this->assertSame('gpt-4o-mini', $data['body_override']['model']);
        $this->assertTrue($data['body_override']['stream_options']['include_usage']);
    }

    public function test_决策接口在开关关闭时返回404(): void
    {
        $this->seedLanguageModel();

        $this->postJson('/api/aibase/internal/dispatch', [
            'model' => 'gpt-4o-mini',
        ], ['X-Cmspro-Dispatch-Path' => 'v1/chat/completions'])->assertStatus(404);
    }

    public function test_决策接口鉴权失败返回401(): void
    {
        $this->seedLanguageModel();
        $this->enableApi('sk-client-secret');

        $this->postJson('/api/aibase/internal/dispatch', [
            'model' => 'gpt-4o-mini',
        ], [
            'X-Cmspro-Dispatch-Path' => 'v1/chat/completions',
            'Authorization' => 'Bearer wrong',
        ])->assertStatus(401);
    }

    public function test_决策接口的models端点走本地短路(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $response = $this->postJson('/api/aibase/internal/dispatch', [
            'model' => '',
        ], ['X-Cmspro-Dispatch-Path' => 'v1/models']);

        $response->assertOk();
        $this->assertSame(200, $response->json('data.local_response.status'));
        $this->assertSame('list', $response->json('data.local_response.body.object'));
    }

    public function test_日志回调写入调用日志并消费租约(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $dispatch = $this->postJson('/api/aibase/internal/dispatch', [
            'model' => 'gpt-4o-mini',
            'stream' => true,
            'body' => ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'hi']]],
        ], ['X-Cmspro-Dispatch-Path' => 'v1/chat/completions'])->json('data');

        $this->postJson('/api/aibase/internal/log-callback', [
            'dispatch_id' => $dispatch['dispatch_id'],
            'status' => 'success',
            'prompt_tokens' => 12,
            'completion_tokens' => 8,
            'total_tokens' => 20,
        ])->assertOk()->assertJsonPath('code', 0);

        $log = DB::table('app_cmspro_aibase_logs')->where('consumer', 'api')->first();

        $this->assertNotNull($log);
        $this->assertSame(12, (int) $log->prompt_tokens);
        $this->assertSame(20, (int) $log->total_tokens);
    }

    public function test_重复回调被拒绝(): void
    {
        $this->seedLanguageModel();
        $this->enableApi();

        $dispatch = $this->postJson('/api/aibase/internal/dispatch', [
            'model' => 'gpt-4o-mini',
            'body' => ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'hi']]],
        ], ['X-Cmspro-Dispatch-Path' => 'v1/chat/completions'])->json('data');

        $payload = ['dispatch_id' => $dispatch['dispatch_id'], 'status' => 'success'];

        $this->postJson('/api/aibase/internal/log-callback', $payload)->assertOk();
        // 租约被 pull 消费，二次回调必须失败（防重放）
        $this->postJson('/api/aibase/internal/log-callback', $payload)->assertStatus(404);
    }

    public function test_缺少dispatch_id的回调被拒绝(): void
    {
        $this->postJson('/api/aibase/internal/log-callback', ['status' => 'success'])
            ->assertStatus(400);
    }
}