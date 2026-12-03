<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Adapters\AnthropicDriver;
use App\Apps\CmsproAibase\Adapters\GeminiDriver;
use App\Apps\CmsproAibase\Adapters\OpenAiDriver;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;

/**
 * 驱动协议转换测试
 *
 * 通过反射调用各驱动的纯转换方法，不发起真实网络请求。
 * 覆盖三类协议间最容易出错的差异：system 抽离、角色映射、
 * 工具定义形状、多模态片段格式、参数映射。
 */
class DriverProtocolTest extends AibaseTestCase
{
    /**
     * 调用 protected 方法（协议转换均为 protected，不对外暴露）
     */
    protected function callProtected(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $args);
    }

    protected function makeLanguageModel(array $attributes = []): Model
    {
        $provider = $this->makeProvider(['driver' => 'openai']);

        return $this->makeModel($provider, $attributes);
    }

    /* ─────────── OpenAI 兼容协议 ─────────── */

    public function test_openai请求体包含模型与消息(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel(['model_key' => 'gpt-4o-mini']);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => '你好']],
            ['temperature' => 0.3, 'max_tokens' => 100],
        ]);

        $this->assertSame('gpt-4o-mini', $payload['model']);
        $this->assertSame('你好', $payload['messages'][0]['content']);
        $this->assertSame(0.3, $payload['temperature']);
        $this->assertSame(100, $payload['max_tokens']);
    }

    public function test_openai模型默认参数可被调用参数覆盖(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'params' => ['temperature' => 0.7, 'max_tokens' => 512],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['temperature' => 0.1],
        ]);

        $this->assertSame(0.1, $payload['temperature'], '调用参数应覆盖模型默认值');
        $this->assertSame(512, $payload['max_tokens'], '未覆盖的默认值应保留');
    }

    public function test_openai参数映射可改名(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'params' => ['max_tokens' => 256],
            'param_map' => ['max_tokens' => 'max_completion_tokens'],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            [],
        ]);

        $this->assertArrayNotHasKey('max_tokens', $payload);
        $this->assertSame(256, $payload['max_completion_tokens']);
    }

    public function test_无工具能力的模型会剔除工具参数(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['tools' => [['type' => 'function', 'function' => ['name' => 'f']]], 'tool_choice' => 'auto'],
        ]);

        $this->assertArrayNotHasKey('tools', $payload, '模型不支持工具时必须剔除，否则上游 400');
        $this->assertArrayNotHasKey('tool_choice', $payload);
    }

    public function test_有工具能力的模型保留工具参数(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true],
        ]);

        $tools = [['type' => 'function', 'function' => ['name' => 'get_weather']]];

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['tools' => $tools],
        ]);

        $this->assertArrayHasKey('tools', $payload);
        $this->assertSame('get_weather', $payload['tools'][0]['function']['name']);
    }

    public function test_无视觉能力时多模态片段压平为文本(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => false],
        ]);

        $messages = [[
            'role' => 'user',
            'content' => [
                ['type' => 'text', 'text' => '描述这张图：'],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,AAAA']],
            ],
        ]];

        $payload = $this->callProtected($driver, 'buildPayload', [$model, $messages, []]);

        $this->assertIsString($payload['messages'][0]['content']);
        $this->assertStringContainsString('描述这张图：', $payload['messages'][0]['content']);
        $this->assertStringContainsString('[图片]', $payload['messages'][0]['content']);
    }

    public function test_有视觉能力时保留图片结构(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => true],
        ]);

        $messages = [[
            'role' => 'user',
            'content' => [
                ['type' => 'text', 'text' => '这是什么'],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,AAAA']],
            ],
        ]];

        $payload = $this->callProtected($driver, 'buildPayload', [$model, $messages, []]);

        $this->assertIsArray($payload['messages'][0]['content']);
        $this->assertSame('image_url', $payload['messages'][0]['content'][1]['type']);
    }

    public function test_openai用量命名为prompt和completion_tokens(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'pricing' => ['input' => 0.001, 'output' => 0.002],
        ]);

        $usage = $this->callProtected($driver, 'parseUsage', [
            ['prompt_tokens' => 1000, 'completion_tokens' => 500, 'total_tokens' => 1500],
            $model,
        ]);

        $this->assertSame(1000, $usage->promptTokens);
        $this->assertSame(500, $usage->completionTokens);
        $this->assertSame(1500, $usage->totalTokens);
        // 1000/1000*0.001 + 500/1000*0.002 = 0.001 + 0.001 = 0.002
        $this->assertEqualsWithDelta(0.002, $usage->cost, 0.000001);
    }

    public function test_openai兼容input_output命名(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel();

        $usage = $this->callProtected($driver, 'parseUsage', [
            ['input_tokens' => 20, 'output_tokens' => 30],
            $model,
        ]);

        $this->assertSame(20, $usage->promptTokens);
        $this->assertSame(30, $usage->completionTokens);
        $this->assertSame(50, $usage->totalTokens, '缺少 total 时应自动求和');
    }

    public function test_无用量时按字符数估算(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel();

        $usage = $this->callProtected($driver, 'ensureUsage', [
            new \App\Apps\CmsproAibase\Support\Usage(),
            [['role' => 'user', 'content' => '一段十六个字符的测试输入文本内容啊']],
            '输出的内容',
            $model,
        ]);

        $this->assertGreaterThan(0, $usage->promptTokens);
        $this->assertGreaterThan(0, $usage->completionTokens);
        $this->assertSame($usage->promptTokens + $usage->completionTokens, $usage->totalTokens);
    }

    public function test_openai解析非流式响应(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel();

        $result = $this->callProtected($driver, 'parseCompletion', [
            [
                'model' => 'gpt-4o',
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => '你好，有什么可以帮你'],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 12, 'total_tokens' => 22],
            ],
            $model,
        ]);

        $this->assertSame('你好，有什么可以帮你', $result->text);
        $this->assertSame('stop', $result->finishReason);
        $this->assertSame(22, $result->usage->totalTokens);
    }

    public function test_openai解析带推理内容与工具调用的响应(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel();

        $result = $this->callProtected($driver, 'parseCompletion', [[
            'choices' => [[
                'message' => [
                    'content' => '',
                    'reasoning_content' => '先查天气',
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'get_weather', 'arguments' => '{"city":"北京"}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 8],
        ], $model]);

        $this->assertSame('先查天气', $result->meta['reasoning']);
        $this->assertCount(1, $result->meta['tool_calls']);
        $this->assertSame('get_weather', $result->meta['tool_calls'][0]['function']['name']);
        $this->assertSame('tool_calls', $result->finishReason);
    }

    public function test_openai解析向量结果按index对齐(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel(['type' => Model::TYPE_EMBEDDING]);

        // 故意乱序返回，验证按 index 重排
        $reflection = new \ReflectionClass($driver);
        $method = $reflection->getMethod('parseRerankResults');
        $method->setAccessible(true);

        $results = $method->invoke($driver, [
            'results' => [
                ['index' => 2, 'relevance_score' => 0.95],
                ['index' => 0, 'relevance_score' => 0.2],
                ['index' => 1, 'relevance_score' => 0.6],
            ],
        ]);

        $this->assertSame(2, $results[0]['index'], '应按得分降序，最高分在前');
        $this->assertSame(0, $results[2]['index']);
    }

    /* ─────────── Anthropic 协议 ─────────── */

    public function test_anthropic抽出system到顶层(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel(['model_key' => 'claude-3-5-sonnet']);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'system', 'content' => '你是助手'],
                ['role' => 'user', 'content' => '你好'],
            ],
            [],
        ]);

        $this->assertSame('你是助手', $payload['system']);
        $this->assertCount(1, $payload['messages'], 'system 不应留在 messages 中');
        $this->assertSame('user', $payload['messages'][0]['role']);
    }

    public function test_anthropic的max_tokens必需且取模型默认(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel(['max_output' => 2048]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            [],
        ]);

        $this->assertArrayHasKey('max_tokens', $payload, 'Anthropic 必须显式传 max_tokens');
        $this->assertSame(2048, $payload['max_tokens']);
    }

    public function test_anthropic合并相邻同角色消息(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'user', 'content' => '第一句'],
                ['role' => 'user', 'content' => '第二句'],
            ],
            [],
        ]);

        $this->assertCount(1, $payload['messages'], 'Anthropic 要求角色交替，连续 user 必须合并');
        $this->assertCount(2, $payload['messages'][0]['content']);
    }

    public function test_anthropic工具定义转为input_schema(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['tools' => [[
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'description' => '查天气',
                    'parameters' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
                ],
            ]]],
        ]);

        $this->assertArrayHasKey('tools', $payload);
        $this->assertSame('get_weather', $payload['tools'][0]['name']);
        $this->assertArrayHasKey('input_schema', $payload['tools'][0]);
        $this->assertArrayNotHasKey('function', $payload['tools'][0]);
    }

    public function test_anthropic工具结果转为tool_result块(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'user', 'content' => '北京天气'],
                ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '晴，25度'],
            ],
            [],
        ]);

        // 连续 user 会被合并，tool_result 必须排在首个块
        $this->assertCount(1, $payload['messages'], '连续的 user 消息应合并为一条');
        $toolMessage = $payload['messages'][0];
        $this->assertSame('user', $toolMessage['role'], '工具结果必须以 user 角色提交');
        $this->assertSame('tool_result', $toolMessage['content'][0]['type'], 'tool_result 必须是第一个块');
        $this->assertSame('call_1', $toolMessage['content'][0]['tool_use_id']);
        $this->assertSame('text', $toolMessage['content'][1]['type'], '文本块排在 tool_result 之后');
    }

    public function test_anthropic助手工具调用转为tool_use块(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'user', 'content' => '北京天气'],
                [
                    'role' => 'assistant',
                    'content' => '',
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'get_weather', 'arguments' => '{"city":"北京"}'],
                    ]],
                ],
            ],
            [],
        ]);

        $assistant = $payload['messages'][1];
        $this->assertSame('assistant', $assistant['role']);
        $this->assertSame('tool_use', $assistant['content'][0]['type']);
        $this->assertSame('北京', $assistant['content'][0]['input']['city'], '参数应解析为对象而非字符串');
    }

    public function test_anthropic首条assistant时补user(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'assistant', 'content' => '我先说一句']],
            [],
        ]);

        $this->assertSame('user', $payload['messages'][0]['role'], 'Anthropic 要求首条为 user');
    }

    public function test_anthropic温度与top_p互斥(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['temperature' => 0.5, 'top_p' => 0.9],
        ]);

        $this->assertSame(0.5, $payload['temperature']);
        $this->assertArrayNotHasKey('top_p', $payload, 'Anthropic 不接受同时传 temperature 与 top_p');
    }

    public function test_anthropic解析content块(): void
    {
        $driver = new AnthropicDriver();
        $model = $this->makeLanguageModel();

        $result = $this->callProtected($driver, 'parseMessage', [
            [
                'content' => [
                    ['type' => 'thinking', 'thinking' => '思考中'],
                    ['type' => 'text', 'text' => '你好'],
                    ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'get_weather', 'input' => ['city' => '上海']],
                ],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 12, 'output_tokens' => 20],
            ],
            $model,
        ]);

        $this->assertSame('你好', $result->text);
        $this->assertSame('思考中', $result->meta['reasoning']);
        $this->assertSame('get_weather', $result->meta['tool_calls'][0]['function']['name']);
        $this->assertSame(32, $result->usage->totalTokens);
    }

    /* ─────────── Gemini 协议 ─────────── */

    public function test_gemini抽出systemInstruction(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel(['model_key' => 'gemini-2.0-flash']);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'system', 'content' => '你是助手'],
                ['role' => 'user', 'content' => '你好'],
            ],
            [],
        ]);

        $this->assertSame('你是助手', $payload['systemInstruction']['parts'][0]['text']);
        $this->assertCount(1, $payload['contents']);
    }

    public function test_gemini角色映射为user与model(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [
                ['role' => 'user', 'content' => '问'],
                ['role' => 'assistant', 'content' => '答'],
            ],
            [],
        ]);

        $this->assertSame('user', $payload['contents'][0]['role']);
        $this->assertSame('model', $payload['contents'][1]['role'], 'Gemini 用 model 表示助手');
    }

    public function test_gemini生成参数进入generationConfig(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['temperature' => 0.4, 'top_p' => 0.8, 'max_tokens' => 300],
        ]);

        $config = $payload['generationConfig'];
        $this->assertSame(0.4, $config['temperature']);
        $this->assertSame(0.8, $config['topP']);
        $this->assertSame(300, $config['maxOutputTokens']);
    }

    public function test_gemini结构化输出设置responseMimeType(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['response_format' => ['type' => 'json_object']],
        ]);

        $this->assertSame('application/json', $payload['generationConfig']['responseMimeType']);
    }

    public function test_gemini工具转为functionDeclarations(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['tools' => [[
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'description' => '查天气',
                    'parameters' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
                ],
            ]]],
        ]);

        $this->assertArrayHasKey('functionDeclarations', $payload['tools'][0]);
        $this->assertSame('get_weather', $payload['tools'][0]['functionDeclarations'][0]['name']);
    }

    public function test_gemini解析候选项与思考过程(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel();

        $result = $this->callProtected($driver, 'parseCandidate', [
            [
                'candidates' => [[
                    'content' => ['parts' => [
                        ['text' => '思考内容', 'thought' => true],
                        ['text' => '正式回答'],
                    ]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 15,
                    'totalTokenCount' => 25,
                ],
            ],
            $model,
        ]);

        $this->assertSame('正式回答', $result->text, 'thought=true 的片段不应计入正式输出');
        $this->assertSame('思考内容', $result->meta['reasoning']);
        $this->assertSame(25, $result->usage->totalTokens);
        $this->assertSame('stop', $result->finishReason, 'finishReason 应转小写');
    }

    public function test_gemini安全拦截时给出明确错误(): void
    {
        $driver = new GeminiDriver();
        $model = $this->makeLanguageModel();

        $this->expectException(\App\Apps\CmsproAibase\Support\AiException::class);
        $this->expectExceptionMessageMatches('/安全策略/');

        $this->callProtected($driver, 'parseCandidate', [
            ['promptFeedback' => ['blockReason' => 'SAFETY']],
            $model,
        ]);
    }

    /* ─────────── 异常分类 ─────────── */

    public function test_状态码分类正确(): void
    {
        $driver = new OpenAiDriver();

        $this->assertSame('auth', $this->callProtected($driver, 'classifyStatus', [401]));
        $this->assertSame('auth', $this->callProtected($driver, 'classifyStatus', [403]));
        $this->assertSame('rate_limit', $this->callProtected($driver, 'classifyStatus', [429]));
        $this->assertSame('invalid', $this->callProtected($driver, 'classifyStatus', [400]));
        $this->assertSame('upstream', $this->callProtected($driver, 'classifyStatus', [500]));
    }

    public function test_可重试判定排除鉴权与参数错误(): void
    {
        $auth = new \App\Apps\CmsproAibase\Support\AiException('x', \App\Apps\CmsproAibase\Support\AiException::TYPE_AUTH);
        $rate = new \App\Apps\CmsproAibase\Support\AiException('x', \App\Apps\CmsproAibase\Support\AiException::TYPE_RATE_LIMIT);
        $timeout = new \App\Apps\CmsproAibase\Support\AiException('x', \App\Apps\CmsproAibase\Support\AiException::TYPE_TIMEOUT);

        $this->assertFalse($auth->retryable(), '密钥错误重试只会浪费配额');
        $this->assertTrue($rate->retryable());
        $this->assertTrue($timeout->retryable());
    }

    public function test_错误信息提取兼容多种格式(): void
    {
        $driver = new OpenAiDriver();

        $this->assertSame('密钥无效', $this->callProtected($driver, 'extractErrorMessage', [
            json_encode(['error' => ['message' => '密钥无效']]),
            401,
        ]));

        $this->assertSame('服务异常', $this->callProtected($driver, 'extractErrorMessage', [
            json_encode(['message' => '服务异常']),
            500,
        ]));

        $this->assertSame('纯文本错误', $this->callProtected($driver, 'extractErrorMessage', [
            '纯文本错误',
            500,
        ]));
    }

    public function test_地址拼接去除重复版本段(): void
    {
        $driver = new OpenAiDriver();
        $provider = $this->makeProvider(['base_url' => 'https://api.example.com/v1']);

        $url = $this->callProtected($driver, 'url', [$provider, '/chat/completions']);

        $this->assertSame('https://api.example.com/v1/chat/completions', $url);
        $this->assertStringNotContainsString('/v1/v1', $url);
    }

    public function test_供应商自定义请求头覆盖默认值(): void
    {
        $driver = new OpenAiDriver();
        $provider = $this->makeProvider([
            'api_key' => 'sk-abc',
            'headers' => ['HTTP-Referer' => 'https://mysite.com', 'Authorization' => 'Custom xyz'],
        ]);

        $headers = $this->callProtected($driver, 'headers', [$provider, []]);

        $this->assertSame('https://mysite.com', $headers['HTTP-Referer']);
        $this->assertSame('Custom xyz', $headers['Authorization'], '自定义头应覆盖默认 Bearer 鉴权');
    }

    public function test_ollama无需密钥(): void
    {
        $driver = new \App\Apps\CmsproAibase\Adapters\OllamaDriver();
        $provider = $this->makeProvider(['driver' => 'ollama', 'api_key' => '']);

        $headers = $this->callProtected($driver, 'headers', [$provider, []]);

        $this->assertArrayNotHasKey('Authorization', $headers);
        $this->assertFalse($driver::requiresApiKey());
    }

    /* ─────────── 供应商级参数映射 ─────────── */

    public function test_供应商级参数映射对所有模型生效(): void
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'param_map' => ['max_tokens' => 'max_new_tokens'],
        ]);

        $model = $this->makeModel($provider, [
            'params' => ['max_tokens' => 300],
        ]);

        $driver = new OpenAiDriver();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            [],
        ]);

        $this->assertArrayNotHasKey('max_tokens', $payload);
        $this->assertSame(300, $payload['max_new_tokens'], '供应商级映射应作用于该供应商下所有模型');
    }

    public function test_模型级映射覆盖供应商级映射(): void
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'param_map' => ['max_tokens' => 'provider_field'],
        ]);

        $model = $this->makeModel($provider, [
            'params' => ['max_tokens' => 200],
            'param_map' => ['max_tokens' => 'model_field'],
        ]);

        $driver = new OpenAiDriver();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            [],
        ]);

        $this->assertSame(200, $payload['model_field'], '模型级映射优先级更高');
        $this->assertArrayNotHasKey('provider_field', $payload);
    }

    public function test_供应商默认参数被模型参数覆盖(): void
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'default_params' => ['temperature' => 0.9, 'top_p' => 0.8],
        ]);

        $model = $this->makeModel($provider, [
            'params' => ['temperature' => 0.2],
        ]);

        $driver = new OpenAiDriver();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            [],
        ]);

        $this->assertSame(0.2, $payload['temperature'], '模型参数应覆盖供应商默认值');
        $this->assertSame(0.8, $payload['top_p'], '未被覆盖的供应商默认值应保留');
    }

    public function test_调用参数优先级最高(): void
    {
        $provider = $this->makeProvider([
            'driver' => 'openai',
            'default_params' => ['temperature' => 0.9],
        ]);

        $model = $this->makeModel($provider, [
            'params' => ['temperature' => 0.5],
        ]);

        $driver = new OpenAiDriver();

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [['role' => 'user', 'content' => 'hi']],
            ['temperature' => 0.1],
        ]);

        $this->assertSame(0.1, $payload['temperature'], '调用参数应覆盖模型与供应商默认值');
    }

    /* ─────────── 文件输入 ─────────── */

    public function test_openai文件片段从简写归一化为标准形状(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [[
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => '总结这个文档'],
                    [
                        'type' => 'file',
                        'base64' => 'JVBERi0xLjQK',
                        'mime' => 'application/pdf',
                        'filename' => 'report.pdf',
                    ],
                ],
            ]],
            [],
        ]);

        $filePart = $payload['messages'][0]['content'][1];

        $this->assertSame('file', $filePart['type']);
        $this->assertStringStartsWith('data:application/pdf;base64,', $filePart['file']['file_data']);
        $this->assertSame('report.pdf', $filePart['file']['filename']);
    }

    public function test_openai文件片段支持file_id(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [[
                'role' => 'user',
                'content' => [
                    ['type' => 'file', 'file' => ['file_id' => 'file-abc123']],
                ],
            ]],
            [],
        ]);

        $this->assertSame('file-abc123', $payload['messages'][0]['content'][0]['file']['file_id']);
    }

    public function test_openai外链文件退化为文本占位(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel([
            'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => true],
        ]);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [[
                'role' => 'user',
                'content' => [
                    ['type' => 'file', 'url' => 'https://example.com/a.pdf', 'filename' => 'a.pdf'],
                ],
            ]],
            [],
        ]);

        $part = $payload['messages'][0]['content'][0];

        // OpenAI 不接受外链文件，不能原样透传导致 400
        $this->assertSame('text', $part['type']);
        $this->assertStringContainsString('未能读取内容', $part['text']);
    }

    public function test_gemini文件转为inlineData(): void
    {
        $driver = new GeminiDriver();
        $provider = $this->makeProvider(['driver' => 'gemini']);
        $model = $this->makeModel($provider, ['model_key' => 'gemini-2.0-flash']);

        $payload = $this->callProtected($driver, 'buildPayload', [
            $model,
            [[
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => '总结'],
                    ['type' => 'file', 'data' => 'data:application/pdf;base64,JVBERi0x'],
                ],
            ]],
            [],
        ]);

        $part = $payload['contents'][0]['parts'][1];

        $this->assertSame('application/pdf', $part['inlineData']['mimeType']);
        $this->assertSame('JVBERi0x', $part['inlineData']['data']);
    }

    /* ─────────── 图像编辑 ─────────── */

    public function test_有输入图片时走图像编辑而非生成(): void
    {
        $driver = new OpenAiDriver();
        $model = $this->makeLanguageModel(['type' => Model::TYPE_IMAGE]);

        // 通过反射验证内部分流逻辑：有输入图 → 收集为非空数组
        $images = $this->callProtected($driver, 'collectImageInputs', [[
            'image' => 'data:image/png;base64,iVBORw0KGgo=',
        ]]);

        $this->assertCount(1, $images);
        $this->assertSame('image/png', $images[0]['mime']);
        $this->assertSame('image.png', $images[0]['filename']);
        $this->assertSame('iVBORw0KGgo=', $images[0]['data']);
    }

    public function test_无输入图片时收集为空(): void
    {
        $driver = new OpenAiDriver();

        $this->assertSame([], $this->callProtected($driver, 'collectImageInputs', [[]]));
        $this->assertSame([], $this->callProtected($driver, 'collectImageInputs', [['image' => '']]));
    }

    public function test_裸base64图片按png处理(): void
    {
        $driver = new OpenAiDriver();

        $images = $this->callProtected($driver, 'collectImageInputs', [[
            'images' => ['iVBORw0KGgoAAAANSUhEUg=='],
        ]]);

        $this->assertSame('image/png', $images[0]['mime']);
        $this->assertSame('image.png', $images[0]['filename']);
    }

    public function test_多图输入全部收集(): void
    {
        $driver = new OpenAiDriver();

        $images = $this->callProtected($driver, 'collectImageInputs', [[
            'images' => [
                'data:image/png;base64,AAA',
                'data:image/jpeg;base64,BBB',
            ],
        ]]);

        $this->assertCount(2, $images);
        $this->assertSame('image/jpeg', $images[1]['mime']);
        $this->assertSame('image.jpg', $images[1]['filename'], 'jpg 扩展名应与 MIME 匹配');
    }
}