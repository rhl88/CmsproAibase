<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Vector;
use App\Apps\CmsproAibase\Support\AiException;

/**
 * RAG 检索增强服务
 *
 * 三段式：切分入库 → 检索（向量 + 可选重排）→ 上下文注入。
 *
 * 向量以 JSON 存表、余弦相似度在 PHP 侧计算，面向万级片段规模足够；
 * 若片段量超过约 10 万，应替换 scoreVectors() 为专用向量库检索。
 */
class RagService
{
    public function __construct(
        protected AiManager $ai,
        protected ModelResolver $resolver,
    ) {
    }

    /**
     * 文本切分
     *
     * 按段落累加切分，超长段落按句末标点再切，保证片段语义完整而非硬截断。
     * 重叠部分用于避免答案正好落在切分边界上被割裂。
     *
     * @return string[]
     */
    public function split(string $text, int $chunkSize = 800, int $overlap = 100): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if ($text === '') {
            return [];
        }

        $chunkSize = max(100, $chunkSize);
        $overlap = max(0, min($overlap, (int) ($chunkSize / 2)));

        // 先按段落分块，保留段落边界的语义
        $paragraphs = preg_split('/\n{2,}/u', $text) ?: [$text];

        $chunks = [];
        $buffer = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            // 单段超长：独立切分
            if (mb_strlen($paragraph) > $chunkSize) {
                if ($buffer !== '') {
                    $chunks[] = $buffer;
                    $buffer = '';
                }

                foreach ($this->splitLongParagraph($paragraph, $chunkSize, $overlap) as $piece) {
                    $chunks[] = $piece;
                }
                continue;
            }

            $candidate = $buffer === '' ? $paragraph : $buffer . "\n\n" . $paragraph;

            if (mb_strlen($candidate) <= $chunkSize) {
                $buffer = $candidate;
                continue;
            }

            if ($buffer !== '') {
                $chunks[] = $buffer;
                // 下一块以当前段落开头，并带上一块末尾做重叠
                $tail = mb_substr($buffer, -$overlap);
                $buffer = $overlap > 0 ? $tail . "\n\n" . $paragraph : $paragraph;
            } else {
                $buffer = $paragraph;
            }
        }

        if ($buffer !== '') {
            $chunks[] = $buffer;
        }

        return array_values(array_filter($chunks, static fn ($c) => trim($c) !== ''));
    }

    /**
     * 超长段落按句子边界切分
     *
     * @return string[]
     */
    protected function splitLongParagraph(string $paragraph, int $chunkSize, int $overlap): array
    {
        // 中文句末标点与英文句点都要断句
        $sentences = preg_split('/(?<=[。！？；\.\!\?\;])/u', $paragraph) ?: [$paragraph];

        $chunks = [];
        $buffer = '';

        foreach ($sentences as $sentence) {
            $sentence = (string) $sentence;

            if (mb_strlen($buffer . $sentence) <= $chunkSize) {
                $buffer .= $sentence;
                continue;
            }

            if ($buffer !== '') {
                $chunks[] = $buffer;
                $buffer = $overlap > 0 ? mb_substr($buffer, -$overlap) : '';
            }

            // 单句仍超长：硬切
            while (mb_strlen($sentence) > $chunkSize) {
                $chunks[] = mb_substr($sentence, 0, $chunkSize);
                $sentence = mb_substr($sentence, $chunkSize - $overlap);
            }

            $buffer .= $sentence;
        }

        if (trim($buffer) !== '') {
            $chunks[] = $buffer;
        }

        return $chunks;
    }

    /**
     * 入库：切分 + 向量化 + 写表
     *
     * @param string $content    原文
     * @param array  $options    collection / consumer / biz_type / biz_id / title / metadata
     * @return int 写入片段数
     */
    public function ingest(string $content, array $options = []): int
    {
        $chunks = $this->split(
            $content,
            (int) ($options['chunk_size'] ?? 800),
            (int) ($options['overlap'] ?? 100)
        );

        if ($chunks === []) {
            return 0;
        }

        $vectors = $this->ai->embed($chunks, [
            'model_id' => (int) ($options['model_id'] ?? 0),
            'model' => (string) ($options['model'] ?? ''),
            'batch_size' => (int) ($options['batch_size'] ?? 32),
        ]);

        $collection = (string) ($options['collection'] ?? 'default');
        $consumer = (string) ($options['consumer'] ?? '');
        $bizType = (string) ($options['biz_type'] ?? '');
        $bizId = (int) ($options['biz_id'] ?? 0);
        $title = (string) ($options['title'] ?? '');
        $metadata = (array) ($options['metadata'] ?? []);
        $docKeyBase = (string) ($options['document_key'] ?? md5($content));

        // 同一文档重新入库时先清旧片段，避免重复内容叠加影响检索质量
        Vector::where('collection', $collection)->where('document_key', 'like', $docKeyBase . '#%')->delete();

        $model = $this->resolver->tryResolve(Model::TYPE_EMBEDDING, (int) ($options['model_id'] ?? 0), (string) ($options['model'] ?? ''));
        $modelId = (int) ($model?->id ?? 0);

        $rows = [];
        $now = now();

        foreach ($chunks as $index => $chunk) {
            $embedding = $vectors[$index] ?? null;

            if (! is_array($embedding) || $embedding === []) {
                continue;
            }

            $rows[] = [
                'collection' => $collection,
                'consumer' => $consumer,
                'biz_type' => $bizType,
                'biz_id' => $bizId,
                'document_key' => $docKeyBase . '#' . $index,
                'title' => $title,
                'content' => $chunk,
                'model_id' => $modelId,
                'dimensions' => count($embedding),
                'embedding' => json_encode($embedding),
                'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE),
                'create_time' => $now,
                'update_time' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        // 分批插入，避免单条 SQL 过大
        foreach (array_chunk($rows, 200) as $batch) {
            Vector::insert($batch);
        }

        return count($rows);
    }

    /**
     * 检索
     *
     * @param string $query   查询文本
     * @param array  $options collection / limit / min_score / biz_type / biz_id / rerank(bool) / rerank_model_id
     * @return array<int, array{content:string, title:string, score:float, metadata:array, biz_type:string, biz_id:int}>
     */
    public function search(string $query, array $options = []): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $collection = (string) ($options['collection'] ?? 'default');
        $limit = max(1, (int) ($options['limit'] ?? 5));
        $minScore = (float) ($options['min_score'] ?? 0.0);

        $builder = Vector::query()->where('collection', $collection);

        if (! empty($options['consumer'])) {
            $builder->where('consumer', (string) $options['consumer']);
        }
        if (! empty($options['biz_type'])) {
            $builder->where('biz_type', (string) $options['biz_type']);
        }
        if (! empty($options['biz_id'])) {
            $builder->where('biz_id', (int) $options['biz_id']);
        }

        if (! (clone $builder)->exists()) {
            return [];
        }

        $queryVector = $this->ai->embedOne($query, [
            'model_id' => (int) ($options['model_id'] ?? 0),
            'model' => (string) ($options['model'] ?? ''),
        ]);

        if ($queryVector === []) {
            throw new AiException('查询文本向量化失败，请检查向量模型配置', AiException::TYPE_NOT_CONFIGURED);
        }

        // 向量召回取更宽的候选集，再交给重排模型精排
        $recall = max($limit, (int) ($options['recall'] ?? $limit * 4));
        $scored = [];

        // 分块游标扫描向量，避免一次性把整个集合的 embedding / 正文载入内存
        $builder->select(['id', 'title', 'content', 'embedding', 'metadata', 'biz_type', 'biz_id'])
            ->chunkById(200, function ($rows) use ($queryVector, $minScore, $recall, &$scored): void {
                foreach ($rows as $row) {
                    $vector = json_decode((string) $row->embedding, true);

                    if (! is_array($vector) || $vector === []) {
                        continue;
                    }

                    $score = $this->cosine($queryVector, $vector);

                    if ($score < $minScore) {
                        continue;
                    }

                    $scored[] = [
                        'id' => (int) $row->id,
                        'content' => (string) $row->content,
                        'title' => (string) $row->title,
                        'score' => round($score, 6),
                        'metadata' => is_array($row->metadata) ? $row->metadata : [],
                        'biz_type' => (string) $row->biz_type,
                        'biz_id' => (int) $row->biz_id,
                    ];
                }

                // 仅保留当前得分最高的 recall 条，防止候选集随向量数量持续增长
                if (count($scored) > $recall * 2) {
                    usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
                    $scored = array_slice($scored, 0, $recall);
                }
            });

        if ($scored === []) {
            return [];
        }

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $recall);

        if (! empty($options['rerank']) && count($scored) > 1) {
            $scored = $this->rerankResults($query, $scored, $options);
        }

        return array_slice($scored, 0, $limit);
    }

    /**
     * 重排检索结果
     *
     * 重排模型不可用或调用失败时退回向量得分顺序——降级不报错，
     * 保证 RAG 链路在只配了向量模型时也能工作。
     */
    protected function rerankResults(string $query, array $items, array $options): array
    {
        try {
            $documents = array_map(static fn ($item) => $item['content'], $items);

            $results = $this->ai->rerank($query, $documents, [
                'model_id' => (int) ($options['rerank_model_id'] ?? 0),
                'model' => (string) ($options['rerank_model'] ?? ''),
                'top_n' => (int) ($options['limit'] ?? count($items)),
            ]);

            if ($results === []) {
                return $items;
            }

            $reranked = [];
            foreach ($results as $result) {
                $index = (int) ($result['index'] ?? -1);

                if (! isset($items[$index])) {
                    continue;
                }

                $item = $items[$index];
                $item['vector_score'] = $item['score'];
                $item['score'] = round((float) $result['score'], 6);
                $reranked[] = $item;
            }

            return $reranked === [] ? $items : $reranked;
        } catch (\Throwable $e) {
            return $items;
        }
    }

    /**
     * 构建注入上下文
     *
     * @param array $items search() 的返回值
     */
    public function buildContext(array $items, int $maxChars = 6000): string
    {
        if ($items === []) {
            return '';
        }

        $parts = [];
        $total = 0;

        foreach ($items as $index => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $label = '[片段' . ($index + 1) . ']' . ($title !== '' ? ' ' . $title : '');
            $block = $label . "\n" . trim((string) $item['content']);

            if ($total + mb_strlen($block) > $maxChars) {
                break;
            }

            $parts[] = $block;
            $total += mb_strlen($block);
        }

        return implode("\n\n", $parts);
    }

    /**
     * 检索结果转为「来源引用」
     *
     * 对应官方的 SourceReference：区分「有 URL（source-url）」与
     * 「无 URL 的文档片段（source-document）」，前者供前端渲染成链接引用，
     * 后者渲染成文档引用卡片。
     *
     * 与检索结果的区别：content 只在注入上下文时使用，来源引用默认
     * 只给 id/title/url/score 这类展示必需字段，避免把大段正文塞进 UI 事件。
     *
     * @param array $items search() 的返回值
     * @param bool  $withContent 是否附带正文（默认不附，避免泄漏检索内容给前端）
     */
    public function toSources(array $items, bool $withContent = false): array
    {
        $sources = [];

        foreach ($items as $index => $item) {
            $metadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
            $url = (string) ($metadata['url'] ?? '');
            $title = trim((string) ($item['title'] ?? ''));

            $source = [
                // 有 URL 走链接型引用，无 URL 走文档型引用
                'type' => $url !== '' ? 'source-url' : 'source-document',
                'id' => (string) ($item['id'] ?? ('src-' . $index)),
                'source_type' => (string) ($item['biz_type'] ?? 'document'),
                'title' => $title !== '' ? $title : mb_substr((string) ($item['content'] ?? ''), 0, 40),
                'score' => (float) ($item['score'] ?? 0),
                'biz_id' => (int) ($item['biz_id'] ?? 0),
                'metadata' => $metadata,
            ];

            if ($url !== '') {
                $source['url'] = $url;
            }

            if ($withContent) {
                $source['content'] = (string) ($item['content'] ?? '');
            }

            $sources[] = $source;
        }

        return $sources;
    }

    /**
     * 一步完成：检索 + 注入 + 生成
     *
     * @param string $question 用户问题
     * @param array  $options  search 选项 + chat 选项（system / model_id / limit / rerank ...）
     *                          model_id 指回答用的语言模型；embed_model_id 可选，显式指定检索用的向量模型
     */
    public function ask(string $question, array $options = []): \App\Apps\CmsproAibase\Support\AiResult
    {
        // ask 的 model_id / model 指回答用的语言模型，检索侧的向量模型要单独解析；
        // 直接透传会让语言模型去请求 /embeddings，上游返回 404
        $searchOptions = $options;
        unset($searchOptions['model_id'], $searchOptions['model'], $searchOptions['embed_model_id']);

        if (! empty($options['embed_model_id'])) {
            $searchOptions['model_id'] = (int) $options['embed_model_id'];
        }

        $items = $this->search($question, $searchOptions);
        $context = $this->buildContext($items, (int) ($options['context_chars'] ?? 6000));

        // 检索为空时不必调用模型：模型没有依据，答案只能是「未找到」，
        // 这一句完全可本地生成，省掉一次完整的输入 token 开销。
        // 需要模型自己组织拒绝措辞时可传 skip_empty_answer=false 关掉这个优化。
        if ($context === '' && ($options['skip_empty_answer'] ?? true)) {
            $text = (string) ($options['empty_answer'] ?? '知识库中未找到相关信息。');

            return new \App\Apps\CmsproAibase\Support\AiResult(
                data: $text,
                text: $text,
                meta: [
                    'context' => [],
                    'sources' => [],
                    'short_circuited' => true,
                    'reason' => 'no_retrieved_context',
                ],
            );
        }

        $system = (string) ($options['system'] ?? '你是严谨的知识库助手。');

        $system .= "\n\n请仅依据下方知识库片段回答；片段不足以回答时明确说明，不要编造。\n\n--- 知识库片段 ---\n" . $context;

        $result = $this->ai->chat($question, array_merge($options, ['system' => $system]));
        $result->meta['context'] = $items;

        // 附上可展示的来源引用，调用方可直接推给前端做引用列表
        $result->meta['sources'] = $this->toSources($items);

        return $result;
    }

    /**
     * 余弦相似度
     *
     * 长度不一致时按较短者对齐计算（不同模型产出的向量维度不同，
     * 混用本就是配置错误，这里以不抛异常为优先）。
     */
    public function cosine(array $a, array $b): float
    {
        $len = min(count($a), count($b));

        if ($len === 0) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $len; $i++) {
            $x = (float) $a[$i];
            $y = (float) $b[$i];

            $dot += $x * $y;
            $normA += $x * $x;
            $normB += $y * $y;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    /**
     * 删除某文档的全部片段
     */
    public function forget(string $documentKey, string $collection = 'default'): int
    {
        return Vector::where('collection', $collection)
            ->where('document_key', 'like', $documentKey . '#%')
            ->delete();
    }

    /**
     * 删除某业务对象的全部片段
     */
    public function forgetBiz(string $bizType, int $bizId, string $collection = 'default'): int
    {
        return Vector::where('collection', $collection)
            ->where('biz_type', $bizType)
            ->where('biz_id', $bizId)
            ->delete();
    }
}