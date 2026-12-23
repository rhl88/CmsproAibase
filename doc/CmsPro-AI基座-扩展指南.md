# CmsPro AI基座扩展指南

> 版本：1.4.21 | 更新日期：2026-12-23
> 适用应用：CmsproAibase v1.4.0+

---

## 一、概述

本文档面向需要在**自己的应用里调用 AI** 的开发者。

你不需要：申请密钥、拼 HTTP 请求、解析各家不同的响应格式、处理重试与错误、记录用量。

你只需要：调用 `Ai` 门面，处理返回结果。

```php
use App\Apps\CmsproAibase\Support\Ai;

$result = Ai::for('cmspro.yourapp')->chat('写一段产品简介');
echo $result->text;
```

## 二、前置检查

**任何调用前都必须先判断可用性**，否则基座未安装/未配置时会把异常抛给最终用户：

```php
use App\Apps\CmsproAibase\Support\Ai;

if (! Ai::available()) {
    // 走降级分支：隐藏 AI 按钮、返回提示、用规则替代
    return ['success' => false, 'message' => Ai::reason()];
}
```

| 方法 | 返回 | 用途 |
|------|------|------|
| `Ai::installed()` | bool | 应用是否已安装并启用（不查模型配置） |
| `Ai::available(string $type = 'language')` | bool | 该类型能力当前是否真的可用 |
| `Ai::reason()` | string | 不可用的具体原因，可直接展示给管理员 |

`$type` 可选值：`language` / `embedding` / `rerank` / `image`。

**辅助函数等价写法**（不想 use 类时用）：

```php
if (cmspro_ai_available()) {
    cmspro_ai('cmspro.yourapp')->chat('...');
}
```

## 三、调用方身份声明（重要）

`Ai::for($appId, $scene)` 做两件事：

1. **用量归因**：日志记录调用方，后台「用量统计 → 按调用方」才能看出你的应用用了多少
2. **场景标记**：便于按业务场景分析调用分布

```php
// 声明应用身份，并给出默认场景
Ai::for('cmspro.aicontent', 'article.summary')

// 后续调用自动带上 consumer 和 scene
    ->chat('总结这段内容');
```

若不调用 `for()`，基座会从调用栈自动推断应用目录名；但推断不出时会记为「（未识别调用方）」，**建议始终显式声明**。

可为单次调用覆盖场景：

```php
Ai::for('cmspro.aicontent')->chat('...', ['scene' => 'article.rewrite']);
```

## 四、能力调用

### 4.1 文本生成

```php
$result = Ai::for('cmspro.blog')->chat('用三句话介绍 PHP', [
    'system' => '你是技术编辑，语言简练',   // 自动作为 system 消息插入
    'temperature' => 0.7,                 // 0~2，越高越发散
    'max_tokens' => 500,                  // 最大输出 token
    'model' => 'deepseek-chat',           // 可选：指定模型标识
    'model_id' => 3,                      // 可选：指定模型 ID（优先级最高）
]);

echo $result->text;                       // 文本内容
$result->usage->totalTokens;              // 总 token
$result->usage->cost;                     // 估算费用（元）
$result->finishReason;                    // stop / length / tool_calls
$result->meta['reasoning'] ?? null;       // 推理模型的思考过程（如有）
```

也可直接传完整消息数组：

```php
$result = Ai::for('cmspro.blog')->chat([
    ['role' => 'system', 'content' => '你是助手'],
    ['role' => 'user', 'content' => '你好'],
    ['role' => 'assistant', 'content' => '你好，有什么可以帮你'],
    ['role' => 'user', 'content' => '介绍一下你自己'],
]);
```

### 4.2 流式生成

适合需要「逐字输出」体验的场景（如聊天界面）。

```php
Ai::for('cmspro.yourapp')->stream('写一篇散文', function (string $text, array $meta) {
    echo $text;
    flush();

    // $meta['reasoning'] 为 true 表示这是推理模型的思考过程，
    // 前端通常需要用不同样式（灰色/折叠）展示
}, ['system' => '你是散文作家']);
```

> 流式调用在流结束后才写日志，因此异常情况下的日志会滞后一次请求。

### 4.3 结构化输出

让模型返回 JSON 并自动解析为 PHP 数组。

```php
// 简单用法：只要求返回 JSON
$result = Ai::for('cmspro.aicontent')->json(
    '从这句话提取标题和关键词：CMSPRO 发布了 AI 基座应用，社区反响热烈'
);

$result->data;  // ['title' => '...', 'keywords' => [...]]
```

带 Schema 约束（推荐，能显著提升字段准确性）：

```php
$result = Ai::for('cmspro.aicontent')->json(
    '提取文章信息：' . $content,
    [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
            'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative']],
        ],
        'required' => ['title', 'keywords'],
    ],
    ['schema_name' => 'article_info']
);
```

**解析容错**：基座会自动处理模型常见的「话痨」输出——剥离 ` ```json ` 代码栅栏、从「好的，结果如下：{...}」中截取 JSON。真的解析不出来时抛 `AiException`（TYPE_INVALID），**不会返回半截数据**。

```php
use App\Apps\CmsproAibase\Support\AiException;

try {
    $data = Ai::for('...')->json($prompt)->data;
} catch (AiException $e) {
    // 模型没按格式输出，降级处理
    Log::warning('结构化输出失败', ['error' => $e->getMessage()]);
    return null;
}
```

### 4.4 工具调用

让模型调用你的 PHP 函数获取信息或执行操作。基座自动处理多步循环。

```php
$tools = [[
    'type' => 'function',
    'function' => [
        'name' => 'get_order_status',
        'description' => '根据订单号查询订单状态',
        'parameters' => [
            'type' => 'object',
            'properties' => [
                'order_no' => ['type' => 'string', 'description' => '订单号'],
            ],
            'required' => ['order_no'],
        ],
    ],
]];

$result = Ai::for('cmspro.ticket')->tools(
    '帮我查一下订单 SN20261203001 到哪了',
    $tools,
    function (string $name, array $args) {
        // 执行器：返回任意可序列化结果
        if ($name === 'get_order_status') {
            return OrderService::findByNo($args['order_no'])?->toArray();
        }
        throw new \RuntimeException("未知工具：{$name}");
    },
    ['max_steps' => 5]   // 最大步数，默认 8
);

echo $result->text;      // 模型的最终回答
$result->steps;          // 执行过程：[{step, tool, arguments, result, error, duration_ms}]
```

**关键行为**：

| 行为 | 说明 |
|------|------|
| 自动多步 | 模型连续请求工具时会一直循环，直到不再请求或达到 `max_steps` |
| 工具异常不中断 | 执行器抛异常时，错误信息会作为工具结果回传给模型，由模型决定如何继续 |
| 用量累加 | 多轮调用的 token 会累加到 `$result->usage` |
| 防护死循环 | 达到 `max_steps` 强制停止，避免费用失控 |

> **前提**：所选语言模型必须支持工具调用（模型管理里勾了「工具调用」）。基座会在模型不支持时自动剔除 tools 参数，此时模型只会基于已有信息回答。

### 4.4.1 流式工具调用

`tools()` 要等全部步数走完才返回，用户面对空白界面干等。需要实时输出时用 `streamTools()`：

```php
$result = Ai::for('cmspro.ticket')->streamTools(
    '帮我查订单 SN20261203001 到哪了',
    $tools,
    // 工具执行器
    function (string $name, array $args) {
        return OrderService::findByNo($args['order_no'])?->toArray();
    },
    // 正文增量
    function (string $text, array $meta) {
        // 注意：meta['reasoning'] 为 true 表示这是思考过程，不是正文
        echo $text;
        flush();
    },
    ['max_steps' => 5],
    // 工具事件：可用来在前端显示「正在查询订单…」
    function (string $phase, array $info) {
        if ($phase === 'start') {
            echo "\n[正在调用 {$info['tool']}]\n";
        } else {
            echo "[{$info['tool']} 完成，耗时 {$info['duration_ms']}ms]\n";
        }
    }
);
```

`$phase` 取值：`start`（开始执行）/ `end`（执行结束，`$info` 含 `result`、`error`、`duration_ms`）。

> 每轮都走流式，所以第一轮模型的「我查一下」这种过渡语能立刻显示，而不是等工具跑完才一起冒出来。

#### 工具审批（敏感操作）

涉及删除、转账、发信等不可逆操作时，配置 `needs_approval`。命中后工具**不执行**，本次调用立即返回审批请求：

```php
$result = Ai::for('cmspro.yourapp')->tools($prompt, $tools, $executor, [
    // 只拦截危险操作
    'needs_approval' => fn (string $name, array $args) => in_array($name, ['delete', 'transfer']),
]);

if ($result->finishReason === 'tool_approval_required') {
    // 返回给前端展示「是否允许执行？」
    $requests = $result->meta['approval_requests'];
    // [{ id, tool_call_id, tool, arguments }]

    // 审批通过后：把审批结果作为 tool 消息回填，再次调用即可继续
    $pending = $result->meta['pending_messages'];
    $pending[] = [
        'role' => 'tool',
        'tool_call_id' => $requests[0]['tool_call_id'],
        'tool_name' => $requests[0]['tool'],
        'content' => json_encode(['approved' => true]),
    ];
    // 下一轮传 $pending 作为消息数组继续
}
```

> **审批不挂起同一请求**：立即返回而非阻塞等待，与官方语义一致。好处是不占用 PHP 进程，坏处是调用方必须自行管理「待审批」状态。

#### 工具入参修复

模型常返回半截 JSON（如 `{"keyword":"php`）。配置 `tool_repair` 可自动修复：

```php
$result = Ai::for('cmspro.yourapp')->tools($prompt, $tools, $executor, [
    'tool_repair' => function (string $name, string $rawArgs, ?\Throwable $e) {
        // 返回修复后的参数数组；返回 null 表示修不了，交由模型自我修正
        $fixed = json_decode($rawArgs . '"}', true);
        return is_array($fixed) ? $fixed : null;
    },
]);
```

基座已内建一层容错：能从「好的，参数是 {...} 请执行」这类话痨输出中截取 JSON。只有在截取也失败时才触发 `tool_repair`。

#### 每步钩子

多步工具链需要动态调整时用 `prepare_step`：

```php
$result = Ai::for('cmspro.yourapp')->tools($prompt, $tools, $executor, [
    'prepare_step' => function (int $step, array $messages, array $options) {
        // 第一步只给检索工具，有了结果再开放写操作工具
        return [
            'tools' => $step === 1 ? [$searchTool] : [$searchTool, $writeTool],
            'options' => array_merge($options, ['temperature' => 0.1]),
        ];
    },
]);
```

#### 工具超时

```php
$result = Ai::for('cmspro.yourapp')->tools($prompt, $tools, $executor, [
    'tool_timeout' => 10,   // 秒，0 表示不限
]);
```

超时以「错误回传」形式交给模型，模型可换策略，而不是整个请求失败。

### 4.5 文本向量化

```php
// 批量
$vectors = Ai::for('cmspro.blog')->embed(['文本一', '文本二', '文本三']);
// 返回 float[][]，顺序与输入一致

// 单条
$vector = Ai::for('cmspro.blog')->embedOne('如何申请退款');
// 返回 float[]
```

自动分批（默认每批 32 条），不需要自己处理上游的批大小限制。

### 4.6 重排

对候选文档按与查询的相关度重新排序。

```php
$results = Ai::for('cmspro.blog')->rerank('如何退货', [
    '今天天气不错',
    '签收后 7 天内可申请无理由退货',
    '退款 3 个工作日内原路返回',
]);

// [['index' => 1, 'score' => 0.92], ['index' => 2, 'score' => 0.71], ['index' => 0, 'score' => 0.05]]
```

### 4.7 图像生成

```php
$result = Ai::for('cmspro.yourapp')->image('一只戴眼镜的橘猫，插画风格', [
    'size' => '1024x1024',
    'n' => 1,
]);

foreach ($result->data['images'] as $image) {
    // 二选一：远程地址 或 base64
    $url = $image['url'] ?? null;
    $base64 = $image['b64'] ?? null;
}
```

**图生图 / 蒙版编辑**：传入 `image` 或 `images` 即自动改走编辑接口（OpenAI 走 `/images/edits`）：

```php
// 单图编辑：以原图为基础按提示词修改
$result = Ai::for('cmspro.yourapp')->image('把背景换成海边', [
    'image' => $originalBase64,          // 裸 base64、data URL 均可
]);

// 多图参考
$result = Ai::for('cmspro.yourapp')->image('融合这两张图的风格', [
    'images' => [$imageA, $imageB],
]);

// 蒙版编辑：只重绘 mask 指定区域（透明区为待重绘部分）
$result = Ai::for('cmspro.yourapp')->image('在空白处加一顶帽子', [
    'image' => $originalBase64,
    'mask' => $maskBase64,
]);
```

> **只接受内联数据**：基座不代为下载公网图片 URL。下载涉及鉴权、防盗链与体积限制，属于调用方职责——请先下载转 base64 再传入。

### 4.8 文件输入

支持让模型直接读 PDF、表格、文档等（需模型具备视觉/文件能力）：

```php
use App\Apps\CmsproAibase\Support\Ai;

$result = Ai::for('cmspro.yourapp')->chat([
    ['role' => 'user', 'content' => [
        ['type' => 'text', 'text' => '总结这份报告的核心结论'],
        [
            'type' => 'file',
            'data' => 'data:application/pdf;base64,' . base64_encode($pdfBytes),
            'filename' => 'report.pdf',
        ],
    ]],
]);
```

三种写法都支持：

```php
// 1. 简写：data 直接给 data URL
['type' => 'file', 'data' => 'data:application/pdf;base64,...', 'filename' => 'a.pdf']

// 2. 简写：裸 base64 + 显式 MIME
['type' => 'file', 'base64' => $b64, 'mime' => 'application/pdf', 'filename' => 'a.pdf']

// 3. 标准形状：已上传到 OpenAI Files API 的文件
['type' => 'file', 'file' => ['file_id' => 'file-abc123']]
```

各协议的处理差异：

| 协议 | 处理方式 | 说明 |
|------|---------|------|
| OpenAI 兼容 | 转为 `{type:file,file:{file_data}}` | 外链 URL 无法直传，会退化为文本占位 |
| Gemini | 转为 `inlineData` | 支持 PDF / 音频 / 视频，内联上限约 20MB |
| Anthropic | 退化为文本占位 | Claude 的文档能力需走 Files API，暂未适配 |

> 文件片段识别不了时会退化成 `[文件：xxx（未能读取内容）]` 文本，**不会让整个请求失败**。

## 五、RAG 检索增强

`RagService` 提供从切分入库到问答的完整链路。

### 5.1 入库

```php
use App\Apps\CmsproAibase\Support\Ai;

$count = Ai::rag()->ingest($articleContent, [
    'collection' => 'articles',       // 集合名，按业务划分
    'consumer' => 'cmspro.blog',
    'biz_type' => 'article',          // 业务对象类型
    'biz_id' => $articleId,           // 业务对象 ID
    'title' => $articleTitle,
    'chunk_size' => 800,              // 每片字符数
    'overlap' => 100,                 // 相邻片段重叠字符
    'document_key' => 'article-' . $articleId,  // 同 key 重复入库会覆盖旧片段
    'metadata' => ['category' => 'tech'],
]);
```

> 需要先配置**向量模型**，否则会抛 `not_configured`。

### 5.2 检索

```php
$items = Ai::rag()->search('退款流程', [
    'collection' => 'articles',
    'limit' => 5,             // 返回条数
    'min_score' => 0.6,       // 最低相似度
    'biz_type' => 'article',  // 可选：限定业务类型
    'rerank' => true,         // 可选：启用重排精排
]);

foreach ($items as $item) {
    $item['content'];   // 片段内容
    $item['title'];     // 标题
    $item['score'];     // 相关度
    $item['metadata'];  // 入库时带的元数据
    $item['biz_id'];    // 业务对象 ID
}
```

### 5.3 一步问答

```php
$result = Ai::rag()->ask('应用之间是如何协作的？', [
    'collection' => 'articles',
    'limit' => 4,
    'system' => '你是 CMSPRO 文档助手',
]);

echo $result->text;                 // 答案
$result->meta['context'];           // 命中的片段（含得分）
```

检索不到内容时，基座会在 system 提示里明确要求模型回答「知识库中未找到相关信息」，避免编造。

### 5.4 清理

```php
// 按文档清理（文章删除时调用）
Ai::rag()->forget('article-123', 'articles');

// 按业务对象清理（更省事，不用管 document_key）
Ai::rag()->forgetBiz('article', 123, 'articles');
```

### 5.5 切分能力单独使用

```php
$chunks = Ai::rag()->split($longText, 800, 100);
// 返回 string[]，按段落边界切分，超长段落按句末标点再切
```

## 六、决策能力

把「让模型做判断」抽象成三种供应商中立的 API。**相比自己写提示词，好处是输出形状固定、已做边界兜底。**

### 6.1 概率判断（是/否）

```php
$result = Ai::decide()->probability('这条评论是否包含广告推广', [
    'context' => $commentContent,
]);

$result['probability'];  // 0.87
$result['decision'];     // true（probability >= 0.5）
$result['reason'];       // '包含加微信、领取优惠等导流话术'
```

适用：内容审核、垃圾识别、意图判定。

### 6.2 单选

```php
$result = Ai::decide()->choice('这篇文章属于哪个分类', [
    '技术', '产品', '运营', '生活',
], [
    'context' => $articleSummary,
]);

$result['index'];       // 0（0-based 索引）
$result['choice'];      // '技术'
$result['confidence'];  // 0.92
```

适用：自动分类、标签推荐、优先级判定。

### 6.3 批量打分

```php
$results = Ai::decide()->score('与用户兴趣的匹配程度', [
    $articleA, $articleB, $articleC,
], ['limit' => 2]);

// [['index' => 1, 'score' => 0.92, 'reason' => '...'], ['index' => 2, 'score' => 0.55, ...]]
```

适用：推荐排序、候选筛选。

> **兜底保障**：模型漏给某个候选打分时会补 0 分，返回条数始终与候选数一致；索引越界会兜底到首个选项。调用方拿到的一定是预期形状。

## 七、多轮会话

需要跨请求累积上下文时用 `ConversationService`。

```php
use App\Apps\CmsproAibase\Support\Ai;

// 为某篇文章创建一个 AI 对话（同一文章复用一个会话）
$conversation = Ai::conversation()->findOrCreateForBiz('article', $articleId, [
    'consumer' => 'cmspro.blog',
    'scene' => 'article.chat',
    'user_id' => auth('web')->id(),
    'title' => '文章 AI 对话',
]);

// 非流式：直接拿回复
$result = Ai::conversation()->send($conversation, '这篇文章的核心观点是什么？', [
    'system' => '你是文章编辑助手',
]);

// 流式：返回 SSE 响应，可直接 return 给前端
return Ai::conversation()->streamResponse($conversation, '再详细说说', [
    'system' => '你是文章编辑助手',
]);
```

**SSE 事件格式**：

```
event: delta
data: {"text":"这是","reasoning":false}

event: done
data: {"message_id":123,"usage":{...},"finish_reason":"stop"}

event: error
data: {"message":"AI 请求超时，请稍后重试","type":"timeout"}
```

前端消费：

```javascript
const es = new EventSource('/your/stream/endpoint');
es.addEventListener('delta', e => {
    const { text, reasoning } = JSON.parse(e.data);
    reasoning ? appendReasoning(text) : appendAnswer(text);
});
es.addEventListener('done', e => { es.close(); });
es.addEventListener('error', e => { es.close(); showError(e); });
```

**其他方法**：

| 方法 | 说明 |
|------|------|
| `create($attrs)` | 新建会话 |
| `addUserMessage($conv, $content)` | 追加用户消息 |
| `buildMessages($conv, $system)` | 取最近 40 条历史（自动裁剪） |
| `messages($conv)` | 取全部消息（供前端渲染历史） |
| `list($filters, $perPage)` | 会话列表，支持按 consumer/biz_type/biz_id/user_id 筛 |
| `delete($conv)` | 删除会话及其消息 |

## 七点五、取消生成

```php
use App\Apps\CmsproAibase\Support\Cancellation;

$cancellation = new Cancellation();

$result = Ai::for('cmspro.yourapp')->stream($prompt, function (string $text) use ($cancellation) {
    echo $text;

    // 检测前端是否已断开（如用户关页面）
    if (connection_aborted()) {
        $cancellation->cancel('客户端断开');
    }
}, ['cancellation' => $cancellation]);
```

也可以从外部触发：

```php
// 例如在另一个请求里标记取消（配合缓存/共享状态）
$cancellation->cancel();
```

**能力边界（务必了解）**：

| 场景 | 能否立即停止 |
|------|------------|
| 流式生成中 | ✅ 下一个增量即停（百毫秒级） |
| 工具多步循环中 | ✅ 每步开始前检查 |
| 单个非流式长请求 | ❌ 需等 `request_timeout` |
| 工具内部阻塞 IO | ❌ 无法中断 |

取消会抛 `AiException`（`errorType = cancelled`），**不会被重试**——否则「停止」会变成「停不下来」。SSE 场景下发送 `abort` 事件而非 `error`，前端可优雅收尾。

### 7.6 重新生成上一条回答

对应聊天界面的「重新生成」按钮：

```php
// 非流式
$result = Ai::conversation()->regenerate($conversation);
```

语义：删除末尾的 AI 回答（可能多条），基于其前的用户提问重新生成。
最后一条不是 AI 回答时会抛错，避免误删用户消息。

只想知道会删掉几条、用的是哪个提问：

```php
$info = Ai::conversation()->prepareRegenerate($conversation);
// ['user_content' => '原始提问', 'removed' => 1]
```

### 7.7 RAG 空上下文短路

检索不到内容时默认**不调用模型**，直接返回「未找到」——模型没有依据，
答案只能是这一句，省掉一次完整的输入 token：

```php
$result = Ai::rag()->ask('无关问题', ['collection' => 'articles']);

$result->meta['short_circuited'];  // true
$result->usage->totalTokens;        // 0
```

需要模型自己组织拒绝措辞时关掉它：

```php
Ai::rag()->ask($q, ['collection' => 'articles', 'skip_empty_answer' => false]);
```

## 八、错误处理

所有异常都是 `AiException`，用 `errorType` 区分原因：

```php
use App\Apps\CmsproAibase\Support\AiException;

try {
    $result = Ai::for('cmspro.yourapp')->chat($prompt);
} catch (AiException $e) {
    // 给用户看的友好文案（已做去技术化处理）
    $message = $e->friendlyMessage();

    // 给开发/运维看的分类
    switch ($e->errorType) {
        case AiException::TYPE_NOT_CONFIGURED:
            // 基座未启用 / 未配供应商 / 未配模型 —— 提示管理员去配置
            break;
        case AiException::TYPE_AUTH:
            // 密钥无效 —— 提示管理员检查密钥
            break;
        case AiException::TYPE_RATE_LIMIT:
        case AiException::TYPE_TIMEOUT:
        case AiException::TYPE_UPSTREAM:
            // 临时性问题 —— 可提示用户稍后重试
            break;
        case AiException::TYPE_INVALID:
            // 参数不合法（常见于能力标记与实际不符）
            break;
    }

    // 是否值得自己再重试（基座已内置重试，通常不需要）
    $e->retryable();

    // 上游原始响应（排查用，不要展示给用户）
    $e->upstreamBody;
    $e->httpStatus;
}
```

**错误类型对照**：

| 类型 | 触发场景 | 建议处理 |
|------|---------|---------|
| `not_configured` | 基座停用、无供应商、无可用模型 | 引导管理员配置 |
| `auth` | 401 / 403 | 引导检查密钥 |
| `rate_limit` | 429 | 提示稍后重试 |
| `timeout` | 连接或读取超时 | 提示稍后重试 / 改超时 |
| `network` | DNS 失败、连接被拒 | 检查网络与地址 |
| `upstream` | 5xx、返回体异常 | 提示稍后重试 |
| `invalid` | 4xx 参数错误、能力不匹配 | 检查模型能力标记 |

## 九、Service 层参考

需要更底层控制时可直接注入服务。

| 服务 | 职责 | 关键方法 |
|------|------|---------|
| `AiManager` | 能力门面 | `chat` / `stream` / `json` / `tools` / `streamTools` / `embed` / `rerank` / `image` / `ping` / `isAvailable` / `unavailableReason` |
| `ModelResolver` | 模型路由 | `resolve($type, $modelId, $modelKey)` / `tryResolve()` / `driverFor($model)` / `flush()` |
| `RagService` | RAG | `split` / `ingest` / `search` / `ask` / `buildContext` / `cosine` / `forget` / `forgetBiz` |
| `DecisionService` | 决策 | `probability` / `choice` / `score` |
| `ConversationService` | 会话 | `create` / `findOrCreateForBiz` / `send` / `streamResponse` / `messages` / `list` / `delete` |
| `SettingService` | 设置 | `get` / `int` / `bool` / `enabled` / `defaultModelId` / `all` / `forget` |
| `UsageLogger` | 日志 | `success` / `failure` / `prune` / `requestId` |
| `DriverRegistry` | 驱动注册 | `register` / `make` / `has` / `options` / `names` |
| `ModelCatalog` | 模型能力目录 | `lookup` / `guessAbilities` / `guessSpecs` / `size` |

```php
// 容器注入
public function __construct(protected AiManager $ai) {}

// 或运行时获取
$ai = app(\App\Apps\CmsproAibase\Services\AiManager::class);
```

## 十、注册自定义驱动

接入自研网关或特殊协议时，实现 `DriverInterface` 并注册。

```php
use App\Apps\CmsproAibase\Adapters\AbstractDriver;
use App\Apps\CmsproAibase\Adapters\DriverRegistry;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiResult;

class MyGatewayDriver extends AbstractDriver
{
    public static function driverName(): string
    {
        return 'my_gateway';          // 与供应商的 driver 字段对应
    }

    public static function driverLabel(): string
    {
        return '自研网关';
    }

    public static function requiresApiKey(): bool
    {
        return true;
    }

    public static function defaultModelsEndpoint(): string
    {
        return '/models';
    }

    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult
    {
        // 只需做协议翻译，HTTP / 重试 / 错误映射由 AbstractDriver 负责
        $data = $this->requestJson($provider, 'POST', '/chat', $this->buildPayload($messages, $options));

        return AiResult::fromText($data['reply'] ?? '');
    }

    // stream() / embed() / rerank() / image() / listModels() 同理
    // 不支持的能力直接 throw AiException::invalid('...')
}
```

在你的 `ServiceProvider::boot()` 里注册（需判断基座已启用）：

```php
public function boot(): void
{
    if (! cmspro_ai_available()) {
        return;
    }

    try {
        app(DriverRegistry::class)->register(MyGatewayDriver::class);
    } catch (\Throwable $e) {
        // 基座未就绪时静默降级
    }
}
```

> 继承 `AbstractDriver` 后可直接使用：`requestJson()`（带重试）、`readSse()`（SSE 解析）、`headers()`（含自定义头覆盖）、`mapParams()`（参数映射）、`sendWithRetry()`（错误分类重试）。

## 十一、注意事项

1. **必须声明调用方**：用 `Ai::for('your.app_id')`，否则用量统计无法归因。
2. **必须做可用性判断**：`Ai::available()` 为 false 时走降级，不要把异常暴露给最终用户。
3. **能力标记要准确**：模型管理里勾了「工具调用」但模型实际不支持，请求会被上游拒绝。基座会自动剔除未声明的能力参数，但无法自动发现「声明了却不支持」。
4. **不要重复实现重试**：基座已对超时/5xx/429 做指数退避重试，业务层再套一层会让耗时成倍放大。
5. **token 成本要评估**：长文本生成前估算输入长度，必要时截断（基座不自动截断输入，避免静默丢内容）。
6. **留意 `Ai::for()` 的静态状态**：它设置的是类静态属性，同一请求内多次调用 `for()` 会覆盖。建议在 Service 构造或方法开头统一声明一次。
7. **流式响应不要走 JSON 中间件**：`streamResponse()` 返回 `StreamedResponse`，直接 return，不要再包 `ApiResponse`。
8. **RAG 需要向量模型**：只配了语言模型时 `ingest()` / `search()` 会失败，`ask()` 也不可用。
9. **向量检索规模限制**：当前实现为「分块游标扫描 + PHP 侧余弦计算」，每批只加载 200 条向量并仅保留得分最高的候选片段，避免集合较大时一次性载入全部 embedding / 正文导致内存耗尽；万级片段可用，超过约 10 万片段建议改用专用向量库，替换 `RagService::search()` 的检索实现即可。
10. **日志与隐私**：开启「记录请求内容」后提示词会落库，涉及用户数据的业务请评估合规性。
11. **依赖声明**：若你的应用强依赖基座（无基座则功能不可用），在 manifest 的 `dependencies.app_ids` 中声明 `cmspro.aibase`；若只是可选增强，用 `optional_app_ids` 并做降级。
12. **卸载影响**：管理员卸载基座后，你的应用所有 AI 调用会返回「未安装或未启用」，务必确保降级分支可用。
13. **流式与工具不要混用手写循环**：需要「流式 + 工具」时直接用 `streamTools()`，不要自己用 `stream()` 拼工具循环——工具调用的参数分片拼接、历史回填、循环防护基座都已处理，手写极易漏掉分片拼接导致参数残缺。
14. **文件与图片只接受内联数据**：基座不代为下载公网 URL。需要处理远程文件时，请先自行下载并转 base64，再传给基座。
15. **参数映射分层**：供应商级 `param_map` 对该供应商下所有模型生效，模型级覆盖供应商级。若某网关字段命名特殊，优先配在供应商级，避免逐模型重复配置。
16. **Embedding 是串行分批的**：当前实现按 `batch_size` 逐批调用，**没有并发**。驱动契约是同步的，要真并发需把驱动改成异步接口。大批量入库（如 1000 条文本）会较慢，可调大 `batch_size` 减少往返次数，但要注意上游单批上限。
17. **单步超时用秒，支持小数**：`step_timeout` 是浮点数，`0.5` 表示 500 毫秒。它检查的是**模型调用**耗时，在工具执行之前判定——超时即中止，不会产生工具副作用。
18. **远程目录默认关闭**：仅在基座设置中开启后才会查询 models.dev。开启后价格只在「供应商锁定成功」时才采信；锁定失败时价格留空，需人工填写。

## 十二、完整接入示例

以「内容摘要」功能为例，展示推荐的完整写法：

```php
namespace App\Apps\CmsproYourapp\Services;

use App\Apps\CmsproAibase\Support\Ai;
use App\Apps\CmsproAibase\Support\AiException;
use Illuminate\Support\Facades\Log;

class SummaryService
{
    /**
     * 生成内容摘要
     *
     * AI 不可用时返回 null，由调用方决定是否显示摘要区域。
     */
    public function summarize(string $content, int $articleId = 0): ?string
    {
        // 1. 可用性判断
        if (! Ai::available()) {
            return null;
        }

        // 2. 输入保护：超长内容截断，避免费用失控
        $content = mb_substr($content, 0, 12000);

        try {
            // 3. 声明身份 + 结构化输出
            $result = Ai::for('cmspro.yourapp', 'article.summary')->chat(
                "请为以下内容写一段 100-200 字的中文摘要，直接输出摘要正文，不要任何前缀说明：\n\n" . $content,
                [
                    'system' => '你是资深内容编辑，擅长提炼要点，语言客观简洁。',
                    'temperature' => 0.3,
                    'max_tokens' => 400,
                ]
            );

            return trim($result->text) ?: null;
        } catch (AiException $e) {
            // 4. 分类记录：配置问题告警运维，临时问题仅记录
            if ($e->errorType === AiException::TYPE_NOT_CONFIGURED) {
                Log::warning('AI基座未配置，摘要功能降级', ['reason' => $e->getMessage()]);
            } else {
                Log::error('生成摘要失败', [
                    'article_id' => $articleId,
                    'error_type' => $e->errorType,
                    'message' => $e->getMessage(),
                ]);
            }

            return null;
        }
    }
}
```

对应 manifest 声明可选依赖：

```json
{
    "dependencies": {
        "app_ids": [],
        "optional_app_ids": ["cmspro.aibase"],
        "versions": {}
    }
}
```

## 十三、版本与更新日志

| 版本 | 日期 | 更新人 | 说明 |
|------|------|--------|------|
| 1.4.21 | 2026-12-23 | 开发团队 | 修复向量检索在片段较多时内存耗尽：`RagService::search()` 改为按 id 分块游标加载向量（每批 200 条），逐条计算余弦相似度并仅保留得分最高的 recall 条候选片段，不再一次性载入整个集合的 embedding 与正文；空集合仍直接返回且不调用向量模型 |
| 1.4.12 | 2026-12-06 | 开发团队 | 后台表单按 UI 一致性规范统一：供应商、模型、密钥池、基座设置四个表单补白色容器（修复弹窗灰底）、底部按钮栏垂直居中、字段说明改为 label 问号悬停提示、必填字段补星号、超宽标签精简至 4 字；模型新增/编辑弹层由 96%×96% 改为固定 680×550 |
| 1.4.11 | 2026-12-04 | 开发团队 | 验收整改：设置页密钥改明文回显、敏感项加解密收敛到 `SettingService::write()` 白名单；对外 API 增加 300 次/分钟/IP 限流；供应商列表 `has_key` 改为聚合计算消除 N+1；新增迁移 `000011`（logs 补 `update_time`，conversations/vectors 补 `status`）；卸载不再清空全局缓存；视图去除表单尺寸覆盖、`transition: all`、非色板色值与非标弹窗配置 |
| 1.0.0 | 2026-12-03 | 开发团队 | 初始版本：门面、七类能力、RAG、决策、会话、自定义驱动 |
| 1.1.0 | 2026-12-03 | 开发团队 | 新增 `streamTools()` 流式工具调用、文件输入、图像编辑/蒙版、供应商级参数映射、模型能力目录（自动补全规格）、决策工作台；优化上游非 JSON 错误的信息提取 |
| 1.2.0 | 2026-12-03 | 开发团队 | 对标官方补齐：工具审批/入参修复/每步钩子/工具超时、请求取消（`Cancellation`）、统一参数与 warnings 机制、RAG 来源引用、图像比例与反向提示词、多图聚合。详见《对标差异报告》 |
| 1.3.0 | 2026-12-03 | 开发团队 | 新增 models.dev 远程目录（可选开关，默认关闭，供应商锁定+置信度分级）；补 `regenerate()` 重新生成、`step_timeout` 单步超时、RAG 空上下文短路；修复 `step_timeout` 整数转换导致小数秒失效的问题 |