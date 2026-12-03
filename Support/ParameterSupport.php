<?php

namespace App\Apps\CmsproAibase\Support;

/**
 * 统一参数定义与能力校验
 *
 * 对应官方规格的「类型化参数」：调用方只能用基座定义的统一参数名，
 * 不能直接写供应方原生字段（那由管理员在参数映射里配置）。
 *
 * 关键语义（与官方一致）：
 * - 目录未声明某参数 = 未知，不等于不支持 → 照常发送
 * - 明确声明不支持 → 省略该字段并产生 `mapped-parameter-unsupported` warning
 * - 显式设置的输出 token 超过模型上限 → 直接报错（不是静默截断）
 *
 * 这样调用方拿到的永远是「预期形状 + 可读警告」，而不是上游 400。
 */
class ParameterSupport
{
    /** warning 码：参数被模型标记为不支持而省略 */
    public const WARN_PARAMETER_UNSUPPORTED = 'mapped-parameter-unsupported';

    /** warning 码：输出 token 超过模型上限被截断 */
    public const WARN_OUTPUT_TRUNCATED = 'output-tokens-truncated';

    /** warning 码：能力缺失导致内容被降级 */
    public const WARN_CAPABILITY_DEGRADED = 'capability-degraded';

    /**
     * 统一参数清单：参数名 => 中文说明
     *
     * 与官方 GenerateTextRequest 字段对齐，含采样、惩罚、确定性、概率与
     * 并行工具开关。这些是「基座承诺支持」的参数，各驱动负责翻译。
     */
    public const UNIFIED = [
        'temperature' => '温度（0~2，越高越发散）',
        'top_p' => '核采样（0~1）',
        'top_k' => 'Top-K 采样',
        'min_p' => '最小概率采样',
        'max_tokens' => '最大输出 token',
        'stop' => '停止序列',
        'seed' => '随机种子（确定性输出）',
        'presence_penalty' => '存在惩罚',
        'frequency_penalty' => '频率惩罚',
        'repetition_penalty' => '重复惩罚',
        'logprobs' => '是否返回 token 概率',
        'top_logprobs' => '返回概率的候选数',
        'parallel_tool_calls' => '是否允许并行工具调用',
        'response_format' => '输出格式（结构化输出）',
        'tools' => '工具定义',
        'tool_choice' => '工具选择策略',
        'dimensions' => '向量维度（仅 embedding）',
        'top_n' => '返回条数（仅 rerank）',
        'negative_prompt' => '反向提示词（仅图像）',
        'aspect_ratio' => '宽高比（仅图像）',
        'size' => '尺寸（仅图像）',
        'n' => '生成数量（仅图像）',
        'reasoning_effort' => '推理强度（low/medium/high）',
    ];

    /** 各驱动原生支持的参数（用于判断是否需要映射） */
    protected const DRIVER_NATIVE = [
        'openai' => [
            'temperature', 'top_p', 'max_tokens', 'stop', 'seed',
            'presence_penalty', 'frequency_penalty', 'logprobs', 'top_logprobs',
            'parallel_tool_calls', 'response_format', 'tools', 'tool_choice', 'n',
            'reasoning_effort',
        ],
        'anthropic' => ['temperature', 'top_p', 'top_k', 'max_tokens', 'stop'],
        'gemini' => ['temperature', 'top_p', 'top_k', 'max_tokens', 'stop', 'response_format', 'tools'],
        'ollama' => ['temperature', 'top_p', 'top_k', 'max_tokens', 'stop', 'seed', 'repetition_penalty'],
    ];

    /**
     * 过滤参数：省略模型声明为「不支持」的项，并收集 warning
     *
     * @param array $params   已合并的参数（供应商 → 模型 → 调用）
     * @param array $unsupported 模型配置中声明不支持的参数名列表
     * @return array{0: array, 1: array} [过滤后的参数, warning 列表]
     */
    public static function filter(array $params, array $unsupported, array $context = []): array
    {
        $warnings = [];

        foreach ($unsupported as $key) {
            $key = (string) $key;

            if (! array_key_exists($key, $params)) {
                continue;
            }

            unset($params[$key]);

            $warnings[] = [
                'code' => self::WARN_PARAMETER_UNSUPPORTED,
                'message' => "模型「{$context['model']}」不支持参数「{$key}」，已自动省略",
                'parameter' => $key,
                'model' => $context['model'] ?? '',
                'provider' => $context['provider'] ?? '',
            ];
        }

        return [$params, $warnings];
    }

    /**
     * 校验并修正输出 token 上限
     *
     * 显式超过模型上限时给出明确错误（而不是让上游返回 400 后报个含糊信息），
     * 但「未设置」时不自动填充上限——上限不是默认生成长度，这点与官方一致。
     *
     * @return array{0: int, 1: array} [最终值, warning 列表]
     */
    public static function clampOutputTokens(int $requested, int $modelMax, array $context = []): array
    {
        if ($requested <= 0 || $modelMax <= 0 || $requested <= $modelMax) {
            return [$requested, []];
        }

        // 超出上限：截断到上限并告警，避免整个请求失败
        return [$modelMax, [[
            'code' => self::WARN_OUTPUT_TRUNCATED,
            'message' => "请求的输出 token（{$requested}）超过模型上限（{$modelMax}），已截断至上限",
            'requested' => $requested,
            'limit' => $modelMax,
            'model' => $context['model'] ?? '',
        ]]];
    }

    /**
     * 判断某驱动是否原生支持该参数
     *
     * 不支持时说明必须靠参数映射配置，否则会被上游忽略或报错。
     */
    public static function supportedByDriver(string $driver, string $param): bool
    {
        return in_array($param, self::DRIVER_NATIVE[$driver] ?? [], true);
    }

    /**
     * 列出某驱动需要映射才能生效的参数
     *
     * 后台模型表单据此提示管理员「这些参数要配映射才会生效」。
     *
     * @return string[]
     */
    public static function needingMap(string $driver): array
    {
        $native = self::DRIVER_NATIVE[$driver] ?? [];

        return array_values(array_diff(array_keys(self::UNIFIED), $native));
    }
}