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
        .test-card { border: 1px solid #e6e6e6; border-radius: 6px; padding: 18px; background: #fafbfc; }
        .test-card-title { font-size: 14px; font-weight: 600; color: #333; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #e6e6e6; }
        .test-field { margin-bottom: 14px; }
        .test-field label { display: block; font-size: 13px; color: #555; margin-bottom: 5px; font-weight: 500; }
        .test-field .layui-input, .test-field .layui-textarea, .test-field .layui-select { width: 100%; border-radius: 4px; border-color: #d9d9d9; }
        .test-field .layui-input:focus, .test-field .layui-textarea:focus { border-color: #1e9fff; }
        .test-inline { display: flex; gap: 10px; }
        .test-inline .test-field { flex: 1; }
        .test-tips { font-size: 12px; color: #aaa; margin-top: 4px; line-height: 1.6; }
        .test-panel { display: none; }
        .test-panel.active { display: block; }
        .panel-title { font-size: 14px; font-weight: 600; color: #333; margin-bottom: 12px; }
        .field-hint { color: #999; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        .result-box {
            background: #f7f8fa; border-radius: 4px; padding: 14px 16px; margin-top: 14px;
            font-size: 13px; line-height: 1.9; color: #333; white-space: pre-wrap;
            word-break: break-word; max-height: 480px; overflow: auto; min-height: 60px; display: none;
        }
        .result-box.err { background: #fff4f0; color: #FF5722; }
        .result-meta {
            display: flex; flex-wrap: wrap; gap: 16px; margin-top: 12px; display: none;
            font-size: 12px; color: #999; padding-top: 10px; border-top: 1px dashed #e8e8e8;
        }
        .result-meta span strong { color: #555; font-weight: 600; }
        .error-detail { margin-top: 8px; font-size: 12px; color: #999; word-break: break-all; }
        .img-grid { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
        .img-grid img { max-width: 240px; border-radius: 4px; border: 1px solid #eee; }
        .media-player { margin-top: 14px; }
        /* ── 语言模型多轮对话（复刻 Aiproxy 接口测试页） ── */
        .chat-container { border: 1px solid #e8e8e8; border-radius: 6px; background: #fff; display: flex; flex-direction: column; height: 576px; }
        .chat-messages { flex: 1; overflow-y: auto; padding: 15px; }
        .chat-empty { color: #bbb; text-align: center; margin-top: 170px; font-size: 14px; }
        .chat-msg { margin-bottom: 12px; animation: fadeIn 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        .chat-user-role { font-weight: 600; color: #333; font-size: 13px; margin-bottom: 4px; }
        .chat-user-bubble { background: #f5f5f5; padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; }
        .chat-assistant-role { font-weight: 600; color: #1e9fff; font-size: 13px; margin-bottom: 4px; }
        .chat-assistant-bubble { background: linear-gradient(135deg, #e8f4ff 0%, #f0f7ff 100%); padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; border-left: 3px solid #1e9fff; }
        .chat-thinking-wrap { margin: 0 0 6px 0; padding: 6px 8px; background: #f7f9fc; border-left: 2px solid #c5cdd9; border-radius: 3px; font-size: 12px; color: #8a94a6; font-style: italic; white-space: pre-wrap; word-break: break-word; max-height: 180px; overflow-y: auto; line-height: 1.5; }
        .chat-thinking-label { display: inline-block; font-style: normal; font-weight: 600; color: #9aa3b2; font-size: 11px; margin-right: 4px; letter-spacing: 0.5px; }
        .chat-assistant-bubble .md-content h1,
        .chat-assistant-bubble .md-content h2,
        .chat-assistant-bubble .md-content h3,
        .chat-assistant-bubble .md-content h4 { margin: 8px 0 4px; font-weight: 600; color: #333; }
        .chat-assistant-bubble .md-content p { margin: 4px 0; line-height: 1.6; }
        .chat-assistant-bubble .md-content ul,
        .chat-assistant-bubble .md-content ol { margin: 4px 0; padding-left: 20px; }
        .chat-assistant-bubble .md-content li { margin: 2px 0; }
        .chat-assistant-bubble .md-content pre { background: #1e1e1e; color: #d4d4d4; padding: 10px 12px; border-radius: 4px; overflow-x: auto; margin: 6px 0; font-size: 12px; line-height: 1.5; }
        .chat-assistant-bubble .md-content code { font-family: Consolas, 'Courier New', monospace; }
        .chat-assistant-bubble .md-content p > code,
        .chat-assistant-bubble .md-content li > code { background: #f0f0f0; padding: 1px 4px; border-radius: 3px; font-size: 12px; color: #d63384; }
        .chat-assistant-bubble .md-content pre code { background: none; padding: 0; color: inherit; font-size: 12px; }
        .chat-assistant-bubble .md-content table { border-collapse: collapse; margin: 6px 0; width: 100%; font-size: 12px; }
        .chat-assistant-bubble .md-content th,
        .chat-assistant-bubble .md-content td { border: 1px solid #ddd; padding: 4px 8px; text-align: left; }
        .chat-assistant-bubble .md-content th { background: #f5f5f5; font-weight: 600; }
        .chat-assistant-bubble .md-content blockquote { margin: 6px 0; padding: 4px 12px; border-left: 3px solid #1e9fff; color: #666; background: #f8f9fa; }
        .chat-assistant-bubble .md-content hr { border: none; border-top: 1px solid #e0e0e0; margin: 10px 0; }
        .quick-phrases { padding: 8px 15px 0; display: flex; flex-wrap: wrap; gap: 8px; }
        .quick-phrase-tag { display: inline-block; padding: 3px 12px; background: #f0f7ff; border: 1px solid #d6e8ff; border-radius: 14px; color: #1e9fff; font-size: 12px; cursor: pointer; transition: all 0.2s; white-space: nowrap; user-select: none; }
        .quick-phrase-tag:hover { background: #e6f3ff; border-color: #1e9fff; }
        .chat-input-area { padding: 12px 15px; border-top: 1px solid #e8e8e8; background: #fafbfc; border-radius: 0 0 6px 6px; }
        .chat-input-row { display: flex; gap: 10px; align-items: flex-end; }
        .chat-textarea { flex: 1; border-radius: 4px; border-color: #d9d9d9; font-size: 13px; }
        .chat-textarea:focus { border-color: #1e9fff; }
        .chat-actions { display: flex; gap: 8px; }
        .stream-indicator { display: inline-block; width: 6px; height: 6px; background: #1e9fff; border-radius: 50%; margin-right: 6px; animation: pulse 1s infinite; vertical-align: middle; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.3; } }
        .error-text { color: #ff4d4f; }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body" style="padding:20px;">

            <div style="display:flex;align-items:center;margin-bottom:14px;">
                <div style="flex:1;font-size:13px;color:#666;">
                    接口测试加强版：左侧选择模型类型与模型，右侧按类型测试。RAG 检索、决策测试与结构化输出请前往
                    <a href="/admin/cmspro/aibase/workbench" style="color:#1E9FFF;">测试工作台</a>
                </div>
            </div>

            <div class="test-layout">
                <!-- 左侧：接口配置卡 -->
                <div class="test-config">
                    <div class="test-card">
                        <div class="test-card-title">接口配置</div>
                        <form class="layui-form" lay-filter="apiTestForm">
                            <div class="test-field">
                                <label>模型类型</label>
                                <select name="model_type" lay-filter="modelType">
                                    <option value="language">语言模型</option>
                                    <option value="embedding">向量模型</option>
                                    <option value="rerank">重排模型</option>
                                    <option value="image">图像模型</option>
                                    <option value="video">视频模型</option>
                                    <option value="audio">音频模型</option>
                                </select>
                                <div class="test-tips">切换类型会刷新右侧测试面板与模型列表</div>
                            </div>
                            <div class="test-field">
                                <label>模型</label>
                                <select name="model_id" id="modelSelect" lay-filter="modelSelect">
                                    <option value="0">使用默认语言模型</option>
                                </select>
                                <div class="test-tips">来自基座「模型管理」中已启用的模型，按类型过滤</div>
                            </div>

                            {{-- 语言类附加参数：仅语言模型类型显示 --}}
                            <div id="language-params">
                                <div class="test-field">
                                    <label>温度</label>
                                    <input type="number" name="temperature" class="layui-input" step="0.1" min="0" max="2" placeholder="留空使用默认" autocomplete="off">
                                    <div class="test-tips">采样温度 0~2，留空则不传该参数</div>
                                </div>
                                <div class="test-field">
                                    <label>最大输出</label>
                                    <input type="number" name="max_tokens" class="layui-input" min="1" placeholder="留空使用默认" autocomplete="off">
                                    <div class="test-tips">单次回复的输出 token 上限，留空则不传该参数</div>
                                </div>
                                <div class="test-field">
                                    <label>流式输出</label>
                                    <input type="checkbox" name="stream_mode" lay-skin="switch" lay-text="开|关" lay-filter="streamMode" checked>
                                    <div class="test-tips">开启走 SSE 流式接口（逐字输出），关闭走普通对话接口</div>
                                </div>
                                <div class="test-field">
                                    <label>JSON 输出</label>
                                    <input type="checkbox" name="json_output" lay-skin="switch" lay-text="开|关" lay-filter="jsonOutput">
                                    <div class="test-tips">要求模型按 JSON 格式返回，仅语言模型生效</div>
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

    // 类型 → 默认模型提示语（下拉第一项）
    var TYPE_LABELS = {
        language: '语言模型', embedding: '向量模型', rerank: '重排模型',
        image: '图像模型', video: '视频模型', audio: '音频模型'
    };

    function currentType() {
        return $('select[name="model_type"]').val();
    }

    function currentModelId() {
        return parseInt($('#modelSelect').val(), 10) || 0;
    }

    /**
     * 按类型加载模型下拉
     *
     * 模型列表来自基座模型接口（仅返回已启用的模型），
     * 类型切换时重新拉取，保证下拉与当前测试类型匹配。
     */
    function loadModelOptions(type) {
        $.get(API + '/models/options', { type: type }, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载模型列表失败', { icon: 2, time: 2000 });
                return;
            }

            var html = '<option value="0">使用默认' + TYPE_LABELS[type] + '</option>';
            res.data.forEach(function (m) {
                html += '<option value="' + m.id + '">' + escapeHtml(m.name)
                    + '（' + escapeHtml(m.provider_name) + '）</option>';
            });

            $('#modelSelect').html(html);
            form.render('select');
        });
    }

    // 类型切换：刷新模型下拉 + 切换右侧面板 + 语言参数显隐
    form.on('select(modelType)', function (data) {
        var type = data.value;

        $('.test-panel').removeClass('active');
        $('.test-panel[data-type="' + type + '"]').addClass('active');

        $('#language-params').toggle(type === 'language');

        loadModelOptions(type);
    });

    form.render();

    /**
     * 统一渲染结果元信息（用量 / 耗时 / 结束原因）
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
            parts.push('<span>结束原因：<strong>' + escapeHtml(data.finish_reason) + '</strong></span>');
        }

        $meta.show().html(parts.join(''));
    }

    /**
     * 统一渲染业务错误（code !== 0）
     *
     * 错误信息优先取 message，附带错误类型与详情（detail），
     * 校验错误时 data 是「字段 → 信息数组」结构，取第一条展示。
     */
    function showBizError($out, res) {
        var html = escapeHtml(res.message || '测试失败');

        if (res.data && res.data.error_type) {
            html += ' <code style="color:#999;">[' + escapeHtml(res.data.error_type) + ']</code>';
        }
        if (res.data && res.data.detail) {
            html += '<div class="error-detail">详情：' + escapeHtml(String(res.data.detail).substring(0, 500)) + '</div>';
        }

        $out.addClass('err').html(html).show();
    }

    // ─────────── 语言模型：多轮对话 ───────────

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
    function appendChatError(message, detail) {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();

        var html = '<span class="error-text">' + escapeHtml(message) + '</span>';
        if (detail) {
            html += ' <code style="color:#999;">[' + escapeHtml(detail) + ']</code>';
        }

        box.append('<div class="chat-msg"><div class="chat-assistant-role">助手</div>'
            + '<div class="chat-assistant-bubble">' + html + '</div></div>');
        box.scrollTop(box[0].scrollHeight);
    }

    /**
     * 收集语言类公共参数
     *
     * 温度 / 最大输出留空不下发；JSON 输出开关开启时携带 json_output。
     */
    function languagePayload() {
        var payload = {};

        if (currentModelId() > 0) payload.model_id = currentModelId();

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
     * 流式对话：fetch + ReadableStream 手工解析 SSE
     *
     * EventSource 只支持 GET，而这里需要 POST 传参，所以按行解析。
     */
    function sendStreamChat() {
        var payload = languagePayload();
        payload.messages = chatMessages;

        var streamEls = appendStreamChat();
        var started = Date.now();
        var fullContent = '';
        var fullThinking = '';
        // done 事件与流关闭可能先后触发，用标记保证收尾只执行一次
        var finished = false;

        // 收尾：渲染 markdown 正文、记录多轮上下文、展示用量
        function finish(doneData) {
            if (finished) return;
            finished = true;

            if (fullContent !== '') {
                chatMessages.push({ role: 'assistant', content: fullContent });
                streamEls.mdContent.html(renderMarkdown(fullContent));
            } else if (streamEls.content.text() === '') {
                streamEls.content.html('<span class="error-text">（模型未返回内容）</span>');
            }

            if (doneData) {
                renderChatMeta($('#meta-stream-chat'), doneData, Date.now() - started, doneData.chunks || 0);
            }
        }

        $('#send-chat').prop('disabled', true).addClass('layui-btn-disabled');

        chatController = new AbortController();

        fetch(API + '/workbench/stream', {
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

            if (response.status === 403) {
                return response.json().then(function (body) {
                    throw new Error(body.message || '无权限使用测试工作台');
                });
            }

            // 非 SSE 响应（如无权限时返回 HTTP 200 的 JSON 错误体），直接抛业务提示
            var contentType = response.headers.get('Content-Type') || '';
            if (contentType.indexOf('text/event-stream') === -1) {
                return response.json().then(function (body) {
                    throw new Error(body.message || '请求被拒绝');
                });
            }

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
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

                    // 按空行切分事件块
                    var parts = buffer.split('\n\n');
                    buffer = parts.pop();

                    parts.forEach(function (block) {
                        handleStreamEvent(block, {
                            delta: function (data) {
                                if (data.reasoning && data.text) {
                                    fullThinking += data.text;
                                    streamEls.thinkingWrap.show();
                                    streamEls.thinking.text(fullThinking);
                                    streamEls.thinkingWrap.scrollTop(streamEls.thinkingWrap[0].scrollHeight);
                                }
                                if (data.text) {
                                    fullContent += data.text;
                                    streamEls.content.text(fullContent);
                                }
                                $('#chat-box').scrollTop($('#chat-box')[0].scrollHeight);
                            },
                            error: function (data) {
                                streamEls.content.append('<div class="error-text" style="margin-top:8px;">[错误] '
                                    + escapeHtml(data.message || '未知错误') + ' <code style="color:#999;">'
                                    + escapeHtml(data.type || '') + '</code></div>');
                            },
                            done: finish
                        });
                    });

                    return pump();
                });
            }

            return pump();
        }).catch(function (err) {
            if (err.name === 'AbortError') {
                streamEls.content.append('<div style="color:#ffb800;font-size:12px;">[已手动停止]</div>');
                return;
            }
            streamEls.content.html('<span class="error-text">流式请求失败：' + escapeHtml(err.message) + '</span>');
        }).finally(function () {
            $('#send-chat').prop('disabled', false).removeClass('layui-btn-disabled');
            chatController = null;
        });
    }

    /**
     * 解析单个 SSE 事件块并分发
     *
     * @param {string}  block    事件块（event: xx + data: {...}）
     * @param {Object}  handlers 事件处理器：delta 增量 / error 错误 / done 结束
     */
    function handleStreamEvent(block, handlers) {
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
        try {
            data = JSON.parse(dataLine);
        } catch (e) {
            return;
        }

        if (eventName === 'delta') {
            handlers.delta(data);
        } else if (eventName === 'error') {
            handlers.error(data);
        } else if (eventName === 'done') {
            handlers.done(data);
        }
    }

    /**
     * 非流式对话：普通 AJAX，一次性返回完整回复
     */
    function sendPlainChat() {
        var payload = languagePayload();
        payload.messages = chatMessages;

        var loadIndex = layer.load(2);
        var started = Date.now();

        $.ajax({
            url: API + '/workbench/chat',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);

                if (res.code !== 0) {
                    appendChatError(res.message || '测试失败', res.data && res.data.error_type ? res.data.error_type : '');
                    return;
                }

                var data = res.data;
                appendChat('assistant', data.text || '');
                chatMessages.push({ role: 'assistant', content: data.text || '' });

                renderMeta($('#meta-chat-plain'), data, Date.now() - started);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || '请求失败';
                appendChatError(msg);
            }
        });
    }

    // 发送入口：按流式开关分流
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

        if ($('input[name="stream_mode"]').prop('checked')) {
            sendStreamChat();
        } else {
            sendPlainChat();
        }
    });

    // 停止流式生成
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

    // ─────────── 向量模型 ───────────

    $('#btn-embed').on('click', function () {
        var $btn = $(this);
        var textA = $.trim($('#embed-text-a').val());

        if (textA === '') {
            layer.msg('请输入文本内容', { icon: 0 });
            return;
        }

        var payload = { text_a: textA };
        var textB = $.trim($('#embed-text-b').val());
        if (textB !== '') payload.text_b = textB;
        if (currentModelId() > 0) payload.model_id = currentModelId();

        runSimpleTest($btn, API + '/workbench/embed', payload, '#result-embed', '#meta-embed', function (data, elapsed) {
            var $out = $('#result-embed').removeClass('err').show();
            var lines = ['向量条数：' + data.count, '向量维度：' + data.dimensions];

            if (data.similarity !== null && data.similarity !== undefined) {
                lines.push('余弦相似度：' + data.similarity);
                lines.push(data.similarity > 0.8
                    ? '→ 两段文本语义高度接近，向量模型工作正常'
                    : (data.similarity < 0.3 ? '→ 相似度偏低，可检查是否用了正确的向量模型' : '→ 相似度合理'));
            }

            lines.push('向量前 8 维：[' + (data.preview || []).join(', ') + ']');
            $out.html(escapeHtml(lines.join('\n')));

            renderMeta($('#meta-embed'), data, elapsed);
        });
    });

    // ─────────── 重排模型 ───────────

    $('#btn-rerank').on('click', function () {
        var $btn = $(this);
        var query = $.trim($('#rerank-query').val());
        var documents = $.trim($('#rerank-docs').val());

        if (query === '' || documents === '') {
            layer.msg('请填写查询语句与候选文档', { icon: 0 });
            return;
        }

        var payload = { query: query, documents: documents };
        if (currentModelId() > 0) payload.model_id = currentModelId();

        runSimpleTest($btn, API + '/workbench/rerank', payload, '#result-rerank', '#meta-rerank', function (data, elapsed) {
            var rows = (data.items || []).map(function (item, i) {
                return '<tr><td>' + (i + 1) + '</td><td>' + (item.index + 1) + '</td>'
                    + '<td>' + item.score + '</td><td>' + escapeHtml(item.document) + '</td></tr>';
            }).join('');

            var table = '<table class="layui-table" style="margin:0;">'
                + '<colgroup><col width="60"><col width="80"><col width="120"></colgroup>'
                + '<thead><tr><th>排名</th><th>原始行号</th><th>相关度分数</th><th>文档内容</th></tr></thead>'
                + '<tbody>' + (rows || '<tr><td colspan="4">无结果</td></tr>') + '</tbody></table>';

            $('#result-rerank').removeClass('err').show().css('white-space', 'normal').html(table);

            renderMeta($('#meta-rerank'), data, elapsed);
        });
    });

    // ─────────── 图像模型 ───────────

    $('#btn-image').on('click', function () {
        var $btn = $(this);
        var prompt = $.trim($('#image-prompt').val());

        if (prompt === '') {
            layer.msg('请输入提示词', { icon: 0 });
            return;
        }

        var payload = { prompt: prompt };
        var size = $.trim($('#image-size').val());
        if (size !== '') payload.size = size;

        var n = parseInt($('#image-n').val(), 10);
        if (!isNaN(n) && n > 0) payload.n = n;

        if (currentModelId() > 0) payload.model_id = currentModelId();

        $('#img-grid').hide().empty();
        runSimpleTest($btn, API + '/workbench/image', payload, '#result-image', '#meta-image', function (data, elapsed) {
            var images = data.images || [];
            var $out = $('#result-image');

            if (images.length === 0) {
                $out.html('模型未返回图像').show();
                return;
            }

            $out.hide().empty();

            // 后端可能给 url，也可能只给裸 base64，统一兜住
            var imgs = images.map(function (img) {
                var src = img.url ? img.url : ('data:image/png;base64,' + img.b64);
                return '<img src="' + src + '" alt="生成结果">';
            }).join('');

            $('#img-grid').html(imgs).show();

            renderMeta($('#meta-image'), data, elapsed);
        });
    });

    // ─────────── 视频模型 ───────────

    // 视频生成耗时极长，前端超时设为 10 分钟（后端已放开执行时限）
    var VIDEO_TIMEOUT_MS = 10 * 60 * 1000;
    var videoController = null;

    $('#btn-video').on('click', function () {
        var $btn = $(this);
        var prompt = $.trim($('#video-prompt').val());

        if (prompt === '') {
            layer.msg('请输入提示词', { icon: 0 });
            return;
        }

        var payload = { prompt: prompt };

        var size = $.trim($('#video-size').val());
        if (size !== '') payload.size = size;

        var seconds = parseInt($('#video-seconds').val(), 10);
        if (!isNaN(seconds) && seconds > 0) payload.seconds = seconds;

        var mode = $.trim($('#video-mode').val());
        if (mode !== '') payload.mode = mode;

        if (currentModelId() > 0) payload.model_id = currentModelId();

        $btn.prop('disabled', true).addClass('layui-btn-disabled');
        $('#result-video').removeClass('err').show().html('请求中…（视频生成通常需要 1~10 分钟）');
        $('#video-player').hide().empty();
        $('#meta-video').hide().empty();

        var started = Date.now();

        videoController = new AbortController();
        var timer = setTimeout(function () {
            videoController.abort();
        }, VIDEO_TIMEOUT_MS);

        fetch(API + '/workbench/video', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(payload),
            signal: videoController.signal
        }).then(function (response) {
            clearTimeout(timer);

            if (response.status === 401) {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
                return Promise.reject(new Error('unauthorized'));
            }

            return response.json().then(function (res) {
                if (res.code !== 0) {
                    showBizError($('#result-video'), res);
                    return;
                }

                renderVideoResult(res.data, Date.now() - started);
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
     * 渲染视频结果：上游任务 ID 提示行 + 内嵌播放器
     */
    function renderVideoResult(data, elapsed) {
        var $player = $('#video-player');
        var videos = data.videos || [];

        var players = videos.map(function (v) {
            var src = v.url
                ? v.url
                : 'data:' + (v.mime || 'video/mp4') + ';base64,' + v.b64;

            return '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin:0 auto 12px;border-radius:4px;background:#000;"></video>';
        }).join('');

        $player.show().html((data.task_id
            ? '<div class="field-hint" style="margin-bottom:8px;">上游任务 ID：<code>' + escapeHtml(data.task_id)
                + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div>'
            : '') + (players || ''));

        if (videos.length === 0) {
            $('#result-video').html('上游未返回视频内容').show();
        } else {
            $('#result-video').hide().empty();
        }

        renderMeta($('#meta-video'), data, elapsed);
    }

    // ─────────── 音频模型 ───────────

    $('#btn-audio').on('click', function () {
        var $btn = $(this);
        var input = $.trim($('#audio-input').val());

        if (input === '') {
            layer.msg('请输入合成文本', { icon: 0 });
            return;
        }

        var payload = { input: input };
        var voice = $.trim($('#audio-voice').val());
        if (voice !== '') payload.voice = voice;
        if (currentModelId() > 0) payload.model_id = currentModelId();

        runSimpleTest($btn, API + '/workbench/audio', payload, '#result-audio', '#meta-audio', function (data, elapsed) {
            var $player = $('#audio-player');
            var a = data.audio || {};
            var asrc = a.url
                ? a.url
                : (a.b64 ? 'data:' + (a.mime || 'audio/mpeg') + ';base64,' + a.b64 : '');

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

    /**
     * 普通类型测试的统一提交（向量 / 重排 / 图像 / 音频）
     *
     * 成功后交给 render 回调渲染；失败时写错误提示到结果框。
     *
     * @param {Object}  $btn     触发按钮
     * @param {string}  url      测试接口地址
     * @param {Object}  payload  请求参数
     * @param {string}  outSel   结果容器选择器
     * @param {string}  metaSel  元信息容器选择器
     * @param {Function} render  成功回调 (data, elapsed)
     */
    function runSimpleTest($btn, url, payload, outSel, metaSel, render) {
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

                if (res.code !== 0) {
                    showBizError($out, res);
                    return;
                }

                render(res.data, Date.now() - started);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || '请求失败';
                showBizError($out, { message: msg, data: xhr.responseJSON ? xhr.responseJSON.data : null });
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            }
        });
    }
});
</script>
</body>
</html>
