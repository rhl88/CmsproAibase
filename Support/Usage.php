<?php

namespace App\Apps\CmsproAibase\Support;

/**
 * Token 用量与费用
 *
 * 上游返回的 usage 字段命名在不同协议间不一致（OpenAI 用 prompt_tokens，
 * Anthropic 用 input_tokens，Gemini 用 promptTokenCount），由各适配器统一
 * 归一化到这里，调用方与日志只认这一套字段。
 */
class Usage
{
    public function __construct(
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public int $totalTokens = 0,
        public float $cost = 0.0,
    ) {
    }

    /**
     * 从归一化数组构造
     */
    public static function fromArray(array $data): self
    {
        $prompt = (int) ($data['prompt_tokens'] ?? 0);
        $completion = (int) ($data['completion_tokens'] ?? 0);
        $total = (int) ($data['total_tokens'] ?? ($prompt + $completion));

        return new self($prompt, $completion, $total, (float) ($data['cost'] ?? 0));
    }

    /**
     * 合并两次用量（多步工具调用时逐步累加）
     */
    public function merge(?self $other): self
    {
        if ($other === null) {
            return $this;
        }

        return new self(
            $this->promptTokens + $other->promptTokens,
            $this->completionTokens + $other->completionTokens,
            $this->totalTokens + $other->totalTokens,
            $this->cost + $other->cost,
        );
    }

    public function toArray(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens,
            'cost' => round($this->cost, 6),
        ];
    }
}