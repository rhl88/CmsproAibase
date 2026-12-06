# AI基座

> 统一 AI 能力基座，为 CMSPRO 内任意应用提供文本生成、流式输出、工具调用、结构化输出、Embedding、重排、图像生成与 RAG 检索能力。

- 应用 ID：`cmspro.aibase`
- 文档版本：1.4.12
- 应用版本：1.4.12
- 依赖：PHP ≥ 8.3，CmsPro ≥ 5.0.0
- 官方地址：https://www.cmspro.cn/apps/cmspro.aibase

## 一句话说明

其他应用不必再各自配置 API 地址、密钥与模型，只需调用统一门面：

```php
use App\Apps\CmsproAibase\Support\Ai;

if (Ai::available()) {
    $text = Ai::for('cmspro.aicontent')->chat('写一段产品简介')->text;
}
```

## 与「AI聚合代理」的区别

| | AI基座（本应用） | AI聚合代理（cmspro.aiproxy） |
|---|---|---|
| 服务对象 | CMSPRO 内部应用（PHP 编程调用） | 外部客户端（HTTP 协议转发） |
| 核心能力 | 生成、向量、重排、RAG、决策、会话 | 多协议互转、渠道路由、配额 |
| 依赖关系 | 完全独立，可单独安装 | 完全独立，可单独安装 |

两者可同时安装，互不依赖。

## 功能

- **四类协议驱动**：OpenAI 兼容（覆盖 DeepSeek / Kimi / 硅基流动 / 百炼 / 豆包 / 智谱 / MiniMax / OpenRouter / 中转站）、Anthropic、Gemini、Ollama
- **统一模型管理**：供应商、密钥、模型、能力标记、参数映射、计价集中维护
- **模型能力目录**：内置 30+ 主流模型规格，导入时自动补全上下文窗口、定价与能力标记
- **七类 AI 能力**：对话、流式、结构化输出、工具调用（含流式）、向量、重排、图像（含图生图/蒙版）
- **多模态输入**：图片与文件（PDF 等）内联输入
- **RAG 全链路**：智能切分、批量入库、向量检索、重排精排、上下文注入、一步问答
- **决策 API**：概率判断、单选、批量打分，输出形状固定且有边界兜底，附决策工作台
- **多轮会话**：消息持久化、业务绑定、SSE 流式响应
- **用量观测**：调用日志、按调用方/供应商/模型/操作多维统计、费用估算、自动清理

## 文档

| 文档 | 说明 |
|------|------|
| [doc/CmsPro-AI基座-特性清单.md](doc/CmsPro-AI基座-特性清单.md) | 框架特性使用情况与能力实现位置 |
| [doc/CmsPro-AI基座-使用指南.md](doc/CmsPro-AI基座-使用指南.md) | 安装配置、四步接入、功能验证、运维排障 |
| [doc/CmsPro-AI基座-扩展指南.md](doc/CmsPro-AI基座-扩展指南.md) | 其他应用的接入方式与自定义驱动开发 |
| [doc/CmsPro-AI基座-对标差异报告.md](doc/CmsPro-AI基座-对标差异报告.md) | 与 halo plugin-ai-foundation 的逐项对比与差异说明 |

## 快速开始

1. 安装并启用应用
2. 后台「AI基座 - 供应商」添加供应商（点预设最快）
3. 「模型管理」从供应商自动发现或手动添加模型
4. 「默认模型」设置语言模型
5. 「测试工作台」验证调用

## 测试

```bash
php artisan test app/Apps/CmsproAibase/Tests
```

159 个用例、416 个断言，覆盖模型路由、四类协议转换、工具多步循环（含流式）、流式增量、JSON 容错、文件与图像输入、RAG 切分与相似度、决策归一化、能力目录匹配、后台接口与权限边界。

## 目录结构

```
CmsproAibase/
├── Adapters/          # 协议驱动（OpenAI兼容 / Anthropic / Gemini / Ollama）
├── Config/            # 兜底默认配置
├── Console/           # 日志清理命令
├── Contracts/         # 驱动契约
├── Controllers/Admin/ # 后台控制器
├── Migrations/        # 11 个迁移
├── Models/            # 6 个模型
├── Routes/            # admin.php / admin_api.php
├── Services/          # AiManager / ModelResolver / RagService / DecisionService 等
├── Support/           # Ai 门面、异常、用量、结果
├── Tests/             # 测试
├── Views/Admin/       # 8 个后台页面
├── doc/               # 三类应用文档
├── helpers.php        # 全局辅助函数
├── Install.php
├── ServiceProvider.php
└── manifest.json
```