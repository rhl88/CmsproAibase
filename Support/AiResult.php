<?php

namespace App\Apps\CmsproAibase\Support;

/**
 * 一次生成调用的结果
 *
 * 各能力（chat/json/tools/image）共用这一容器：data 承载能力相关的结构化结果，
 * text 承载可直接展示的文本，usage 承载计量，steps 记录多步工具调用的过程。
 */
class AiResult
{
    public function __construct(
        public mixed $data = null,
        public string $text = '',
        public Usage $usage = new Usage(),
        public string $finishReason = 'stop',
        public array $steps = [],
        public array $warnings = [],
        public array $meta = [],
    ) {
    }

    public static function fromText(string $text, Usage $usage = new Usage(), string $finishReason = 'stop'): self
    {
        return new self(data: $text, text: $text, usage: $usage, finishReason: $finishReason);
    }

    /**
     * 转为数组，供 API 接口与日志使用
     */
    public function toArray(): array
    {
        return [
            'data' => $this->data,
            'text' => $this->text,
            'usage' => $this->usage->toArray(),
            'finish_reason' => $this->finishReason,
            'steps' => $this->steps,
            'warnings' => $this->warnings,
            'meta' => $this->meta,
        ];
    }

    public function summary(): string
    {
        return $this->text;
    }
}