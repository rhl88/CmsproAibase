<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\Log;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\DecisionService;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\ConfigItem;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * AI 调用链测试
 *
 * 用 Guzzle MockHandler 替换真实网络，验证「门面 → 解析 → 驱动 → 日志」
 * 整条链路，包括工具多步循环、JSON 容错、失败日志与费用计算。
 *
 * 为什么不用 Http::fake：驱动内部直接用 Guzzle 客户端（为了 SSE 流式读取），
 * 不经过 Laravel Http 门面，因此只能从 Guzzle 层打桩。
 */
class AiManagerTest extends AibaseTestCase
{
    /** @var MockHandler|null 共享的响应队列（必须复用同一实例，否则重试时队列会被重置） */
    protected ?MockHandler $mockHandler = null;

    /** @var array<int, array> 记录实际发出的请求体 */
    protected array $sentPayloads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sentPayloads = [];
        $this->mockHandler = new MockHandler([]);

        // 通过容器替换驱动实例，使其 makeClient 返回打桩客户端
        $this->bindMockedDrivers();
    }

    /**
     * 追加一条打桩响应
     *
     * 复用同一 MockHandler：驱动在重试时会重新调用 makeClient，
     * 若每次重建队列，重试只会重复拿到同一个响应，测不出真实重试行为。
     */
    protected function pushResponse(int $status, string $body): void
    {
        $this->mockHandler->append(new Response(
            $status,
            ['Content-Type' => 'application/json'],
            $body
        ));
    }

    /**
     * 追加一条 SSE 打桩响应
     *
     * 用 Stream 承载事件流，模拟真实的上游流式响应，可验证增量回调。
     *
     * @param array<int, string> $events 每个元素是一帧的 data 负载（不含 "data: " 前缀）
     */
    protected function pushSseResponse(array $events): void
    {
        $body = '';
        foreach ($events as $event) {
            $body .= 'data: ' . $event . "\n\n";
        }
        $body .= "data: [DONE]\n\n";

        $stream = \GuzzleHttp\Psr7\Utils::streamFor($body);

        $this->mockHandler->append(new Response(
            200,
            ['Content-Type' => 'text/event-stream'],
            $stream
        ));
    }


    /**
     * 构造流式分片
     *
     * @param array $delta 内容片段
     */
    protected function sseChunk(array $delta, string $finish = ''): string
    {
        return json_encode([
            'model' => 'test-model',
            'choices' => [[
                'delta' => $delta,
                'finish_reason' => $finish !== '' ? $finish : null,
            ]],
        ]);
    }

    /**
     * 注册直接可用的供应商与模型
     */
    protected function seedModel(array $providerAttrs = [], array $modelAttrs = []): Model
    {
        $provider = $this->makeProvider(array_merge([
            'driver' => 'openai',
            'base_url' => 'https://mock.local/v1',
            'api_key' => 'sk-mock',
            // 显式给足超时：留空会让驱动回落到 1 秒，
            // 任何人为延迟都会触发真实的 Guzzle 超时，掩盖被测逻辑
            'connect_timeout' => 10,
            'request_timeout' => 60,
        ], $providerAttrs));

        return $this->makeModel($provider, $modelAttrs);
    }

    /**
     * 绑定带 MockHandler 的驱动
     */
    protected function bindMockedDrivers(): void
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

        // 让解析器拿到的驱动是打桩版本
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Adapters\DriverRegistry::class);
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\ModelResolver::class);
    }

    /**
     * 构造打桩客户端（供匿名类回调）
     */
    public function mockClient(): Client
    {
        $stack = HandlerStack::create($this->mockHandler);

        // 记录请求体便于断言
        $stack->push(\GuzzleHttp\Middleware::mapRequest(function ($request) {
            $this->sentPayloads[] = json_decode((string) $request->getBody(), true);

            return $request;
        }));

        return new Client(['handler' => $stack]);
    }

    /**
     * 写入配置项
     */
    protected function setConfig(string $name, string $value): void
    {
        ConfigItem::create([
            'group_id' => 0,
            'name' => $name,
            'code' => SettingService::CONFIG_PREFIX . $name,
            'value' => $value,
            'type' => 'text',
        ]);

        app(SettingService::class)->forget();
    }

    /**
     * 构造 OpenAI 风格的对话响应体
     */
    protected function chatBody(string $content, array $usage = [], string $finish = 'stop'): string
    {
        return json_encode([
            'model' => 'test-model',
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => $content],
                'finish_reason' => $finish,
            ]],
            'usage' => $usage ?: ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30],
        ]);
    }

    /* ─────────── 基础对话 ─────────── */

    public function test_对话返回文本并写入日志(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('这是回答'));

        $result = app(AiManager::class)->chat('你好', ['consumer' => 'cmspro.test', 'scene' => 'unit']);

        $this->assertSame('这是回答', $result->text);
        $this->assertSame(30, $result->usage->totalTokens);

        $log = Log::first();
        $this->assertNotNull($log, '成功调用必须写日志');
        $this->assertSame(Log::STATUS_SUCCESS, $log->status);
        $this->assertSame('cmspro.test', $log->consumer);
        $this->assertSame('unit', $log->scene);
        $this->assertSame(30, $log->total_tokens);
        $this->assertSame('test-model', $log->model_key);
    }

    public function test_system选项自动插到消息最前(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->chat('你好', ['system' => '你是助手']);

        $messages = $this->sentPayloads[0]['messages'];
        $this->assertSame('system', $messages[0]['role']);
        $this->assertSame('你是助手', $messages[0]['content']);
        $this->assertSame('user', $messages[1]['role']);
    }

    public function test_已有system消息时不重复插入(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->chat([
            ['role' => 'system', 'content' => '原有提示'],
            ['role' => 'user', 'content' => '你好'],
        ], ['system' => '新的提示']);

        $messages = $this->sentPayloads[0]['messages'];
        $this->assertCount(2, $messages, '已有 system 时不应再插入');
        $this->assertSame('原有提示', $messages[0]['content']);
    }

    public function test_内部选项不会透传给上游(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->chat('你好', [
            'consumer' => 'cmspro.test',
            'scene' => 'unit',
            'system' => '提示',
            'max_steps' => 3,
            'batch_size' => 10,
            'temperature' => 0.5,
        ]);

        $payload = $this->sentPayloads[0];

        foreach (['consumer', 'scene', 'system', 'max_steps', 'batch_size'] as $key) {
            $this->assertArrayNotHasKey($key, $payload, "内部选项 {$key} 不应发给上游");
        }

        $this->assertSame(0.5, $payload['temperature'], '业务参数应正常传递');
    }

    public function test_费用按定价计算(): void
    {
        $this->seedModel([], [
            'pricing' => ['input' => 0.001, 'output' => 0.002],
        ]);

        $this->pushResponse(200, $this->chatBody('ok', [
            'prompt_tokens' => 2000,
            'completion_tokens' => 1000,
            'total_tokens' => 3000,
        ]));

        $result = app(AiManager::class)->chat('你好');

        // 2000/1000*0.001 + 1000/1000*0.002 = 0.002 + 0.002
        $this->assertEqualsWithDelta(0.004, $result->usage->cost, 0.000001);
        $this->assertEqualsWithDelta(0.004, Log::first()->cost, 0.00001);
    }

    /* ─────────── 失败处理 ─────────── */

    public function test_鉴权失败不重试且写失败日志(): void
    {
        $this->seedModel();
        $this->pushResponse(401, json_encode(['error' => ['message' => 'Invalid API key']]));
        $this->pushResponse(200, $this->chatBody('不应到这里'));

        try {
            app(AiManager::class)->chat('你好');
            $this->fail('鉴权失败应抛出异常');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_AUTH, $e->errorType);
            $this->assertStringContainsString('鉴权失败', $e->friendlyMessage());
        }

        $this->assertCount(1, $this->sentPayloads, '鉴权错误不应重试');

        $log = Log::first();
        $this->assertSame(Log::STATUS_FAILED, $log->status);
        $this->assertSame('auth', $log->error_type);
        $this->assertSame(401, $log->http_status);
    }

    public function test_限流会重试后成功(): void
    {
        $this->setConfig('max_retries', '2');
        $this->seedModel();

        $this->pushResponse(429, json_encode(['error' => ['message' => 'rate limited']]));
        $this->pushResponse(200, $this->chatBody('重试成功'));

        $result = app(AiManager::class)->chat('你好');

        $this->assertSame('重试成功', $result->text);
        $this->assertCount(2, $this->sentPayloads, '限流应重试一次');
    }

    public function test_重试次数用尽后抛错(): void
    {
        $this->setConfig('max_retries', '1');
        $this->seedModel();

        $this->pushResponse(500, json_encode(['error' => ['message' => 'boom']]));
        $this->pushResponse(500, json_encode(['error' => ['message' => 'boom']]));
        $this->pushResponse(200, $this->chatBody('不应到达'));

        $this->expectException(AiException::class);

        try {
            app(AiManager::class)->chat('你好');
        } finally {
            // 1 次原始 + 1 次重试 = 2 次
            $this->assertCount(2, $this->sentPayloads);
        }
    }

    public function test_基座停用时直接拒绝不发起请求(): void
    {
        $this->setConfig('enabled', '0');
        $this->seedModel();

        try {
            app(AiManager::class)->chat('你好');
            $this->fail('停用时应抛出异常');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_NOT_CONFIGURED, $e->errorType);
        }

        $this->assertCount(0, $this->sentPayloads, '停用后不应发出任何上游请求');
    }

    public function test_未配置模型时给出引导提示(): void
    {
        $this->setConfig('enabled', '1');

        try {
            app(AiManager::class)->chat('你好');
            $this->fail('未配置模型时应抛出异常');
        } catch (AiException $e) {
            $this->assertStringContainsString('供应商', $e->getMessage());
        }
    }

    /* ─────────── 结构化输出 ─────────── */

    public function test_结构化输出解析JSON(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"title":"标题","keywords":["a","b"]}'));

        $result = app(AiManager::class)->json('提取信息');

        $this->assertIsArray($result->data);
        $this->assertSame('标题', $result->data['title']);
        $this->assertSame(['a', 'b'], $result->data['keywords']);
        $this->assertSame('json_object', $this->sentPayloads[0]['response_format']['type'], '未提供 schema 时退化为 json_object，兼容更广');
    }

    public function test_结构化输出剥离代码栅栏(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody("```json\n{\"ok\":true}\n```"));

        $result = app(AiManager::class)->json('返回JSON');

        $this->assertSame(['ok' => true], $result->data);
    }

    public function test_结构化输出从闲聊中提取JSON(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('好的，结果如下：{"score":88} 希望有帮助'));

        $result = app(AiManager::class)->json('打分');

        $this->assertSame(['score' => 88], $result->data);
    }

    public function test_结构化输出解析失败抛出明确错误(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('抱歉我无法完成'));

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/未返回可解析的 JSON/');

        app(AiManager::class)->json('返回JSON');
    }

    public function test_传入schema时使用json_schema模式(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"a":1}'));

        app(AiManager::class)->json('测试', [
            'type' => 'object',
            'properties' => ['a' => ['type' => 'integer']],
        ]);

        $format = $this->sentPayloads[0]['response_format'];
        $this->assertSame('json_schema', $format['type']);
        $this->assertArrayHasKey('schema', $format['json_schema']);
    }

    /* ─────────── 工具调用 ─────────── */

    public function test_工具调用自动多步循环(): void
    {
        $this->seedModel();

        // 第一轮：模型请求调用工具
        $firstRound = json_encode([
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => '',
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'get_weather', 'arguments' => '{"city":"北京"}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ]);

        // 第二轮：模型基于工具结果回答
        $secondRound = json_encode([
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '北京今天晴，25 度'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 8, 'total_tokens' => 28],
        ]);

        $this->pushResponse(200, $firstRound);
        $this->pushResponse(200, $secondRound);

        $executed = [];

        $result = app(AiManager::class)->tools(
            '北京天气如何',
            [[
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'description' => '查天气',
                    'parameters' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
                ],
            ]],
            function (string $name, array $args) use (&$executed) {
                $executed[] = [$name, $args];

                return ['weather' => '晴', 'temp' => 25];
            }
        );

        $this->assertSame('北京今天晴，25 度', $result->text);
        $this->assertSame([['get_weather', ['city' => '北京']]], $executed, '工具应被执行一次且参数正确');
        $this->assertCount(1, $result->steps);
        $this->assertSame('get_weather', $result->steps[0]['tool']);
        $this->assertSame(43, $result->usage->totalTokens, '多步用量应累加');

        // 第二轮请求应带上助手工具调用与工具结果
        $secondPayload = $this->sentPayloads[1];
        $roles = array_column($secondPayload['messages'], 'role');
        $this->assertContains('assistant', $roles);
        $this->assertContains('tool', $roles);

        $toolMessage = $secondPayload['messages'][count($secondPayload['messages']) - 1];
        $this->assertSame('tool', $toolMessage['role']);
        $this->assertSame('call_1', $toolMessage['tool_call_id']);
        $this->assertStringContainsString('晴', $toolMessage['content']);
    }

    public function test_工具执行失败会回传给模型而非中断(): void
    {
        $this->seedModel();

        $firstRound = json_encode([
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => '',
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'broken_tool', 'arguments' => '{}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5, 'total_tokens' => 10],
        ]);

        $secondRound = json_encode([
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '工具不可用，我直接回答'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 8, 'completion_tokens' => 6, 'total_tokens' => 14],
        ]);

        $this->pushResponse(200, $firstRound);
        $this->pushResponse(200, $secondRound);

        $result = app(AiManager::class)->tools('测试', [[
            'type' => 'function',
            'function' => ['name' => 'broken_tool', 'parameters' => ['type' => 'object']],
        ]], function () {
            throw new \RuntimeException('数据库连接失败');
        });

        $this->assertSame('工具不可用，我直接回答', $result->text);
        $this->assertSame('数据库连接失败', $result->steps[0]['error']);

        $toolMessage = $this->sentPayloads[1]['messages'][count($this->sentPayloads[1]['messages']) - 1];
        $this->assertStringContainsString('error', $toolMessage['content'], '错误应作为工具结果回传');
    }

    public function test_工具循环达到上限时停止(): void
    {
        $this->seedModel();

        // 每次都返回工具调用，模拟模型陷入循环
        $looping = json_encode([
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => '',
                    'tool_calls' => [[
                        'id' => 'call_x',
                        'type' => 'function',
                        'function' => ['name' => 'loop', 'arguments' => '{}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2],
        ]);

        // 每次都返回工具调用，模拟模型陷入循环
        for ($i = 0; $i < 5; $i++) {
            $this->pushResponse(200, $looping);
        }

        $calls = 0;

        app(AiManager::class)->tools('测试', [[
            'type' => 'function',
            'function' => ['name' => 'loop', 'parameters' => ['type' => 'object']],
        ]], function () use (&$calls) {
            $calls++;
            return 'ok';
        }, ['max_steps' => 2]);

        $this->assertSame(2, $calls, '达到 max_steps 后必须停止，避免费用失控');
        $this->assertCount(2, $this->sentPayloads);
    }

    /* ─────────── 决策 ─────────── */

    public function test_概率决策归一化百分数(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"probability":85,"reason":"含广告词"}'));

        $result = app(DecisionService::class)->probability('是否含广告', ['context' => '加微信领取']);

        $this->assertEqualsWithDelta(0.85, $result['probability'], 0.0001, '百分数应归一化到 0~1');
        $this->assertTrue($result['decision']);
        $this->assertSame('含广告词', $result['reason']);
    }

    public function test_概率决策越界时夹取(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"probability":1.8,"reason":"x"}'));

        $result = app(DecisionService::class)->probability('测试');

        $this->assertSame(1.0, $result['probability'], '超出 1 的值应被夹取');
    }

    public function test_概率决策缺字段时给中性值(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"reason":"无法判断"}'));

        $result = app(DecisionService::class)->probability('测试');

        $this->assertSame(0.5, $result['probability'], '缺失时给 0.5 而非 0（0 会被误判为「否」）');
    }

    public function test_单选返回选项内容与索引(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"index":2,"confidence":0.9,"reason":"最匹配"}'));

        $result = app(DecisionService::class)->choice('选一个分类', ['技术', '生活', '产品']);

        $this->assertSame(1, $result['index'], '模型返回 1-based 序号，应转为 0-based 索引');
        $this->assertSame('生活', $result['choice']);
        $this->assertEqualsWithDelta(0.9, $result['confidence'], 0.0001);
    }

    public function test_单选索引越界时兜底到首个(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"index":99,"confidence":0.3}'));

        $result = app(DecisionService::class)->choice('选一个', ['A', 'B']);

        $this->assertSame(0, $result['index']);
        $this->assertSame('A', $result['choice']);
    }

    public function test_单选返回选项原文时按内容匹配(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('{"index":"生活","confidence":0.8}'));

        $result = app(DecisionService::class)->choice('选一个', ['技术', '生活']);

        $this->assertSame(1, $result['index']);
        $this->assertSame('生活', $result['choice']);
    }

    public function test_打分排序并补齐缺失项(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody(
            '{"scores":[{"index":1,"score":60},{"index":3,"score":92}]}'
        ));

        $results = app(DecisionService::class)->score('与兴趣匹配度', ['候选A', '候选B', '候选C']);

        $this->assertCount(3, $results, '模型漏给的候选应补 0 分，保证条数一致');
        $this->assertSame(2, $results[0]['index'], '得分最高的应排最前');
        $this->assertEqualsWithDelta(0.92, $results[0]['score'], 0.0001, '百分制应归一化');
    }

    public function test_打分支持限制返回条数(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody(
            '{"scores":[{"index":1,"score":30},{"index":2,"score":80},{"index":3,"score":55}]}'
        ));

        $results = app(DecisionService::class)->score('标准', ['A', 'B', 'C'], ['limit' => 2]);

        $this->assertCount(2, $results);
    }

    public function test_单选缺少候选项时拒绝执行(): void
    {
        $this->seedModel();

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/至少需要一个候选项/');

        app(DecisionService::class)->choice('选一个', []);
    }

    /* ─────────── 流式 ─────────── */

    public function test_流式对话逐片回调(): void
    {
        $this->seedModel();

        $this->pushSseResponse([
            $this->sseChunk(['content' => '你好']),
            $this->sseChunk(['content' => '，很高兴']),
            $this->sseChunk(['content' => '见到你'], 'stop'),
        ]);

        $chunks = [];

        $result = app(AiManager::class)->stream('打个招呼', function (string $text) use (&$chunks) {
            $chunks[] = $text;
        });

        $this->assertSame(['你好', '，很高兴', '见到你'], $chunks, '每个分片应即时回调');
        $this->assertSame('你好，很高兴见到你', $result->text, '最终文本应为全部分片拼接');
        $this->assertSame('stop', $result->finishReason);
    }

    public function test_流式区分推理内容与正文(): void
    {
        $this->seedModel();

        $this->pushSseResponse([
            $this->sseChunk(['reasoning_content' => '先想一下']),
            $this->sseChunk(['content' => '答案是 42'], 'stop'),
        ]);

        $reasoning = '';
        $answer = '';

        $result = app(AiManager::class)->stream('问题', function (string $text, array $meta) use (&$reasoning, &$answer) {
            if ($meta['reasoning'] ?? false) {
                $reasoning .= $text;
            } else {
                $answer .= $text;
            }
        });

        $this->assertSame('先想一下', $reasoning, '推理内容应按 reasoning 标记回调');
        $this->assertSame('答案是 42', $answer);
        $this->assertSame('先想一下', $result->meta['reasoning']);
        $this->assertSame('答案是 42', $result->text, '推理内容不应混入正文');
    }

    public function test_流式工具调用多步来回复制正文(): void
    {
        $this->seedModel();

        // 第一轮：流式输出正文 + 工具调用
        $this->pushSseResponse([
            $this->sseChunk(['content' => '我查一下天气。']),
            $this->sseChunk(['tool_calls' => [[
                'index' => 0,
                'id' => 'call_1',
                'function' => ['name' => 'get_weather', 'arguments' => ''],
            ]]]),
            $this->sseChunk(['tool_calls' => [[
                'index' => 0,
                'function' => ['arguments' => '{"city":"北京"}'],
            ]]], 'tool_calls'),
        ]);

        // 第二轮：基于工具结果给出最终答复
        $this->pushSseResponse([
            $this->sseChunk(['content' => '北京晴，25 度']),
            $this->sseChunk([], 'stop'),
        ]);

        $deltas = [];
        $toolEvents = [];
        $executed = [];

        $result = app(AiManager::class)->streamTools(
            '北京天气',
            [[
                'type' => 'function',
                'function' => ['name' => 'get_weather', 'parameters' => ['type' => 'object']],
            ]],
            function (string $name, array $args) use (&$executed) {
                $executed[] = [$name, $args];
                return ['weather' => '晴'];
            },
            function (string $text) use (&$deltas) {
                $deltas[] = $text;
            },
            [],
            function (string $phase, array $info) use (&$toolEvents) {
                $toolEvents[] = $phase . ':' . ($info['tool'] ?? '');
            }
        );

        $this->assertSame(['我查一下天气。', '北京晴，25 度'], $deltas, '两轮正文都应推送');
        $this->assertSame([['get_weather', ['city' => '北京']]], $executed);
        $this->assertSame(['start:get_weather', 'end:get_weather'], $toolEvents, '应发出工具开始与结束事件');
        $this->assertStringContainsString('北京晴，25 度', $result->text);
        $this->assertCount(1, $result->steps);

        // 流式工具调用的参数分片必须正确拼接
        $toolMessage = $this->sentPayloads[1]['messages'][count($this->sentPayloads[1]['messages']) - 1];
        $this->assertSame('tool', $toolMessage['role']);
        $this->assertSame('call_1', $toolMessage['tool_call_id']);
    }

    public function test_流式工具执行异常不中断(): void
    {
        $this->seedModel();

        $this->pushSseResponse([
            $this->sseChunk(['tool_calls' => [[
                'index' => 0,
                'id' => 'call_x',
                'function' => ['name' => 'broken', 'arguments' => '{}'],
            ]]], 'tool_calls'),
        ]);

        $this->pushSseResponse([
            $this->sseChunk(['content' => '工具坏了，我直接回答'], 'stop'),
        ]);

        $result = app(AiManager::class)->streamTools(
            '测试',
            [[
                'type' => 'function',
                'function' => ['name' => 'broken', 'parameters' => ['type' => 'object']],
            ]],
            function () {
                throw new \RuntimeException('执行失败');
            },
            function () {
            }
        );

        $this->assertSame('工具坏了，我直接回答', $result->text);
        $this->assertSame('执行失败', $result->steps[0]['error']);
    }

    public function test_流式响应缺少用量时按字符估算(): void
    {
        $this->seedModel();

        // 上游未返回 usage，属于常见情况（部分中转站不返回）
        $this->pushSseResponse([
            $this->sseChunk(['content' => '内容'], 'stop'),
        ]);

        $result = app(AiManager::class)->stream('测试', function () {
        });

        $this->assertSame('内容', $result->text);
        // 兜底按字符数估算，保证用量统计不至于全为 0
        $this->assertGreaterThan(0, $result->usage->totalTokens, '无用量时应按字符估算而非返回 0');
    }

    /* ─────────── 工具审批 ─────────── */

    /**
     * 构造一轮「模型请求调用工具」的响应
     */
    protected function toolCallBody(string $name, string $args, string $callId = 'call_1'): string
    {
        return json_encode([
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => '',
                    'tool_calls' => [[
                        'id' => $callId,
                        'type' => 'function',
                        'function' => ['name' => $name, 'arguments' => $args],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ]);
    }

    public function test_需要审批的工具不执行并返回审批请求(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('delete_order', '{"id":123}'));

        $executed = false;

        $result = app(AiManager::class)->tools(
            '删除订单 123',
            [[
                'type' => 'function',
                'function' => ['name' => 'delete_order', 'parameters' => ['type' => 'object']],
            ]],
            function () use (&$executed) {
                $executed = true;
                return 'deleted';
            },
            ['needs_approval' => ['delete_order']]
        );

        $this->assertFalse($executed, '需审批的工具绝不能被执行');
        $this->assertSame('tool_approval_required', $result->finishReason);

        $requests = $result->meta['approval_requests'];
        $this->assertCount(1, $requests);
        $this->assertSame('delete_order', $requests[0]['tool']);
        $this->assertSame(['id' => 123], $requests[0]['arguments']);
        $this->assertSame('call_1', $requests[0]['tool_call_id']);
    }

    public function test_审批请求保留待续消息以便恢复(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('risky_tool', '{}'));

        $result = app(AiManager::class)->tools(
            '执行',
            [[
                'type' => 'function',
                'function' => ['name' => 'risky_tool', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            ['needs_approval' => fn (string $name) => true]
        );

        $pending = $result->meta['pending_messages'];

        $this->assertIsArray($pending);
        $this->assertNotEmpty($pending, '应保留消息历史，供审批后回填继续');
        $this->assertSame('assistant', $pending[count($pending) - 1]['role'], '最后一条应是带工具调用的助手消息');
    }

    public function test_审批回调可基于参数判定(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('transfer', '{"amount":1000}'));

        $result = app(AiManager::class)->tools(
            '转账',
            [[
                'type' => 'function',
                'function' => ['name' => 'transfer', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'done',
            [
                // 只拦截金额超过 500 的转账
                'needs_approval' => fn (string $name, array $args) => ($args['amount'] ?? 0) > 500,
            ]
        );

        $this->assertSame('tool_approval_required', $result->finishReason);
    }

    public function test_小额操作不触发审批正常执行(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('transfer', '{"amount":100}'));
        $this->pushResponse(200, $this->chatBody('已转账'));

        $executed = false;

        $result = app(AiManager::class)->tools(
            '转账',
            [[
                'type' => 'function',
                'function' => ['name' => 'transfer', 'parameters' => ['type' => 'object']],
            ]],
            function () use (&$executed) {
                $executed = true;
                return 'done';
            },
            ['needs_approval' => fn (string $n, array $a) => ($a['amount'] ?? 0) > 500]
        );

        $this->assertTrue($executed, '未超阈值的操作应正常执行');
        $this->assertSame('已转账', $result->text);
    }

    public function test_审批判定异常时按需审批处理(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('op', '{}'));

        $result = app(AiManager::class)->tools(
            '执行',
            [[
                'type' => 'function',
                'function' => ['name' => 'op', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            ['needs_approval' => function () {
                throw new \RuntimeException('判定失败');
            }]
        );

        // 判定出错时宁可多拦一次，也不能把敏感操作放行
        $this->assertSame('tool_approval_required', $result->finishReason);
    }

    /* ─────────── 工具入参修复 ─────────── */

    public function test_入参解析失败时调用修复回调(): void
    {
        $this->seedModel();
        // 半截 JSON：模型常见错误
        $this->pushResponse(200, $this->toolCallBody('search', '{"keyword":"php'));
        $this->pushResponse(200, $this->chatBody('找到了'));

        $repaired = [];

        $result = app(AiManager::class)->tools(
            '搜索 php',
            [[
                'type' => 'function',
                'function' => ['name' => 'search', 'parameters' => ['type' => 'object']],
            ]],
            function (string $name, array $args) use (&$repaired) {
                $repaired = $args;
                return '结果';
            },
            [
                'tool_repair' => function (string $name, string $raw, $error) {
                    // 修复：截断的 JSON 补上收尾
                    return ['keyword' => 'php'];
                },
            ]
        );

        $this->assertSame(['keyword' => 'php'], $repaired, '修复后的参数应传给执行器');
        $this->assertSame('找到了', $result->text);
        $this->assertTrue($result->steps[0]['repaired'] ?? false, '步骤应标记已修复');
    }

    public function test_无修复回调时把解析错误回传给模型(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('search', 'not json at all'));
        $this->pushResponse(200, $this->chatBody('我换个说法'));

        $executed = false;

        $result = app(AiManager::class)->tools(
            '搜索',
            [[
                'type' => 'function',
                'function' => ['name' => 'search', 'parameters' => ['type' => 'object']],
            ]],
            function () use (&$executed) {
                $executed = true;
                return 'x';
            }
        );

        $this->assertFalse($executed, '入参无法解析时不应执行工具');
        $this->assertSame('我换个说法', $result->text);

        // 第二次请求应带上错误信息，让模型自我修正
        $lastMessage = $this->sentPayloads[1]['messages'][count($this->sentPayloads[1]['messages']) - 1];
        $this->assertSame('tool', $lastMessage['role']);
        $this->assertStringContainsString('入参解析失败', $lastMessage['content']);
    }

    public function test_能从多余文字中截取JSON入参(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('search', '好的，参数是 {"keyword":"php"} 请执行'));
        $this->pushResponse(200, $this->chatBody('完成'));

        $received = null;

        app(AiManager::class)->tools(
            '搜索',
            [[
                'type' => 'function',
                'function' => ['name' => 'search', 'parameters' => ['type' => 'object']],
            ]],
            function (string $name, array $args) use (&$received) {
                $received = $args;
                return 'ok';
            }
        );

        $this->assertSame(['keyword' => 'php'], $received, '应能从话痨输出中截取出 JSON');
    }

    /* ─────────── 每步钩子 ─────────── */

    public function test_每步开始前可调整工具与参数(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('step1_tool', '{}'));
        $this->pushResponse(200, $this->chatBody('完成'));

        $stepCalls = [];

        app(AiManager::class)->tools(
            '执行',
            [[
                'type' => 'function',
                'function' => ['name' => 'step1_tool', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            [
                'prepare_step' => function (int $step, array $messages, array $options) use (&$stepCalls) {
                    $stepCalls[] = $step;

                    return ['options' => array_merge($options, ['temperature' => 0.1 * $step])];
                },
            ]
        );

        $this->assertSame([1, 2], $stepCalls, '每步都应触发钩子');
        $this->assertSame(0.1, $this->sentPayloads[0]['temperature']);
        $this->assertSame(0.2, $this->sentPayloads[1]['temperature'], '第二步应使用调整后的参数');
    }

    public function test_扩展点参数不会透传给上游(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->tools(
            '测试',
            [[
                'type' => 'function',
                'function' => ['name' => 'x', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            [
                'needs_approval' => ['x'],
                'tool_repair' => fn () => [],
                'prepare_step' => fn () => [],
                'tool_timeout' => 5,
            ]
        );

        $payload = $this->sentPayloads[0];

        foreach (['needs_approval', 'tool_repair', 'prepare_step', 'tool_timeout'] as $key) {
            $this->assertArrayNotHasKey($key, $payload, "内部扩展点 {$key} 不应发给上游");
        }
    }

    /* ─────────── warnings ─────────── */

    public function test_不支持的工具参数被移除时产生warning(): void
    {
        $this->seedModel([], [
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true],
        ]);

        $this->pushResponse(200, $this->chatBody('我只能直接回答'));

        $result = app(AiManager::class)->chat('查询', [
            'tools' => [[
                'type' => 'function',
                'function' => ['name' => 'x', 'parameters' => ['type' => 'object']],
            ]],
        ]);

        $this->assertNotEmpty($result->warnings, '能力缺失应产生 warning');
        $this->assertSame('capability-degraded', $result->warnings[0]['code']);
        $this->assertSame('tools', $result->warnings[0]['capability']);
    }

    public function test_输出token超上限被截断并告警(): void
    {
        $this->seedModel([], ['max_output' => 1000]);
        $this->pushResponse(200, $this->chatBody('ok'));

        $result = app(AiManager::class)->chat('测试', ['max_tokens' => 5000]);

        $this->assertSame(1000, $this->sentPayloads[0]['max_tokens'], '应截断到模型上限');
        $this->assertNotEmpty($result->warnings);
        $this->assertSame('output-tokens-truncated', $result->warnings[0]['code']);
    }

    public function test_声明不支持的参数被省略并告警(): void
    {
        $this->seedModel([], ['unsupported_params' => ['seed', 'logprobs']]);
        $this->pushResponse(200, $this->chatBody('ok'));

        $result = app(AiManager::class)->chat('测试', ['seed' => 42, 'logprobs' => true, 'temperature' => 0.5]);

        $payload = $this->sentPayloads[0];

        $this->assertArrayNotHasKey('seed', $payload);
        $this->assertArrayNotHasKey('logprobs', $payload);
        $this->assertSame(0.5, $payload['temperature']);
        $this->assertCount(2, $result->warnings);
    }

    /* ─────────── 取消 ─────────── */

    public function test_流式过程中取消立即停止(): void
    {
        $this->seedModel();

        $this->pushSseResponse([
            $this->sseChunk(['content' => '第一段']),
            $this->sseChunk(['content' => '第二段']),
            $this->sseChunk(['content' => '第三段'], 'stop'),
        ]);

        $cancellation = new \App\Apps\CmsproAibase\Support\Cancellation();
        $received = [];

        try {
            app(AiManager::class)->stream('测试', function (string $text) use (&$received, $cancellation) {
                $received[] = $text;

                // 收到第一段后用户点「停止」
                $cancellation->cancel();
            }, ['cancellation' => $cancellation]);

            $this->fail('取消后应抛出异常中止');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_CANCELLED, $e->errorType);
        }

        $this->assertSame(['第一段'], $received, '取消后不应再收到后续增量');
    }

    public function test_取消异常不被判定为可重试(): void
    {
        $e = new AiException('已取消', AiException::TYPE_CANCELLED);

        // 若把取消当可重试，用户点「停止」会变成「停不下来」
        $this->assertFalse($e->retryable());
    }

    public function test_取消异常给出友好文案(): void
    {
        $e = new AiException('生成已中止：用户取消', AiException::TYPE_CANCELLED);

        $this->assertSame('生成已中止', $e->friendlyMessage());
    }

    public function test_工具循环中取消会在下一步前停止(): void
    {
        $this->seedModel();

        $this->pushResponse(200, $this->toolCallBody('step_tool', '{}'));

        $cancellation = new \App\Apps\CmsproAibase\Support\Cancellation();

        try {
            app(AiManager::class)->tools(
                '执行',
                [[
                    'type' => 'function',
                    'function' => ['name' => 'step_tool', 'parameters' => ['type' => 'object']],
                ]],
                function () use ($cancellation) {
                    // 工具内部触发取消（模拟用户点了停止）
                    $cancellation->cancel();

                    return 'done';
                },
                ['cancellation' => $cancellation]
            );

            $this->fail('取消后应中止');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_CANCELLED, $e->errorType);
        }

        // 只发了一次请求，不应继续下一轮
        $this->assertCount(1, $this->sentPayloads, '取消后不应再发起下一轮模型调用');
    }

    public function test_取消令牌不作为参数发给上游(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->chat('测试', [
            'cancellation' => new \App\Apps\CmsproAibase\Support\Cancellation(),
        ]);

        $this->assertArrayNotHasKey('cancellation', $this->sentPayloads[0]);
    }

    /* ─────────── 单步超时 ─────────── */

    public function test_单步超时在工具执行前中止(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('expensive_tool', '{}'));

        $executed = false;

        try {
            app(AiManager::class)->tools(
                '执行',
                [[
                    'type' => 'function',
                    'function' => ['name' => 'expensive_tool', 'parameters' => ['type' => 'object']],
                ]],
                function () use (&$executed) {
                    $executed = true;
                    return 'ok';
                },
                // 单步超时支持小数秒；给一个必然被真实耗时超过的值
                ['step_timeout' => 0.000001]
            );

            $this->fail('耗时为微秒级上限时必然超时');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_TIMEOUT, $e->errorType);
            $this->assertStringContainsString('单步上限', $e->getMessage());
        }

        // 关键断言：工具绝不能执行。超时若发生在工具之后，
        // 副作用已经产生，再报超时毫无意义
        $this->assertFalse($executed, '单步超时必须在工具执行前中止');
        $this->assertCount(1, $this->sentPayloads, '不应继续下一步');
    }

    public function test_小数秒的单步超时不会被截断为零(): void
    {
        // 真实踩过的坑：用 (int) 转换会把 0.5 变成 0，
        // 表现为「设了超时却完全不生效」。这里用 0.000001 这种极小值，
        // 若被截断为 0 则检查分支永不进入，测试会因「队列为空」失败。
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('tool_x', '{}'));

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/单步上限/');

        app(AiManager::class)->tools(
            '执行',
            [[
                'type' => 'function',
                'function' => ['name' => 'tool_x', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            ['step_timeout' => 0.000001]
        );
    }

    public function test_整数形式的单步超时同样生效(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->toolCallBody('tool_y', '{}'));

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/单步上限/');

        app(AiManager::class)->tools(
            '执行',
            [[
                'type' => 'function',
                'function' => ['name' => 'tool_y', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            // 极小整数：任何真实耗时都会超过
            ['step_timeout' => 0.000001]
        );
    }

    public function test_单步超时参数不透传上游(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('ok'));

        app(AiManager::class)->tools(
            '测试',
            [[
                'type' => 'function',
                'function' => ['name' => 'x', 'parameters' => ['type' => 'object']],
            ]],
            fn () => 'ok',
            ['step_timeout' => 30]
        );

        $this->assertArrayNotHasKey('step_timeout', $this->sentPayloads[0]);
    }

    /* ─────────── RAG 空上下文短路 ─────────── */

    public function test_检索为空时不调用模型直接返回(): void
    {
        $this->seedModel();

        // 不 push 任何响应：一旦调用模型就会因队列为空报错，从而验证「没调用」
        $result = app(\App\Apps\CmsproAibase\Services\RagService::class)
            ->ask('完全无关的问题', ['collection' => 'empty_collection']);

        $this->assertTrue($result->meta['short_circuited'] ?? false, '检索为空应短路');
        $this->assertSame('no_retrieved_context', $result->meta['reason']);
        $this->assertStringContainsString('未找到', $result->text);
        $this->assertSame(0, $result->usage->totalTokens, '短路不应产生 token 消耗');
        $this->assertCount(0, $this->sentPayloads, '不应发起任何模型调用');
    }

    public function test_可关闭短路让模型自行组织措辞(): void
    {
        $this->seedModel();
        $this->pushResponse(200, $this->chatBody('抱歉，知识库里没有这方面的内容'));

        $result = app(\App\Apps\CmsproAibase\Services\RagService::class)
            ->ask('无关问题', ['collection' => 'empty_collection', 'skip_empty_answer' => false]);

        $this->assertSame('抱歉，知识库里没有这方面的内容', $result->text);
        $this->assertCount(1, $this->sentPayloads, '关闭短路后应真实调用模型');
    }
}