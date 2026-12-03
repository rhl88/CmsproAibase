<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Support\AiException;

/**
 * 决策服务
 *
 * 把「让模型做判断」抽象成三种供应商中立的 API，业务方不必自己写提示词
 * 与解析逻辑，也不用处理不同模型的输出格式差异：
 *
 * - probability()  是/否判断，返回 0~1 的概率
 * - choice()       从若干选项中单选，返回索引与置信度
 * - score()        对候选列表打分排序
 *
 * 实现上统一走结构化输出（json），并做归一化与边界兜底，
 * 保证调用方拿到的一定是预期形状，不必再做防御性检查。
 */
class DecisionService
{
    public function __construct(protected AiManager $ai)
    {
    }

    /**
     * 概率判断
     *
     * @param string $question 判定问题，如「这条评论是否包含广告」
     * @param array  $options  context（判定依据文本）/ model_id / model / temperature
     * @return array{probability:float, decision:bool, reason:string, usage:array}
     */
    public function probability(string $question, array $options = []): array
    {
        $context = (string) ($options['context'] ?? '');

        $system = '你是一个严谨的判断器。只依据给定信息判断，无法判断时给出接近 0.5 的概率并说明原因。'
            . '必须输出 JSON，字段为 {"probability": 0 到 1 之间的小数, "reason": "不超过50字的中文理由"}。';

        $prompt = "判断问题：{$question}";

        if ($context !== '') {
            $prompt .= "\n\n判定依据：\n" . $context;
        }

        $result = $this->ai->json($prompt, [], array_merge($options, ['system' => $system]));
        $data = is_array($result->data) ? $result->data : [];

        // 概率字段名兼容多种表达，取到即止，防止小模型改写字段名
        $raw = $data['probability'] ?? $data['prob'] ?? $data['score'] ?? $data['confidence'] ?? 0.5;

        $probability = $this->normalizeProbability($raw);

        return [
            'probability' => round($probability, 4),
            'decision' => $probability >= 0.5,
            'reason' => (string) ($data['reason'] ?? $data['explanation'] ?? ''),
            'usage' => $result->usage->toArray(),
        ];
    }

    /**
     * 归一化概率 / 分数值
     *
     * 模型可能返回三种形态，直接「大于 1 就除以 100」会把 1.8 这类
     * 0~1 量表的轻微溢出算成 0.018（几乎不可能），直接反转业务结论。
     * 因此按「是否带小数」区分：
     * - 0~1 小数：直接用
     * - 大于 1 的整数（如 85、100）：视为百分数，除以 100
     * - 大于 1 且带小数（如 1.8）：视为 0~1 量表的溢出，夹取到 1
     * - 超过 100 或负数：异常值，分别夹取到 1 与 0.5
     */
    protected function normalizeProbability(mixed $raw): float
    {
        $value = (float) $raw;

        // 负数或非数字一律按「无法判断」处理
        if (! is_finite($value) || $value < 0) {
            return 0.5;
        }

        if ($value <= 1.0) {
            return $value;
        }

        // 带小数说明是 0~1 量表的溢出，而非百分数
        if (floor($value) !== $value) {
            return 1.0;
        }

        if ($value <= 100.0) {
            return $value / 100;
        }

        return 1.0;
    }

    /**
     * 单选
     *
     * @param string   $question 选择问题
     * @param string[] $choices  候选选项（按展示顺序）
     * @param array    $options  context / model_id / model
     * @return array{index:int, choice:string, confidence:float, reason:string, usage:array}
     */
    public function choice(string $question, array $choices, array $options = []): array
    {
        $choices = array_values($choices);

        if ($choices === []) {
            throw AiException::invalid('单选决策至少需要一个候选项');
        }

        $context = (string) ($options['context'] ?? '');

        $numbered = [];
        foreach ($choices as $index => $choice) {
            $numbered[] = ($index + 1) . '. ' . $choice;
        }

        $system = '你是一个严谨的选择器。必须从给定候选中选出一个最合适的，不得引入新选项。'
            . '必须输出 JSON，字段为 {"index": 候选项序号(从1开始), "confidence": 0 到 1 之间的小数, "reason": "不超过50字的中文理由"}。';

        $prompt = "问题：{$question}\n\n候选项：\n" . implode("\n", $numbered);

        if ($context !== '') {
            $prompt .= "\n\n判据：\n" . $context;
        }

        $result = $this->ai->json($prompt, [], array_merge($options, ['system' => $system]));
        $data = is_array($result->data) ? $result->data : [];

        // 模型可能返回 1-based 序号或 0-based 索引，按值域判断
        $raw = $data['index'] ?? $data['choice'] ?? $data['selected'] ?? 1;

        if (is_string($raw) && ! is_numeric($raw)) {
            // 返回了选项原文：按内容匹配回索引
            $found = array_search($raw, $choices, true);
            $index = $found === false ? 0 : (int) $found;
        } else {
            $index = (int) $raw - 1;
        }

        // 越界兜底到首个选项，避免直接把错误索引传给业务
        if ($index < 0 || $index >= count($choices)) {
            $index = 0;
        }

        $confidence = $this->normalizeProbability($data['confidence'] ?? 0.5);

        return [
            'index' => $index,
            'choice' => $choices[$index],
            'confidence' => round(max(0.0, min(1.0, $confidence)), 4),
            'reason' => (string) ($data['reason'] ?? ''),
            'usage' => $result->usage->toArray(),
        ];
    }

    /**
     * 批量打分排序
     *
     * @param string   $criteria 打分标准，如「与用户兴趣的匹配程度」
     * @param string[] $candidates 候选文本
     * @param array    $options   model_id / model / limit
     * @return array<int, array{index:int, score:float, reason:string}> 按分数降序
     */
    public function score(string $criteria, array $candidates, array $options = []): array
    {
        $candidates = array_values($candidates);

        if ($candidates === []) {
            return [];
        }

        $numbered = [];
        foreach ($candidates as $index => $candidate) {
            $numbered[] = ($index + 1) . '. ' . $candidate;
        }

        $system = '你是一个评分器。对每个候选按给定标准打 0~100 的整数分，不得遗漏任何候选。'
            . '必须输出 JSON，格式为 {"scores": [{"index": 候选序号(从1开始), "score": 分数, "reason": "不超过30字理由"}]}。';

        $prompt = "打分标准：{$criteria}\n\n候选项：\n" . implode("\n", $numbered);

        $result = $this->ai->json($prompt, [], array_merge($options, ['system' => $system]));
        $data = is_array($result->data) ? $result->data : [];
        $items = $data['scores'] ?? $data['results'] ?? $data;

        $scored = [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $index = (int) ($item['index'] ?? 0) - 1;

                if (! isset($candidates[$index])) {
                    continue;
                }

                $scored[] = [
                    'index' => $index,
                    'score' => round($this->normalizeProbability($item['score'] ?? 0), 4),
                    'reason' => (string) ($item['reason'] ?? ''),
                ];
            }
        }

        // 模型漏给某几项时补 0 分，保证返回条数与候选数一致
        $returned = array_column($scored, 'index');
        foreach ($candidates as $index => $candidate) {
            if (! in_array($index, $returned, true)) {
                $scored[] = ['index' => $index, 'score' => 0.0, 'reason' => '模型未给出评分'];
            }
        }

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        $limit = (int) ($options['limit'] ?? 0);
        if ($limit > 0) {
            $scored = array_slice($scored, 0, $limit);
        }

        return $scored;
    }
}