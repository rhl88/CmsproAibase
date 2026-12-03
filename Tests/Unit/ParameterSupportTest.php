<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Support\ParameterSupport;
use PHPUnit\Framework\TestCase;

/**
 * 统一参数支持测试
 *
 * 核心语义来自官方规格：明确声明不支持 → 省略并产生稳定 warning；
 * 未声明 → 视为未知，照常发送；输出 token 超上限 → 截断并告警。
 * 这三个语义直接决定调用方能否正确理解「设置没生效」。
 */
class ParameterSupportTest extends TestCase
{
    public function test_声明不支持的参数被省略并产生warning(): void
    {
        [$params, $warnings] = ParameterSupport::filter(
            ['temperature' => 0.7, 'seed' => 42, 'logprobs' => true],
            ['seed', 'logprobs'],
            ['model' => 'test-model', 'provider' => 'test-provider']
        );

        $this->assertArrayNotHasKey('seed', $params);
        $this->assertArrayNotHasKey('logprobs', $params);
        $this->assertSame(0.7, $params['temperature'], '未声明的参数应保留');

        $this->assertCount(2, $warnings);
        $this->assertSame(ParameterSupport::WARN_PARAMETER_UNSUPPORTED, $warnings[0]['code']);
        $this->assertSame('seed', $warnings[0]['parameter']);
    }

    public function test_warning包含定位信息(): void
    {
        [$params, $warnings] = ParameterSupport::filter(
            ['seed' => 1],
            ['seed'],
            ['model' => 'gpt-4o', 'provider' => 'OpenAI']
        );

        $warning = $warnings[0];

        $this->assertSame('gpt-4o', $warning['model'], 'warning 应带模型名便于排查');
        $this->assertSame('OpenAI', $warning['provider']);
        $this->assertStringContainsString('seed', $warning['message']);
    }

    public function test_声明不支持但实际未传时不产生warning(): void
    {
        [$params, $warnings] = ParameterSupport::filter(
            ['temperature' => 0.5],
            ['seed', 'logprobs'],
            ['model' => 'm']
        );

        $this->assertEmpty($warnings, '没传的参数被省略不该报警，否则日志全是噪音');
        $this->assertSame(0.5, $params['temperature']);
    }

    public function test_未声明不支持时参数照常保留(): void
    {
        // 目录未声明 = 未知，不等于不支持
        [$params, $warnings] = ParameterSupport::filter(
            ['seed' => 7, 'top_k' => 40],
            [],
            ['model' => 'm']
        );

        $this->assertArrayHasKey('seed', $params);
        $this->assertArrayHasKey('top_k', $params);
        $this->assertEmpty($warnings);
    }

    public function test_输出token超上限被截断并告警(): void
    {
        [$value, $warnings] = ParameterSupport::clampOutputTokens(10000, 4096, ['model' => 'm']);

        $this->assertSame(4096, $value, '应截断到模型上限');
        $this->assertCount(1, $warnings);
        $this->assertSame(ParameterSupport::WARN_OUTPUT_TRUNCATED, $warnings[0]['code']);
        $this->assertSame(10000, $warnings[0]['requested']);
        $this->assertSame(4096, $warnings[0]['limit']);
    }

    public function test_输出token未超上限时不动(): void
    {
        [$value, $warnings] = ParameterSupport::clampOutputTokens(1024, 4096, ['model' => 'm']);

        $this->assertSame(1024, $value);
        $this->assertEmpty($warnings);
    }

    public function test_未设置输出token时不自动填充上限(): void
    {
        // 上限不是默认生成长度，未设置就保持未设置
        [$value, $warnings] = ParameterSupport::clampOutputTokens(0, 4096, ['model' => 'm']);

        $this->assertSame(0, $value);
        $this->assertEmpty($warnings);
    }

    public function test_模型上限未知时不截断(): void
    {
        [$value, $warnings] = ParameterSupport::clampOutputTokens(99999, 0, ['model' => 'm']);

        $this->assertSame(99999, $value, '上限未知时不应擅自截断');
        $this->assertEmpty($warnings);
    }

    public function test_驱动原生参数判定(): void
    {
        $this->assertTrue(ParameterSupport::supportedByDriver('openai', 'temperature'));
        $this->assertTrue(ParameterSupport::supportedByDriver('openai', 'parallel_tool_calls'));
        $this->assertTrue(ParameterSupport::supportedByDriver('anthropic', 'top_k'));

        $this->assertFalse(
            ParameterSupport::supportedByDriver('anthropic', 'frequency_penalty'),
            'Anthropic 无此参数，必须靠映射'
        );
        $this->assertFalse(ParameterSupport::supportedByDriver('gemini', 'logprobs'));
    }

    public function test_列出需要映射的参数(): void
    {
        $needing = ParameterSupport::needingMap('anthropic');

        $this->assertContains('frequency_penalty', $needing);
        $this->assertContains('seed', $needing);
        $this->assertNotContains('temperature', $needing, '原生支持的参数不需要映射');
    }

    public function test_统一参数清单覆盖官方核心字段(): void
    {
        foreach (['temperature', 'top_p', 'top_k', 'min_p', 'max_tokens', 'stop',
            'seed', 'presence_penalty', 'frequency_penalty', 'repetition_penalty',
            'logprobs', 'top_logprobs', 'parallel_tool_calls', 'reasoning_effort'] as $param) {
            $this->assertArrayHasKey($param, ParameterSupport::UNIFIED, "统一参数应包含 {$param}");
        }
    }
}