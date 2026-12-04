<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>接口测试</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .test-layout { display: flex; gap: 20px; align-items: flex-start; }
        .test-config { flex: 0 0 380px; }
        .test-panels { flex: 1; min-width: 0; }
        .test-card { border: 1px solid #e6e6e6; border-radius: 6px; padding: 18px; background: whitesmoke; }
        .test-card-title { font-size: 14px; font-weight: 600; color: #5f5f5f; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #e6e6e6; }
        /* 卡片标题行：左侧「接口配置」，右侧系统模型选择 */
        .test-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #e6e6e6; }
        .test-card-head-title { font-size: 14px; font-weight: 600; color: #5f5f5f; white-space: nowrap; }
        .test-head-model { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .test-head-model > label { margin: 0; font-size: 13px; color: #5f5f5f; font-weight: 500; white-space: nowrap; }
        .test-head-model .layui-form-select { width: 240px; }
        .test-head-model .layui-form-select .layui-input { width: 100%; }
        .test-field { margin-bottom: 14px; }
        .test-field label { display: block; font-size: 13px; color: #5f5f5f; margin-bottom: 5px; font-weight: 500; }
        .test-field .layui-input, .test-field .layui-textarea, .test-field .layui-select { width: 100%; border-radius: 4px; border-color: #e6e6e6; }
        .test-field .layui-input:focus, .test-field .layui-textarea:focus { border-color: #1e9fff; }
        .test-inline { display: flex; gap: 10px; }
        .test-inline .test-field { flex: 1; }
        .test-tips { font-size: 12px; color: #5f5f5f; margin-top: 4px; line-height: 1.6; }
        /* 字段说明小图标：悬停用 layer.tips 展示说明，让配置卡不再堆灰色小字 */
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .test-panel { display: none; }
        .test-panel.active { display: block; }
        .panel-title { font-size: 14px; font-weight: 600; color: #5f5f5f; margin-bottom: 12px; }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        .result-box {
            background: whitesmoke; border-radius: 4px; padding: 14px 16px; margin-top: 14px;
            font-size: 13px; line-height: 1.9; color: #5f5f5f; white-space: pre-wrap;
            word-break: break-word; max-height: 480px; overflow: auto; min-height: 60px; display: none;
        }
        .result-box.err { background: rgba(255,87,34,.08); color: #FF5722; }
        .result-meta {
            display: flex; flex-wrap: wrap; gap: 16px; margin-top: 12px; display: none;
            font-size: 12px; color: #5f5f5f; padding-top: 10px; border-top: 1px dashed whitesmoke;
        }
        .result-meta span strong { color: #5f5f5f; font-weight: 600; }
        .error-detail { margin-top: 8px; font-size: 12px; color: #5f5f5f; word-break: break-all; }
        .img-grid { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
        .img-grid img { max-width: 240px; border-radius: 4px; border: 1px solid whitesmoke; }
        .media-player { margin-top: 14px; }
        /* ── 语言模型多轮对话（复刻 Aiproxy 接口测试页） ── */
        .chat-container { border: 1px solid whitesmoke; border-radius: 6px; background: #fff; display: flex; flex-direction: column; height: 576px; }
        .chat-messages { flex: 1; overflow-y: auto; padding: 15px; }
        .chat-empty { color: #5f5f5f; text-align: center; margin-top: 170px; font-size: 14px; }
        .chat-msg { margin-bottom: 12px; animation: fadeIn 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .chat-user-role { font-weight: 600; color: #5f5f5f; font-size: 13px; margin-bottom: 4px; }
        .chat-user-bubble { background: whitesmoke; padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; }
        .chat-assistant-role { font-weight: 600; color: #1e9fff; font-size: 13px; margin-bottom: 4px; }
        .chat-assistant-bubble { background: linear-gradient(135deg, rgba(30,159,255,.1) 0%, rgba(30,159,255,.1) 100%); padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; border-left: 3px solid #1e9fff; }
        .chat-thinking-wrap { margin: 0 0 6px 0; padding: 6px 8px; background: whitesmoke; border-left: 2px solid rgba(30,159,255,.35); border-radius: 3px; font-size: 12px; color: #5f5f5f; font-style: italic; white-space: pre-wrap; word-break: break-word; max-height: 180px; overflow-y: auto; line-height: 1.5; }
        .chat-thinking-label { display: inline-block; font-style: normal; font-weight: 600; color: #5f5f5f; font-size: 11px; margin-right: 4px; letter-spacing: 0.5px; }
        .chat-assistant-bubble .md-content h1,
        .chat-assistant-bubble .md-content h2,
        .chat-assistant-bubble .md-content h3,
        .chat-assistant-bubble .md-content h4 { margin: 8px 0 4px; font-weight: 600; color: #5f5f5f; }
        .chat-assistant-bubble .md-content p { margin: 4px 0; line-height: 1.6; }
        .chat-assistant-bubble .md-content ul,
        .chat-assistant-bubble .md-content ol { margin: 4px 0; padding-left: 20px; }
        .chat-assistant-bubble .md-content li { margin: 2px 0; }
        .chat-assistant-bubble .md-content pre { background: #000; color: #e6e6e6; padding: 10px 12px; border-radius: 4px; overflow-x: auto; margin: 6px 0; font-size: 12px; line-height: 1.5; }
        .chat-assistant-bubble .md-content code { font-family: Consolas, 'Courier New', monospace; }
        .chat-assistant-bubble .md-content p > code,
        .chat-assistant-bubble .md-content li > code { background: whitesmoke; padding: 1px 4px; border-radius: 3px; font-size: 12px; color: #ff5722; }
        .chat-assistant-bubble .md-content pre code { background: none; padding: 0; color: inherit; font-size: 12px; }
        .chat-assistant-bubble .md-content table { border-collapse: collapse; margin: 6px 0; width: 100%; font-size: 12px; }
        .chat-assistant-bubble .md-content th,
        .chat-assistant-bubble .md-content td { border: 1px solid #e6e6e6; padding: 4px 8px; text-align: left; }
        .chat-assistant-bubble .md-content th { background: whitesmoke; font-weight: 600; }
        .chat-assistant-bubble .md-content blockquote { margin: 6px 0; padding: 4px 12px; border-left: 3px solid #1e9fff; color: #5f5f5f; background: whitesmoke; }
        .chat-assistant-bubble .md-content hr { border: none; border-top: 1px solid #e6e6e6; margin: 10px 0; }
        .quick-phrases { padding: 8px 15px 0; display: flex; flex-wrap: wrap; gap: 8px; }
        .quick-phrase-tag { display: inline-block; padding: 3px 12px; background: rgba(30,159,255,.1); border: 1px solid rgba(30,159,255,.35); border-radius: 14px; color: #1e9fff; font-size: 12px; cursor: pointer; transition: color 0.2s, background-color 0.2s, border-color 0.2s; white-space: nowrap; user-select: none; }
        .quick-phrase-tag:hover { background: rgba(30,159,255,.1); border-color: #1e9fff; }
        .chat-input-area { padding: 12px 15px; border-top: 1px solid whitesmoke; background: whitesmoke; border-radius: 0 0 6px 6px; }
        .chat-input-row { display: flex; gap: 10px; align-items: flex-end; }
        .chat-textarea { flex: 1; border-radius: 4px; border-color: #e6e6e6; font-size: 13px; }
        .chat-textarea:focus { border-color: #1e9fff; }
        .chat-actions { display: flex; gap: 8px; }
        .stream-indicator { display: inline-block; width: 6px; height: 6px; background: #1e9fff; border-radius: 50%; margin-right: 6px; animation: pulse 1s infinite; vertical-align: middle; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.3; } }
        .error-text { color: #ff5722; }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body" style="padding:20px;">

            <div style="display:flex;align-items:center;margin-bottom:14px;">
                <div style="flex:1;font-size:13px;color:#5f5f5f;">
                    接口测试加强版：左侧对接任意 OpenAI 兼容接口（默认本基座对外接口），右侧按类型测试。RAG 检索、决策测试与结构化输出请前往
                    <a href="/admin/cmspro/aibase/workbench" style="color:#1E9FFF;">测试工作台</a>
                </div>
            </div>

            <div class="test-layout">
                <!-- 左侧：接口配置卡（说明文字全部收敛为 label 右上角的 tips 图标） -->
                <div class="test-config">
                    <div class="test-card">
                        <form class="layui-form" lay-filter="apiTestForm">
                            {{-- 标题行：左侧「接口配置」，系统模型选择在同行最右侧 --}}
                            <div class="test-card-head">
                                <span class="test-card-head-title">接口配置</span>
                                <div class="test-head-model">
                                    <label><i class="layui-icon layui-icon-tips field-tips"
                                        data-tips="来自基座「模型管理」中已启用的模型，按类型过滤；选择后走基座内置模型测试；选「不使用系统模型」则走下方自定义接口地址与密钥"></i></label>
                                    <select name="model_id" id="modelSelect" lay-filter="modelSelect" style="width:240px;">
                                        <option value="0">不使用系统模型</option>
                                    </select>
                                </div>
                            </div>
                            <div class="test-field" id="proxy-base-url-field">
                                <label>接口地址<i class="layui-icon layui-icon-tips field-tips"
                                    data-tips="默认为本基座对外 OpenAI 兼容接口（需在「基座设置」开启「对外接口」开关）；可改填任意 OpenAI 兼容上游地址（如 https://api.openai.com/v1）直接测试"></i></label>
                                <input type="text" name="proxy_base_url" id="proxyBaseUrl" class="layui-input" value="{{ url('/api/aibase/v1') }}" autocomplete="off">
                            </div>
                            <div class="test-field" id="proxy-api-key-field">
                                <label>API 密钥<i class="layui-icon layui-icon-tips field-tips"
                                    data-tips="基座对外密钥加密存储、不回显明文，请到「基座设置」复制后手动填写；测试外部上游时填对应上游密钥，留空则不携带 Authorization 头"></i></label>
                                <input type="text" name="proxy_api_key" id="proxyApiKey" class="layui-input" placeholder="sk-..." autocomplete="off">
                            </div>
                            <div class="test-field">
                                <label>模型类型<i class="layui-icon layui-icon-tips field-tips"
                                    data-tips="切换类型会刷新右侧测试面板与系统模型列表"></i></label>
                                <select name="model_type" lay-filter="modelType">
                                    <option value="language">语言模型</option>
                                    <option value="embedding">向量模型</option>
                                    <option value="rerank">重排模型</option>
                                    <option value="image">图像模型</option>
                                    <option value="video">视频模型</option>
                                    <option value="audio">音频模型</option>
                                </select>
                            </div>
                            <div class="test-field" id="fetch-models-field">
                                <label>测试连接获取模型<i class="layui-icon layui-icon-tips field-tips"
                                    data-tips="经后端代理请求 {接口地址}/models，弹出模型列表，点击「选择」填充到模型 ID"></i></label>
                                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btn-fetch-upstream-models">
                                    <i class="layui-icon layui-icon-template-1"></i> 测试连接获取模型
                                </button>
                            </div>
                            <div class="test-field" id="proxy-model-field">
                                <label>模型 ID<i class="layui-icon layui-icon-tips field-tips"
                                    data-tips="最终请求上游使用的模型 ID，可手输；也可通过「测试连接获取模型」或上方系统模型选择填充"></i></label>
                                <input type="text" name="proxy_model" id="proxyModel" class="layui-input" placeholder="如 deepseek-chat" autocomplete="off">
                            </div>

                            {{-- 语言类附加参数：仅语言模型类型显示 --}}
                            <div id="language-params">
                                <div class="test-inline">
                                    <div class="test-field">
                                        <label>温度<i class="layui-icon layui-icon-tips field-tips"
                                            data-tips="采样温度 0~2，留空则不传该参数"></i></label>
                                        <input type="number" name="temperature" class="layui-input" step="0.1" min="0" max="2" placeholder="留空使用默认" autocomplete="off">
                                    </div>
                                    <div class="test-field">
                                        <label>最大输出<i class="layui-icon layui-icon-tips field-tips"
                                            data-tips="单次回复的输出 token 上限，留空则不传该参数"></i></label>
                                        <input type="number" name="max_tokens" class="layui-input" min="1" placeholder="留空使用默认" autocomplete="off">
                                    </div>
                                </div>
                                <div class="test-inline">
                                    <div class="test-field">
                                        <label>流式输出<i class="layui-icon layui-icon-tips field-tips"
                                            data-tips="开启走 SSE 流式接口（逐字输出），关闭走普通对话接口"></i></label>
                                        <input type="checkbox" name="stream_mode" lay-skin="switch" lay-text="开|关" lay-filter="streamMode" checked>
                                    </div>
                                    <div class="test-field">
                                        <label>JSON 输出<i class="layui-icon layui-icon-tips field-tips"
                                            data-tips="要求模型按 JSON 格式返回（response_format: json_object），仅语言模型生效"></i></label>
                                        <input type="checkbox" name="json_output" lay-skin="switch" lay-text="开|关" lay-filter="jsonOutput">
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- 右侧：按类型切换的测试面板 -->
                <div class="test-panels">

                    {{-- 语言模型：多轮对话 --}}
                    <div class="test-panel active" data-type="language">
                        <div class="chat-container">
                            <div class="chat-messages" id="chat-box">
                                <div class="chat-empty">请输入消息开始测试</div>
                            </div>
                            <div class="quick-phrases">
                                <span class="quick-phrase-tag" data-text="你是什么模型，什么版本？上下文，最大输出是多少？">询问模型</span>
                                <span class="quick-phrase-tag" data-text="请用三点总结一下人工智能的发展趋势">总结趋势</span>
                                <span class="quick-phrase-tag" data-text="请写一首关于春天的古诗">写首古诗</span>
                                <span class="quick-phrase-tag" data-text="用通俗易懂的语言解释一下什么是机器学习">解释概念</span>
                                <span class="quick-phrase-tag" data-text="请把'Hello, how are you?'翻译成中文">英译中</span>
                                <span class="quick-phrase-tag" data-text="给我讲一个简短的笑话">讲个笑话</span>
                            </div>
                            <div class="chat-input-area">
                                <div class="chat-input-row">
                                    <textarea id="chat-message" class="layui-textarea chat-textarea" placeholder="输入测试消息，支持多轮对话..." rows="2"></textarea>
                                    <div class="chat-actions">
                                        <button id="send-chat" class="layui-btn"><i class="layui-icon layui-icon-send"></i> 发送</button>
                                        <button id="clear-chat" class="layui-btn layui-btn-primary">清空</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {{-- 对话用量/耗时：流式与非流式各一个容器 --}}
                        <div class="result-meta" id="meta-stream-chat"></div>
                        <div class="result-meta" id="meta-chat-plain"></div>
                    </div>

                    {{-- 向量模型 --}}
                    <div class="test-panel" data-type="embedding">
                        <div class="panel-title"><i class="fa fa-arrows-h"></i> 向量模型测试</div>
                        <div class="test-field">
                            <label>文本 A</label>
                            <textarea id="embed-text-a" class="layui-textarea" style="min-height:70px;">如何申请退款</textarea>
                        </div>
                        <div class="test-field">
                            <label>文本 B（可选）</label>
                            <textarea id="embed-text-b" class="layui-textarea" style="min-height:70px;">退款流程是什么</textarea>
                            <div class="field-hint">两段文本同时向量化并计算余弦相似度；只填文本 A 则跳过相似度计算</div>
                        </div>
                        <div class="test-field">
                            <button type="button" class="layui-btn layui-btn-sm" id="btn-embed">
                                <i class="layui-icon layui-icon-play"></i> 生成向量
                            </button>
                        </div>
                        <div class="result-box" id="result-embed"></div>
                        <div class="result-meta" id="meta-embed"></div>
                    </div>

                    {{-- 重排模型 --}}
                    <div class="test-panel" data-type="rerank">
                        <div class="panel-title"><i class="fa fa-sort-amount-desc"></i> 重排模型测试</div>
                        <div class="test-field">
                            <label>查询语句</label>
                            <input type="text" id="rerank-query" class="layui-input" value="如何退货" autocomplete="off">
                        </div>
                        <div class="test-field">
                            <label>候选文档</label>
                            <textarea id="rerank-docs" class="layui-textarea" style="min-height:110px;">今天天气不错，适合外出散步。
商品签收后 7 天内可申请无理由退货，需保持包装完整。
退款将在审核通过后 3 个工作日内原路返回。
本店支持开具电子发票。</textarea>
                            <div class="field-hint">每行一个候选文档，结果按与查询的相关度降序排列</div>
                        </div>
                        <div class="test-field">
                            <button type="button" class="layui-btn layui-btn-sm" id="btn-rerank">
                                <i class="layui-icon layui-icon-play"></i> 重排
                            </button>
                        </div>
                        <div class="result-box" id="result-rerank"></div>
                        <div class="result-meta" id="meta-rerank"></div>
                    </div>

                    {{-- 图像模型 --}}
                    <div class="test-panel" data-type="image">
                        <div class="panel-title"><i class="fa fa-picture-o"></i> 图像模型测试</div>
                        <div class="test-inline">
                            <div class="test-field">
                                <label>尺寸</label>
                                <select id="image-size" class="layui-select">
                                    <option value="">供应商默认</option>
                                    <option value="1024x1024">1024×1024 方形</option>
                                    <option value="1792x1024">1792×1024 横向</option>
                                    <option value="1024x1792">1024×1792 纵向</option>
                                </select>
                            </div>
                            <div class="test-field">
                                <label>张数</label>
                                <input type="number" id="image-n" class="layui-input" min="1" max="4" value="1">
                                <div class="test-tips">上游单次只支持 1 张时会按批补齐</div>
                            </div>
                        </div>
                        <div class="test-field">
                            <label>提示词</label>
                            <textarea id="image-prompt" class="layui-textarea" style="min-height:90px;">一只戴着圆框眼镜的橘猫，坐在堆满代码书的书桌前，暖色台灯光，插画风格。</textarea>
                        </div>
                        <div class="test-field">
                            <button type="button" class="layui-btn layui-btn-sm" id="btn-image">
                                <i class="layui-icon layui-icon-play"></i> 生成图像
                            </button>
                        </div>
                        <div class="img-grid" id="img-grid" style="display:none;"></div>
                        <div class="result-box" id="result-image"></div>
                        <div class="result-meta" id="meta-image"></div>
                    </div>

                    {{-- 视频模型 --}}
                    <div class="test-panel" data-type="video">
                        <div class="panel-title"><i class="fa fa-video-camera"></i> 视频模型测试</div>
                        <div class="test-inline">
                            <div class="test-field">
                                <label>尺寸</label>
                                <input type="text" id="video-size" class="layui-input" placeholder="如 1280x720（留空用默认）" autocomplete="off">
                            </div>
                            <div class="test-field">
                                <label>时长（秒）</label>
                                <input type="number" id="video-seconds" class="layui-input" min="1" max="60" placeholder="留空用默认">
                            </div>
                            <div class="test-field">
                                <label>生成模式</label>
                                <input type="text" id="video-mode" class="layui-input" placeholder="如 text/keyframe/reference" autocomplete="off">
                            </div>
                        </div>
                        <div class="test-field">
                            <label>提示词</label>
                            <textarea id="video-prompt" class="layui-textarea" style="min-height:90px;">一只橘猫在键盘上敲代码，镜头缓缓推近，赛博朋克夜景背景。</textarea>
                        </div>
                        <div class="test-field">
                            <button type="button" class="layui-btn layui-btn-sm" id="btn-video">
                                <i class="layui-icon layui-icon-play"></i> 生成视频
                            </button>
                            <span class="field-hint" style="margin-left:8px;">视频生成通常需要 1~10 分钟，请耐心等待</span>
                        </div>
                        <div class="result-box" id="result-video"></div>
                        <div class="media-player" id="video-player" style="display:none;"></div>
                        <div class="result-meta" id="meta-video"></div>
                    </div>

                    {{-- 音频模型 --}}
                    <div class="test-panel" data-type="audio">
                        <div class="panel-title"><i class="fa fa-volume-up"></i> 音频模型测试</div>
                        <div class="test-field">
                            <label>音色</label>
                            <select id="audio-voice" class="layui-select">
                                <option value="">供应商默认</option>
                                <option value="alloy">alloy</option>
                                <option value="echo">echo</option>
                                <option value="fable">fable</option>
                                <option value="onyx">onyx</option>
                                <option value="nova">nova</option>
                                <option value="shimmer">shimmer</option>
                            </select>
                        </div>
                        <div class="test-field">
                            <label>合成文本</label>
                            <textarea id="audio-input" class="layui-textarea" style="min-height:90px;">AI 基座为所有应用提供统一的语音合成能力。</textarea>
                        </div>
                        <div class="test-field">
                            <button type="button" class="layui-btn layui-btn-sm" id="btn-audio">
                                <i class="layui-icon layui-icon-play"></i> 合成语音
                            </button>
                        </div>
                        <div class="result-box" id="result-audio"></div>
                        <div class="media-player" id="audio-player" style="display:none;"></div>
                        <div class="result-meta" id="meta-audio"></div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script src="{{ asset('CmsProUi/component/marked/marked.min.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'util'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var escapeHtml = layui.util.escape;
    var API = '/admin/cmspro/aibase/api';

    // 统一 AJAX 配置：CSRF + 登录过期处理
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                // 登录过期：提示并跳登录页，带 redirect 便于登录后回到原页面
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
            }
        }
    });

    /* ─────────── 公共工具 ─────────── */

    /**
     * 从任意响应中提取可读错误信息
     *
     * JSON 错误体：优先上游 error.message / ApiResponse.message（校验错误明细在 data）；
     * HTML / 文本响应（登录页、CSRF 419 页等）：显示状态码、排查提示与文本前 500 字，
     * 彻底消除 "<!DOCTYPE" 之类的黑盒报错。
     */
    function describeErrorBody(status, text) {
        var trimmed = $.trim(text || '');
        var parsed = null;

        try { parsed = JSON.parse(trimmed); } catch (e) {}

        if (parsed) {
            // ApiResponse 校验错误形态：明细在 data（字段 → 信息数组）
            if (parsed.data && !Array.isArray(parsed.data) && typeof parsed.data === 'object') {
                var firstField = Object.keys(parsed.data)[0];
                if (firstField && Array.isArray(parsed.data[firstField]) && parsed.data[firstField].length) {
                    return String(parsed.data[firstField][0]);
                }
            }

            var msg = (parsed.error && (parsed.error.message || parsed.error.msg)) || parsed.message || '';
            if (msg !== '') return String(msg);

            return '上游返回了无法识别的 JSON：' + JSON.stringify(parsed).substring(0, 300);
        }

        var hint;
        if (status === 419) {
            hint = 'CSRF 令牌已过期（HTTP 419），请刷新页面后重试';
        } else if (status === 403) {
            hint = '无权限或登录态失效（HTTP 403），请刷新页面重新登录';
        } else if (status === 401) {
            hint = '登录已过期（HTTP 401），请刷新页面重新登录';
        } else {
            hint = '响应不是 JSON（HTTP ' + status + '），登录态可能已失效，请尝试刷新页面';
        }

        return hint + '。响应前 500 字：' + trimmed.substring(0, 500);
    }

    /**
     * 统一渲染结果元信息（用量 / 耗时 / 结束原因）
     *
     * usage 兼容基座与 OpenAI 透传两种形态（prompt_tokens / completion_tokens / total_tokens）。
     */
    function renderMeta($meta, data, elapsed) {
        var parts = ['<span>耗时：<strong>' + elapsed + ' ms</strong></span>'];

        if (data.duration_ms !== undefined) {
            parts.push('<span>服务端：<strong>' + data.duration_ms + ' ms</strong></span>');
        }

        if (data.usage) {
            parts.push('<span>输入：<strong>' + (data.usage.prompt_tokens || 0) + '</strong> tk</span>');
            parts.push('<span>输出：<strong>' + (data.usage.completion_tokens || 0) + '</strong> tk</span>');
            parts.push('<span>合计：<strong>' + (data.usage.total_tokens || 0) + '</strong> tk</span>');
            if (data.usage.cost > 0) {
                parts.push('<span>费用：<strong>¥' + data.usage.cost + '</strong></span>');
            }
        }

        if (data.finish_reason) {
            parts.push('<span>结束原因：<strong>' + escapeHtml(String(data.finish_reason)) + '</strong></span>');
        }

        $meta.show().html(parts.join(''));
    }

    /**
     * 统一渲染业务错误（ApiResponse code !== 0）
     */
    function showBizError($out, res) {
        var html = escapeHtml(res.message || '测试失败');

        if (res.data && res.data.error_type) {
            html += ' <code style="color:#5f5f5f;">[' + escapeHtml(res.data.error_type) + ']</code>';
        }
        if (res.data && res.data.detail) {
            html += '<div class="error-detail">详情：' + escapeHtml(String(res.data.detail).substring(0, 500)) + '</div>';
        }

        $out.addClass('err').html(html).show();
    }

    /* ─────────── 配置卡：接口地址 / 密钥 / 模型 ID ─────────── */

    // 类型 → 默认提示语（系统模型下拉第一项）
    var TYPE_LABELS = {
        language: '语言模型', embedding: '向量模型', rerank: '重排模型',
        image: '图像模型', video: '视频模型', audio: '音频模型'
    };

    // 当前类型的系统模型缓存（供选中后回填模型 ID）
    var systemModels = [];

    function currentType() {
        return $('select[name="model_type"]').val();
    }

    // 是否使用系统内置模型（选中系统模型后走基座测试接口，不再使用自定义上游）
    function isSystemMode() {
        return (parseInt($('#modelSelect').val(), 10) || 0) > 0;
    }

    // 当前选中的系统模型记录
    function findSystemModel() {
        var id = parseInt($('#modelSelect').val(), 10) || 0;
        if (!id) return null;

        return systemModels.filter(function (m) { return m.id === id; })[0] || null;
    }

    /**
     * 系统模型 / 自定义上游 两种模式的表单显隐
     *
     * 不使用系统模型：显示接口地址、密钥、测试连接、模型 ID（Aiproxy 式自定义上游）；
     * 使用系统模型：隐藏上述自定义配置，测试请求走基座内置模型接口。
     */
    function toggleModelSource() {
        var system = isSystemMode();

        $('#proxy-base-url-field, #proxy-api-key-field, #fetch-models-field, #proxy-model-field').toggle(!system);
        $('#language-params').toggle(!system && currentType() === 'language');
    }

    /**
     * 收集系统模型测试参数
     *
     * model_id 即可定位基座中已启用的模型，后端会自行解析供应商与密钥。
     */
    function systemModelPayload(extra) {
        var model = findSystemModel();
        if (model === null) {
            layer.msg('请选择系统模型', { icon: 0 });
            return null;
        }

        var payload = { model_id: model.id };
        if (extra) {
            $.each(extra, function (key, value) { payload[key] = value; });
        }

        return payload;
    }

    /**
     * 悬停展示字段说明（layer.tips）
     */
    $('.test-config').on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.data('tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 280 });
    }).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    /**
     * 收集代理公共参数（接口地址 / 密钥，requireModel 时附带模型 ID）
     *
     * 校验不通过返回 null（已提示）。
     */
    function proxyPayload(requireModel) {
        var baseUrl = $.trim($('#proxyBaseUrl').val()).replace(/\/+$/, '');
        var apiKey = $.trim($('#proxyApiKey').val());
        var model = $.trim($('#proxyModel').val());

        if (baseUrl === '') {
            layer.msg('请填写接口地址', { icon: 0 });
            return null;
        }
        if (requireModel && model === '') {
            layer.msg('请填写或选择模型 ID', { icon: 0 });
            return null;
        }

        var payload = { base_url: baseUrl, api_key: apiKey };
        if (requireModel) payload.model = model;

        return payload;
    }

    /**
     * 按类型加载系统模型下拉
     *
     * 模型列表来自基座模型接口（仅返回已启用的模型），
     * 类型切换时重新拉取；选中后把 model_key 填入模型 ID 输入框。
     */
    function loadModelOptions(type) {
        $.get(API + '/models/options', { type: type }, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载系统模型列表失败', { icon: 2, time: 2000 });
                return;
            }

            systemModels = res.data;

            var html = '<option value="0">不使用系统模型</option>';
            res.data.forEach(function (m) {
                html += '<option value="' + m.id + '">' + escapeHtml(m.name)
                    + '（' + escapeHtml(m.provider_name) + '）</option>';
            });

            $('#modelSelect').html(html);
            form.render('select');
            toggleModelSource();
        });
    }

    // 系统模型选中：回填 model_key 到模型 ID 输入框，并切换表单显示
    form.on('select(modelSelect)', function (data) {
        var id = parseInt(data.value, 10) || 0;
        var found = systemModels.filter(function (m) { return m.id === id; })[0];
        if (id && found && found.model_key) {
            $('#proxyModel').val(found.model_key);
        }

        toggleModelSource();
    });

    // 类型切换：刷新系统模型下拉 + 切换右侧面板 + 语言参数显隐
    form.on('select(modelType)', function (data) {
        var type = data.value;

        $('.test-panel').removeClass('active');
        $('.test-panel[data-type="' + type + '"]').addClass('active');

        $('#language-params').toggle(type === 'language' && !isSystemMode());

        loadModelOptions(type);
    });

    form.render();

    /**
     * 解析上游模型列表响应
     *
     * 兼容 OpenAI 形态 {data:[{id}]}、直接数组与 {models:[...]} 三种返回。
     */
    function parseUpstreamModels(res) {
        var list = Array.isArray(res) ? res : ((res && res.data) || (res && res.models) || []);

        return list.filter(function (m) { return m && m.id; }).map(function (m) { return String(m.id); });
    }

    /**
     * 弹出上游模型选择层（Aiproxy 式），点击填充模型 ID
     */
    function openUpstreamModelPicker(models) {
        var rows = models.map(function (id) {
            return '<tr><td style="word-break:break-all;">' + escapeHtml(id) + '</td>'
                + '<td><button type="button" class="layui-btn layui-btn-xs layui-btn-normal btn-pick-model" data-id="'
                + escapeHtml(id) + '">选择</button></td></tr>';
        }).join('');

        var html = '<div style="padding:15px;">'
            + '<div style="margin-bottom:10px;color:#5f5f5f;">共 ' + models.length + ' 个模型，点击「选择」填充到模型 ID</div>'
            + '<div style="max-height:380px;overflow:auto;">'
            + '<table class="layui-table" style="margin:0;">'
            + '<colgroup><col><col width="90"></colgroup>'
            + '<thead><tr><th>模型 ID</th><th>操作</th></tr></thead>'
            + '<tbody>' + (rows || '<tr><td colspan="2">无结果</td></tr>') + '</tbody>'
            + '</table></div></div>';

        layer.open({
            type: 1,
            title: '选择模型',
            area: ['520px', '500px'],
            shade: 0.3,
            content: html,
            success: function (layero) {
                layero.find('.btn-pick-model').on('click', function () {
                    var modelId = $(this).data('id');
                    $('#proxyModel').val(modelId);
                    layer.closeAll();
                    layer.msg('已选择模型：' + modelId, { icon: 1, time: 1500 });
                });
            }
        });
    }

    // 测试连接获取模型：经后端代理请求 {接口地址}/models
    $('#btn-fetch-upstream-models').on('click', function () {
        var proxy = proxyPayload(false);
        if (proxy === null) return;

        var loadIdx = layer.load(1, { content: '正在连接上游获取模型...', shade: [0.3, '#000'] });

        $.ajax({
            url: API + '/api-test/models',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ base_url: proxy.base_url, api_key: proxy.api_key }),
            success: function (res) {
                layer.close(loadIdx);

                var models = parseUpstreamModels(res);
                if (models.length) {
                    openUpstreamModelPicker(models);
                } else {
                    layer.msg(res.message || '上游未返回模型列表', { icon: 2, time: 3000 });
                }
            },
            error: function (xhr) {
                layer.close(loadIdx);
                layer.msg(describeErrorBody(xhr.status, xhr.responseText), { icon: 2, time: 5000, maxWidth: 420 });
            }
        });
    });

    /* ─────────── 语言模型：多轮对话 ─────────── */

    var chatMessages = [];
    var chatController = null;

    // markdown 渲染：marked 未加载时退化为纯文本转义
    function renderMarkdown(content) {
        return typeof marked !== 'undefined' ? marked.parse(content) : escapeHtml(content);
    }

    function appendChat(role, content) {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();

        var div = $('<div class="chat-msg"></div>');
        if (role === 'user') {
            div.html('<div class="chat-user-role">用户</div>'
                + '<div class="chat-user-bubble">' + escapeHtml(content) + '</div>');
        } else {
            div.html('<div class="chat-assistant-role">助手</div>'
                + '<div class="chat-assistant-bubble"><div class="md-content">'
                + renderMarkdown(content) + '</div></div>');
        }

        box.append(div);
        box.scrollTop(box[0].scrollHeight);
    }

    /**
     * 追加一个「流式生成中」的助手气泡
     *
     * 思考过程与正文分离展示：思考在灰色斜体区滚动，正文在下方逐字出现。
     */
    function appendStreamChat() {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();

        var div = $('<div class="chat-msg"><div class="chat-assistant-role">助手</div>'
            + '<div class="chat-assistant-bubble">'
            + '<div class="chat-thinking-wrap" style="display:none;">'
            + '<span class="chat-thinking-label">思考中</span><span class="thinking-text"></span></div>'
            + '<div class="md-content"><span class="stream-text"></span></div>'
            + '</div></div>');

        box.append(div);
        box.scrollTop(box[0].scrollHeight);

        return {
            thinking: div.find('.thinking-text'),
            thinkingWrap: div.find('.chat-thinking-wrap'),
            content: div.find('.stream-text'),
            mdContent: div.find('.md-content')
        };
    }

    // 对话区追加错误气泡（非流式业务错误与请求异常共用）
    function appendChatError(message) {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();

        box.append('<div class="chat-msg"><div class="chat-assistant-role">助手</div>'
            + '<div class="chat-assistant-bubble"><span class="error-text">' + escapeHtml(message) + '</span></div></div>');
        box.scrollTop(box[0].scrollHeight);
    }

    /**
     * 收集语言类代理参数
     *
     * 温度 / 最大输出留空不下发；JSON 输出开关开启时携带 json_output（后端转 response_format）。
     */
    function languageProxyPayload(stream) {
        var proxy = proxyPayload(true);
        if (proxy === null) return null;

        var payload = {
            base_url: proxy.base_url,
            api_key: proxy.api_key,
            model: proxy.model,
            messages: chatMessages,
            stream: stream
        };

        var temperature = parseFloat($('input[name="temperature"]').val());
        if (!isNaN(temperature)) payload.temperature = temperature;

        var maxTokens = parseInt($('input[name="max_tokens"]').val(), 10);
        if (!isNaN(maxTokens) && maxTokens > 0) payload.max_tokens = maxTokens;

        if ($('input[name="json_output"]').prop('checked')) payload.json_output = true;

        return payload;
    }

    function renderChatMeta($meta, data, elapsed, chunks) {
        renderMeta($meta, data, elapsed);
        if (chunks !== undefined && chunks !== null) {
            $meta.append('<span>分片：<strong>' + chunks + '</strong> 个</span>');
        }
    }

    /**
     * 解析单个 SSE 事件块并分发
     *
     * 兼容两种形态：代理的 event: error 收尾事件、上游 OpenAI 原生
     * data: chunk（choices[0].delta.content / reasoning_content）与 data: [DONE]。
     */
    function handleStreamEvent(block, handlers) {
        var eventName = '';
        var dataLine = '';

        block.split('\n').forEach(function (line) {
            if (line.indexOf('event:') === 0) {
                eventName = $.trim(line.substring(6));
            } else if (line.indexOf('data:') === 0) {
                dataLine += $.trim(line.substring(5));
            }
        });

        if (eventName === 'error') {
            var err = {};
            try { err = JSON.parse(dataLine); } catch (e) {}
            handlers.error({ message: err.message || dataLine || '代理请求失败' });
            return;
        }

        if (dataLine === '') return;

        if (dataLine === '[DONE]') {
            handlers.end();
            return;
        }

        var data;
        try { data = JSON.parse(dataLine); } catch (e) { return; }

        if (data.error) {
            handlers.error({ message: data.error.message || JSON.stringify(data.error) });
            return;
        }

        var choice = (data.choices && data.choices[0]) || {};
        var delta = choice.delta || {};

        handlers.delta({
            text: delta.content || '',
            reasoning: delta.reasoning_content || delta.reasoning || '',
            finish_reason: choice.finish_reason || null
        });
    }

    /**
     * 逐块读取 SSE 响应体并按事件块分发
     */
    function readChatStream(response, handlers) {
        var reader = response.body.getReader();
        var decoder = new TextDecoder();
        var buffer = '';

        function pump() {
            return reader.read().then(function (result) {
                if (result.done) {
                    handlers.end();
                    return;
                }

                buffer += decoder.decode(result.value, { stream: true });

                // 按空行切分事件块：兼容 \n\n 与 \r\n\r\n 两种行尾
                // （上游为字节透传，one-api/agnes 等中转网关多用 \r\n，
                // 只按 \n\n 切分会整条流都切不开，表现为「模型未返回内容」）
                var parts = buffer.split(/\r?\n\r?\n/);
                buffer = parts.pop();

                parts.forEach(function (block) {
                    handleStreamEvent(block, handlers);
                });

                return pump();
            });
        }

        return pump();
    }

    /**
     * 发起流式对话请求并消费 SSE 流
     *
     * 非 SSE 响应（登录页 HTML、CSRF 419 页、校验错误 JSON）统一转成可读错误抛出。
     */
    function streamChatRequest(payload, handlers) {
        chatController = new AbortController();

        return fetch(API + '/api-test/chat', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'text/event-stream'
            },
            body: JSON.stringify(payload),
            signal: chatController.signal
        }).then(function (response) {
            if (response.status === 401) {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
                return Promise.reject(new Error('unauthorized'));
            }

            var contentType = response.headers.get('Content-Type') || '';
            if (contentType.indexOf('text/event-stream') === -1) {
                return response.text().then(function (text) {
                    throw new Error(describeErrorBody(response.status, text));
                });
            }

            return readChatStream(response, handlers);
        });
    }

    /**
     * 构造流式增量处理器（正文与思考分区域展示）
     *
     * @param {Object} streamEls 流式气泡元素集合
     * @param {Object} state     流式状态（fullContent / fullThinking / chunks / finishReason / finished）
     * @param {Function} finish  收尾回调
     */
    function makeStreamHandlers(streamEls, state, finish) {
        return {
            delta: function (data) {
                state.chunks++;
                if (data.finish_reason) state.finishReason = data.finish_reason;

                if (data.reasoning) {
                    state.fullThinking += data.reasoning;
                    streamEls.thinkingWrap.show();
                    streamEls.thinking.text(state.fullThinking);
                    streamEls.thinkingWrap.scrollTop(streamEls.thinkingWrap[0].scrollHeight);
                }
                if (data.text) {
                    state.fullContent += data.text;
                    streamEls.content.text(state.fullContent);
                }
                $('#chat-box').scrollTop($('#chat-box')[0].scrollHeight);
            },
            error: function (data) {
                streamEls.content.append('<div class="error-text" style="margin-top:8px;">[错误] '
                    + escapeHtml(data.message || '未知错误') + '</div>');
            },
            end: finish
        };
    }

    /**
     * 流式对话：fetch + ReadableStream 解析 OpenAI chunks（经后端代理透传）
     *
     * EventSource 只支持 GET，而这里需要 POST 传参，所以按行解析。
     */
    function sendStreamChat() {
        var payload = languageProxyPayload(true);
        if (payload === null) return;

        var streamEls = appendStreamChat();
        var started = Date.now();
        // 流式状态：正文 / 思考 / 分片数 / 结束原因，收尾时统一消费
        var state = { fullContent: '', fullThinking: '', chunks: 0, finishReason: null, finished: false };

        // 收尾：渲染 markdown 正文、记录多轮上下文、展示分片与结束原因（done 与流关闭可能先后触发，只执行一次）
        function finish() {
            if (state.finished) return;
            state.finished = true;

            if (state.fullContent !== '') {
                chatMessages.push({ role: 'assistant', content: state.fullContent });
                streamEls.mdContent.html(renderMarkdown(state.fullContent));
            } else if (streamEls.content.text() === '') {
                streamEls.content.html('<span class="error-text">（模型未返回内容）</span>');
            }

            renderChatMeta($('#meta-stream-chat'), {
                finish_reason: state.finishReason
            }, Date.now() - started, state.chunks);
        }

        $('#send-chat').prop('disabled', true).addClass('layui-btn-disabled');

        streamChatRequest(payload, makeStreamHandlers(streamEls, state, finish))
            .catch(function (err) {
                if (err.name === 'AbortError') {
                    streamEls.content.append('<div style="color:#ffb800;font-size:12px;">[已手动停止]</div>');
                    finish();
                    return;
                }
                streamEls.content.html('<span class="error-text">流式请求失败：' + escapeHtml(err.message) + '</span>');
            })
            .finally(function () {
                $('#send-chat').prop('disabled', false).removeClass('layui-btn-disabled');
                chatController = null;
            });
    }

    /**
     * 非流式对话：普通 AJAX，透传响应（OpenAI chat.completion 形态）
     */
    function sendPlainChat() {
        var payload = languageProxyPayload(false);
        if (payload === null) return;

        var loadIndex = layer.load(2);
        var started = Date.now();

        $.ajax({
            url: API + '/api-test/chat',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);

                var choice = (res.choices && res.choices[0]) || {};
                var message = choice.message || {};
                var text = message.content || '';

                appendChat('assistant', text);
                chatMessages.push({ role: 'assistant', content: text });

                renderMeta($('#meta-chat-plain'), {
                    usage: res.usage,
                    finish_reason: choice.finish_reason
                }, Date.now() - started);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                appendChatError(describeErrorBody(xhr.status, xhr.responseText));
            }
        });
    }

    /**
     * 系统内置模型对话（SSE）
     *
     * 与模型管理页的测试一致：POST 基座模型测试接口，事件为
     * meta / warning / delta / done / error，delta.reasoning 标识思考内容。
     */
    function sendSystemStreamChat() {
        var model = findSystemModel();
        if (model === null) {
            layer.msg('请选择系统模型', { icon: 0 });
            return;
        }

        var streamEls = appendStreamChat();
        var started = Date.now();
        var state = {
            fullContent: '', fullThinking: '', chunks: 0,
            finishReason: null, usage: null, durationMs: null,
            finished: false, failed: false
        };

        function finish() {
            if (state.finished) return;
            state.finished = true;

            if (!state.failed && state.fullContent !== '') {
                chatMessages.push({ role: 'assistant', content: state.fullContent });
                streamEls.mdContent.html(renderMarkdown(state.fullContent));
            } else if (!state.failed && streamEls.content.text() === '') {
                streamEls.content.html('<span class="error-text">（模型未返回内容）</span>');
            }

            if (!state.failed) {
                renderChatMeta($('#meta-stream-chat'), {
                    usage: state.usage,
                    finish_reason: state.finishReason,
                    duration_ms: state.durationMs
                }, Date.now() - started, state.chunks);
            }
        }

        chatController = new AbortController();
        $('#send-chat').prop('disabled', true).addClass('layui-btn-disabled');

        fetch(API + '/models/test-chat', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'text/event-stream'
            },
            body: JSON.stringify({ model_id: model.id, messages: chatMessages }),
            signal: chatController.signal
        }).then(function (response) {
            if (response.status === 401) {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
                return Promise.reject(new Error('unauthorized'));
            }

            var contentType = response.headers.get('Content-Type') || '';
            if (!response.ok || contentType.indexOf('text/event-stream') === -1) {
                return response.text().then(function (text) {
                    throw new Error(describeErrorBody(response.status, text));
                });
            }

            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer = '';

            function pump() {
                return reader.read().then(function (result) {
                    if (result.done) {
                        finish();
                        return;
                    }

                    buffer += decoder.decode(result.value, { stream: true });

                    // SSE 以空行分隔事件块
                    var blocks = buffer.split(/\r?\n\r?\n/);
                    buffer = blocks.pop();

                    blocks.forEach(function (block) {
                        var eventName = 'message';
                        var dataLine = '';

                        block.split('\n').forEach(function (line) {
                            if (line.indexOf('event:') === 0) {
                                eventName = $.trim(line.substring(6));
                            } else if (line.indexOf('data:') === 0) {
                                dataLine += $.trim(line.substring(5));
                            }
                        });

                        if (dataLine === '') return;

                        var data;
                        try { data = JSON.parse(dataLine); } catch (e) { return; }

                        if (eventName === 'delta') {
                            state.chunks++;
                            if (data.reasoning) {
                                state.fullThinking += (data.text || '');
                                streamEls.thinkingWrap.show();
                                streamEls.thinking.text(state.fullThinking);
                                streamEls.thinkingWrap.scrollTop(streamEls.thinkingWrap[0].scrollHeight);
                            } else {
                                state.fullContent += (data.text || '');
                                streamEls.content.text(state.fullContent);
                            }
                            $('#chat-box').scrollTop($('#chat-box')[0].scrollHeight);
                        } else if (eventName === 'warning') {
                            streamEls.content.append('<div class="error-text" style="margin-top:8px;">[警告] '
                                + escapeHtml(data.message || '') + '</div>');
                        } else if (eventName === 'done') {
                            state.usage = data.usage || null;
                            state.finishReason = data.finish_reason || null;
                            state.durationMs = data.duration_ms !== undefined ? data.duration_ms : null;
                            if (state.fullContent === '' && data.text) state.fullContent = data.text;
                            finish();
                        } else if (eventName === 'error') {
                            state.failed = true;
                            // 失败的一轮不能留在上下文里，否则后续每轮都会带上无效回复
                            chatMessages.pop();
                            streamEls.content.html('<span class="error-text">'
                                + escapeHtml(data.message || '测试失败') + '</span>');
                            if (data.detail) {
                                streamEls.content.append('<div class="error-detail">原始错误：'
                                    + escapeHtml(String(data.detail).substring(0, 300)) + '</div>');
                            }
                            finish();
                        }
                    });

                    return pump();
                });
            }

            return pump();
        }).catch(function (err) {
            if (err.name === 'AbortError') {
                if (!state.finished) {
                    streamEls.content.append('<div style="color:#ffb800;font-size:12px;">[已手动停止]</div>');
                }
                finish();
                return;
            }
            if (state.finished) return;
            state.finished = true;
            streamEls.content.html('<span class="error-text">请求失败：' + escapeHtml(err.message) + '</span>');
        }).finally(function () {
            $('#send-chat').prop('disabled', false).removeClass('layui-btn-disabled');
            chatController = null;
        });
    }

    // 发送入口：系统模型走基座内置测试，自定义上游按流式开关分流
    $('#send-chat').on('click', function () {
        var message = $.trim($('#chat-message').val());

        if (message === '') {
            layer.msg('请输入消息内容', { icon: 0 });
            return;
        }

        appendChat('user', message);
        chatMessages.push({ role: 'user', content: message });
        $('#chat-message').val('');
        $('#meta-stream-chat, #meta-chat-plain').hide().empty();

        if (isSystemMode()) {
            sendSystemStreamChat();
        } else if ($('input[name="stream_mode"]').prop('checked')) {
            sendStreamChat();
        } else {
            sendPlainChat();
        }
    });

    // 停止流式生成 / 清空对话
    $('#clear-chat').on('click', function () {
        if (chatController) chatController.abort();
        chatMessages = [];
        $('#chat-box').html('<div class="chat-empty">请输入消息开始测试</div>');
        $('#meta-stream-chat, #meta-chat-plain').hide().empty();
    });

    // 快捷短语：点击填入输入框
    $('.quick-phrase-tag').on('click', function () {
        $('#chat-message').val($(this).data('text')).focus();
    });

    /**
     * 计算两段向量的余弦相似度
     */
    function cosineSimilarity(a, b) {
        var dot = 0, normA = 0, normB = 0;
        var len = Math.min(a.length, b.length);

        for (var i = 0; i < len; i++) {
            dot += a[i] * b[i];
            normA += a[i] * a[i];
            normB += b[i] * b[i];
        }

        if (normA === 0 || normB === 0) return 0;

        return (dot / (Math.sqrt(normA) * Math.sqrt(normB))).toFixed(6);
    }

    /**
     * 普通代理测试的统一提交（向量 / 重排 / 图像 / 音频）
     *
     * wrapped=true：响应为 ApiResponse 包装（audio / video），code !== 0 走错误渲染；
     * wrapped=false：响应为上游 JSON 透传（embed / rerank / image），直接交给 render。
     *
     * @param {Object}  $btn     触发按钮
     * @param {string}  url      代理接口地址
     * @param {Object}  payload  请求参数
     * @param {string}  outSel   结果容器选择器
     * @param {string}  metaSel  元信息容器选择器
     * @param {boolean} wrapped  响应是否为 ApiResponse 包装
     * @param {Function} render  成功回调 (data, elapsed)
     */
    function runProxyTest($btn, url, payload, outSel, metaSel, wrapped, render) {
        var $out = $(outSel);
        var $meta = $(metaSel);

        $btn.prop('disabled', true).addClass('layui-btn-disabled');
        var loadIndex = layer.load(2);
        var started = Date.now();

        $out.removeClass('err').show().html('请求中…');
        $meta.hide().empty();

        $.ajax({
            url: url,
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);

                if (wrapped) {
                    if (res.code !== 0) {
                        showBizError($out, res);
                        return;
                    }
                    render(res.data, Date.now() - started);
                    return;
                }

                render(res, Date.now() - started);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                showBizError($out, { message: describeErrorBody(xhr.status, xhr.responseText) });
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            }
        });
    }

    /* ─────────── 向量模型 ─────────── */

    $('#btn-embed').on('click', function () {
        var $btn = $(this);
        var textA = $.trim($('#embed-text-a').val());

        if (textA === '') {
            layer.msg('请输入文本内容', { icon: 0 });
            return;
        }

        // 文本 A 必须，文本 B 可选
        var textB = $.trim($('#embed-text-b').val());

        if (isSystemMode()) {
            var systemPayload = systemModelPayload({ text_a: textA, text_b: textB });
            if (systemPayload === null) return;

            runProxyTest($btn, API + '/models/test-embed', systemPayload, '#result-embed', '#meta-embed', true, function (data, elapsed) {
                var $out = $('#result-embed').removeClass('err').show();
                var lines = ['向量条数：' + (data.count || 0), '向量维度：' + (data.dimensions || 0)];

                if (data.similarity !== null && data.similarity !== undefined) {
                    lines.push('余弦相似度：' + data.similarity);
                    lines.push(data.similarity > 0.8
                        ? '→ 两段文本语义高度接近，向量模型工作正常'
                        : (data.similarity < 0.3 ? '→ 相似度偏低，可检查是否用了正确的向量模型' : '→ 相似度合理'));
                }

                lines.push('向量前 8 维：[' + (data.preview || []).map(function (v) {
                    return Number(v).toFixed(4);
                }).join(', ') + ']');
                $out.html(escapeHtml(lines.join('\n')));

                renderMeta($('#meta-embed'), data, elapsed);
            });
            return;
        }

        // 自定义上游：拼成数组传给代理（上游 input 形态）
        var inputs = [textA];
        if (textB !== '') inputs.push(textB);

        var proxy = proxyPayload(true);
        if (proxy === null) return;
        proxy.input = inputs;

        runProxyTest($btn, API + '/api-test/embed', proxy, '#result-embed', '#meta-embed', false, function (data, elapsed) {
            var $out = $('#result-embed').removeClass('err').show();
            // 透传响应形态：{data: [{embedding: [...]}]}
            var vectors = (data.data || []).map(function (item) { return item.embedding || []; });

            if (vectors.length === 0) {
                $out.html('上游未返回向量数据');
                return;
            }

            var lines = ['向量条数：' + vectors.length, '向量维度：' + vectors[0].length];

            if (vectors.length === 2) {
                var similarity = cosineSimilarity(vectors[0], vectors[1]);
                lines.push('余弦相似度：' + similarity);
                lines.push(similarity > 0.8
                    ? '→ 两段文本语义高度接近，向量模型工作正常'
                    : (similarity < 0.3 ? '→ 相似度偏低，可检查是否用了正确的向量模型' : '→ 相似度合理'));
            }

            lines.push('向量前 8 维：[' + vectors[0].slice(0, 8).join(', ') + ']');
            $out.html(escapeHtml(lines.join('\n')));

            renderMeta($('#meta-embed'), data, elapsed);
        });
    });

    /* ─────────── 重排模型 ─────────── */

    $('#btn-rerank').on('click', function () {
        var $btn = $(this);
        var query = $.trim($('#rerank-query').val());

        // 候选文档按行拆分，空行忽略
        var documents = $.trim($('#rerank-docs').val()).split('\n')
            .map(function (line) { return $.trim(line); })
            .filter(function (line) { return line !== ''; });

        if (query === '' || documents.length === 0) {
            layer.msg('请填写查询语句与候选文档', { icon: 0 });
            return;
        }

        if (isSystemMode()) {
            var systemPayload = systemModelPayload({ query: query, documents: documents.join('\n') });
            if (systemPayload === null) return;

            runProxyTest($btn, API + '/models/test-rerank', systemPayload, '#result-rerank', '#meta-rerank', true, function (data, elapsed) {
                var rows = (data.items || []).map(function (item, i) {
                    return '<tr><td>' + (i + 1) + '</td><td>' + (item.index + 1) + '</td>'
                        + '<td>' + escapeHtml(String(item.score)) + '</td><td>' + escapeHtml(item.document || '') + '</td></tr>';
                }).join('');

                var table = '<table class="layui-table" style="margin:0;">'
                    + '<colgroup><col width="60"><col width="80"><col width="120"></colgroup>'
                    + '<thead><tr><th>排名</th><th>原始行号</th><th>相关度分数</th><th>文档内容</th></tr></thead>'
                    + '<tbody>' + (rows || '<tr><td colspan="4">无结果</td></tr>') + '</tbody></table>';

                $('#result-rerank').removeClass('err').show().css('white-space', 'normal').html(table);

                renderMeta($('#meta-rerank'), data, elapsed);
            });
            return;
        }

        var proxy = proxyPayload(true);
        if (proxy === null) return;
        proxy.query = query;
        proxy.documents = documents;

        runProxyTest($btn, API + '/api-test/rerank', proxy, '#result-rerank', '#meta-rerank', false, function (data, elapsed) {
            // 透传响应兼容 Jina / Cohere 两种形状：relevance_score 或 score，document.text 或按 index 回原文
            var rows = (data.results || []).map(function (item, i) {
                var docText = (item.document && (item.document.text || item.document.content))
                    || documents[item.index] || '';
                var score = item.relevance_score !== undefined ? item.relevance_score : (item.score !== undefined ? item.score : '');

                return '<tr><td>' + (i + 1) + '</td><td>' + (item.index + 1) + '</td>'
                    + '<td>' + escapeHtml(String(score)) + '</td><td>' + escapeHtml(docText) + '</td></tr>';
            }).join('');

            var table = '<table class="layui-table" style="margin:0;">'
                + '<colgroup><col width="60"><col width="80"><col width="120"></colgroup>'
                + '<thead><tr><th>排名</th><th>原始行号</th><th>相关度分数</th><th>文档内容</th></tr></thead>'
                + '<tbody>' + (rows || '<tr><td colspan="4">无结果</td></tr>') + '</tbody></table>';

            $('#result-rerank').removeClass('err').show().css('white-space', 'normal').html(table);

            renderMeta($('#meta-rerank'), data, elapsed);
        });
    });

    /* ─────────── 图像模型 ─────────── */

    $('#btn-image').on('click', function () {
        var $btn = $(this);
        var prompt = $.trim($('#image-prompt').val());

        if (prompt === '') {
            layer.msg('请输入提示词', { icon: 0 });
            return;
        }

        $('#img-grid').hide().empty();

        if (isSystemMode()) {
            var systemPayload = systemModelPayload({ prompt: prompt });
            if (systemPayload === null) return;

            var systemSize = $.trim($('#image-size').val());
            if (systemSize !== '') systemPayload.size = systemSize;

            runProxyTest($btn, API + '/models/test-image', systemPayload, '#result-image', '#meta-image', true, function (data, elapsed) {
                // 系统测试返回形态：{images: [{url}]}
                var images = (data.images || []).filter(function (img) { return img && img.url; });

                if (images.length === 0) {
                    $('#result-image').html('模型未返回图像').show();
                    return;
                }

                $('#result-image').hide().empty();

                var imgs = images.map(function (img) {
                    return '<img src="' + img.url + '" alt="生成结果">';
                }).join('');

                $('#img-grid').html(imgs).show();

                renderMeta($('#meta-image'), data, elapsed);
            });
            return;
        }

        var proxy = proxyPayload(true);
        if (proxy === null) return;
        proxy.prompt = prompt;

        var size = $.trim($('#image-size').val());
        if (size !== '') proxy.size = size;

        var n = parseInt($('#image-n').val(), 10);
        if (!isNaN(n) && n > 0) proxy.n = n;

        runProxyTest($btn, API + '/api-test/image', proxy, '#result-image', '#meta-image', false, function (data, elapsed) {
            // 透传响应形态：{data: [{url} | {b64_json}]}
            var images = (data.data || []).filter(function (img) { return img && (img.url || img.b64_json); });

            if (images.length === 0) {
                $('#result-image').html('模型未返回图像').show();
                return;
            }

            $('#result-image').hide().empty();

            var imgs = images.map(function (img) {
                var src = img.url ? img.url : ('data:image/png;base64,' + img.b64_json);
                return '<img src="' + src + '" alt="生成结果">';
            }).join('');

            $('#img-grid').html(imgs).show();

            renderMeta($('#meta-image'), data, elapsed);
        });
    });

    /* ─────────── 视频模型 ─────────── */

    // 视频生成耗时极长（服务端轮询上限 480 秒），前端超时设为 10 分钟
    var VIDEO_TIMEOUT_MS = 10 * 60 * 1000;
    var videoController = null;

    $('#btn-video').on('click', function () {
        var $btn = $(this);
        var prompt = $.trim($('#video-prompt').val());

        if (prompt === '') {
            layer.msg('请输入提示词', { icon: 0 });
            return;
        }

        var system = isSystemMode();
        var proxy = system ? systemModelPayload({ prompt: prompt }) : proxyPayload(true);
        if (proxy === null) return;
        proxy.prompt = prompt;

        var size = $.trim($('#video-size').val());
        if (size !== '') proxy.size = size;

        var seconds = parseInt($('#video-seconds').val(), 10);
        if (!isNaN(seconds) && seconds > 0) proxy.seconds = seconds;

        var mode = $.trim($('#video-mode').val());
        if (mode !== '') proxy.mode = mode;

        $btn.prop('disabled', true).addClass('layui-btn-disabled');
        $('#result-video').removeClass('err').show().html('请求中…（视频生成通常需要 1~10 分钟）');
        $('#video-player').hide().empty();
        $('#meta-video').hide().empty();

        var started = Date.now();

        videoController = new AbortController();
        var timer = setTimeout(function () {
            videoController.abort();
        }, VIDEO_TIMEOUT_MS);

        fetch(API + (system ? '/models/test-video' : '/api-test/video'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(proxy),
            signal: videoController.signal
        }).then(function (response) {
            clearTimeout(timer);

            return response.text().then(function (text) {
                var res;
                try { res = JSON.parse(text); } catch (e) {
                    throw new Error(describeErrorBody(response.status, text));
                }

                if (res.code !== 0) {
                    showBizError($('#result-video'), res);
                    return;
                }

                if (system) {
                    renderSystemVideoResult(res.data, Date.now() - started);
                } else {
                    renderProxyVideoResult(res.data, Date.now() - started);
                }
            });
        }).catch(function (err) {
            if (err.name === 'AbortError') {
                $('#result-video').addClass('err').html('请求超时（10 分钟）或已中止，可在供应商控制台凭任务 ID 查询');
            } else {
                $('#result-video').addClass('err').html('请求失败：' + escapeHtml(err.message));
            }
        }).finally(function () {
            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            videoController = null;
        });
    });

    /**
     * 渲染系统内置视频测试结果（与模型管理页测试一致：videos 数组 + task_id）
     */
    function renderSystemVideoResult(data, elapsed) {
        var $player = $('#video-player');
        var videos = (data.videos || []).map(function (v) {
            if (!v) return '';
            var src = v.url
                ? v.url
                : (v.b64 ? 'data:' + (v.mime || 'video/mp4') + ';base64,' + v.b64 : '');

            return src
                ? '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin:0 auto 12px;border-radius:4px;background:#000;"></video>'
                : '';
        }).filter(function (html) { return html !== ''; }).join('');

        $player.show().html((data.task_id
            ? '<div class="field-hint" style="margin-bottom:8px;">上游任务 ID：<code>' + escapeHtml(data.task_id)
                + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div>'
            : '') + videos);

        if (videos === '') {
            $('#result-video').html('上游未返回视频内容').show();
        } else {
            $('#result-video').hide().empty();
        }

        renderMeta($('#meta-video'), data, elapsed);
    }

    /**
     * 渲染视频结果：任务 ID 提示行 + 内嵌播放器（url 与 b64 数据 URL 均可播放）
     */
    function renderProxyVideoResult(data, elapsed) {
        var $player = $('#video-player');

        // 超时：任务可能仍在上游进行中，提示凭 ID 到上游查询
        if (data.state === 'timeout') {
            $('#result-video').removeClass('err').show().html(
                '视频生成超时（服务端轮询 8 分钟上限），任务可能仍在上游进行中。<br>'
                + '任务 ID：<code>' + escapeHtml(data.task_id || '') + '</code>（可稍后凭此 ID 到上游查询任务状态）'
            );
            return;
        }

        var video = data.video || {};
        var src = video.url
            ? video.url
            : (video.b64 ? 'data:' + (video.mime || 'video/mp4') + ';base64,' + video.b64 : '');

        $player.show().html((data.task_id
            ? '<div class="field-hint" style="margin-bottom:8px;">上游任务 ID：<code>' + escapeHtml(data.task_id)
                + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div>'
            : '') + (src
            ? '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin:0 auto 12px;border-radius:4px;background:#000;"></video>'
            : ''));

        if (src === '') {
            $('#result-video').html('上游未返回视频内容').show();
        } else {
            $('#result-video').hide().empty();
        }

        renderMeta($('#meta-video'), data, elapsed);
    }

    /* ─────────── 音频模型 ─────────── */

    $('#btn-audio').on('click', function () {
        var $btn = $(this);
        var input = $.trim($('#audio-input').val());

        if (input === '') {
            layer.msg('请输入合成文本', { icon: 0 });
            return;
        }

        var voice = $.trim($('#audio-voice').val());

        if (isSystemMode()) {
            var systemPayload = systemModelPayload({ input: input });
            if (systemPayload === null) return;
            if (voice !== '') systemPayload.voice = voice;

            runProxyTest($btn, API + '/models/test-audio', systemPayload, '#result-audio', '#meta-audio', true, function (data, elapsed) {
                var $player = $('#audio-player');
                // 系统测试返回形态：{audio: {url} | {b64, mime}}
                var audio = data.audio || {};
                var asrc = audio.url
                    ? audio.url
                    : (audio.b64 ? 'data:' + (audio.mime || 'audio/mpeg') + ';base64,' + audio.b64 : '');

                $player.show().html(asrc
                    ? '<audio src="' + asrc + '" controls style="width:100%;max-width:560px;display:block;margin:0 auto;"></audio>'
                    : '');

                if (asrc === '') {
                    $('#result-audio').html('上游未返回音频内容').show();
                } else {
                    $('#result-audio').hide().empty();
                }

                renderMeta($('#meta-audio'), data, elapsed);
            });
            return;
        }

        var proxy = proxyPayload(true);
        if (proxy === null) return;
        proxy.input = input;
        if (voice !== '') proxy.voice = voice;

        runProxyTest($btn, API + '/api-test/audio', proxy, '#result-audio', '#meta-audio', true, function (data, elapsed) {
            var $player = $('#audio-player');
            // 代理返回形态：{audio_data_url: 'data:<mime>;base64,...'}
            var asrc = data.audio_data_url || '';

            $player.show().html(asrc
                ? '<audio src="' + asrc + '" controls style="width:100%;max-width:560px;display:block;margin:0 auto;"></audio>'
                : '');

            if (asrc === '') {
                $('#result-audio').html('上游未返回音频内容').show();
            } else {
                $('#result-audio').hide().empty();
            }

            renderMeta($('#meta-audio'), data, elapsed);
        });
    });

    /* ─────────── 初始化 ─────────── */

    // 页面加载：预填接口地址（Blade 已输出默认值）与当前类型系统模型列表；密钥不回显明文，需手动填写
    loadModelOptions(currentType());
});
</script>
</body>
</html>
