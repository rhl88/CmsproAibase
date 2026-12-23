# AI基座 · 特性清单

> 版本：1.4.21 | 更新日期：2026-12-23
> 应用版本：1.4.21 | 应用 ID：`cmspro.aibase`

> 本文档系统整理 AI基座应用对 CMSPRO v5 应用框架特性的使用情况与自身能力实现位置，作为后续开发与二次开发的官方参考。

---

## 一、应用体系架构

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 目录隔离 | 应用代码统一存放在 `app/Apps/CmsproAibase/` 下 | `app/Apps/CmsproAibase/` |
| 2 | 命名空间隔离 | 命名空间为 `App\Apps\CmsproAibase` | `App\Apps\CmsproAibase\*` |
| 3 | 数据库隔离 | 表统一以 `app_cmspro_aibase_` 为前缀 | `Migrations/*.php` |
| 4 | 视图隔离 | 视图命名空间为 `cmspro.aibase::` | `Views/Admin/*` |
| 5 | 配置隔离 | 配置项 code 前缀为 `app_cmspro_aibase_` | `Config/aibase.php` / `config_items` |
| 6 | manifest.json | 应用元数据唯一声明源 | `manifest.json` |

## 二、终端覆盖

| # | 终端 | 是否实现 | 说明 |
|---|------|---------|------|
| 7 | 后台管理端（admin） | ✅ | 10 个管理页面，中间件 `['web','auth:admin']` |
| 8 | 用户中心端（user） | ➖ | 不适用。基座是管理员维护的能力层，用户端通过其他业务应用间接使用 |
| 9 | 前端展示端（home） | ➖ | 不适用。基座不面向访客提供页面 |
| 10 | 对外 API | ✅ | 可选开启：`/api/aibase/v1`（PHP 直连）+ `/api/aibase/internal`（Go 通道决策/回调）。OpenAI 兼容，鉴权用全局 API 密钥（留空则不鉴权，仅限内网）。开关关闭时统一 404 | `Routes/public_api.php` / `Controllers/Api/*` |

> **设计说明**：本应用与 `CmsproAiproxy`（AI聚合代理）定位不同。聚合代理对外提供 HTTP 协议转发（OpenAI / Anthropic / Gemini 三种入站协议），面向外部客户端；AI基座对内提供 PHP 编程调用，面向 CMSPRO 内部应用。两者互不依赖，可同时安装。

## 三、路由系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 11 | 后台页面路由 | 前缀 `admin/cmspro/aibase`，15 条页面路由（含多KEY与策略弹窗页） | `Routes/admin.php` |
| 12 | 后台 API 路由 | 同前缀 + `/api`，52 条 JSON 接口 | `Routes/admin_api.php` |
| 13 | 路由命名 | 页面组 `cmspro.aibase.admin.*`，接口组 `cmspro.aibase.api.*`，每条路由独立命名 | 两个路由文件 |
| 14 | 路由参数处理 | 所有 `{id}` 参数不用 `int` 类型提示，在方法内显式转换 | 各控制器 |

## 四、数据层

### 4.1 数据表

| 表名 | 用途 | 关键字段 |
|------|------|---------|
| `app_cmspro_aibase_providers` | 供应商（接入配置） | `driver`、`base_url`、`api_key`（加密）、`headers`、`options` |
| `app_cmspro_aibase_models` | 模型条目 | `provider_id`、`model_key`、`type`、`abilities`、`params`、`param_map`、`pricing` |
| `app_cmspro_aibase_logs` | 调用日志 | `consumer`、`scene`、`operation`、`usage` 三列、`cost`、`error_type` |
| `app_cmspro_aibase_conversations` | 会话 | `biz_type`、`biz_id`、`user_id`、`message_count` |
| `app_cmspro_aibase_messages` | 会话消息 | `role`、`content`、`parts`、`tool_calls`、`usage` |
| `app_cmspro_aibase_vectors` | RAG 向量片段 | `collection`、`document_key`、`embedding`、`metadata` |

### 4.2 模型

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 15 | 时间字段命名 | 统一 `create_time` / `update_time` | 各模型 `CREATED_AT` / `UPDATED_AT` 常量 |
| 16 | 日期序列化 | 继承 `BaseModel`，输出 `Y-m-d H:i:s` | `Models/*.php` |
| 17 | 敏感字段加密 | 供应商 API Key 用 `Crypt::encryptString` 加密，读取自动解密 | `Models/Provider.php` |
| 18 | 字段类型转换 | JSON 字段统一 `'array'` 转换，整型显式 cast | 各模型 `$casts` |
| 19 | 密钥显隐策略 | 列表页脱敏（`api_key_masked` 返回 `sk-x****xxxx`，防肩窥）；编辑表单明文（详情接口返回 `api_key` 完整值，便于核对与复制，脱敏值复制出来不可用）。两者受同一权限码 `cmspro.aibase.provider.manage` 保护 | `Models/Provider.php` / `ProviderController::show()` / `providers/form.blade.php` |
| 20 | 能力判定方法 | `Model::can()` 按 abilities 判定，未声明时按类型给保守默认值 | `Models/Model.php` |
| 23 | 多 KEY 池 | `providers.multi_key` 开关 + 独立密钥表，单 KEY 走 `providers.api_key`、多 KEY 走 `provider_keys`，互斥且存量数据零迁移 | `Models/ProviderKey.php` / `Models/Provider.php` |
| 24 | 密钥加密 | 密钥池中的每把密钥独立 `Crypt::encryptString` 加密，解密失败返回空串而非抛异常 | `Models/ProviderKey.php` |
| 25 | 调度策略 | 三种算法（加权轮询 / 加权随机 / 优先级故障转移）+ 出错切换 + 冷却秒数，供应商用 `key_policy_id` 引用 | `Models/Policy.php` / `Services/KeyScheduler.php` |
| 26 | 故障隔离 | 仅鉴权（401/403）与限流（429）判定为「密钥级故障」并冷却该密钥；网络/超时/5xx 视为上游整体故障，不冷却不切换 | `Services/KeyScheduler::markFailed()` |
| 27 | 密钥轮换 | 驱动层 `sendWithRetry` 双层循环：外层换密钥、内层退避重试；密钥统一从 `apiKeyFor()` 取，四个驱动的鉴权头自动继承多 KEY 能力 | `Adapters/AbstractDriver.php` |
| 116 | 行内对话测试 | 模型列表操作列「测试」直接发起 SSE 流式对话，锁定当前行模型、支持多轮 messages、失败带原始错误；仅语言模型可用，其他类型在控制器前置拦截 | `ModelController::testChat()` / `models/index.blade.php` |
| 117 | 流式响应测试 | StreamedResponse 的懒执行特性要求测试必须消费响应体才能断言上游请求；输出缓冲清理在 `runningUnitTests()` 下跳过，避免破坏 PHPUnit 自身的缓冲捕获 | `Tests/Feature/ModelTestChatTest.php` |
| 118 | 对外 API 通道 | PHP 直连（`/api/aibase/v1`）与 Go 通道（`/open/llm/aibase/v1`）两条入口，共用同一套模型解析、密钥调度与日志；Go 通道由本地服务应用承接 SSE，不占 php-cgi worker | `Services/OpenAIApiService.php` / `Controllers/Api/*` |
| 119 | 内部决策接口 | Go 转发前向 `/api/aibase/internal/dispatch` 询问上游地址/鉴权头/改写后的请求体，流结束回调 `log-callback` 落用量；租约用 cache pull 原子消费，防重放 | `Controllers/Api/InternalController.php` |
| 120 | API 密钥保护 | 全局密钥加密落库（`Crypt`），`hash_equals` 比较防计时攻击；编辑表单**明文回显**（需可核对与复制），留空保存=不修改、清空走独立接口；敏感项加解密统一由 `SettingService::write()` 的 `ENCRYPTED_CODES` 白名单承担 | `SettingService::apiKey()` / `SettingController` |

### 4.3 迁移

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 21 | 迁移幂等 | `up()` 用 `Schema::hasTable()` 前置检查 | 11 个迁移文件 |
| 22 | 表与字段备注 | 全部字段带 `->comment()`，表带 `COMMENT` | 11 个迁移文件 |
| 23 | 驱动兼容 | 表备注仅 MySQL 执行，SQLite 测试库跳过 | `DB::getDriverName() === 'mysql'` |
| 24 | 回滚完整 | `down()` 用 `dropIfExists()` | 11 个迁移文件 |

## 五、核心能力层

| # | 能力 | 说明 | 实现位置 |
|---|------|------|---------|
| 25 | 统一门面 | `Ai::for('app')->chat()/stream()/json()/tools()/embed()/rerank()/image()` | `Support/Ai.php` |
| 26 | 辅助函数 | `cmspro_ai()`、`cmspro_ai_available()`、`cmspro_ai_reason()` | `helpers.php` |
| 27 | 模型路由 | 四级优先级：显式 ID → 模型标识 → 类型默认 → 首个可用 | `Services/ModelResolver.php` |
| 28 | 协议驱动 | OpenAI 兼容、Anthropic、Gemini、Ollama 四类内置 | `Adapters/*.php` |
| 29 | 驱动可扩展 | `DriverRegistry::register()` 注入自定义驱动 | `Adapters/DriverRegistry.php` |
| 30 | 自动重试 | 仅对超时 / 5xx / 429 重试，指数退避 | `Adapters/AbstractDriver.php` |
| 31 | 错误分类 | 7 类错误类型 + 友好提示 + 可重试判定 | `Support/AiException.php` |
| 32 | 用量归一化 | 三套上游字段（prompt/completion、input/output、promptTokenCount）统一 | `Support/Usage.php` |
| 33 | 费用估算 | 按模型 `pricing` 计算，支持每千 token 单价 | `Support/Usage.php` / 各驱动 |
| 34 | 参数映射 | 模型级 `param_map` 支持非标准字段改名 | `Adapters/AbstractDriver::mapParams()` |
| 34a | 供应商级参数映射 | 供应商维度配置，对该供应商下所有模型生效；模型级优先级更高 | `AbstractDriver::mapParams()` |
| 34b | 供应商级默认参数 | `default_params` 三层优先级：供应商 → 模型 → 调用 | `AbstractDriver::mapParams()` |
| 35 | 能力裁剪 | 模型未声明 tools/vision 时自动剔除相关参数 | `Adapters/OpenAiDriver::buildPayload()` |
| 36 | 多模态压平 | 无视觉能力的模型收到图片时转为 `[图片]` 占位文本 | `Adapters/OpenAiDriver::flattenMultimodal()` |
| 36a | 文件输入 | 支持 PDF / 文档等，OpenAI 转 `file_data`，Gemini 转 `inlineData` | `normalizeFilePart()` / `fileToInlineData()` |
| 36b | 统一参数集 | 22 个统一参数（采样/惩罚/确定性/概率/推理强度），禁止直传原生字段 | `Support/ParameterSupport.php` |
| 36c | 参数不支持声明 | 模型声明不支持的参数被省略并产生稳定 warning 码 | `ParameterSupport::filter()` |
| 36d | 输出上限校验 | 超过模型上限时截断并告警，未设置时不自动填充 | `ParameterSupport::clampOutputTokens()` |
| 36e | capability 降级告警 | 工具/视觉能力缺失时移除参数并告知调用方 | `OpenAiDriver::buildPayload()` |

## 六、能力清单

| # | 能力 | 方法 | 说明 |
|---|------|------|------|
| 37 | 文本生成 | `chat()` | 单次对话，支持 system / temperature / max_tokens |
| 38 | 流式生成 | `stream()` | 增量回调，SSE 直出 |
| 39 | 结构化输出 | `json()` | 支持 JSON Schema；解析容错（栅栏剥离、截取花括号） |
| 40 | 工具调用 | `tools()` | 自动多步循环、并行工具、工具异常回传、步数上限 |
| 40a | 流式工具调用 | `streamTools()` | 每轮流式输出正文，工具事件回调可展示执行进度 |
| 40b | 工具审批 | `needs_approval`（数组或回调） | 命中时产出审批请求 + 待续消息，不挂起同一请求 |
| 40c | 工具入参修复 | `tool_repair` 回调 | 解析失败时修复并重校验，最多一次 |
| 40d | 每步钩子 | `prepare_step` 回调 | 每步前调整工具、消息或采样参数 |
| 40e | 工具超时 | `tool_timeout` | 超时给出明确错误而非拖到网关超时 |
| 41 | 文本向量化 | `embed()` | 自动分批、按 index 对齐 |
| 42 | 单条向量化 | `embedOne()` | 便捷方法 |
| 43 | 重排 | `rerank()` | 按得分降序返回 index + score |
| 44 | 图像生成 | `image()` | 支持 url 与 b64 两种返回 |
| 44a | 图生图 / 蒙版编辑 | `image()` 传 image/images/mask | 自动改走 `/images/edits` multipart 接口 |
| 45 | 模型发现 | `listProviderModels()` | 拉取供应商可用模型列表 |
| 45a | 模型能力目录 | `ModelCatalog` | 内置 40+ 主流模型规格，导入时自动补全上下文/定价/能力 |
| 45c | 远程目录 | `RemoteCatalog` | models.dev 可选接入（默认关闭），9800+ 模型；供应商锁定 + 置信度分级 |
| 45b | 能力分布探测 | `ping()` | 按模型名分析供应商支持哪些能力类型，缺项直接提示 |
| 46 | 连通性探测 | `ping()` | 返回延迟、模型数与能力分布 |
| 47 | 能力探测 | `isAvailable()` / `unavailableReason()` | 供调用方做降级判断 |
| 47a | 请求取消 | `Cancellation` 令牌 | 流式增量与工具循环检查点协作式取消 |
| 47b | 来源引用 | `RagService::toSources()` | 区分 source-url / source-document，默认不带正文 |

## 七、RAG 检索增强

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 48 | 智能切分 | 按段落累积，超长段落按句末标点再切，支持重叠 | `Services/RagService::split()` |
| 49 | 批量入库 | 切分 + 向量化 + 写表，同文档重复入库自动覆盖 | `Services/RagService::ingest()` |
| 50 | 向量检索 | 余弦相似度，支持集合 / 应用 / 业务对象过滤 | `Services/RagService::search()` |
| 51 | 重排精排 | 可选，重排模型不可用时自动降级为向量排序 | `Services/RagService::rerankResults()` |
| 52 | 上下文注入 | 按字符上限拼接片段，带编号与标题 | `Services/RagService::buildContext()` |
| 53 | 一步问答 | 检索 + 注入 + 生成，检索为空时明确告知模型不要编造 | `Services/RagService::ask()` |
| 53a | 空上下文短路 | 检索为空直接返回，不消耗 token；可关闭 | `RagService::ask()` |
| 54 | 清理能力 | 按文档键 / 业务对象删除片段 | `forget()` / `forgetBiz()` |

## 八、决策能力

| # | 能力 | 说明 | 实现位置 |
|---|------|------|---------|
| 55 | 概率判断 | 返回 0~1 概率与理由，兼容百分数、小数溢出、字段改名 | `Services/DecisionService::probability()` |
| 56 | 单选 | 返回索引、选中内容、置信度，越界兜底、支持原文匹配 | `Services/DecisionService::choice()` |
| 57 | 批量打分 | 按标准打分排序，模型漏项补 0 保证条数一致 | `Services/DecisionService::score()` |

## 九、会话能力

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 58 | 会话持久化 | 消息落库，自动维护顺序号、条数、累计 token | `Models/Conversation::appendMessage()` |
| 58a | 重新生成 | `regenerate()` 删除末尾回答并基于原提问重生成 | `Services/ConversationService.php` |
| 58b | 权限校验 | 8 个权限码落到控制器入口，超管自动放行 | `Controllers/Admin/BaseController.php` |
| 58c | 权限上下文 | 页面注入权限列表，按钮按 `data-permission` 隐藏 | `Views/Admin/partials/permission-script.blade.php` |
| 58d | 强制 JSON | API 组挂载中间件，校验失败返回 422 而非 302 | `Http/Middleware/ForceJsonResponse.php` |
| 58e | 配置三向同步 | 升级时新增配置项、保留用户值、清理残留项 | `Install::seedDefaultConfigs()` |
| 59 | 业务绑定 | `biz_type` + `biz_id` 把会话挂到业务实体 | `Services/ConversationService::findOrCreateForBiz()` |
| 60 | 上下文裁剪 | 只带最近 40 条历史，防止上下文与费用失控 | `Services/ConversationService::buildMessages()` |
| 61 | SSE 流式响应 | `event: start/delta/done/error` 四类事件 | `Services/ConversationService::streamResponse()` |
| 62 | 失败留痕 | 生成失败也写一条失败消息，如实反映历史 | `streamResponse()` catch 分支 |

## 十、观测能力

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 63 | 全量日志 | 成功与失败均记录，含耗时、尝试次数、HTTP 状态 | `Services/UsageLogger.php` |
| 64 | 调用方自动识别 | 未指定 consumer 时从调用栈推断所属应用目录名 | `AiManager::detectConsumer()` |
| 65 | 用量统计 | 调用次数、token、费用、成功率、平均耗时 | `Controllers/Admin/UsageController.php` |
| 115 | 远程目录更新进度 | 手动更新改为阶段式进度（准备 2% → 下载 78% → 校验 8% → 快照 6% → 索引 6%），下载阶段用 cURL `CURLOPT_PROGRESSFUNCTION` 上报真实已收字节数与百分比，前端弹层进度条每 500ms 轮询。**未做 Range 断点续传**：实测 models.dev 响应无 `Accept-Ranges`/`Content-Length`（Cloudflare 代理且压缩），Range 请求返回 200 全量而非 206，setup.php 的分片方案在此不适用。含连点保护（40009）与 3 分钟超时自愈 | `Services/CatalogProgress.php` / `RemoteCatalog::downloadWithProgress()` / `Views/Admin/settings/index.blade.php` |
| 114 | 远程目录状态三态 | 设置页区分「已加载（真实统计）/ 快照存在但索引失效（stale）/ 尚未下载」；任何已启用状态都常驻「手动更新」入口。此前后端把「缓存丢失但有快照」也报成 loaded=true，前端显示「已加载 0 家供应商 / 0 个模型（6556 KB）」——6.5MB 数据在磁盘上却统计为 0，且因走的是「已加载」分支而没有刷新按钮 | `Services/RemoteCatalog::stats()` / `Views/Admin/settings/index.blade.php` |
| 113 | 获取模型并回填 | 模型表单「模型标识」右侧新增「获取模型」按钮：按当前所选供应商调用 discover 接口拉取真实模型列表，弹层支持搜索过滤，点选即回填标识/名称/类型/上下文/价格。与「自动补全规格」分工——前者从上游拉真实清单（联表核对标识时最有用），后者对已有标识补规格；两者都不直接入库，仍需管理员确认保存 | `Views/Admin/models/form.blade.php` |
| 111 | 表单页 Tab 分组 | 供应商表单（基础信息/高级选项 2 Tab）、模型表单（基本信息/能力标记/参数规格/其他 4 Tab）、默认模型页（语言/向量/重排/图像 4 个模型类型 Tab）按分组展示，替代长表单单页滚动；默认模型页切换 Tab 时重渲染 select（隐藏 Tab 中下拉宽度会算成 0） | `Views/Admin/providers/form.blade.php` / `models/form.blade.php` / `defaults/index.blade.php` |
| 112 | 表单标签不折行 | `layui-form-label` 宽 80px（内容区仅 50px）放不下 4 个汉字（约 56px），表现为标签折行或文字压到输入框；统一放宽到 100px + `white-space: nowrap`，`layui-input-block` 左边距同步 130px | 同上三个视图 |
| 66 | 多维分组 | 按调用方 / 供应商 / 模型 / 操作分组 | `UsageController::breakdown()` |
| 67 | 每日趋势 | 按日聚合，前端 Canvas 手绘折线图 | `Views/Admin/usage/index.blade.php` |
| 68 | 日志自动清理 | 定时任务每日 03:20 清理过期日志，支持命令手动执行 | `ServiceProvider::registerSchedules()` |
| 69 | 请求内容可选记录 | 默认关闭，开启后记录提示词与响应正文 | `SettingService::recordPayload()` |

## 十一、配置系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 70 | 配置组声明 | `settings` 配置组，10 个配置项 | `manifest.json` |
| 71 | 配置读取 | `SettingService` 三级缓存（请求内 → Cache → 表 → 兜底） | `Services/SettingService.php` |
| 72 | 类型化读取 | `bool()` / `int()` 带范围夹取防呆 | `SettingService` |
| 73 | 保存白名单 | API 只接受 6 个允许的键 | `SettingController::ALLOWED_KEYS` |
| 74 | 默认模型可视化 | 独立页面，动态读取模型列表（静态 options 无法表达） | `Views/Admin/defaults/index.blade.php` |

## 十二、权限系统

| # | 权限码 | 名称 |
|---|--------|------|
| 75 | `cmspro.aibase.manage` | AI基座管理 |
| 76 | `cmspro.aibase.provider.manage` | 管理供应商 |
| 77 | `cmspro.aibase.model.manage` | 管理模型 |
| 78 | `cmspro.aibase.default.manage` | 管理默认模型 |
| 79 | `cmspro.aibase.workbench.use` | 使用测试工作台 |
| 80 | `cmspro.aibase.usage.view` | 查看用量统计 |
| 81 | `cmspro.aibase.log.view` | 查看调用日志 |
| 82 | `cmspro.aibase.settings.manage` | 管理基座设置 |

## 十三、菜单系统

| # | 特性 | 说明 |
|---|------|------|
| 83 | 独立顶级菜单 | 菜单 code `admin_cmspro_aibase`，order 89 |
| 84 | 目录无 path | 含 children 的目录不声明 `path`（遵循规范第 24 条） |
| 85 | 子菜单唯一 code | 10 个子菜单各自独立 code，无重复 |
| 86 | 全部声明 code | 所有菜单项均带 `code`，后续版本不修改 |

## 十四、安装/卸载/升级

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 87 | 安装迁移兜底 | `install()` 逐文件执行迁移并登记 migrations 表 | `Install::runMigrations()` |
| 88 | 卸载回滚兜底 | `uninstall()` 逆序直调 `down()` 并删除 migrations 记录 | `Install::rollbackMigrations()` |
| 89 | 缓存清理 | 安装/卸载/升级后清理设置缓存 | `Install.php` |
| 90 | 升级兼容 | `upgrade()` 补跑增量迁移 | `Install::upgrade()` |

## 十五、视图规范

| # | 特性 | 说明 |
|---|------|------|
| 91 | 完整 HTML 结构 | 列表页与表单页均含完整 `<html>/<head>/<body>` |
| 92 | 公共资源引用 | pear.css、font-awesome、admin.css、variables.css、reset.css |
| 93 | 搜索区平铺 | `layui-inline > layui-input-inline > 控件`，无 `layui-form-label` |
| 94 | 日期区间单框 | 用量与日志页用 `laydate.render({range:'~'})` |
| 95 | 表单固定底栏 | `calc(100vh - 52px)` 内容区 + 52px 固定按钮栏 |
| 96 | 弹窗打开 | 所有表单用 `layer.open(type:2, area:['96%','96%'])` |
| 97 | @verbatim 包裹 | 所有 Layui 模板 `{{# }}` 均在 `@verbatim` 内 |
| 98 | 行内无感知更新 | 状态开关用 `table.updateRow`，失败回滚开关 |
| 99 | 目录命名 | `Admin/` 下按功能模块小写复数：`providers/`、`models/`、`settings/` 等 |

## 十六、测试

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 100 | 测试落点 | 全部在 `Tests/` 下，命名空间 `App\Apps\CmsproAibase\Tests` | `Tests/` |
| 101 | 测试基类 | 自动补建系统表、执行真实迁移、清理跨用例状态 | `Tests/AibaseTestCase.php` |
| 102 | 单元测试 | 模型解析（13）、协议转换（47）、RAG（27）、能力目录（19）、参数支持（11）、远程目录（19） | `Tests/Unit/` |
| 103 | 功能测试 | 调用链（56）、后台接口（27）、API 契约与权限（25）、视图渲染与结构（4） | `Tests/Feature/` |
| 104 | 网络打桩 | Guzzle MockHandler 替换真实请求，复用同一队列以验证重试；支持 SSE 分片响应 | `Tests/Feature/AiManagerTest.php` |
| 105 | 测试规模 | 248 个用例、663 个断言，全部通过 | - |

## 十七、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.4.21 | 2026-12-23 | 修复向量检索内存占用：`RagService::search()` 改为按 id 分块扫描向量并仅保留高分候选，避免大集合对话检索出现 `Allowed memory size exhausted` |
| 1.4.12 | 2026-12-06 | 后台表单按 UI 一致性规范统一：① 供应商、模型、密钥池、基座设置四个表单补白色容器修复弹窗灰底，底部按钮栏恢复 52px 垂直居中；② 灰色说明文字迁移为 label 问号悬停提示（合计 30 余处），带外链或动态状态的说明块原位保留；③ 必填字段补 `required-mark` 星号，5 字标签收敛为 4 字（附加请求头→请求头、参数名映射→参数映射、支持的能力→支持能力）；④ 单位后缀（token、元/千 token）保留在输入框右侧；⑤ 模型新增/编辑弹层由 96%×96% 改为固定 680×550 |
| 1.4.11 | 2026-12-04 | 验收整改：① 全网收紧权限与参数契约（`logCollect` 去掉多余 int 类型提示，避免隐式 500）；② 供应商列表 `has_key` 改为基于已聚合的密钥统计计算，消除逐行查库的 N+1；③ 设置页密钥改为**明文回显**（编辑表单需可核对与复制，留空保存仍表示不修改、清空走独立接口），敏感项统一由 `SettingService::write()` 按 `ENCRYPTED_CODES` 白名单加解密；④ 对外 API 增加 `throttle:cmspro_aibase_api` 限流（300 次/分钟/IP）；⑤ 新增迁移 `000011` 为 logs 补 `update_time`、conversations/vectors 补 `status`（幂等）；⑥ 卸载不再 `Cache::flush()` 清空全局缓存；⑦ 无权限页 `⚠` emoji 换 FontAwesome 图标；⑧ 视图按 UI 规范收敛：去掉 `.layui-form-label` 宽度与 `.layui-input-block` 左边距覆盖、`transition: all` 改显式属性、色值收敛到色板、10 处 `layer.open` 补齐 `shade/shadeClose/closeBtn`；⑨ 模型列表工具栏在「从供应商自动发现」右侧新增「批量删除」，配合首列复选框多选删除，批次含默认模型时整批拒绝并列出名称 |
| 1.0.0 | 2026-12-03 | 初始版本：供应商与模型管理、四类协议驱动、七类 AI 能力、RAG、决策、会话、用量统计、后台管理界面 |
| 1.1.0 | 2026-12-03 | 补齐对标能力：流式工具调用、文件输入、图像编辑/蒙版、供应商级参数映射与默认参数、模型能力目录自动补全、决策工作台；修复上游非 JSON 响应的错误信息提取 |
| 1.2.0 | 2026-12-03 | 对标 halo plugin-ai-foundation 全量核查：补齐 4 家提供商预设、统一参数与 warnings 机制、工具审批/入参修复/每步钩子/工具超时、请求取消、RAG 来源引用、图像比例与反向提示词、多图聚合、工作台流式标签页、用量自动刷新；修正 rerank 类型推断优先用上游声明；输出《对标差异报告》 |
| 1.3.0 | 2026-12-03 | 新增 models.dev 远程目录（可选开关、供应商锁定、置信度分级、离线快照）；补 `regenerate()`、`step_timeout`、RAG 空上下文短路；修复 step_timeout 整数转换丢失小数秒 |
| 1.4.10 | 2026-12-03 | ① 模型测试覆盖全部四种类型：原「测试」只支持语言模型，现按类型分派到对话（SSE 流式）/向量（维度+余弦相似度）/重排（按得分降序）/图像（出图并渲染）；类型不匹配前后端双重拦截。② 新增「API 服务」开关与对外 OpenAI 兼容入口：`/api/aibase/v1`（PHP 直连）+ `/api/aibase/internal`（Go 通道决策/回调），支持 Go 通道接入卡片（检测本地服务安装与运行状态，未安装时引导去应用市场）；全局 API 密钥加密存储、脱敏回显，留空=不修改、清空走独立接口。补 ModelCapabilityTestTest 14、OpenAIApiTest 23 |
| 1.4.6 | 2026-12-03 | 模型列表操作列新增「测试」按钮：点击直接弹层对话，不必跳转测试工作台再手选模型。支持多轮上下文（messages 数组按序透传）、SSE 流式输出、结束显示 token 用量与耗时、失败附原始错误；非语言模型在前端与后端双重拦截，避免向 /embeddings 之类的端点发对话请求。测试调用写入调用日志（consumer=model.test）。补 ModelTestChatTest 11 用例 |
| 1.4.5 | 2026-12-03 | 修复默认模型页 Tab 点击不切换：Layui 只取 `.layui-tab-content` 的直接子 `.layui-tab-item`，原实现多包了一层 `#typeBlocks`，改为把 id 直接挂到 tab-content 上；同时保留保存后重新渲染时的当前 Tab 索引。同版本新增供应商多 KEY 池与调度策略：① 供应商表单密钥右侧加「多KEY」开关，开启后单密钥输入框只读、展开密钥池入口与策略下拉；② 列表密钥列加 KEY 按钮（显示可用/总数），搜索行最右侧加策略管理；③ 密钥池支持名称/权重/状态、冷却与解冻；④ 三种算法（加权轮询/加权随机/优先级故障转移）+ 出错切换 + 冷却，仅鉴权与限流冷却密钥、网络与 5xx 不切换；⑤ 驱动层统一从 `apiKeyFor()` 取密钥，四个驱动自动继承。补 KeySchedulerTest 19、MultiKeyDispatchTest 7、ProviderKeyApiTest 17 |
| 1.4.4 | 2026-12-03 | 远程目录「手动更新」加实时进度，现拆为 5 个阶段（下载 78% 权重），下载用 cURL 进度回调上报真实字节数与百分比（限流 256KB/次，避免写爆缓存）；前端弹层进度条 500ms 轮询 + 连点保护 + 超时自愈。已确认源站不支持 Range，故未采用 setup.php 的分片断点续传，设计理由写入代码注释。补 CatalogProgressTest 8 用例 + 接口 3 用例 |
| 1.4.3 | 2026-12-03 | 修复远程目录「已加载 0 家供应商」：根因是缓存过期后 `meta()` 退化为占位信息（数字全 0、stale=true），而 `stats()` 只判断 meta 是否存在就置 `loaded=true`；改为 `loaded = meta 存在 && !stale` 并新增 `stale` 字段，前端据此显示「快照存在但索引失效」并常驻「手动更新」入口（此前该入口只在未加载时出现，最需要刷新的状态反而没有按钮）；补 3 条用例 |
| 1.4.2 | 2026-12-03 | 模型表单新增「获取模型」：按所选供应商拉取上游真实模型列表（复用 providers/{id}/discover），弹层搜索过滤后点选回填标识、名称、类型、上下文与价格；回填策略上只填可靠字段（名称仅在为空时填、类型仅在上游明确声明时覆盖、调优参数不动），避免覆盖管理员已有配置；补 FormViewTest 4 用例（按钮位置、弹层与回填逻辑存在、接口字段完整、权限拦截） |
| 1.4.1 | 2026-12-03 | 表单体验修复：① 供应商/模型表单按分组改 Tab 展示（2/4 个 Tab），默认模型页按 4 个模型类型改 Tab；② 修标签折行——layui 默认 label 宽 80px 放不下 4 个汉字，放宽 100px + nowrap 并同步 input-block 左边距；③ 修密钥回显失效：前端判断 `d.has_key` 而后端返回 `api_key_set`，字段名错配导致密钥永不回填，改为 `d.api_key_set`；补 FormViewTest 9 用例锁定 Tab 结构、标签宽度、密钥字段名一致性 |
| 1.4.0 | 2026-12-03 | 验收整改：权限体系落地（严重）、API 强制 JSON 修复 302（严重）、补普通 post 回归测试（严重）、配置三向同步、设置页 Tab 与固定底栏、401 处理、分页参数统一 | 1.4.8 | 2026-12-03 | ① 密钥池列表改为**明文展示**（长密钥自动换行完整可见），该页用途即核对与排障；② 修复策略弹层：原先把 overflowY 加在 layero 上，整层（含标题栏与关闭按钮）一起滚动，现改为弹层固定高度 + 表单三段式布局（字段区滚动、保存栏固定底部），关闭按钮始终可见；③ 设置页「PHP 接入地址 / Go 接入地址」改为「PHP 地址 / GO 地址」；④ 修复 Install::seedDefaultConfigs 漏写 `code` 字段导致新增配置项永远播种失败（被 catch 静默吞掉），配置项标题改短以符合系统设置页标签宽度约束。补 ConfigSeedTest 3 用例 |
|