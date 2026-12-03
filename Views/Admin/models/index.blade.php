<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>模型管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        /* 模型对话测试弹层：左侧信息条 + 中间消息区 + 底部输入区 */
        .mt-wrap { display: flex; flex-direction: column; height: 100%; background: #fff; }
        .mt-head {
            flex-shrink: 0; padding: 8px 14px; background: #f7f9fc;
            border-bottom: 1px solid #ececec; font-size: 12px; color: #666;
        }
        .mt-head .mt-model { font-weight: 600; color: #333; font-size: 13px; }
        .mt-head .mt-tag {
            display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 3px;
            background: #eaf3ff; color: #1E9FFF; font-size: 11px;
        }
        .mt-messages {
            flex: 1; overflow-y: auto; padding: 14px 16px; min-height: 0;
        }
        .mt-empty { color: #bbb; text-align: center; padding-top: 80px; font-size: 13px; }
        .mt-msg { margin-bottom: 12px; }
        .mt-role { font-size: 12px; margin-bottom: 3px; color: #999; }
        .mt-bubble {
            display: inline-block; max-width: 88%; padding: 8px 12px; border-radius: 4px;
            font-size: 13px; line-height: 1.7; word-break: break-word; white-space: pre-wrap;
        }
        .mt-msg.user .mt-bubble { background: #f5f5f5; color: #333; }
        .mt-msg.assistant .mt-bubble {
            background: linear-gradient(135deg, #e8f4ff 0%, #f2f8ff 100%);
            border-left: 3px solid #1E9FFF; color: #333;
        }
        /* 推理内容与正文区分：同一条气泡内灰色呈现，不打断阅读节奏 */
        .mt-reasoning { color: #a0a8b4; font-style: italic; }
        .mt-bubble .md-content p { margin: 4px 0; }
        .mt-bubble .md-content pre {
            background: #1e1e1e; color: #d4d4d4; padding: 9px 11px; border-radius: 4px;
            overflow-x: auto; margin: 6px 0; font-size: 12px; white-space: pre;
        }
        .mt-bubble .md-content code { font-family: Consolas, 'Courier New', monospace; }
        .mt-bubble .md-content p > code, .mt-bubble .md-content li > code {
            background: #f0f0f0; padding: 1px 4px; border-radius: 3px; color: #d63384; font-size: 12px;
        }
        .mt-bubble .md-content pre code { background: none; color: inherit; padding: 0; }
        .mt-bubble .md-content ul, .mt-bubble .md-content ol { margin: 4px 0; padding-left: 20px; }
        .mt-error { color: #FF5722; }
        .mt-meta { margin-top: 6px; font-size: 11px; color: #b0b0b0; }
        .mt-input-area {
            flex-shrink: 0; padding: 10px 14px; border-top: 1px solid #ececec; background: #fafbfc;
        }
        .mt-phrases { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .mt-phrase {
            padding: 2px 10px; background: #f0f7ff; border: 1px solid #d6e8ff; border-radius: 12px;
            color: #1E9FFF; font-size: 12px; cursor: pointer; white-space: nowrap; user-select: none;
        }
        .mt-phrase:hover { background: #e6f3ff; border-color: #1E9FFF; }
        .mt-input-row { display: flex; gap: 8px; align-items: flex-end; }
        .mt-input-row textarea { flex: 1; resize: none; height: 56px; font-size: 13px; }
        .mt-input-row .layui-btn { flex-shrink: 0; }
        .mt-streaming-dot {
            display: inline-block; width: 6px; height: 6px; background: #1E9FFF;
            border-radius: 50%; margin-right: 5px; vertical-align: middle;
            animation: mtPulse 1s infinite;
        }
        @keyframes mtPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.25; } }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" action="">
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <input type="text" name="keyword" placeholder="模型名称 / 标识" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="type">
                            <option value="">全部类型</option>
                            @foreach($types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="capability">
                            <option value="">全部能力</option>
                            @foreach($capabilities as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="provider_id" id="search-provider">
                            <option value="">全部供应商</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="status">
                            <option value="">全部状态</option>
                            <option value="1">启用</option>
                            <option value="0">禁用</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm" lay-submit lay-filter="query">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                    <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary">
                        <i class="layui-icon layui-icon-refresh"></i> 重置
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="modelTable" lay-filter="modelTable"></table>
        </div>
    </div>

    <script type="text/html" id="modelToolbar">
        <button class="layui-btn layui-btn-sm" lay-event="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增模型
        </button>
        <button class="layui-btn layui-btn-sm layui-btn-normal" lay-event="discover">
            <i class="layui-icon layui-icon-find-fill"></i> 从供应商自动发现
        </button>
    </script>

    @verbatim
    <script type="text/html" id="statusTpl">
        <input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="modelStatus" data-id="{{ d.id }}" {{ d.status === 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="nameTpl">
        <div>
            <span style="font-weight:600;color:#333;">{{ d.name }}</span>
            {{# if(d.is_default){ }}
            <span class="layui-badge layui-bg-orange" style="margin-left:6px;">默认</span>
            {{# } }}
        </div>
        <div style="color:#999;font-size:12px;margin-top:2px;">{{ d.model_key }}</div>
    </script>

    <script type="text/html" id="typeTpl">
        {{# var colors = { language:'layui-bg-blue', embedding:'layui-bg-green', rerank:'layui-bg-purple', image:'layui-bg-orange' }; }}
        <span class="layui-badge {{ colors[d.type] || 'layui-bg-gray' }}">{{ d.type_label }}</span>
    </script>

    <script type="text/html" id="abilityTpl">
        {{# var labels = { stream:'流式', tools:'工具', json:'JSON', vision:'视觉', reasoning:'推理' }; }}
        {{# layui.each(d.abilities, function(k, v){ }}
        {{# if(v){ }}
        <span class="layui-badge layui-bg-cyan" style="margin:1px 2px;font-weight:400;">{{ labels[k] || k }}</span>
        {{# } }}
        {{# }); }}
        {{# if(!d.abilities || Object.keys(d.abilities).length === 0){ }}
        <span style="color:#bbb;">-</span>
        {{# } }}
    </script>

    <script type="text/html" id="modelBar">
        <a data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-xs layui-btn-normal" lay-event="test">测试</a>
        <a data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
        <a data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
{{-- 对话测试回复渲染 Markdown；未加载时前端自动退化为纯文本 --}}
<script src="{{ asset('CmsProUi/component/marked/marked.min.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;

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

    var API = '/admin/cmspro/aibase/api/models';
    var PROVIDER_API = '/admin/cmspro/aibase/api/providers';

    // 供应商下拉
    $.get(PROVIDER_API, { limit: 100 }, function (res) {
        if (res.code === 0 && res.data) {
            var html = '<option value="">全部供应商</option>';
            res.data.forEach(function (p) {
                html += '<option value="' + p.id + '">' + layui.util.escape(p.name) + '</option>';
            });
            $('#search-provider').html(html);
            form.render('select');

            // 从供应商页跳转过来时带上过滤条件
            var presetProvider = new URLSearchParams(window.location.search).get('provider_id');
            if (presetProvider) {
                $('#search-provider').val(presetProvider);
                form.render('select');
                table.reload('modelTable', { where: { provider_id: presetProvider }, page: { curr: 1 } });
            }
        }
    });

    table.render({
        elem: '#modelTable',
        url: API,
        // 分页参数名与后端保持一致（后端统一读 per_page）
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { title: 'ID', field: 'id', width: 70, align: 'center', sort: true },
            { title: '模型', minWidth: 220, templet: '#nameTpl' },
            { title: '供应商', field: 'provider_name', width: 160, templet: function (d) {
                var warn = d.provider_status === 1 ? '' : '<i class="fa fa-exclamation-triangle" style="color:#FF5722;margin-left:4px;" title="供应商已停用"></i>';
                return layui.util.escape(d.provider_name) + warn;
            } },
            { title: '类型', width: 100, align: 'center', templet: '#typeTpl' },
            { title: '能力', minWidth: 220, templet: '#abilityTpl' },
            { title: '上下文', field: 'context_window', width: 100, align: 'center', templet: function (d) {
                return d.context_window > 0 ? (d.context_window >= 1000 ? (d.context_window / 1000) + 'K' : d.context_window) : '-';
            } },
            { title: '维度', field: 'dimensions', width: 80, align: 'center', templet: function (d) {
                return d.type === 'embedding' && d.dimensions > 0 ? d.dimensions : '-';
            } },
            { title: '状态', width: 110, align: 'center', templet: '#statusTpl' },
            { title: '操作', toolbar: '#modelBar', width: 175, align: 'center', fixed: 'right' }
        ]],
        skin: false,
        toolbar: '#modelToolbar',
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter'],
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.count || 0,
                data: res.data || []
            };
        },
        done: function () {
            // 行内操作按权限隐藏（后端仍有校验，这里只减少误点）
            $('.layui-table-body a[data-permission]').each(function () {
                if (!window.hasPermission($(this).data('permission'))) {
                    $(this).hide();
                }
            });
        }
    });

    form.on('submit(query)', function (data) {
        table.reload('modelTable', { where: data.field, page: { curr: 1 } });
        return false;
    });

    function openForm(id) {
        var url = '/admin/cmspro/aibase/models/form' + (id ? '?id=' + id : '');
        layer.open({
            type: 2,
            title: id ? '编辑模型' : '新增模型',
            area: ['96%', '96%'],
            content: url,
            end: function () { table.reload('modelTable'); }
        });
    }

    /**
     * 模型对话测试弹层
     *
     * 用 layer type:1 内嵌 HTML 而不是跳转页面：管理员点「测试」时关注的是
     * 这一行模型能不能用，跳走再返回会丢列表状态（筛选、页码、滚动位置）。
     */
    function openTest(model) {
        if (model.type !== 'language') {
            layer.msg('只有语言模型支持对话测试，当前类型：' + (model.type_label || model.type), { icon: 0, time: 3000 });
            return;
        }

        // 会话消息：只保留 role/content，供多轮上下文使用
        var history = [];

        var html =
            '<div class="mt-wrap">' +
            '  <div class="mt-head">' +
            '    <span class="mt-model">' + layui.util.escape(model.name) + '</span>' +
            '    <span class="mt-tag">' + layui.util.escape(model.model_key) + '</span>' +
            '    <span style="margin-left:8px;">' + layui.util.escape(model.provider_name || '') + '</span>' +
            (model.provider_status === 1 ? '' : '<span style="color:#FF5722;margin-left:6px;"><i class="fa fa-exclamation-triangle"></i> 供应商已停用</span>') +
            '  </div>' +
            '  <div class="mt-messages" id="mtMessages">' +
            '    <div class="mt-empty">输入消息开始测试该模型</div>' +
            '  </div>' +
            '  <div class="mt-input-area">' +
            '    <div class="mt-phrases">' +
            '      <span class="mt-phrase" data-text="你是什么模型，什么版本？上下文窗口和最大输出分别是多少 token？请给出实际数值">询问模型</span>' +
            '      <span class="mt-phrase" data-text="请用三点总结人工智能的发展趋势">总结趋势</span>' +
            '      <span class="mt-phrase" data-text="用通俗易懂的语言解释一下什么是机器学习">解释概念</span>' +
            '      <span class="mt-phrase" data-text="请写一句关于春天的短诗">写句短诗</span>' +
            '    </div>' +
            '    <div class="mt-input-row">' +
            '      <textarea id="mtInput" class="layui-textarea" placeholder="输入测试消息，Ctrl+Enter 发送"></textarea>' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="mtSend"><i class="layui-icon layui-icon-send"></i> 发送</button>' +
            '      <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="mtClear">清空</button>' +
            '    </div>' +
            '  </div>' +
            '</div>';

        var controller = null;
        var busy = false;

        var idx = layer.open({
            type: 1,
            title: '对话测试 - ' + model.name,
            area: ['96%', '96%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                var $box = layero.find('#mtMessages');
                var $input = layero.find('#mtInput');
                var $send = layero.find('#mtSend');

                $input.on('keydown', function (e) {
                    // Ctrl/Cmd + Enter 发送，避免多行输入时误发
                    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                        e.preventDefault();
                        doSend();
                    }
                });

                layero.find('.mt-phrase').on('click', function () {
                    $input.val($(this).data('text')).focus();
                });

                layero.find('#mtClear').on('click', function () {
                    history = [];
                    $box.html('<div class="mt-empty">输入消息开始测试该模型</div>');
                });

                $send.on('click', doSend);

                function scrollBottom() {
                    $box.scrollTop($box[0].scrollHeight);
                }

                function appendUser(text) {
                    if ($box.find('.mt-empty').length) $box.empty();

                    var div = $('<div class="mt-msg user"></div>');
                    div.append('<div class="mt-role">用户</div>');
                    // 用户输入用 text() 写入，避免 HTML 注入
                    div.append($('<div class="mt-bubble"></div>').text(text));
                    $box.append(div);
                    scrollBottom();
                }

                function appendAssistant() {
                    if ($box.find('.mt-empty').length) $box.empty();

                    var div = $('<div class="mt-msg assistant"></div>');
                    div.append('<div class="mt-role"><span class="mt-streaming-dot"></span>助手</div>');

                    var bubble = $('<div class="mt-bubble"></div>');
                    bubble.append('<span class="mt-reasoning"></span>');
                    bubble.append('<span class="md-content"></span>');

                    div.append(bubble);
                    $box.append(div);
                    scrollBottom();

                    return {
                        box: div,
                        role: div.find('.mt-role'),
                        reasoning: bubble.find('.mt-reasoning'),
                        content: bubble.find('.md-content')
                    };
                }

                function renderMarkdown($target, text) {
                    // marked 未加载时退化为纯文本，功能不受影响
                    if (typeof marked !== 'undefined' && marked.parse) {
                        $target.html(marked.parse(text));
                    } else {
                        $target.text(text);
                    }
                }

                function doSend() {
                    if (busy) return;

                    var text = $.trim($input.val());
                    if (text === '') {
                        layer.msg('请输入测试内容', { icon: 0 });
                        return;
                    }

                    appendUser(text);
                    history.push({ role: 'user', content: text });
                    $input.val('');

                    busy = true;
                    $send.prop('disabled', true).addClass('layui-btn-disabled');

                    var els = appendAssistant();
                    var fullText = '';
                    var fullReasoning = '';
                    var buffer = '';

                    controller = new AbortController();

                    fetch('/admin/cmspro/aibase/api/models/test-chat', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'text/event-stream'
                        },
                        body: JSON.stringify({ model_id: model.id, messages: history }),
                        signal: controller.signal
                    }).then(function (response) {
                        if (response.status === 401) {
                            layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                                location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                            });
                            return Promise.reject(new Error('unauthorized'));
                        }

                        if (response.status === 403) {
                            return response.json().then(function (body) {
                                throw new Error(body.message || '无权限测试模型');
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

                                // SSE 以空行分隔事件块
                                var blocks = buffer.split('\n\n');
                                buffer = blocks.pop();

                                blocks.forEach(function (block) {
                                    handleEvent(block);
                                });

                                return pump();
                            });
                        }

                        return pump();
                    }).catch(function (err) {
                        if (err.name === 'AbortError') {
                            els.content.append('<div style="color:#ffb800;font-size:12px;">[已停止]</div>');
                            return;
                        }
                        els.content.html('<span class="mt-error">' + layui.util.escape('请求失败：' + err.message) + '</span>');
                    }).finally(function () {
                        busy = false;
                        controller = null;
                        $send.prop('disabled', false).removeClass('layui-btn-disabled');
                        els.role.html('助手');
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
                            if (data.reasoning) {
                                fullReasoning += data.text || '';
                                els.reasoning.text(fullReasoning);
                            } else {
                                fullText += data.text || '';
                                // 流式过程中逐字追加；等结束时再整体渲染 markdown，
                                // 否则半截语法（如未闭合的代码块）会被渲染成错乱结构
                                els.content.text(fullText);
                            }
                            scrollBottom();
                        } else if (eventName === 'warning') {
                            els.box.append(
                                '<div style="margin-top:6px;background:#fff8e6;border:1px solid #ffe8b3;' +
                                'color:#8a6d3b;border-radius:3px;padding:6px 10px;font-size:12px;">' +
                                '<i class="fa fa-exclamation-triangle"></i> ' +
                                layui.util.escape(data.message || '') + '</div>'
                            );
                        } else if (eventName === 'done') {
                            if (fullText !== '') {
                                history.push({ role: 'assistant', content: fullText });
                                els.content.text('');
                                renderMarkdown(els.content, fullText);
                            }

                            var meta = [];
                            if (data.usage) {
                                meta.push('输入 ' + (data.usage.prompt_tokens || 0) +
                                    ' / 输出 ' + (data.usage.completion_tokens || 0) + ' token');
                            }
                            if (data.duration_ms) {
                                meta.push('耗时 ' + (data.duration_ms / 1000).toFixed(1) + 's');
                            }
                            if (data.finish_reason) {
                                meta.push('结束原因：' + data.finish_reason);
                            }
                            if (meta.length > 0) {
                                els.box.append('<div class="mt-meta">' + layui.util.escape(meta.join(' · ')) + '</div>');
                            }

                            scrollBottom();
                        } else if (eventName === 'error') {
                            els.content.html('<span class="mt-error"><i class="fa fa-times-circle"></i> ' +
                                layui.util.escape(data.message || '测试失败') + '</span>');

                            if (data.detail) {
                                els.box.append('<div class="mt-meta" style="color:#c9a227;">原始错误：' +
                                    layui.util.escape(String(data.detail).substring(0, 300)) + '</div>');
                            }

                            // 失败的一轮不能留在上下文里，否则后续每轮都会带上无效回复
                            history.pop();
                        }
                    }

                    function finish() {
                        // 流异常结束时兜底关闭加载态
                        els.role.html('助手');
                    }
                }
            }
        });
    }

    table.on('toolbar(modelTable)', function (obj) {
        if (obj.event === 'add') {
            openForm(0);
        } else if (obj.event === 'refresh') {
            table.reload('modelTable');
        } else if (obj.event === 'discover') {
            openDiscover();
        }
    });

    table.on('tool(modelTable)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            openForm(data.id);
        } else if (obj.event === 'test') {
            openTest(data);
        } else if (obj.event === 'del') {
            layer.confirm('确定删除模型「' + layui.util.escape(data.name) + '」？', { icon: 3, title: '确认删除' }, function (index) {
                $.ajax({
                    url: API + '/' + data.id,
                    type: 'DELETE',
                    success: function (res) {
                        layer.close(index);
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            table.reload('modelTable');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2, time: 3000 });
                        }
                    }
                });
            });
        }
    });

    form.on('switch(modelStatus)', function (obj) {
        var id = $(this).data('id');
        var newStatus = obj.elem.checked ? 1 : 0;
        var $tr = $(obj.elem).closest('tr');

        $.ajax({
            url: API + '/' + id + '/status',
            type: 'PUT',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ status: newStatus }),
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(newStatus === 1 ? '已启用' : '已停用', { icon: 1, time: 1000 });
                    var row = table.cache['modelTable'].filter(function (item) { return item.id === id; })[0];
                    if (row) {
                        row.status = newStatus;
                        table.updateRow('modelTable', { index: $tr.data('index'), data: row });
                    }
                } else {
                    layer.msg(res.message || '操作失败', { icon: 2 });
                    obj.elem.checked = !obj.elem.checked;
                    form.render('switch');
                }
            },
            error: function () {
                layer.msg('请求失败', { icon: 2 });
                obj.elem.checked = !obj.elem.checked;
                form.render('switch');
            }
        });
    });

    /**
     * 自动发现弹窗
     *
     * 先选供应商 → 拉取模型列表 → 勾选导入。类型可逐项调整，
     * 因为从名称猜测类型并不总准确（如带 embed 字样的对话模型）。
     */
    function openDiscover() {
        $.get(PROVIDER_API, { limit: 100, status: 1 }, function (res) {
            if (res.code !== 0) {
                layer.msg('加载供应商失败', { icon: 2 });
                return;
            }

            var providers = res.data || [];
            if (providers.length === 0) {
                layer.msg('请先添加并启用供应商', { icon: 0 });
                return;
            }

            var options = providers.map(function (p) {
                return '<option value="' + p.id + '">' + layui.util.escape(p.name) + '</option>';
            }).join('');

            var html =
                '<div style="padding:16px;">' +
                '  <div class="layui-form">' +
                '    <div class="layui-form-item">' +
                '      <label class="layui-form-label">供应商</label>' +
                '      <div class="layui-input-block">' +
                '        <select id="discoverProvider">' + options + '</select>' +
                '      </div>' +
                '    </div>' +
                '    <div class="layui-form-item" style="text-align:right;margin-bottom:8px;">' +
                '      <button type="button" class="layui-btn layui-btn-sm" id="btnFetchModels">' +
                '        <i class="layui-icon layui-icon-find-fill"></i> 拉取模型列表' +
                '      </button>' +
                '    </div>' +
                '  </div>' +
                '  <div id="discoverResult" style="max-height:50vh;overflow:auto;border-top:1px solid #f0f0f0;padding-top:12px;">' +
                '    <div style="color:#999;font-size:13px;text-align:center;padding:20px;">选择供应商后点击「拉取模型列表」</div>' +
                '  </div>' +
                '</div>';

            layer.open({
                type: 1,
                title: '从供应商自动发现模型',
                area: ['720px', '640px'],
                content: html,
                btn: ['导入所选', '取消'],
                success: function (layero) {
                    layero.find('select').each(function () {
                        // 弹窗内下拉需要手动渲染
                    });
                    layui.form.render();

                    layero.find('#btnFetchModels').on('click', function () {
                        var providerId = layero.find('#discoverProvider').val();
                        fetchModels(providerId, layero);
                    });
                },
                yes: function (index, layero) {
                    importSelected(layero, index);
                }
            });
        });
    }

    function fetchModels(providerId, layero) {
        var $box = layero.find('#discoverResult');
        $box.html('<div style="text-align:center;padding:24px;color:#999;">正在拉取…</div>');

        $.get(PROVIDER_API + '/' + providerId + '/discover', function (res) {
            if (res.code !== 0) {
                $box.html('<div style="color:#FF5722;padding:16px;">' + layui.util.escape(res.message || '拉取失败') + '</div>');
                return;
            }

            var items = res.data.items || [];
            if (items.length === 0) {
                $box.html('<div style="color:#999;padding:16px;text-align:center;">该供应商未返回任何模型，可能需要手动添加</div>');
                return;
            }

            var typeOptions = { language: '语言模型', embedding: '向量模型', rerank: '重排模型', image: '图像模型' };
            var rows = items.map(function (item, index) {
                var typeSelect = '<select class="layui-input discover-type" data-key="' + item.model_key + '" style="height:30px;padding:0 6px;">' +
                    Object.keys(typeOptions).map(function (t) {
                        return '<option value="' + t + '"' + (t === item.type ? ' selected' : '') + '>' + typeOptions[t] + '</option>';
                    }).join('') + '</select>';

                // 类型是按名称推测的，标注出来让管理员复核，避免误建成重排/向量模型
                var guessedHint = item.type_guessed
                    ? '<span title="类型按模型名推测，请确认" style="color:#ffb800;font-size:13px;margin-left:4px;">?</span>'
                    : '';

                var catalogHint = item.catalog_matched
                    ? '<div style="font-size:11px;color:#16B777;margin-top:2px;">已识别规格' +
                      (item.context_window ? ' · ' + (item.context_window >= 1000 ? (item.context_window / 1000) + 'K' : item.context_window) + ' 上下文' : '') + '</div>'
                    : '';

                return '<div style="display:flex;align-items:center;padding:6px 4px;border-bottom:1px solid #f7f7f7;">' +
                    '<input type="checkbox" class="discover-check" data-key="' + item.model_key + '" data-name="' + layui.util.escape(item.name) + '"' +
                    (item.imported ? ' disabled' : ' checked') + ' style="margin-right:10px;">' +
                    '<div style="flex:1;min-width:0;">' +
                    '  <div style="font-size:13px;color:#333;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + layui.util.escape(item.model_key) + '</div>' +
                    catalogHint +
                    '</div>' +
                    '<div style="width:140px;display:flex;align-items:center;">' + typeSelect + guessedHint + '</div>' +
                    (item.imported ? '<div style="width:60px;text-align:right;color:#bbb;font-size:12px;">已导入</div>' : '<div style="width:60px;"></div>') +
                    '</div>';
            }).join('');

            $box.html(
                '<div style="margin-bottom:8px;font-size:13px;color:#666;">共 ' + items.length + ' 个模型，勾选后导入</div>' +
                '<div>' + rows + '</div>'
            );
        }).fail(function () {
            $box.html('<div style="color:#FF5722;padding:16px;">请求失败</div>');
        });
    }

    function importSelected(layero, layerIndex) {
        var providerId = layero.find('#discoverProvider').val();
        var items = [];

        layero.find('.discover-check:checked').each(function () {
            var $check = $(this);
            var key = $check.data('key');
            var type = layero.find('.discover-type[data-key="' + key + '"]').val();

            items.push({
                model_key: key,
                name: $check.data('name') || key,
                type: type || 'language'
            });
        });

        if (items.length === 0) {
            layer.msg('请至少勾选一个模型', { icon: 0 });
            return;
        }

        $.ajax({
            url: PROVIDER_API + '/' + providerId + '/import',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ items: items }),
            success: function (res) {
                if (res.code === 0) {
                    layer.close(layerIndex);
                    layer.msg(res.message, { icon: 1, time: 2000 });
                    table.reload('modelTable');
                } else {
                    layer.msg(res.message || '导入失败', { icon: 2 });
                }
            }
        });
    }
});
</script>
</body>
</html>