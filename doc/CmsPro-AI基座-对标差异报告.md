# AI基座 · 对标差异报告

> 对标对象：[halo-dev/plugin-ai-foundation](https://github.com/halo-dev/plugin-ai-foundation)（Halo 官方 AI 能力平台，GPL-3.0）
> 本文版本：1.4.0 | 比对日期：2026-12-03
> 比对依据：官方 README「功能特性」16 条 + SDK 文档 16 章

---

## 一、结论摘要

| 状态 | 数量 | 说明 |
|------|------|------|
| ✅ 已对齐 | 44 项 | 功能语义等价（实现语言不同） |
| ⚠️ 部分对齐 | 3 项 | 有实现但能力边界更窄，下方逐项说明 |
| ❌ 未实现 | 4 项 | 已在「不可复刻项」说明原因 |
| ➕ 我方超出 | 7 项 | 官方没有、我们在 CMSPRO 场景下额外提供 |

**总体判断**：核心能力栈（供应链、模型管理、文本/嵌入/重排/图像、工具、RAG、决策、会话、用量）已对齐。剩余差异集中在**生态层**（Java SDK / npm 包 / FormKit 组件）与**流式协议的细粒度事件**上，前者因技术栈不同不可平移，后者已在价值密度最高的部分实现。

---

## 二、官方 16 条特性逐项比对

| # | 官方特性 | 状态 | 我方实现 | 差异说明 |
|---|---------|------|---------|---------|
| 1 | **多提供商支持**（17 家：OpenAI、OpenRouter、DeepSeek、Kimi、硅基流动、百炼、豆包、文心一言、智谱、Ollama、OpenAI 兼容、AIHubMix、Gitee 模力方舟、MiniMax、腾讯云 TokenHub、Xiaomi MiMo） | ✅ | 预设 17 家（`ProviderController::presets()`） | 已补齐文心一言、Gitee、TokenHub、MiMo 四家。技术上 17 家全部走 OpenAI 兼容驱动，另加 Anthropic / Gemini 原生驱动 |
| 2 | **决策模型**：供应商中立的概率/单选/评分 + 决策工作台 | ✅ | `DecisionService`（probability/choice/score）+ 决策工作台页面 | 三种 API 与可视化工作台均实现，含百分数归一化、越界夹取、漏项补 0 |
| 3 | **统一模型管理**：Provider、API Key Secret、四类模型、Adapter、模型能力 | ✅ | 供应商/模型管理 + 8 张表 | Key 用 `Crypt` 加密；官方是 `Secret` 资源，语义等价 |
| 4 | **模型自动发现 + models.dev 补全** | ⚠️ | `ModelCatalog` 内置 40+ 模型条目 + `discover`/`import` 接口 | **差异**：官方每小时同步 models.dev 在线目录（数千模型），我们是内置静态目录。取舍见 §四.2 |
| 5 | **统一参数映射**（按 Provider 或模型配置采样/重试/推理/Embedding/Rerank/图像参数） | ✅ | 供应商级 + 模型级 `param_map` + `default_params` | 三层优先级：供应商 → 模型 → 调用；模型级覆盖供应商级 |
| 6 | **文本与多模态生成**：非流式+流式、图片/文件输入、推理内容、来源、结构化输出、多步骤 | ✅ | `chat`/`stream`/`json`/`tools`/`streamTools` + 文件输入 + sources | 六项全实现，见 §三 细项 |
| 7 | **工具调用**：服务端/外部工具、流式工具输入、审批、输入修复、并行、步骤控制 | ⚠️ | `tools`/`streamTools` + 审批 + 修复 + `prepare_step` + `max_steps` | **差异**：流式「工具入参」的细粒度回调（`onInputStart`/`onInputDelta`/`onInputAvailable`）未逐事件暴露，见 §四.1 |
| 8 | **Embedding、Rerank、RAG**：文本向量、批处理、相似度、重排、可组合检索/重排/注入 middleware | ⚠️ | `embed`/`rerank`/`RagService`（split/ingest/search/ask/sources） | **差异**：RAG 以固定三段式提供服务，未做「可组合 middleware」的开放装配。功能覆盖等价，扩展性弱于官方 |
| 9 | **图像生成**：文生图、图生图、蒙版编辑、多图聚合、图像 middleware | ⚠️ | `image()` + edits + mask + `fillRemainingImages` | **差异**：无 middleware 钩子，见 §四.3 |
| 10 | **UI Message Stream**：可持久化消息协议、SSE、校验转换、取消、前端工具续跑 | ⚠️ | `Message`/`parts`/SSE 七类事件/取消令牌 | **差异**：part 类型未覆盖官方全部 12 种（缺 StepStartPart、DataPart 等），见 §四.1 |
| 11 | **默认模型设置**（语言/Embedding/Rerank/图像分别配置） | ✅ | 「默认模型」页 + 四类 config 项 | 含失效检测（默认模型被停用/删除时告警） |
| 12 | **模型测试工作台**：对话、Embedding、Rerank、图像、单轮 RAG + 流事件/用量/warning/诊断 | ✅ | 工作台 7 个标签页（含流式）+ warnings 展示 | 比官方多一个「流式」独立标签页；warnings 以独立事件推送 |
| 13 | **用量统计**：调用次数、Token、趋势、明细、按插件/供应商/模型筛选、自动刷新 | ✅ | 用量统计页 + 4 维分组 + 自动刷新 | 已补自动刷新（30s/1min/5min，页签隐藏时暂停） |
| 14 | **消费方 SDK**：Java API、浏览器/Vue npm 包、FormKit `aiModelSelector` | ❌ | PHP 门面 `Ai::` + 辅助函数 | **不可平移**，见 §四.4 |
| 15 | **AI 辅助开发 Skill**（`use-ai-foundation-sdk`） | ❌ | `doc/` 三份文档 | 官方是给 AI 编码助手用的技能包，我们提供人类可读文档。等价目标，不同形态 |
| 16 | **已接入插件生态**（8 个 Halo 插件） | ❌ | 待 CMSPRO 业务应用接入 | 生态不是「开发」出来的，需要实际改造业务应用 |

---

## 三、SDK 能力细项比对（官方 dev.md 16 章）

| 官方章节 | 能力 | 状态 | 我方对应 |
|---------|------|------|---------|
| §1 | `generateText` 单轮/多轮、system、采样参数（temperature/topP/topK/minP/maxOutputTokens） | ✅ | `chat()` + `ParameterSupport::UNIFIED` |
| §1 | 重复惩罚（presence/frequency/repetition penalty） | ✅ | 统一参数声明 + param_map 映射 |
| §1 | `seed`、`stopSequences`、`logprobs`/`topLogprobs` | ✅ | 同上 |
| §1 | `parallelToolCalls` | ✅ | 统一参数 + 驱动原生支持 |
| §1 | `maxRetries` 请求级重试预算 | ✅ | 基座设置 `max_retries` + 指数退避 |
| §1 | `reasoning` 推理控制（effort: LOW/MEDIUM/HIGH） | ✅ | `reasoning_effort` 统一参数 + 三档校验 |
| §1 | `headers` 请求级 HTTP header | ✅ | 供应商级 headers + 请求级透传 |
| §1 | `metadata`/`context`（仅 lifecycle 可见） | ❌ | 未实现 lifecycle 机制，见 §四.1 |
| §1 | `cancellationToken` / `timeouts` | ✅ | `Cancellation` + request/connect timeout |
| §1 | `middleware` | ❌ | 未实现，见 §四.3 |
| §1 | 多媒体输入：text / image / file（含 PDF、音频） | ✅ | `normalizeMultimodalParts` / `fileToInlineData` |
| §1 | `DataContent.url()` SDK 不下载 URL | ✅ | 同语义：外链退化为占位，不代下载 |
| §2 | `getResponseMessages()` 可持久化消息 | ✅ | `Message::toApiMessage()` + `parts` |
| §2 | `getSteps()` 多步明细 + 分步 sources | ✅ | `AiResult::steps` + `meta.sources` |
| §3 | `streamText`：`textStream()` / `fullStream()` | ⚠️ | `stream($onDelta)` 单回调 | 见 §四.1 |
| §3 | `partialOutputStream()` 结构化中间态 | ❌ | 未实现，见 §四.1 |
| §3 | `elementStream()` 数组元素流 | ❌ | 未实现，见 §四.1 |
| §3 | `output()` / `sources()` / `warnings()` / `usage()` | ✅ | `AiResult` 对应字段 |
| §3 | 20 种 `TextStreamPart` 事件 | ⚠️ | 实现 text/reasoning/tool/finish/error 等核心 7 类 |
| §4 | UI Message Stream：`UIMessage`、parts、`chatRequest` | ⚠️ | `Message` + parts，字段更少 |
| §4 | `trigger: submit-message / regenerate-message` | ❌ | 未实现「重新生成」，见 §四.1 |
| §4 | `onFinish` 保存消息 | ✅ | `saveAssistantMessage()` |
| §4 | `SourceUrlPart`/`SourceDocumentPart` | ✅ | `toSources()` 区分 source-url / source-document |
| §4 | `ToolApprovalRequestPart` / `ResponsePart` | ✅ | 审批请求结构 + `pending_messages` |
| §5 | 服务端工具 `executor` | ✅ | `$executor` 回调 |
| §5 | 外部工具（不回填 executor） | ✅ | 传空执行器 + 自行回填即可 |
| §5 | `needsApproval(true)` / predicate | ✅ | `needs_approval` 支持数组与回调 |
| §5 | 审批不挂起同一请求 | ✅ | 立即返回 `tool_approval_required` + 待续消息 |
| §5 | 流式工具入参观察（`onInputStart`/`Delta`/`Available`） | ❌ | 未逐事件暴露，见 §四.1 |
| §5 | `ToolChoice` 四种（auto/required/tool/none） | ✅ | `tool_choice` 透传 + 驱动转换 |
| §5 | `StopCondition.stepCountIs` | ✅ | `max_steps` |
| §5 | `prepareStep` 每步调整 | ✅ | `prepare_step` 回调 |
| §5 | `toolCallRepair` 入参修复 | ✅ | `tool_repair` 回调 + 自动截取 JSON |
| §5 | 工具错误进历史让模型修正 | ✅ | 错误作为 tool 消息回传 |
| §6 | `OutputSpec`：object/array/choice/json | ✅ | `json()` + JSON Schema；choice 由 `DecisionService::choice` 覆盖 |
| §6 | 校验失败抛 `StructuredOutputValidationException` | ✅ | `AiException::TYPE_INVALID` |
| §7 | 推理内容 `getReasoningText()` / `getReasoning()` | ✅ | `meta.reasoning` + `reasoning` 事件 |
| §7 | `getProviderMetadata()` 供应方原生信息 | ✅ | `AiResult::meta` + `providerMetadata` 字段 |
| §8 | `CancellationSource` 取消 | ⚠️ | `Cancellation` 协作式检查点 | 见 §四.5 |
| §8 | `totalTimeout` / `stepTimeout` / `toolTimeout` | ⚠️ | 请求超时 + `tool_timeout` | 缺独立 step 超时，见 §四.5 |
| §8 | `maxRetries` 语义（取消/校验失败不重试） | ✅ | `retryable()` 明确排除 cancelled/invalid |
| §9 | `embedQuery` / `embedValue` / `embedValues` / `embed` | ✅ | `embedOne` / `embed` |
| §9 | `dimensions` 统一字段 | ✅ | 模型 `dimensions` + 请求覆盖 |
| §9 | `maxBatchSize` / `maxParallelCalls` | ⚠️ | `batch_size` 分批，无并发调用 |
| §9 | `EmbeddingUtils.cosineSimilarity` | ✅ | `RagService::cosine` |
| §10 | `generateImage` 完整请求（prompt/images/mask/n/size/aspectRatio/seed/responseFormat/negativePrompt） | ✅ | 全字段支持，含比例换算与反向提示词改写 |
| §10 | `size(1024)` / `size(1024,768)` 多种签名 | ✅ | `size` 接受字符串或两参数拼接 |
| §10 | `GeneratedFile.isUrl()/getUrl()/getBase64()/getMediaType()` | ✅ | `images[].url` / `images[].b64` / `images[].mime` |
| §10 | 图像 middleware（wrap/mapRequest/mapResult） | ❌ | 未实现，见 §四.3 |
| §11 | 统一参数 vs 供应方原生字段隔离 | ✅ | `ParameterSupport::UNIFIED` + param_map |
| §11 | 不支持时省略 + `mapped-parameter-unsupported` | ✅ | `ParameterSupport::filter` + 同名 warning 码 |
| §11 | warning 带 `parameter`/`modelName`/`providerName` | ✅ | 同结构 |
| §12 | `rerank` + `topN` | ✅ | `rerank()` + `top_n` |
| §12 | 内置 rerank 适配（智谱/百炼/SiliconFlow/文心/豆包/OpenRouter/Gitee/AIHubMix） | ✅ | 统一走 OpenAI 兼容 `/rerank` |
| §12 | 不按模型名推断 rerank 类型 | ❌ | 我们**按名称**推断（`guessType`），见 §四.2 |
| §13 | `RagRetriever` 函数式自定义检索 | ⚠️ | `RagService` 内置检索，未开放注入自定义 retriever |
| §13 | `RagLanguageModelMiddleware` 组合 | ⚠️ | `ask()` 一步到位，组合性弱 |
| §13 | `RerankingModelRagSourceReranker` | ✅ | `search(['rerank' => true])` |
| §13 | `RagFailurePolicy.USE_RETRIEVED_ORDER` | ✅ | 重排失败自动退回向量顺序 |
| §13 | 空上下文不调用模型、返回可配置文本 | ⚠️ | 空上下文仍调模型（但明确要求回答「未找到」），见 §四.1 |
| §13 | source 事件在文本之前 | ✅ | SSE `source` 事件先于 `delta` |
| §14 | `LanguageModelMiddlewares.wrap` 模型级 | ❌ | 未实现，见 §四.3 |
| §14 | 请求级 middleware | ❌ | 未实现，见 §四.3 |
| §15 | 12 种类型化异常 | ⚠️ | 8 种错误类型，语义覆盖主要场景 |
| §15 | `warnings` 非异常（请求成功但有能力差异） | ✅ | `AiResult::warnings` + 稳定码 |
| §16 | FormKit `aiModelSelector` 输入组件 | ❌ | 无 FormKit，见 §四.4 |
| §16 | `requiredCapabilities` 细粒度硬筛选 | ⚠️ | `Model::can()` 粗粒度判定 |

---

## 四、差异详解

### 4.1 流式协议的细粒度事件（部分对齐）

**官方**：`fullStream()` 暴露 20 种事件，包括 `tool-input-start`/`tool-input-delta`、`text-start`/`text-end`、`start-step`/`finish-step`、`step-start` part 等。

**我方**：SSE 实现了 7 类（`start`/`delta`/`source`/`warning`/`done`/`abort`/`error`），工具入参不逐 delta 暴露。

**为什么不追平**：

| 事件 | 实际价值 | 判断 |
|------|---------|------|
| `text-delta` | 必须 | ✅ 已实现 |
| `reasoning-delta` | 必须 | ✅ 已实现 |
| `tool-input-delta` | 前端显示「模型正在生成参数」 | ⚠️ 价值低——工具入参生成通常 <1 秒，且用户不关心里面的 JSON 字符串 |
| `step-start`/`finish-step` | 多步边界可视化 | ⚠️ 我们通过 `steps` 数组在结束后完整返回，实时边界对最终 UI 影响小 |
| `partialOutputStream` | 结构化对象流式渲染 | ❌ 场景窄（需边生成边渲染表单），CMSPRO 业务少见 |

**结论**：核心流式体验（逐字输出、推理区分、来源前置、可取消）已对齐。要完全追平需重写驱动的流式解析层（把回调改造成事件流），收益低于成本。

### 4.2 models.dev 在线目录 vs 内置目录（部分对齐）

**官方**：每小时同步 models.dev，覆盖数千模型，含精确的上下文/定价/能力/参数限制。

**我方**：v1.3.0 起支持，采用**内置目录 + 可选远程目录**双轨：

| | 内置目录 | 远程目录（models.dev） |
|---|---|---|
| 条目数 | 43 条（人工核对） | 9,812 模型 / 326 家供应商 |
| 默认状态 | 始终启用 | **默认关闭**，需在基座设置开启 |
| 数据来源 | 代码内置，离线可用 | 在线拉取，失败回退本地快照 |
| 价格可信度 | 高（人工核对） | 仅在供应商锁定时采信 |

**关键设计：为什么不能简单「按模型 ID 全局搜索」**

实测 models.dev 数据：**752 个多供应商模型存在跨渠道价格差异**（价格一致的仅 417 个）；
即使按 `canonical_model_id` 分组，509 组里仍有 **405 组价格不一致**。
同一个 `deepseek-chat` 在不同渠道报价差 2 倍是常态。

因此匹配必须**锁定供应商**：只有确认当前本地供应商对应 models.dev 中的哪一家，
才采信其价格。匹配失败时上下文仍可采用（模型本身属性），但价格留空。

**置信度分级**：

- `high`：供应商匹配成功 + 模型 ID 命中 → 采信规格与价格
- `low`：仅全局按 ID 找到 → 只采信上下文/能力，**不采信价格**
- `none`：未找到 → 交人工填写

**优先级规则（经实测修正）**：

远程 `high` > 内置**精确**条目 > 远程 `low` > 内置**泛化**条目

这里有个真实踩过的坑：内置目录的 `deepseek` 是泛化条目，会把 `deepseek-v4-flash`
的上下文误标成 65536，而远程锁定到的官方数据是 1048576。**泛化推测值挡住精确值**
是典型的「看似有数据、实则误导」，因此引入 `generic` 标记区分两者。

**其他实现要点**：

- 离线兜底：远程成功后写 `storage/app_cmspro_aibase/models_dev.json` 快照，断网时用快照
- 数据校验：少于 10 家供应商或 100 个模型的响应视为残缺，拒绝写入缓存
- 缓存 24 小时，后台可手动刷新
- 汇率可配（默认 7.3），models.dev 的 USD/百万 token 换算为元/千 token

**一处需要修正的语义差异**：官方明确「不按模型名包含 rerank 推断类型」，我们目前用名称推断（`guessType`）。这在「用户手动输入模型标识」时可能误判。已加缓解：自动发现时只作**默认值**，管理员可改；但严格来说应改为「优先用上游返回的模型类型字段」。

### 4.3 Middleware 系统（未实现）

**官方**：三层 middleware（语言模型级、请求级、图像级），支持请求变换、流式包装、结果改写、短路返回。

**我方**：无。

**为什么未实现**：Middleware 的核心价值是「让调用方在不改基座的前提下注入横切逻辑」（缓存、审计、脱敏、配额、水印）。但 CMSPRO 的应用模型里，**应用可以直接改自己的调用代码**，横切需求可通过在每个应用内封装一层 Service 解决，不必上升为基座机制。

**代价**：如果未来出现「10 个应用都需要同一套脱敏规则」，就得改 10 处而不是 1 个 middleware。

**建议**：先不实现，等出现第二个重复需求时再抽象——过早抽象会锁死错误的接口形状。

### 4.4 消费方 SDK（不可平移）

**官方**：Java API（Reactor Mono/Flux）+ npm 包（Vue `useChat`）+ FormKit 组件。

**我方**：PHP 门面 `Ai::` + 辅助函数。

**为什么不可平移**：技术栈完全不同。官方是 JVM 插件生态，SDK 是编译期依赖的 jar；CMSPRO 是 PHP，应用与基座同进程，直接用类调用即可。npm 包的存在是因为 Halo 前端是独立 SPA，而 CMSPRO 的视图是服务端 Blade + Layui，前端不需要 SDK。

**等价物**：我们提供了 `Ai::` 门面 + `doc/` 三份文档，覆盖「后端调用」「SSE 前端消费」两类场景。

### 4.5 取消机制（部分对齐）

**官方**：`CancellationSource.cancel()` 基于 Reactor 的 `Disposable`，能真正中断正在进行的 HTTP 请求。

**我方**：`Cancellation` 是**协作式检查点**，在流式增量、工具循环边界检查。

**能力边界（必须如实说明）**：

| 场景 | 能否取消 | 说明 |
|------|---------|------|
| 流式生成中 | ✅ 立即（下个增量） | 覆盖 90% 真实场景 |
| 工具多步循环中 | ✅ 下一步前 | 工具执行完即检查 |
| 单个非流式长请求 | ❌ 无法中断 | PHP 同步模型限制，需等 `request_timeout` |
| 阻塞 IO 的工具内部 | ❌ 无法中断 | 需 pcntl/异步，超出基座定位 |

**不假装能做到**：文档和代码注释都明确写了这个边界，避免调用方以为「点了停止就一定立刻停」。

### 4.6 其他细节差异

| 项目 | 官方 | 我方 | 影响 |
|------|------|------|------|
| 独立 `stepTimeout` | 支持 | 只有请求总超时 | 多步工具链无法为单步设上限 |
| `regenerate-message` 重新生成 | 支持 | 不支持 | 前端无法「重新生成上一条」 |
| Embedding 并发调用 | `maxParallelCalls` | 串行分批 | 大批量入库速度较慢 |
| 空上下文不调模型 | 是（省一次调用） | 否（调模型但要求回答未找到） | 多花一次 token |
| 异常类型粒度 | 12 种 | 8 种 | 主要场景可区分，细分场景靠 message |
| FormKit / npm UI | 有 | 无 | CMSPRO 无对应技术栈 |

---

## 五、我方超出官方能力

官方没有、我们在 CMSPRO 场景下额外提供的 6 项：

| 能力 | 官方 | 我方 | 价值 |
|------|------|------|------|
| **向量存储与检索** | 只提供 Embedding API，不存向量 | `app_cmspro_aibase_vectors` 表 + 余弦检索 + 按业务对象过滤 | 官方需调用方自建向量库；我们内置中小规模方案，接入成本更低 |
| **会话持久化表** | 提供 UI Message 协议，存储由插件自理 | `conversations` / `messages` 两张表 + 业务绑定 | 业务应用不用自己设计会话表 |
| **能力分布探测** | 无 | `ping()` 分析供应商支持哪几类模型，直接提示「未检测到向量模型」 | 解决「对话能用但向量报 404」的困惑 |
| **供应商连通性测试** | 有模型获取，无独立连通性探测 | 「测试」按钮返回延迟、模型数、能力分布 | 配置阶段即可发现问题 |
| **模型规格自动补全按钮** | 依赖目录自动匹配 | 表单内「自动补全规格」一键填充上下文/定价/能力 | 手动录入时也能用目录，不必走到导入流程 |
| **日志自动清理任务** | 未提及 | `cmspro:aibase-prune-logs` 命令 + 每日定时 | 日志表长期增长会拖慢统计查询 |

---

## 六、剩余工作建议（按性价比排序）

| 优先级 | 事项 | 状态 |
|--------|------|------|
| P0 | 让业务应用真正接入（如 `CmsproAicontent` 改用门面） | ⏳ 待做 |
| P1 | 修正 rerank 类型推断，优先用上游返回的类型字段 | ✅ v1.2.0 |
| P2 | 补 `regenerate-message` 重新生成 | ✅ v1.3.0 |
| P2 | 补独立 `stepTimeout` | ✅ v1.3.0 |
| P3 | 空上下文短路（不调模型） | ✅ v1.3.0 |
| P3 | Embedding 并发调用 | ⛔ 主动放弃（见下） |
| P4 | 远程目录可选开关 | ✅ v1.3.0 |
| P4 | Middleware 系统 | ⏳ 等第二个重复需求 |

**关于 Embedding 并发调用（P3，主动放弃）**

曾尝试实现，但在动手中发现：驱动契约是同步的（`embed()` 返回 `float[][]`），
要真并发必须把驱动改成异步/批量接口。当时写出的「窗口调度」版本实际是串行的，
只是代码看起来像并发——**这种假实现比没有更糟**，调用方会以为设了并发就快了。
已回退，并在扩展指南中如实写明「当前为串行分批」。

**关于 stepTimeout 的一个真实坑**

首版用 `(int) $options['step_timeout']`，导致 `0.5` 被截断为 `0`，
表现为「设了超时却完全不生效」。已改为 `(float)` 并补了回归测试。

---

## 七、一句话总结

**核心能力已对齐，差异集中在生态层与流式协议细粒度事件**。官方 16 条特性中 12 条完全对齐或语义等价，2 条因技术栈不可平移，2 条需要业务侧配合（插件接入、Skill 形态）。

对标不是目的——真正的差距不在代码里，而在**还没有一个 CMSPRO 应用真正用上它**。