<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>测试工作台</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .tabs-nav { display: flex; gap: 4px; border-bottom: 1px solid whitesmoke; margin-bottom: 18px; flex-wrap: wrap; }
        .tabs-nav .tab {
            padding: 9px 18px; font-size: 14px; color: #5f5f5f; cursor: pointer;
            border-bottom: 2px solid transparent; margin-bottom: -1px;
        }
        .tabs-nav .tab:hover { color: #1E9FFF; }
        .tabs-nav .tab.active { color: #1E9FFF; border-bottom-color: #1E9FFF; font-weight: 600; }
        .panel { display: none; }
        .panel.active { display: block; }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        .result-box {
            background: whitesmoke; border-radius: 3px; padding: 14px 16px; margin-top: 14px;
            font-size: 13px; line-height: 1.9; color: #5f5f5f; white-space: pre-wrap;
            word-break: break-word; max-height: 480px; overflow: auto; min-height: 60px;
        }
        .result-box.err { background: rgba(255,87,34,.08); color: #FF5722; }
        .result-meta {
            display: flex; flex-wrap: wrap; gap: 16px; margin-top: 12px;
            font-size: 12px; color: #5f5f5f; padding-top: 10px; border-top: 1px dashed whitesmoke;
        }
        .result-meta span strong { color: #5f5f5f; font-weight: 600; }
        .chunk-item {
            background: #fff; border: 1px solid whitesmoke; border-radius: 3px;
            padding: 10px 12px; margin-bottom: 8px; font-size: 12px; line-height: 1.8;
        }
        .chunk-item .head { color: #1E9FFF; margin-bottom: 4px; }
        .chunk-item .body { color: #5f5f5f; }
        .img-preview { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
        .img-preview img { max-width: 240px; border-radius: 3px; border: 1px solid whitesmoke; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">

            <div class="layui-card">
        <div class="layui-card-body">

            <div style="display:flex;align-items:center;margin-bottom:14px;">
                <div style="flex:1;font-size:13px;color:#5f5f5f;">
                    用于验证各类能力是否可用。概率判断 / 单选 / 批量打分请前往
                    <a href="/admin/cmspro/aibase/workbench/decision" style="color:#1E9FFF;">决策工作台</a>
                </div>
            </div>

            <div class="tabs-nav" id="tabsNav">
                <div class="tab active" data-tab="chat"><i class="fa fa-comments-o"></i> 对话</div>
                <div class="tab" data-tab="stream"><i class="fa fa-bolt"></i> 流式</div>
                <div class="tab" data-tab="json"><i class="fa fa-code"></i> 结构化输出</div>
                <div class="tab" data-tab="embed"><i class="fa fa-arrows-h"></i> 向量</div>
                <div class="tab" data-tab="rerank"><i class="fa fa-sort-amount-desc"></i> 重排</div>
                <div class="tab" data-tab="image"><i class="fa fa-picture-o"></i> 图像</div>
        <div class="tab" data-tab="video"><i class="fa fa-video-camera"></i> 视频</div>
        <div class="tab" data-tab="audio"><i class="fa fa-volume-up"></i> 音频</div>
                <div class="tab" data-tab="rag"><i class="fa fa-search"></i> 单轮 RAG</div>
            </div>

            {{-- 对话 --}}
            <div class="panel active" data-panel="chat">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="language">
                                <option value="0">使用默认语言模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">系统提示</label>
                        <div class="layui-input-block">
                            <input type="text" name="system" placeholder="可选，如：你是资深文案专家" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">温度</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <input type="number" name="temperature" step="0.1" min="0" max="2" placeholder="默认" class="layui-input">
                        </div>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="number" name="max_tokens" min="1" placeholder="最大输出（可选）" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">内容</label>
                        <div class="layui-input-block">
                            <textarea name="prompt" placeholder="输入测试内容，如：用三句话介绍 PHP 的优势" class="layui-textarea" style="min-height:110px;">用三句话介绍 PHP 语言的优势。</textarea>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="chat">
                                <i class="layui-icon layui-icon-play"></i> 发送
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-chat" style="display:none;"></div>
                <div class="result-meta" id="meta-chat" style="display:none;"></div>
            </div>

            {{-- 流式 --}}
            <div class="panel" data-panel="stream">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="language">
                                <option value="0">使用默认语言模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">系统提示</label>
                        <div class="layui-input-block">
                            <input type="text" name="system" placeholder="可选" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">内容</label>
                        <div class="layui-input-block">
                            <textarea name="prompt" class="layui-textarea" style="min-height:100px;">用大约 200 字介绍 CMSPRO 的应用化架构，分成几段。</textarea>
                            <div class="field-hint">
                                验证流式链路：文字应逐字出现，而不是等全部生成完才一次性显示。
                                非流式测试通过不代表流式可用（SSE 解析、分片拼接完全不同）
                            </div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm" id="btnStream">
                                <i class="layui-icon layui-icon-play"></i> 开始流式
                            </button>
                            <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="btnStreamStop" style="display:none;">
                                <i class="layui-icon layui-icon-pause"></i> 停止
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-stream" style="display:none;min-height:80px;"></div>
                <div class="result-meta" id="meta-stream" style="display:none;"></div>
                <div id="warning-stream" style="margin-top:10px;"></div>
            </div>

            {{-- 结构化输出 --}}
            <div class="panel" data-panel="json">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="language">
                                <option value="0">使用默认语言模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">内容</label>
                        <div class="layui-input-block">
                            <textarea name="prompt" class="layui-textarea" style="min-height:110px;">从这句话中提取信息并以 JSON 返回：字段为 title（标题）、keywords（关键词数组）、sentiment（情感，取值 positive/neutral/negative）。
内容：CMSPRO 发布了全新的 AI 基座应用，让开发者接入大模型变得非常简单，社区反响热烈。</textarea>
                            <div class="field-hint">要求模型输出 JSON，验证模型是否支持结构化输出。基座会自动剥离代码栅栏并解析</div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="json">
                                <i class="layui-icon layui-icon-play"></i> 执行
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-json" style="display:none;"></div>
                <div class="result-meta" id="meta-json" style="display:none;"></div>
            </div>

            {{-- 向量 --}}
            <div class="panel" data-panel="embed">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="embedding">
                                <option value="0">使用默认向量模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">文本 A</label>
                        <div class="layui-input-block">
                            <textarea name="text_a" class="layui-textarea" style="min-height:70px;">如何申请退款</textarea>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">文本 B</label>
                        <div class="layui-input-block">
                            <textarea name="text_b" class="layui-textarea" style="min-height:70px;">退款流程是什么</textarea>
                            <div class="field-hint">两段文本会同时向量化并计算余弦相似度，用于判断向量模型是否正常工作</div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="embed">
                                <i class="layui-icon layui-icon-play"></i> 生成向量
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-embed" style="display:none;"></div>
                <div class="result-meta" id="meta-embed" style="display:none;"></div>
            </div>

            {{-- 重排 --}}
            <div class="panel" data-panel="rerank">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="rerank">
                                <option value="0">使用默认重排模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">查询</label>
                        <div class="layui-input-block">
                            <input type="text" name="query" value="如何退货" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">候选文档</label>
                        <div class="layui-input-block">
                            <textarea name="documents" class="layui-textarea" style="min-height:110px;">今天天气不错，适合外出散步。
商品签收后 7 天内可申请无理由退货，需保持包装完整。
退款将在审核通过后 3 个工作日内原路返回。
本店支持开具电子发票。</textarea>
                            <div class="field-hint">每行一个候选文档，结果按与查询的相关度降序排列</div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="rerank">
                                <i class="layui-icon layui-icon-play"></i> 重排
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-rerank" style="display:none;"></div>
                <div class="result-meta" id="meta-rerank" style="display:none;"></div>
            </div>

            {{-- 图像 --}}
            <div class="panel" data-panel="image">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="image">
                                <option value="0">使用默认图像模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">尺寸</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <select name="size">
                                <option value="">供应商默认</option>
                                <option value="1024x1024">1024×1024 方形</option>
                                <option value="1792x1024">1792×1024 横向</option>
                                <option value="1024x1792">1024×1792 纵向</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">提示词</label>
                        <div class="layui-input-block">
                            <textarea name="prompt" class="layui-textarea" style="min-height:90px;">一只戴着圆框眼镜的橘猫，坐在堆满代码书的书桌前，暖色台灯光，插画风格。</textarea>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="image">
                                <i class="layui-icon layui-icon-play"></i> 生成图像
                            </button>
                        </div>
                    </div>
                </form>
                <div class="img-preview" id="result-image"></div>
                <div class="result-box" id="result-image-text" style="display:none;"></div>
                <div class="result-meta" id="meta-image" style="display:none;"></div>
            </div>

            {{-- 视频测试 --}}
            <div class="panel" data-panel="video">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="video">
                                <option value="0">使用默认视频模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">参数</label>
                        <div class="layui-input-inline" style="width:220px;">
                            <input type="text" name="size" placeholder="尺寸，如 1280x720（留空用默认）" class="layui-input">
                        </div>
                        <div class="layui-input-inline" style="width:150px;">
                            <input type="number" name="seconds" min="1" max="60" placeholder="时长（秒）" class="layui-input">
                        </div>
                        <div class="layui-input-inline" style="width:180px;">
                            <input type="text" name="mode" placeholder="模式，如 text/keyframe/reference" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">提示词</label>
                        <div class="layui-input-block">
                            <textarea name="prompt" class="layui-textarea" style="min-height:90px;">一只橘猫在键盘上敲代码，镜头缓缓推近，赛博朋克夜景背景。</textarea>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="video">
                                <i class="layui-icon layui-icon-play"></i> 生成视频
                            </button>
                            <span class="field-hint">视频生成通常需要 1~5 分钟</span>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-video" style="display:none;"></div>
                <div class="result-meta" id="meta-video" style="display:none;"></div>
            </div>

            {{-- 音频测试 --}}
            <div class="panel" data-panel="audio">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="audio">
                                <option value="0">使用默认音频模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">音色</label>
                        <div class="layui-input-inline" style="width:220px;">
                            <select name="voice">
                                <option value="">供应商默认</option>
                                <option value="alloy">alloy</option>
                                <option value="echo">echo</option>
                                <option value="fable">fable</option>
                                <option value="onyx">onyx</option>
                                <option value="nova">nova</option>
                                <option value="shimmer">shimmer</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">合成文本</label>
                        <div class="layui-input-block">
                            <textarea name="input" class="layui-textarea" style="min-height:90px;">AI 基座为所有应用提供统一的语音合成能力。</textarea>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="audio">
                                <i class="layui-icon layui-icon-play"></i> 合成语音
                            </button>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-audio" style="display:none;"></div>
                <div class="result-meta" id="meta-audio" style="display:none;"></div>
            </div>

            {{-- RAG --}}
            <div class="panel" data-panel="rag">
                <form class="layui-form">
                    <div class="layui-form-item">
                        <label class="layui-form-label">向量模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="embedding">
                                <option value="0">使用默认向量模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">语言模型</label>
                        <div class="layui-input-block">
                            <select class="model-select" data-type="language">
                                <option value="0">使用默认语言模型</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-form-item layui-form-text">
                        <label class="layui-form-label">知识内容</label>
                        <div class="layui-input-block">
                            <textarea name="knowledge" class="layui-textarea" style="min-height:130px;">CMSPRO 是一款基于 Laravel 的内容管理系统，采用应用化架构，每个功能以独立应用的形式安装在 app/Apps 目录下。

应用之间通过钩子系统与 Service 层协作，框架与应用保持单向依赖，应用可以调用框架能力，框架不会反向依赖应用。

AI基座应用为所有应用提供统一的 AI 能力，包括文本生成、向量化与 RAG 检索。业务应用只需调用统一的入口即可使用，无需自行配置模型密钥。

应用安装时会自动执行 Migrations 目录下的数据库迁移，卸载时回滚迁移并清理配置与菜单数据。</textarea>
                            <div class="field-hint">内容会被切分为片段并向量化入库，再根据问题检索并注入上下文</div>
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <label class="layui-form-label">提问</label>
                        <div class="layui-input-block">
                            <input type="text" name="question" value="应用之间是如何协作的？" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-form-item">
                        <div class="layui-input-block">
                            <button type="button" class="layui-btn layui-btn-sm btn-run" data-action="rag">
                                <i class="layui-icon layui-icon-play"></i> 检索并回答
                            </button>
                            <span style="color:#5f5f5f;font-size:12px;margin-left:8px;">需要在「模型管理」中配置向量模型</span>
                        </div>
                    </div>
                </form>
                <div class="result-box" id="result-rag" style="display:none;"></div>
                <div id="chunks-rag" style="margin-top:12px;"></div>
                <div class="result-meta" id="meta-rag" style="display:none;"></div>
            </div>

        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'util'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var escapeHtml = layui.util.escape;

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

    var API = '/admin/cmspro/aibase/api';

    // 标签切换
    $('#tabsNav .tab').on('click', function () {
        var tab = $(this).data('tab');
        $('#tabsNav .tab').removeClass('active');
        $(this).addClass('active');
        $('.panel').removeClass('active');
        $('.panel[data-panel="' + tab + '"]').addClass('active');
    });

    // 加载各类型的模型下拉（语言/向量/重排/图像/视频/音频）
    ['language', 'embedding', 'rerank', 'image', 'video', 'audio'].forEach(function (type) {
        $.get(API + '/models/options', { type: type }, function (res) {
            if (res.code !== 0 || !res.data) return;

            $('.model-select[data-type="' + type + '"]').each(function () {
                var $select = $(this);
                var html = '<option value="0">' + $select.find('option').first().text() + '</option>';
                res.data.forEach(function (m) {
                    html += '<option value="' + m.id + '">' + escapeHtml(m.name) + '（' + escapeHtml(m.provider_name) + '）</option>';
                });
                $select.html(html);
            });

            form.render('select');
        });
    });

    /**
     * 流式测试
     *
     * 用 fetch + ReadableStream 手工解析 SSE：EventSource 只支持 GET，
     * 而这里需要 POST 传参，所以自己按行解析。
     */
    var streamController = null;

    $('#btnStream').on('click', function () {
        var $panel = $('.panel[data-panel="stream"]');
        var prompt = $.trim($panel.find('[name="prompt"]').val());

        if (prompt === '') {
            layer.msg('请输入测试内容', { icon: 0 });
            return;
        }

        var payload = { prompt: prompt };

        var system = $.trim($panel.find('[name="system"]').val());
        if (system !== '') payload.system = system;

        var modelId = parseInt($panel.find('.model-select').val(), 10) || 0;
        if (modelId > 0) payload.model_id = modelId;

        var $result = $('#result-stream').removeClass('err').show().empty();
        var $meta = $('#meta-stream').hide().empty();
        $('#warning-stream').empty();

        $('#btnStream').prop('disabled', true).addClass('layui-btn-disabled');
        $('#btnStreamStop').show();

        streamController = new AbortController();
        var started = Date.now();
        var buffer = '';
        var text = '';

        fetch('/admin/cmspro/aibase/api/workbench/stream', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'text/event-stream'
            },
            body: JSON.stringify(payload),
            signal: streamController.signal
        }).then(function (response) {
            if (response.status === 401) {
                // fetch 不经过 $.ajaxSetup，需单独处理登录过期
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
                return Promise.reject(new Error('unauthorized'));
            }

            if (response.status === 403) {
                // 无权限（如缺少 workbench.use）：直接展示后端返回的提示
                return response.json().then(function (body) {
                    throw new Error(body.message || '无权限使用测试工作台');
                });
            }

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            var reader = response.body.getReader();
            var decoder = new TextDecoder();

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
                        handleEvent(block);
                    });

                    return pump();
                });
            }

            return pump();
        }).catch(function (err) {
            if (err.name === 'AbortError') {
                $result.append('<div style="color:#ffb800;margin-top:8px;font-size:12px;">[已手动停止]</div>');
                return;
            }
            $result.addClass('err').html(escapeHtml('流式请求失败：' + err.message));
        }).finally(function () {
            $('#btnStream').prop('disabled', false).removeClass('layui-btn-disabled');
            $('#btnStreamStop').hide();
            streamController = null;
        });

        function handleEvent(block) {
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
                text += data.text || '';
                // 推理内容用灰色区分，正文正常颜色
                if (data.reasoning) {
                    $result.append('<span style="color:#5f5f5f;">' + escapeHtml(data.text) + '</span>');
                } else {
                    $result.append(escapeHtml(data.text));
                }
                $result.scrollTop($result[0].scrollHeight);
            } else if (eventName === 'warning') {
                $('#warning-stream').append(
                    '<div style="background:rgba(255,184,0,.1);border:1px solid rgba(255,184,0,.3);color:#5f5f5f;' +
                    'border-radius:3px;padding:8px 12px;font-size:12px;margin-bottom:6px;">' +
                    '<i class="fa fa-exclamation-triangle"></i> ' + escapeHtml(data.message) +
                    ' <code style="color:#5f5f5f;">' + escapeHtml(data.code || '') + '</code></div>'
                );
            } else if (eventName === 'done') {
                renderMeta($meta, {
                    usage: data.usage,
                    finish_reason: data.finish_reason
                }, data.duration_ms || (Date.now() - started));

                $meta.append('<span>分片：<strong>' + (data.chunks || 0) + '</strong> 个</span>');
            } else if (eventName === 'error') {
                $result.addClass('err').append(
                    '<div style="margin-top:8px;">[错误] ' + escapeHtml(data.message || '未知错误') +
                    ' <code style="color:#5f5f5f;">' + escapeHtml(data.type || '') + '</code></div>'
                );
            }
        }

        function finish() {
            if (text === '' && $result.text() === '') {
                $result.html('（模型未返回内容）');
            }
        }
    });

    $('#btnStreamStop').on('click', function () {
        if (streamController) {
            streamController.abort();
        }
    });

    /**
     * 统一提交
     */
    $('.btn-run').on('click', function () {
        var $btn = $(this);
        var action = $btn.data('action');
        var $panel = $btn.closest('.panel');
        var payload = {};

        $panel.find('[name]').each(function () {
            var name = $(this).attr('name');
            var value = $(this).val();

            if (value === '' || value === null) return;

            if (['model_id'].indexOf(name) >= 0) {
                payload[name] = parseInt(value, 10) || 0;
            } else if (['temperature'].indexOf(name) >= 0) {
                payload[name] = parseFloat(value);
            } else if (['max_tokens'].indexOf(name) >= 0) {
                payload[name] = parseInt(value, 10);
            } else {
                payload[name] = value;
            }
        });

        // 语言模型 → model_id（回答用）；RAG 面板额外有向量模型 → embed_model_id（入库与检索用）
        var $langSelect = $panel.find('.model-select[data-type="language"]');
        var modelId = ($langSelect.length ? $langSelect : $panel.find('.model-select')).val();
        if (modelId && parseInt(modelId, 10) > 0) {
            payload.model_id = parseInt(modelId, 10);
        }

        if (action === 'rag') {
            var embedModelId = $panel.find('.model-select[data-type="embedding"]').val();
            if (embedModelId && parseInt(embedModelId, 10) > 0) {
                payload.embed_model_id = parseInt(embedModelId, 10);
            }
        }

        var $result = $('#result-' + action);
        var $meta = $('#meta-' + action);

        // 图像类型的「文字信息」与「图片网格」是两个容器：
        // img-preview 只放 <img>，提示/错误要写进 result-image-text。
        // 此前两者混用，$result.html('请求中…') 会在图片容器里塞纯文本，
        // 出图后再 hide() 把自己藏掉，导致只看到耗时看不到图
        var isImage = action === 'image';
        var $textBox = isImage ? $('#result-image-text') : $result;

        $btn.prop('disabled', true).addClass('layui-btn-disabled');
        var loadIndex = layer.load(2);

        if (isImage) {
            $('#result-image').empty();
            $textBox.removeClass('err').show().html('请求中…');
            $result.hide();
        } else {
            $result.removeClass('err').show().html('请求中…');
        }

        $meta.hide().empty();
        if (action === 'rag') {
            $('#chunks-rag').empty();
        }

        var started = Date.now();

        $.ajax({
            url: API + '/workbench/' + action,
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);

                if (res.code !== 0) {
                    $textBox.addClass('err').html(escapeHtml(res.message || '测试失败'));

                    if (isImage) {
                        // 失败时清空图片区，避免残留上一次的图让人误以为本次成功
                        $('#result-image').empty().hide();
                    }

                    if (res.data && res.data.error_type) {
                        $meta.show().html('<span>错误类型：<strong>' + escapeHtml(res.data.error_type) + '</strong></span>');
                    }
                    return;
                }

                renderResult(action, res.data, $result, $meta, Date.now() - started, $textBox);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                var msg = '请求失败';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    msg = errors[Object.keys(errors)[0]][0];
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                $textBox.addClass('err').html(escapeHtml(msg));

                if (isImage) {
                    $('#result-image').empty().hide();
                }
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            }
        });
    });

    /**
     * 渲染各类结果
     */
    function renderResult(action, data, $result, $meta, elapsed, $textBox) {
        // 图像类型：图片进 img-preview、文字进 result-image-text，
        // 其余类型的文字结果统一进 $result
        var $out = action === 'image' ? ($textBox || $('#result-image-text')) : $result;

        $out.removeClass('err').show();

        if (action === 'chat') {
            var html = escapeHtml(data.text || '（模型未返回内容）');
            if (data.reasoning) {
                html = '<div style="color:#5f5f5f;font-size:12px;padding-bottom:8px;border-bottom:1px dashed #e6e6e6;margin-bottom:10px;">' +
                    '<strong>推理过程：</strong>' + escapeHtml(data.reasoning) + '</div>' + html;
            }
            $out.html(html);
            renderMeta($meta, data, elapsed);
        } else if (action === 'json') {
            $out.html('<pre style="margin:0;font-size:12px;line-height:1.7;white-space:pre-wrap;">' +
                escapeHtml(JSON.stringify(data.data, null, 2)) + '</pre>');
            renderMeta($meta, data, elapsed);
        } else if (action === 'embed') {
            var lines = [
                '向量条数：' + data.count,
                '向量维度：' + data.dimensions
            ];
            if (data.similarity !== null && data.similarity !== undefined) {
                lines.push('余弦相似度：' + data.similarity);
                lines.push(data.similarity > 0.8
                    ? '→ 两段文本语义高度接近，向量模型工作正常'
                    : (data.similarity < 0.3 ? '→ 相似度偏低，可检查是否用了正确的向量模型' : '→ 相似度合理'));
            }
            lines.push('向量前 8 维：[' + (data.preview || []).join(', ') + ']');
            $out.html(escapeHtml(lines.join('\n')));
            renderMeta($meta, data, elapsed);
        } else if (action === 'rerank') {
            var rows = (data.items || []).map(function (item) {
                return '<div class="chunk-item">' +
                    '<div class="head">#' + (item.index + 1) + ' · 相关度 ' + item.score + '</div>' +
                    '<div class="body">' + escapeHtml(item.document) + '</div>' +
                    '</div>';
            }).join('');
            $out.html(rows || '无结果');
            renderMeta($meta, data, elapsed);
        } else if (action === 'video') {
            // 视频结果：内嵌播放器（url 优先，二进制内容转 data URL）
            var videos = data.videos || [];
            var players = videos.map(function (v) {
                var src = v.url
                    ? v.url
                    : 'data:' + (v.mime || 'video/mp4') + ';base64,' + v.b64;

                return '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin:0 auto 12px;border-radius:4px;background:#000;"></video>';
            }).join('');

            $out.html((data.task_id
                    ? '<div class="field-hint" style="margin-bottom:8px;">上游任务 ID：<code>' + escapeHtml(data.task_id) + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div>'
                    : '') + (players || '上游未返回视频内容'));
            renderMeta($meta, data, elapsed);
        } else if (action === 'audio') {
            // 音频结果：内嵌播放器
            var a = data.audio || {};
            var asrc = a.url
                ? a.url
                : (a.b64 ? 'data:' + (a.mime || 'audio/mpeg') + ';base64,' + a.b64 : '');

            $out.html(asrc
                ? '<audio src="' + asrc + '" controls style="width:100%;max-width:560px;display:block;margin:0 auto;"></audio>'
                : '上游未返回音频内容');
            renderMeta($meta, data, elapsed);
        } else if (action === 'image') {
            var images = data.images || [];

            if (images.length === 0) {
                // 上游 200 但没图：清掉图片区，把原因写在文字区
                $('#result-image').empty().hide();
                $out.html('模型未返回图像');
            } else {
                // 有图就把文字区收起、图片区展开——注意别把图片容器本身 hide 掉
                $out.hide().empty();

                var imgs = images.map(function (img) {
                    // 后端可能给 url，也可能只给裸 base64，这里统一兜住
                    var src = img.url
                        ? img.url
                        : ('data:image/png;base64,' + img.b64);
                    return '<img src="' + src + '" alt="生成结果">';
                }).join('');

                $('#result-image').html(imgs).show();
            }
            renderMeta($meta, data, elapsed);
        } else if (action === 'rag') {
            $out.html(escapeHtml(data.answer || '（模型未返回内容）'));

            var chunks = (data.chunks_hit || (data.context || []));
            var chunkHtml = '<div style="font-size:12px;color:#5f5f5f;margin-bottom:8px;">共切分 ' + data.chunks +
                ' 个片段，命中 ' + chunks.length + ' 个：</div>';

            chunkHtml += chunks.map(function (c, i) {
                return '<div class="chunk-item">' +
                    '<div class="head">片段 ' + (i + 1) + ' · 相关度 ' + c.score +
                    (c.title ? ' · ' + escapeHtml(c.title) : '') + '</div>' +
                    '<div class="body">' + escapeHtml(c.content) + '</div>' +
                    '</div>';
            }).join('');

            $('#chunks-rag').html(chunkHtml);
            renderMeta($meta, data, elapsed);
        }
    }

    function renderMeta($meta, data, elapsed) {
        var parts = [];

        parts.push('<span>耗时：<strong>' + elapsed + ' ms</strong></span>');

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
});
</script>
</body>
</html>