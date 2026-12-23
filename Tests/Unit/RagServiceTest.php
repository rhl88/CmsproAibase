<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Models\Vector;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\RagService;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;

/**
 * RAG 服务测试
 *
 * 检索质量取决于切分与相似度计算，这两部分不依赖外部服务，
 * 因此可以在没有 API Key 的情况下完整验证。
 */
class RagServiceTest extends AibaseTestCase
{
    protected function rag(): RagService
    {
        return app(RagService::class);
    }

    /* ─────────── 切分 ─────────── */

    public function test_空文本切分为空数组(): void
    {
        $this->assertSame([], $this->rag()->split(''));
        $this->assertSame([], $this->rag()->split("   \n\n  "));
    }

    public function test_短文本不切分(): void
    {
        $chunks = $this->rag()->split('这是一段很短的文本。', 800);

        $this->assertCount(1, $chunks);
        $this->assertSame('这是一段很短的文本。', $chunks[0]);
    }

    public function test_按段落累积直到超过阈值(): void
    {
        // 每段 100 字，阈值 250 → 应切成两段
        $paragraph = str_repeat('测', 100);
        $text = $paragraph . "\n\n" . $paragraph . "\n\n" . $paragraph;

        $chunks = $this->rag()->split($text, 250, 0);

        $this->assertGreaterThan(1, count($chunks), '超长文本应被切分为多段');

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(260, mb_strlen($chunk), '单段不应显著超过阈值');
        }
    }

    public function test_切分保留全部内容不丢字(): void
    {
        $paragraph = str_repeat('内容', 50);
        $text = implode("\n\n", array_fill(0, 5, $paragraph));

        $chunks = $this->rag()->split($text, 300, 0);

        // 无重叠时，各段拼接后应与原文内容一致（忽略空白差异）
        $joined = preg_replace('/\s+/u', '', implode('', $chunks));
        $expected = preg_replace('/\s+/u', '', $text);

        $this->assertSame($expected, $joined, '切分不应丢失原文内容');
    }

    public function test_超长单段按句子切分(): void
    {
        // 20 个句子，每句 30 字，阈值 100
        $sentence = str_repeat('句子内容', 7) . '。';
        $text = str_repeat($sentence, 20);

        $chunks = $this->rag()->split($text, 100, 0);

        $this->assertGreaterThan(3, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(120, mb_strlen($chunk));
        }
    }

    public function test_重叠内容出现在相邻块(): void
    {
        $paragraphA = str_repeat('甲', 100);
        $paragraphB = str_repeat('乙', 100);

        $chunks = $this->rag()->split($paragraphA . "\n\n" . $paragraphB, 150, 40);

        $this->assertGreaterThanOrEqual(2, count($chunks));
        // 第二块应带上第一块末尾的重叠内容
        $this->assertStringContainsString('甲', $chunks[1], '重叠机制应把前块末尾带入后块');
    }

    public function test_重叠不超过块大小的一半(): void
    {
        // 传入过大的重叠值，应被限制，避免无限循环
        $text = str_repeat("第一段内容。\n\n", 30);

        $chunks = $this->rag()->split($text, 100, 500);

        $this->assertNotEmpty($chunks);
        $this->assertLessThan(100, mb_strlen($chunks[0]) + 1);
    }

    /* ─────────── 相似度 ─────────── */

    public function test_相同向量相似度为1(): void
    {
        $score = $this->rag()->cosine([1.0, 0.0, 0.0], [1.0, 0.0, 0.0]);

        $this->assertEqualsWithDelta(1.0, $score, 0.000001);
    }

    public function test_正交向量相似度为0(): void
    {
        $score = $this->rag()->cosine([1.0, 0.0], [0.0, 1.0]);

        $this->assertEqualsWithDelta(0.0, $score, 0.000001);
    }

    public function test_反向向量相似度为负1(): void
    {
        $score = $this->rag()->cosine([1.0, 0.0], [-1.0, 0.0]);

        $this->assertEqualsWithDelta(-1.0, $score, 0.000001);
    }

    public function test_相似度与向量长度无关(): void
    {
        $a = $this->rag()->cosine([1.0, 2.0, 3.0], [2.0, 4.0, 6.0]);
        $b = $this->rag()->cosine([1.0, 2.0, 3.0], [1.0, 2.0, 3.0]);

        $this->assertEqualsWithDelta($b, $a, 0.000001, '同方向不同长度应视为完全相似');
    }

    public function test_零向量不会除零(): void
    {
        $score = $this->rag()->cosine([0.0, 0.0], [1.0, 1.0]);

        $this->assertSame(0.0, $score);
    }

    public function test_维度不一致时不抛异常(): void
    {
        // 混用不同模型产出的向量属于配置错误，但不应让检索整体崩溃
        $score = $this->rag()->cosine([1.0, 0.0, 0.0], [1.0, 0.0]);

        $this->assertGreaterThan(0, $score);
    }

    public function test_空向量返回0(): void
    {
        $this->assertSame(0.0, $this->rag()->cosine([], [1.0]));
    }

    /* ─────────── 上下文构建 ─────────── */

    public function test_上下文包含片段编号与标题(): void
    {
        $context = $this->rag()->buildContext([
            ['title' => '退款政策', 'content' => '签收后 7 天内可退'],
            ['title' => '', 'content' => '运费由买家承担'],
        ]);

        $this->assertStringContainsString('[片段1] 退款政策', $context);
        $this->assertStringContainsString('签收后 7 天内可退', $context);
        $this->assertStringContainsString('[片段2]', $context);
    }

    public function test_上下文遵守字符上限(): void
    {
        $items = [];
        for ($i = 0; $i < 10; $i++) {
            $items[] = ['title' => 'T' . $i, 'content' => str_repeat('内容', 100)];
        }

        $context = $this->rag()->buildContext($items, 500);

        $this->assertLessThanOrEqual(600, mb_strlen($context), '应截断而非无限拼接');
        $this->assertStringContainsString('[片段1]', $context);
    }

    public function test_空结果返回空字符串(): void
    {
        $this->assertSame('', $this->rag()->buildContext([]));
    }

    /* ─────────── 存储 ─────────── */

    public function test_写入向量片段(): void
    {
        Vector::create([
            'collection' => 'test',
            'consumer' => 'cmspro.test',
            'biz_type' => 'article',
            'biz_id' => 1,
            'document_key' => 'doc#0',
            'title' => '标题',
            'content' => '内容',
            'model_id' => 1,
            'dimensions' => 3,
            'embedding' => json_encode([1.0, 0.0, 0.0]),
            'metadata' => ['source' => 'test'],
        ]);

        $row = Vector::where('collection', 'test')->first();

        $this->assertNotNull($row);
        $this->assertSame('cmspro.test', $row->consumer);
        $this->assertSame(['source' => 'test'], $row->metadata);
    }

    public function test_片段上下文文本带标题(): void
    {
        $row = new Vector(['title' => '退款政策', 'content' => '7 天无理由']);
        $this->assertSame("退款政策\n7 天无理由", $row->toContextText());

        $noTitle = new Vector(['title' => '', 'content' => '仅内容']);
        $this->assertSame('仅内容', $noTitle->toContextText());
    }

    public function test_按业务对象清理片段(): void
    {
        foreach ([0, 1, 2] as $i) {
            Vector::create([
                'collection' => 'test',
                'biz_type' => 'article',
                'biz_id' => 99,
                'document_key' => 'doc#' . $i,
                'content' => 'c' . $i,
                'embedding' => json_encode([1.0]),
                'dimensions' => 1,
            ]);
        }

        Vector::create([
            'collection' => 'test',
            'biz_type' => 'article',
            'biz_id' => 100,
            'document_key' => 'other#0',
            'content' => 'other',
            'embedding' => json_encode([1.0]),
            'dimensions' => 1,
        ]);

        $deleted = $this->rag()->forgetBiz('article', 99, 'test');

        $this->assertSame(3, $deleted);
        $this->assertSame(1, Vector::where('collection', 'test')->count(), '不应误删其他业务对象的片段');
    }

    public function test_按文档键清理片段(): void
    {
        foreach ([0, 1] as $i) {
            Vector::create([
                'collection' => 'test',
                'document_key' => 'my-doc#' . $i,
                'content' => 'c',
                'embedding' => json_encode([1.0]),
                'dimensions' => 1,
            ]);
        }

        Vector::create([
            'collection' => 'test',
            'document_key' => 'my-doc-2#0',
            'content' => 'c',
            'embedding' => json_encode([1.0]),
            'dimensions' => 1,
        ]);

        $deleted = $this->rag()->forget('my-doc', 'test');

        $this->assertSame(2, $deleted, '只应删除该文档前缀的片段');
    }

    public function test_向量检索跨分块扫描并返回最相似片段(): void
    {
        for ($i = 1; $i <= 205; $i++) {
            $isTarget = $i === 150;
            Vector::create([
                'collection' => 'chunk_test',
                'consumer' => 'cmspro.test',
                'biz_type' => 'knowledge_document',
                'biz_id' => 1,
                'document_key' => 'doc#' . $i,
                'title' => '片段' . $i,
                'content' => '内容' . $i,
                'model_id' => 1,
                'dimensions' => 3,
                'embedding' => json_encode($isTarget ? [1.0, 0.0, 0.0] : [0.0, 0.0, 1.0]),
                'metadata' => [],
            ]);
        }

        $mock = \Mockery::mock(AiManager::class);
        $mock->shouldReceive('embedOne')->once()->andReturn([1.0, 0.0, 0.0]);
        $this->app->instance(AiManager::class, $mock);

        $results = $this->rag()->search('查找目标片段', [
            'collection' => 'chunk_test',
            'limit' => 3,
            'recall' => 5,
        ]);

        $this->assertCount(3, $results);
        $this->assertSame('片段150', $results[0]['title']);
        $this->assertEqualsWithDelta(1.0, $results[0]['score'], 0.000001);
    }

    public function test_空集合向量检索不调用向量模型(): void
    {
        $mock = \Mockery::mock(AiManager::class);
        $mock->shouldNotReceive('embedOne');
        $this->app->instance(AiManager::class, $mock);

        $results = $this->rag()->search('任意问题', ['collection' => 'empty_collection']);

        $this->assertSame([], $results);
    }

    /* ─────────── 来源引用 ─────────── */

    public function test_有url的片段生成链接型引用(): void
    {
        $sources = $this->rag()->toSources([
            [
                'id' => 7,
                'title' => '退款政策',
                'content' => '签收后 7 天内可退',
                'score' => 0.92,
                'biz_type' => 'article',
                'biz_id' => 100,
                'metadata' => ['url' => 'https://example.com/refund'],
            ],
        ]);

        $this->assertCount(1, $sources);
        $this->assertSame('source-url', $sources[0]['type'], '有 URL 应走链接型引用');
        $this->assertSame('https://example.com/refund', $sources[0]['url']);
        $this->assertSame('退款政策', $sources[0]['title']);
        $this->assertSame(0.92, $sources[0]['score']);
    }

    public function test_无url的片段生成文档型引用(): void
    {
        $sources = $this->rag()->toSources([
            [
                'id' => 8,
                'title' => '内部说明',
                'content' => '这是一段内部文档内容',
                'score' => 0.5,
                'metadata' => [],
            ],
        ]);

        $this->assertSame('source-document', $sources[0]['type'], '无 URL 应走文档型引用');
        $this->assertArrayNotHasKey('url', $sources[0]);
    }

    public function test_来源引用默认不带正文(): void
    {
        $sources = $this->rag()->toSources([
            ['id' => 1, 'title' => 'T', 'content' => '很长的正文内容', 'score' => 0.8, 'metadata' => []],
        ]);

        // 正文只用于注入上下文，推给前端会造成不必要的传输与信息暴露
        $this->assertArrayNotHasKey('content', $sources[0]);
    }

    public function test_可显式要求携带正文(): void
    {
        $sources = $this->rag()->toSources([
            ['id' => 1, 'title' => 'T', 'content' => '正文', 'score' => 0.8, 'metadata' => []],
        ], true);

        $this->assertSame('正文', $sources[0]['content']);
    }

    public function test_无标题时用正文前缀作标题(): void
    {
        $sources = $this->rag()->toSources([
            ['id' => 1, 'title' => '', 'content' => '这段内容没有标题所以会截取前半部分作为标题展示', 'score' => 0.8, 'metadata' => []],
        ]);

        $this->assertNotSame('', $sources[0]['title'], '标题为空时应有兜底，避免前端显示空白引用');
        $this->assertLessThanOrEqual(40, mb_strlen($sources[0]['title']));
    }

    public function test_空结果返回空引用列表(): void
    {
        $this->assertSame([], $this->rag()->toSources([]));
    }
}