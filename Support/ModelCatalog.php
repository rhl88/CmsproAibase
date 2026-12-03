<?php

namespace App\Apps\CmsproAibase\Support;

/**
 * 模型能力目录
 *
 * 从模型标识推断上下文窗口、输出上限、定价与能力标记，用于「自动发现」
 * 导入时预先填好这些字段，避免管理员逐个去查文档。
 *
 * 设计取舍：
 * - 内置于代码而非依赖 models.dev 在线接口，离线环境与内网部署也能用，
 *   且不会因为外部服务改动而突然失效
 * - 匹配采用「标识片段命中」而非精确相等，因为同一模型在不同渠道有
 *   版本后缀（gpt-4o-2024-08-06、deepseek-chat-v3 等）
 * - 表中数值仅作初始参考值，导入后仍可在模型表单中手动修正；
 *   价格以官方公布为准，这里取常见口径便于估算
 */
class ModelCatalog
{
    /**
     * 目录条目
     *
     * 每项：关键词 => [上下文窗口, 最大输出, 输入单价, 输出单价, 能力标记]
     * 价格单位为「元 / 千 token」，0 表示未收录（不计费估算）。
     *
     * 匹配顺序：数组靠前的优先，因此把更具体的标识放在前面，
     * 避免 gpt-4o-mini 被 gpt-4o 抢先命中。
     */
    protected const CATALOG = [
        // ── DeepSeek ──
        'deepseek-reasoner' => [
            'context' => 65536, 'output' => 8192,
            'price_in' => 0.004, 'price_out' => 0.016,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => true],
        ],
        'deepseek-v3' => [
            'context' => 65536, 'output' => 8192,
            'price_in' => 0.002, 'price_out' => 0.008,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'deepseek-chat' => [
            'context' => 65536, 'output' => 8192,
            'price_in' => 0.002, 'price_out' => 0.008,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'deepseek' => [
            'context' => 65536, 'output' => 8192,
            'price_in' => 0.002, 'price_out' => 0.008,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── OpenAI ──
        'gpt-4o-mini' => [
            'context' => 128000, 'output' => 16384,
            'price_in' => 0.001, 'price_out' => 0.004,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'gpt-4o' => [
            'context' => 128000, 'output' => 16384,
            'price_in' => 0.018, 'price_out' => 0.072,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'gpt-4.1-mini' => [
            'context' => 1047576, 'output' => 32768,
            'price_in' => 0.003, 'price_out' => 0.012,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'gpt-4.1' => [
            'context' => 1047576, 'output' => 32768,
            'price_in' => 0.014, 'price_out' => 0.058,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'o1-mini' => [
            'context' => 128000, 'output' => 65536,
            'price_in' => 0.008, 'price_out' => 0.032,
            'abilities' => ['stream' => true, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => true],
        ],
        'o1' => [
            'context' => 200000, 'output' => 100000,
            'price_in' => 0.108, 'price_out' => 0.432,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => true],
        ],
        'o3-mini' => [
            'context' => 200000, 'output' => 100000,
            'price_in' => 0.008, 'price_out' => 0.032,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => true],
        ],
        'text-embedding-3-small' => [
            'context' => 8191, 'output' => 0,
            'price_in' => 0.00015, 'price_out' => 0,
            'dimensions' => 1536,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],
        'text-embedding-3-large' => [
            'context' => 8191, 'output' => 0,
            'price_in' => 0.00095, 'price_out' => 0,
            'dimensions' => 3072,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],
        'dall-e-3' => [
            'context' => 0, 'output' => 0,
            'price_in' => 0, 'price_out' => 0,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],

        // ── Anthropic ──
        'claude-3-5-sonnet' => [
            'context' => 200000, 'output' => 8192,
            'price_in' => 0.0216, 'price_out' => 0.108,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'claude-3-5-haiku' => [
            'context' => 200000, 'output' => 8192,
            'price_in' => 0.0058, 'price_out' => 0.0288,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'claude-3-opus' => [
            'context' => 200000, 'output' => 4096,
            'price_in' => 0.108, 'price_out' => 0.54,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'claude-3-haiku' => [
            'context' => 200000, 'output' => 4096,
            'price_in' => 0.0018, 'price_out' => 0.009,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'claude-sonnet-4' => [
            'context' => 200000, 'output' => 64000,
            'price_in' => 0.0216, 'price_out' => 0.108,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => true],
        ],
        'claude-opus-4' => [
            'context' => 200000, 'output' => 32000,
            'price_in' => 0.108, 'price_out' => 0.54,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => true],
        ],

        // ── Google Gemini ──
        'gemini-2.0-flash' => [
            'context' => 1048576, 'output' => 8192,
            'price_in' => 0.0007, 'price_out' => 0.0028,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'gemini-1.5-pro' => [
            'context' => 2097152, 'output' => 8192,
            'price_in' => 0.009, 'price_out' => 0.036,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'gemini-1.5-flash' => [
            'context' => 1048576, 'output' => 8192,
            'price_in' => 0.0005, 'price_out' => 0.002,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'text-embedding-004' => [
            'context' => 2048, 'output' => 0,
            'price_in' => 0, 'price_out' => 0,
            'dimensions' => 768,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],

        // ── 通义千问 ──
        'qwen-max' => [
            'context' => 32768, 'output' => 8192,
            'price_in' => 0.02, 'price_out' => 0.06,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'qwen-plus' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0.0008, 'price_out' => 0.002,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'qwen-turbo' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0.0003, 'price_out' => 0.0006,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'qwen-vl' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0.003, 'price_out' => 0.009,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => true, 'reasoning' => false],
        ],
        'text-embedding-v3' => [
            'context' => 8192, 'output' => 0,
            'price_in' => 0.0005, 'price_out' => 0,
            'dimensions' => 1024,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],
        // 通义千问泛化兜底：qwen3-max / qwen3.8-plus 等新命名，
        // 必须排在所有具体 qwen 条目之后，否则会抢先命中
        'qwen' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0.002, 'price_out' => 0.006,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── 月之暗面 Kimi ──
        'moonshot-v1-128k' => [
            'context' => 131072, 'output' => 4096,
            'price_in' => 0.06, 'price_out' => 0.06,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'moonshot-v1-32k' => [
            'context' => 32768, 'output' => 4096,
            'price_in' => 0.024, 'price_out' => 0.024,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'moonshot-v1' => [
            'context' => 8192, 'output' => 4096,
            'price_in' => 0.012, 'price_out' => 0.012,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── 智谱 GLM ──
        'glm-4-plus' => [
            'context' => 131072, 'output' => 4096,
            'price_in' => 0.05, 'price_out' => 0.05,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'glm-4-flash' => [
            'context' => 131072, 'output' => 4096,
            'price_in' => 0, 'price_out' => 0,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'glm-4' => [
            'context' => 131072, 'output' => 4096,
            'price_in' => 0.1, 'price_out' => 0.1,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── 豆包 ──
        'doubao' => [
            'context' => 32768, 'output' => 4096,
            'price_in' => 0.0008, 'price_out' => 0.002,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── 文心一言（百度千帆）──
        'ernie-4.5' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0.004, 'price_out' => 0.016,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => true],
        ],
        'ernie-4.0' => [
            'context' => 8192, 'output' => 2048,
            'price_in' => 0.03, 'price_out' => 0.09,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'ernie-speed' => [
            'context' => 131072, 'output' => 4096,
            'price_in' => 0, 'price_out' => 0,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],
        'ernie' => [
            'context' => 8192, 'output' => 2048,
            'price_in' => 0.0008, 'price_out' => 0.002,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => false],
        ],

        // ── 小米 MiMo ──
        'mimo' => [
            'context' => 131072, 'output' => 8192,
            'price_in' => 0, 'price_out' => 0,
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true, 'vision' => false, 'reasoning' => true],
        ],

        // ── 重排模型 ──
        'bge-reranker' => [
            'context' => 8192, 'output' => 0,
            'price_in' => 0.0005, 'price_out' => 0,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],
        'jina-reranker' => [
            'context' => 8192, 'output' => 0,
            'price_in' => 0.0005, 'price_out' => 0,
            'abilities' => ['stream' => false, 'tools' => false, 'json' => false, 'vision' => false, 'reasoning' => false],
        ],
    ];

    /**
     * 泛化兜底条目
     *
     * 这些键只用于「同类模型」的粗匹配（如 qwen3.8-max 命中 qwen），
     * 给出的上下文/价格是品类级推测值，不代表该款模型的确切规格。
     *
     * guessSpecs() 会把它们标记为 generic=true，供调用方决定是否让
     * 更精确的数据源（远程目录）覆盖——泛化值挡住精确值是典型的
     * 「看似有数据、实则误导」。
     */
    protected const GENERIC_KEYS = [
        'deepseek', 'qwen', 'glm-4', 'glm', 'doubao', 'ernie', 'mimo',
        'moonshot-v1', 'bge-reranker', 'jina-reranker',
    ];

    /**
     * 按模型标识查目录
     *
     * 返回 null 表示未收录，调用方应保留人工填写值而不是覆盖成默认值。
     *
     * @return array{context:int, output:int, price_in:float, price_out:float, abilities:array, dimensions?:int}|null
     */
    public static function lookup(string $modelKey): ?array
    {
        $key = strtolower(trim($modelKey));

        if ($key === '') {
            return null;
        }

        // 数组顺序即优先级：更具体的标识写在前面，先命中先返回
        foreach (self::CATALOG as $pattern => $entry) {
            if (str_contains($key, $pattern)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * 判断某模型标识是否只命中了泛化条目
     */
    public static function isGenericMatch(string $modelKey): bool
    {
        $key = strtolower(trim($modelKey));

        if ($key === '') {
            return false;
        }

        foreach (self::CATALOG as $pattern => $entry) {
            if (str_contains($key, $pattern)) {
                return in_array($pattern, self::GENERIC_KEYS, true);
            }
        }

        return false;
    }

    /**
     * 推断模型能力标记
     *
     * 目录未收录时按命名兜底，保证导入后能力标记不会全是 false
     * （全 false 会导致 tools / vision 参数被无条件剔除）。
     */
    public static function guessAbilities(string $modelKey, string $type = 'language'): array
    {
        $key = strtolower($modelKey);

        // 名称里的明确特征优先于目录：目录是「同类泛化」，名称是「这一款的具体能力」。
        // 例如 qwen2.5-vl-72b 命中泛化的 qwen 条目，但 VL 后缀说明它确实支持视觉。
        $nameVision = str_contains($key, 'vision')
            || str_contains($key, '-vl')
            || str_contains($key, 'vl-')
            || str_contains($key, 'gpt-4o')
            || str_contains($key, 'gemini')
            || str_contains($key, 'claude-3')
            || str_contains($key, 'claude-4')
            || str_contains($key, 'claude-sonnet')
            || str_contains($key, 'claude-opus');

        $nameReasoning = str_contains($key, 'reasoner')
            || str_contains($key, 'thinking')
            || preg_match('/\bo[13](-|$)/', $key) === 1
            || str_contains($key, 'r1')
            || str_contains($key, 'qwq');

        $entry = self::lookup($modelKey);

        if ($entry !== null) {
            $abilities = $entry['abilities'];

            // 只做「升」不做「降」：名称特征不会因目录泛化而被抹掉
            if ($nameVision) {
                $abilities['vision'] = true;
            }
            if ($nameReasoning) {
                $abilities['reasoning'] = true;
            }

            return $abilities;
        }

        // 向量 / 重排 / 图像模型一律不具备对话相关能力
        if ($type !== 'language') {
            return [
                'stream' => false,
                'tools' => false,
                'json' => false,
                'vision' => false,
                'reasoning' => false,
            ];
        }

        return [
            'stream' => true,
            'tools' => true,
            'json' => true,
            'vision' => $nameVision,
            'reasoning' => $nameReasoning,
        ];
    }

    /**
     * 推断模型规格（上下文、输出上限、定价、维度）
     *
     * 未收录时返回全 0，表示「未知」，不会误填。
     *
     * @return array{context_window:int, max_output:int, pricing:array|null, dimensions:int, matched:bool, generic:bool}
     */
    public static function guessSpecs(string $modelKey): array
    {
        $entry = self::lookup($modelKey);

        if ($entry === null) {
            return [
                'context_window' => 0,
                'max_output' => 0,
                'pricing' => null,
                'dimensions' => 0,
                'matched' => false,
                'generic' => false,
            ];
        }

        $pricing = null;
        if (($entry['price_in'] ?? 0) > 0 || ($entry['price_out'] ?? 0) > 0) {
            $pricing = [
                'input' => $entry['price_in'],
                'output' => $entry['price_out'],
            ];
        }

        return [
            'context_window' => (int) ($entry['context'] ?? 0),
            'max_output' => (int) ($entry['output'] ?? 0),
            'pricing' => $pricing,
            'dimensions' => (int) ($entry['dimensions'] ?? 0),
            'matched' => true,
            // 泛化条目：值只是品类推测，允许被更精确的数据源覆盖
            'generic' => self::isGenericMatch($modelKey),
        ];
    }

    /**
     * 目录收录的模型数（用于后台提示覆盖率）
     */
    public static function size(): int
    {
        return count(self::CATALOG);
    }
}