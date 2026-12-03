<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * 多 KEY 端到端测试
 *
 * 用 Guzzle MockHandler 拦截真实请求，断言两件事：
 * 1. 发出去的 Authorization 头确实来自密钥池（而不是 providers.api_key）
 * 2. 一把密钥鉴权失败时，会自动换下一把并成功返回
 *
 * 这两点是「多 KEY 到底有没有生效」的唯一可信证据——只测调度器返回了
 * 哪条记录是不够的，密钥最终没进请求头等于没生效。
 */
class MultiKeyDispatchTest extends AibaseTestCase
{
    protected ?MockHandler $mockHandler = null;

    /** @var array<int, string> 每次请求的 Authorization 头 */
    protected array $sentAuth = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sentAuth = [];
        $this->mockHandler = new MockHandler([]);

        $this->bindMockedDriver();
    }

    protected function pushResponse(int $status, string $body): void
    {
        $this->mockHandler->append(new Response(
            $status,
            ['Content-Type' => 'application/json'],
            $body
        ));
    }

    protected function successBody(string $text = '你好'): string
    {
        return json_encode([
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $text],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 3, 'total_tokens' => 8],
        ]);
    }

    protected function errorBody(string $message): string
    {
        return json_encode(['error' => ['message' => $message, 'type' => 'invalid_request_error']]);
    }

    public function mockClient(): Client
    {
        $stack = HandlerStack::create($this->mockHandler);

        $stack->push(\GuzzleHttp\Middleware::mapRequest(function ($request) {
            $this->sentAuth[] = $request->getHeaderLine('Authorization');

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

    /**
     * 建一家已开启多 KEY 的供应商 + 一个模型
     */
    protected function seedMultiKeyProvider(array $providerAttrs = [], array $modelAttrs = []): Model
    {
        $provider = $this->makeProvider(array_merge([
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            // 故意留一个「单密钥」值：多KEY 模式下它不应出现在请求头里
            'api_key' => 'sk-should-not-be-used',
            'multi_key' => 1,
            'connect_timeout' => 10,
            'request_timeout' => 60,
        ], $providerAttrs));

        return $this->makeModel($provider, $modelAttrs);
    }

    protected function addKey(int $providerId, string $key, array $attrs = []): ProviderKey
    {
        return ProviderKey::create(array_merge([
            'provider_id' => $providerId,
            'api_key' => $key,
            'weight' => 1,
            'status' => 1,
        ], $attrs));
    }

    /* ─────────── 密钥来源 ─────────── */

    public function test_多key模式请求头使用密钥池而非单密钥(): void
    {
        $model = $this->seedMultiKeyProvider();
        $key = $this->addKey($model->provider_id, 'sk-pool-key-abc');

        $this->pushResponse(200, $this->successBody());

        $result = app(AiManager::class)->chat('hi');

        $this->assertSame('你好', $result->text);
        $this->assertSame(['Bearer sk-pool-key-abc'], $this->sentAuth);
        $this->assertNotContains('Bearer sk-should-not-be-used', $this->sentAuth);

        // 用过的密钥要留下使用痕迹（轮询靠它判断先后）
        $this->assertNotNull($key->refresh()->last_used_at);
    }

    public function test_单key模式仍然使用供应商自身密钥(): void
    {
        $model = $this->seedMultiKeyProvider(['multi_key' => 0, 'api_key' => 'sk-single-mode']);

        $this->pushResponse(200, $this->successBody());

        app(AiManager::class)->chat('hi');

        $this->assertSame(['Bearer sk-single-mode'], $this->sentAuth);
    }

    public function test_多key模式无可用密钥时给出明确错误(): void
    {
        $model = $this->seedMultiKeyProvider();

        // 池里只有一把禁用密钥
        $this->addKey($model->provider_id, 'sk-disabled', ['status' => 0]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/密钥池/');

        app(AiManager::class)->chat('hi');
    }

    /* ─────────── 自动切换 ─────────── */

    public function test_鉴权失败自动换下一把密钥并成功(): void
    {
        $model = $this->seedMultiKeyProvider();

        // 先插入的先被轮询选中：让它返回 401
        $broken = $this->addKey($model->provider_id, 'sk-broken-key');
        $healthy = $this->addKey($model->provider_id, 'sk-healthy-key');

        $this->pushResponse(401, $this->errorBody('Invalid API key'));
        $this->pushResponse(200, $this->successBody('换KEY成功'));

        $result = app(AiManager::class)->chat('hi');

        $this->assertSame('换KEY成功', $result->text);
        $this->assertSame(
            ['Bearer sk-broken-key', 'Bearer sk-healthy-key'],
            $this->sentAuth,
            '应先用失败的那把，再换到另一把'
        );

        // 失败的密钥进入冷却，成功的保持正常
        $this->assertTrue($broken->refresh()->isCooling());
        $this->assertSame(1, $broken->fail_count);
        $this->assertFalse($healthy->refresh()->isCooling());
    }

    public function test_关闭出错切换时不会换密钥(): void
    {
        $policy = Policy::create([
            'name' => '不切换策略',
            'algorithm' => Policy::ALGO_ROUND_ROBIN,
            'switch_on_fail' => 0,
            'cooldown_seconds' => 60,
            'status' => 1,
        ]);

        $model = $this->seedMultiKeyProvider(['key_policy_id' => $policy->id]);

        $this->addKey($model->provider_id, 'sk-first');
        $this->addKey($model->provider_id, 'sk-second');

        $this->pushResponse(401, $this->errorBody('Invalid API key'));

        try {
            app(AiManager::class)->chat('hi');
            $this->fail('应当抛出鉴权异常');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_AUTH, $e->errorType);
        }

        $this->assertCount(1, $this->sentAuth, '策略关闭切换时只应请求一次');
    }

    public function test_冷却中的密钥不会再被请求(): void
    {
        $model = $this->seedMultiKeyProvider();

        $this->addKey($model->provider_id, 'sk-cooling', ['cold_until' => now()->addMinutes(5)]);
        $this->addKey($model->provider_id, 'sk-fresh');

        $this->pushResponse(200, $this->successBody());

        app(AiManager::class)->chat('hi');

        $this->assertSame(['Bearer sk-fresh'], $this->sentAuth);
    }

    public function test_网络错误不触发换密钥(): void
    {
        $model = $this->seedMultiKeyProvider();

        $this->addKey($model->provider_id, 'sk-a');
        $this->addKey($model->provider_id, 'sk-b');

        // 500 属于上游故障：换密钥无意义，只做退避重试
        $this->pushResponse(500, $this->errorBody('upstream error'));
        $this->pushResponse(500, $this->errorBody('upstream error'));
        $this->pushResponse(500, $this->errorBody('upstream error'));

        try {
            app(AiManager::class)->chat('hi');
            $this->fail('应当抛错');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_UPSTREAM, $e->errorType);
        }

        // 全部请求都打在同一把密钥上（重试 2 次 = 共 3 次）
        $this->assertCount(3, $this->sentAuth);
        $this->assertSame(['Bearer sk-a'], array_values(array_unique($this->sentAuth)));
    }
}