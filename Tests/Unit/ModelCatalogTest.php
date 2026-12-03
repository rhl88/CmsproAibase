<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Support\ModelCatalog;
use PHPUnit\Framework\TestCase;

/**
 * 模型能力目录测试
 *
 * 目录的价值在于「导入后不用手查文档」，因此重点验证匹配准确度：
 * 版本后缀要能命中，更具体的标识不能被泛化标识抢先，未收录时不能瞎填。
 */
class ModelCatalogTest extends TestCase
{
    public function test_精确标识命中(): void
    {
        $entry = ModelCatalog::lookup('deepseek-chat');

        $this->assertNotNull($entry);
        $this->assertSame(65536, $entry['context']);
    }

    public function test_带版本后缀仍能命中(): void
    {
        $entry = ModelCatalog::lookup('gpt-4o-2024-08-06');

        $this->assertNotNull($entry, '带日期后缀的模型标识也应命中');
        $this->assertSame(128000, $entry['context']);
    }

    public function test_更具体的标识优先命中(): void
    {
        // gpt-4o-mini 必须命中 mini 条目，不能被 gpt-4o 抢先
        $mini = ModelCatalog::lookup('gpt-4o-mini');
        $full = ModelCatalog::lookup('gpt-4o');

        $this->assertNotNull($mini);
        $this->assertNotSame($full['price_in'], $mini['price_in'], 'mini 与全量版价格应不同');
        $this->assertLessThan($full['price_in'], $mini['price_in'], 'mini 应更便宜');
    }

    public function test_模型名带渠道前缀仍能命中(): void
    {
        // 中转站常见写法：openai/gpt-4o、deepseek/deepseek-chat
        $this->assertNotNull(ModelCatalog::lookup('openai/gpt-4o'));
        $this->assertNotNull(ModelCatalog::lookup('deepseek/deepseek-chat'));
    }

    public function test_未收录模型返回null(): void
    {
        $this->assertNull(ModelCatalog::lookup('some-unknown-model-xyz'));
        $this->assertNull(ModelCatalog::lookup(''));
    }

    public function test_未收录时不瞎填规格(): void
    {
        $specs = ModelCatalog::guessSpecs('totally-unknown-model');

        $this->assertFalse($specs['matched']);
        $this->assertSame(0, $specs['context_window'], '未收录时上下文应为 0，不能编造数值');
        $this->assertSame(0, $specs['max_output']);
        $this->assertNull($specs['pricing'], '未收录时不应给出定价');
    }

    public function test_已收录时返回完整规格(): void
    {
        $specs = ModelCatalog::guessSpecs('deepseek-chat');

        $this->assertTrue($specs['matched']);
        $this->assertSame(65536, $specs['context_window']);
        $this->assertSame(8192, $specs['max_output']);
        $this->assertIsArray($specs['pricing']);
        $this->assertArrayHasKey('input', $specs['pricing']);
        $this->assertArrayHasKey('output', $specs['pricing']);
    }

    public function test_向量模型返回维度(): void
    {
        $specs = ModelCatalog::guessSpecs('text-embedding-3-small');

        $this->assertTrue($specs['matched']);
        $this->assertSame(1536, $specs['dimensions'], '向量模型应带维度信息');
    }

    public function test_推理模型的推理能力标记正确(): void
    {
        $abilities = ModelCatalog::guessAbilities('deepseek-reasoner');

        $this->assertTrue($abilities['reasoning'], 'reasoner 模型应标记推理能力');
        $this->assertTrue($abilities['stream']);
    }

    public function test_视觉模型标记vision(): void
    {
        $this->assertTrue(ModelCatalog::guessAbilities('gpt-4o')['vision']);
        $this->assertTrue(ModelCatalog::guessAbilities('gemini-1.5-pro')['vision']);
        $this->assertTrue(ModelCatalog::guessAbilities('claude-3-5-sonnet')['vision']);
    }

    public function test_纯文本模型不标记vision(): void
    {
        $this->assertFalse(ModelCatalog::guessAbilities('deepseek-chat')['vision']);
        $this->assertFalse(ModelCatalog::guessAbilities('moonshot-v1-8k')['vision']);
    }

    public function test_向量与重排类型不标记对话能力(): void
    {
        $embedding = ModelCatalog::guessAbilities('some-embed-model', 'embedding');

        $this->assertFalse($embedding['stream'], '向量模型不应标记流式');
        $this->assertFalse($embedding['tools'], '向量模型不应标记工具调用');
        $this->assertFalse($embedding['json']);
    }

    public function test_未收录的对话模型给保守默认值(): void
    {
        $abilities = ModelCatalog::guessAbilities('my-custom-chat-model');

        $this->assertTrue($abilities['stream'], '未收录的对话模型默认支持流式');
        $this->assertTrue($abilities['tools']);
        $this->assertFalse($abilities['vision'], '未收录时不应假设有视觉能力');
        $this->assertFalse($abilities['reasoning']);
    }

    public function test_未收录但名称含vision时推断视觉(): void
    {
        $abilities = ModelCatalog::guessAbilities('qwen2.5-vl-72b');

        $this->assertTrue($abilities['vision'], '名称含 vl 应推断为视觉模型');
    }

    public function test_目录泛化命中时名称特征不被抹掉(): void
    {
        // qwen2.5-vl 会命中泛化的 qwen 条目（该条目 vision=false），
        // 但模型名明确带 vl，最终应判定为支持视觉
        $abilities = ModelCatalog::guessAbilities('qwen2.5-vl-72b');

        $this->assertTrue($abilities['vision'], '名称里的视觉特征应优先于目录泛化结论');
    }

    public function test_目录精确命中时不会被错误降级(): void
    {
        // deepseek-chat 名称里没有视觉特征，应保持目录结论
        $abilities = ModelCatalog::guessAbilities('deepseek-chat');

        $this->assertFalse($abilities['vision']);
        $this->assertTrue($abilities['tools']);
    }

    public function test_o1系列识别为推理模型(): void
    {
        $this->assertTrue(ModelCatalog::guessAbilities('o1-preview')['reasoning']);
        $this->assertTrue(ModelCatalog::guessAbilities('o3-mini')['reasoning']);
    }

    public function test_目录容量可供展示(): void
    {
        $this->assertGreaterThan(30, ModelCatalog::size(), '目录应覆盖主流模型');
    }

    public function test_大小写不敏感(): void
    {
        $lower = ModelCatalog::lookup('deepseek-chat');
        $upper = ModelCatalog::lookup('DeepSeek-Chat');

        $this->assertSame($lower, $upper);
    }
}