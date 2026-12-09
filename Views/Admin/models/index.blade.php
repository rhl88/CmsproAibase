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
        /* 弹层内容高度由 layer 决定，mt-wrap 撑满后各区块才能正确分配：
           消息区/测试区 flex:1 可滚动，头部与输入区固定 */
        .layui-layer-content > .mt-wrap { height: 100%; }
        .mt-head {
            flex-shrink: 0; padding: 8px 14px; background: whitesmoke;
            border-bottom: 1px solid #e6e6e6; font-size: 12px; color: #5f5f5f;
        }
        .mt-head .mt-model { font-weight: 600; color: #5f5f5f; font-size: 13px; }
        .mt-head .mt-tag {
            display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 3px;
            background: rgba(30,159,255,.1); color: #1E9FFF; font-size: 11px;
        }
        .mt-messages {
            flex: 1; overflow-y: auto; padding: 14px 16px; min-height: 0;
        }
        .mt-empty { color: #5f5f5f; text-align: center; padding-top: 80px; font-size: 13px; }
        .mt-msg { margin-bottom: 12px; }
        .mt-role { font-size: 12px; margin-bottom: 3px; color: #5f5f5f; }
        .mt-bubble {
            display: inline-block; max-width: 88%; padding: 8px 12px; border-radius: 4px;
            font-size: 13px; line-height: 1.7; word-break: break-word; white-space: pre-wrap;
        }
        .mt-msg.user .mt-bubble { background: whitesmoke; color: #5f5f5f; }
        .mt-msg.assistant .mt-bubble {
            background: linear-gradient(135deg, rgba(30,159,255,.1) 0%, rgba(30,159,255,.1) 100%);
            border-left: 3px solid #1E9FFF; color: #5f5f5f;
        }
        /* 推理内容与正文区分：同一条气泡内灰色呈现，不打断阅读节奏 */
        .mt-reasoning { color: #5f5f5f; font-style: italic; }
        .mt-bubble .md-content p { margin: 4px 0; }
        .mt-bubble .md-content pre {
            background: #000; color: #e6e6e6; padding: 9px 11px; border-radius: 4px;
            overflow-x: auto; margin: 6px 0; font-size: 12px; white-space: pre;
        }
        .mt-bubble .md-content code { font-family: Consolas, 'Courier New', monospace; }
        .mt-bubble .md-content p > code, .mt-bubble .md-content li > code {
            background: whitesmoke; padding: 1px 4px; border-radius: 3px; color: #ff5722; font-size: 12px;
        }
        .mt-bubble .md-content pre code { background: none; color: inherit; padding: 0; }
        .mt-bubble .md-content ul, .mt-bubble .md-content ol { margin: 4px 0; padding-left: 20px; }
        .mt-error { color: #FF5722; }
        .mt-meta { margin-top: 6px; font-size: 11px; color: #5f5f5f; }
        .mt-input-area {
            flex-shrink: 0; padding: 10px 14px; border-top: 1px solid #e6e6e6; background: whitesmoke;
        }
        .mt-phrases { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .mt-phrase {
            padding: 2px 10px; background: rgba(30,159,255,.1); border: 1px solid rgba(30,159,255,.35); border-radius: 12px;
            color: #1E9FFF; font-size: 12px; cursor: pointer; white-space: nowrap; user-select: none;
        }
        .mt-phrase:hover { background: rgba(30,159,255,.1); border-color: #1E9FFF; }
        .mt-input-row { display: flex; gap: 8px; align-items: flex-end; }
        .mt-input-row textarea { flex: 1; resize: none; height: 56px; font-size: 13px; }
        .mt-input-row .layui-btn { flex-shrink: 0; }
        .mt-streaming-dot {
            display: inline-block; width: 6px; height: 6px; background: #1E9FFF;
            border-radius: 50%; margin-right: 5px; vertical-align: middle;
            animation: mtPulse 1s infinite;
        }
        @keyframes mtPulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.25; } }

        /* ── 向量 / 重排 / 图像测试面板 ── */
        .mt-test-body { flex: 1; overflow-y: auto; padding: 16px 18px; min-height: 0; }
        .mt-field { margin-bottom: 14px; }
        .mt-field > label {
            display: block; font-size: 13px; color: #5f5f5f; font-weight: 500; margin-bottom: 5px;
        }
        .mt-field .layui-textarea, .mt-field .layui-input { font-size: 13px; }
        .mt-req { color: #FF5722; }
        .mt-opt { color: #5f5f5f; font-weight: 400; font-size: 12px; }
        .mt-actions { margin-bottom: 14px; }
        .mt-test-result { min-height: 40px; }
        .mt-result-ok {
            color: #16B777; font-size: 13px; font-weight: 600; margin-bottom: 10px;
            padding: 8px 12px; background: rgba(22,183,119,.1); border-radius: 3px;
        }
        .mt-result-err {
            color: #FF5722; font-size: 13px; font-weight: 600; margin-bottom: 10px;
            padding: 8px 12px; background: rgba(255,87,34,.08); border-radius: 3px;
        }
        .mt-kv {
            display: flex; justify-content: space-between; font-size: 13px; color: #5f5f5f;
            padding: 6px 0; border-bottom: 1px dashed whitesmoke;
        }
        .mt-kv b { color: #5f5f5f; }
        .mt-hint { font-size: 12px; color: #5f5f5f; line-height: 1.7; margin: 8px 0; }
        .mt-dim-wrap { margin-top: 12px; }
        .mt-dim-title { font-size: 12px; color: #5f5f5f; margin-bottom: 4px; }

        .mt-rank-list { border: 1px solid #e6e6e6; border-radius: 4px; overflow: hidden; }
        .mt-rank-row {
            display: flex; align-items: center; gap: 10px; padding: 8px 12px;
            border-bottom: 1px solid whitesmoke; font-size: 13px;
        }
        .mt-rank-row:last-child { border-bottom: none; }
        .mt-rank-no { width: 20px; font-weight: 600; flex-shrink: 0; }
        .mt-rank-score {
            width: 68px; font-family: Consolas, monospace; font-size: 12px; flex-shrink: 0;
            text-align: right;
        }
        .mt-rank-doc { flex: 1; min-width: 0; color: #5f5f5f; word-break: break-word; }

        .mt-image-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px;
        }
        .mt-image-card { border: 1px solid #e6e6e6; border-radius: 4px; overflow: hidden; }
        .mt-image-card img { width: 100%; display: block; background: whitesmoke; }
        .mt-image-meta { padding: 6px 10px; font-size: 12px; color: #5f5f5f; border-top: 1px solid whitesmoke; }
        .mt-warn {
            margin-top: 10px; background: rgba(255,184,0,.1); border: 1px solid rgba(255,184,0,.3); color: #5f5f5f;
            border-radius: 3px; padding: 8px 12px; font-size: 12px; line-height: 1.7;
        }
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
        <button data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-sm layui-btn-warm" lay-event="official">
            <i class="layui-icon layui-icon-diamond"></i> 从CMSPRO获取模型
        </button>
        <button class="layui-btn layui-btn-sm layui-btn-danger" lay-event="batchDel" data-permission="cmspro.aibase.model.manage">
            <i class="layui-icon layui-icon-delete"></i> 批量删除
        </button>
    </script>

    @verbatim
    <script type="text/html" id="statusTpl">
        <input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="modelStatus" data-id="{{ d.id }}" {{ d.status === 1 ? 'checked' : '' }}>
    </script>

    <script type="text/html" id="nameTpl">
        <div>
            <span style="font-weight:600;color:#5f5f5f;">{{ d.name }}</span>
            {{# if(d.is_default){ }}
            <span class="layui-badge layui-bg-orange" style="margin-left:6px;">默认</span>
            {{# } }}
        </div>
        <div style="color:#5f5f5f;font-size:12px;margin-top:2px;">{{ d.model_key }}</div>
    </script>

    <script type="text/html" id="typeTpl">
        {{# var colors = { language:'layui-bg-blue', embedding:'layui-bg-green', rerank:'layui-bg-purple', image:'layui-bg-orange', video:'layui-bg-cyan', audio:'layui-bg-black' }; }}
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
        <span style="color:#5f5f5f;">-</span>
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
    // 自动发现列表的类型标签（测试按钮按行内当前选择组装测试请求）
    var DISCOVER_TYPE_LABELS = { language: '语言模型', embedding: '向量模型', rerank: '重排模型', image: '图像模型', video: '视频模型', audio: '音频模型' };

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
            // 批量删除需要勾选，首列给复选框；固定左侧，横向滚动时仍可勾选
            { type: 'checkbox', width: 50, fixed: 'left' },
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
            // 工具栏按钮同理：模板渲染出来的 button 不在 DOMContentLoaded 的扫描范围内
            $('.layui-table-tool-temp button[data-permission]').each(function () {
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
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: id ? '编辑模型' : '新增模型',
            area: ['680px', '550px'],
            content: url,
            end: function () { table.reload('modelTable'); }
        });
    }

    /**
     * 模型测试入口
     *
     * 按模型类型分发到对应测试面板：语言=流式对话，向量=相似度，
     * 重排=排序，图像=出图。四类能力请求体完全不同，共用一个面板
     * 只会让表单字段互相干扰。
     *
     * 仍用 layer type:1 内嵌 HTML 而不是跳页：管理员点「测试」时关注的是
     * 这一行模型能不能用，跳走再返回会丢列表状态（筛选、页码、滚动位置）。
     */
    function openTest(model) {
        switch (model.type) {
            case 'language':
                openChatTest(model);
                break;
            case 'embedding':
                openEmbedTest(model);
                break;
            case 'rerank':
                openRerankTest(model);
                break;
            case 'image':
                openImageTest(model);
                break;
            case 'video':
                openVideoTest(model);
                break;
            case 'audio':
                openAudioTest(model);
                break;
            default:
                layer.msg('未知的模型类型：' + (model.type_label || model.type), { icon: 0, time: 3000 });
        }
    }

    /**
     * 视频模型：文生视频测试
     *
     * 上游多为异步任务（提交 → 轮询 → 取内容），耗时可达数分钟：
     * 前端超时放宽到 10 分钟，并明确提示等待时长。
     */
    function openVideoTest(model) {
        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
            '  <div class="mt-test-body">' +
            '    <div class="mt-field">' +
            '      <label>视频描述 <span class="mt-req">*</span></label>' +
            '      <textarea id="vdPrompt" class="layui-textarea" rows="3">一只橘猫在键盘上敲代码，镜头缓缓推近，赛博朋克夜景背景</textarea>' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>尺寸 <span class="mt-opt">（如 720P / 1280x720，留空用供应商默认）</span></label>' +
            '      <input type="text" id="vdSize" class="layui-input" placeholder="供应商默认">' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>生成模式 <span class="mt-opt">（部分上游必填，如 text / keyframe / reference / standard / pro，留空用默认）</span></label>' +
            '      <input type="text" id="vdMode" class="layui-input" placeholder="留空用供应商默认">' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>时长（秒） <span class="mt-opt">（部分模型支持指定）</span></label>' +
            '      <input type="number" id="vdSeconds" class="layui-input" min="1" max="60" placeholder="供应商默认">' +
            '    </div>' +
            '    <div class="mt-actions">' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="vdRun"><i class="layui-icon layui-icon-play"></i> 生成视频</button>' +
            '      <span class="mt-hint" style="margin-left:8px;">视频生成通常需要 1~5 分钟，请耐心等待</span>' +
            '    </div>' +
            '    <div id="vdResult" class="mt-test-result"></div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: '视频生成测试 - ' + model.name,
            area: ['760px', '88%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                layero.find('#vdRun').on('click', function () {
                    var prompt = $.trim(layero.find('#vdPrompt').val());
                    var size = $.trim(layero.find('#vdSize').val());
                    var mode = $.trim(layero.find('#vdMode').val());
                    var seconds = parseInt(layero.find('#vdSeconds').val(), 10) || 0;
                    var $result = layero.find('#vdResult');

                    if (prompt === '') {
                        layer.msg('请输入视频描述', { icon: 0 });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
                    var idx = layer.load(2, { content: '视频生成中，可能需要数分钟…' });

                    $result.html('<div style="color:#5f5f5f;padding:20px;text-align:center;">生成中，请稍候…</div>');

                    $.ajax({
                        url: API + '/test-video',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        timeout: 600000,
                        data: JSON.stringify({
                            model_id: model.id,
                            provider_id: model.provider_id,
                            model_key: model.model_key,
                            prompt: prompt,
                            size: size,
                            mode: mode,
                            // 未填秒数不发送该字段（0 会被部分校验视为非法）
                            seconds: seconds > 0 ? seconds : undefined
                        }),
                        success: function (res) {
                            layer.close(idx);

                            if (res.code !== 0) {
                                $result.html(buildTestError(res.message, res.data && res.data.detail));
                                return;
                            }

                            var videos = res.data.videos || [];

                            if (videos.length === 0) {
                                $result.html(buildTestError('上游未返回视频内容，请检查模型是否支持文生视频'));
                                return;
                            }

                            var players = videos.map(function (v) {
                                var src = v.url
                                    ? v.url
                                    : 'data:' + (v.mime || 'video/mp4') + ';base64,' + v.b64;

                                return '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin:0 auto 12px;border-radius:4px;background:#000;"></video>';
                            }).join('');

                            var meta = '耗时 ' + (res.data.duration_ms || 0) + 'ms';

                            $result.html(
                                '<div class="mt-result-ok"><i class="fa fa-check-circle"></i> 生成成功（' + meta + '）</div>' +
                                (res.data.task_id
                                    ? '<div class="mt-hint" style="margin-bottom:8px;">上游任务 ID：<code>' + layui.util.escape(res.data.task_id) + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div>'
                                    : '') +
                                players +
                                (res.data.warnings && res.data.warnings.length
                                    ? '<div class="mt-warn">' + res.data.warnings.map(function (w) {
                                        return layui.util.escape(w.message || '');
                                    }).join('<br>') + '</div>'
                                    : '')
                            );
                        },
                        error: function (xhr, textStatus) {
                            layer.close(idx);

                            if (xhr.status === 0 || textStatus === 'timeout') {
                                $result.html(buildTestError('请求超时。视频任务可能仍在上游进行中，可稍后重试'));
                                return;
                            }

                            $result.html(buildTestError(readError(xhr)));
                        },
                        complete: function () {
                            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                        }
                    });
                });
            }
        });
    }

    /**
     * 音频模型：语音合成测试
     *
     * 音色给 OpenAI 常用枚举；留空时后端不下发 voice，由供应商取默认。
     */
    function openAudioTest(model) {
        var voices = ['', 'alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'];
        var voiceOptions = voices.map(function (v) {
            return '<option value="' + v + '">' + (v === '' ? '供应商默认' : v) + '</option>';
        }).join('');

        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
            '  <div class="mt-test-body">' +
            '    <div class="mt-field">' +
            '      <label>合成文本 <span class="mt-req">*</span></label>' +
            '      <textarea id="auInput" class="layui-textarea" rows="3">AI 基座为所有应用提供统一的语音合成能力。</textarea>' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>音色</label>' +
            '      <select id="auVoice" class="layui-input">' + voiceOptions + '</select>' +
            '    </div>' +
            '    <div class="mt-actions">' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="auRun"><i class="layui-icon layui-icon-play"></i> 合成语音</button>' +
            '      <span class="mt-hint" style="margin-left:8px;">合成通常需要数秒，且会产生费用</span>' +
            '    </div>' +
            '    <div id="auResult" class="mt-test-result"></div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: '语音合成测试 - ' + model.name,
            area: ['760px', '80%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                layero.find('#auRun').on('click', function () {
                    var input = $.trim(layero.find('#auInput').val());
                    var voice = layero.find('#auVoice').val();
                    var $result = layero.find('#auResult');

                    if (input === '') {
                        layer.msg('请输入合成文本', { icon: 0 });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
                    var idx = layer.load(2, { content: '正在合成语音…' });

                    $result.html('<div style="color:#5f5f5f;padding:20px;text-align:center;">合成中，请稍候…</div>');

                    $.ajax({
                        url: API + '/test-audio',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        timeout: 180000,
                        data: JSON.stringify({
                            model_id: model.id,
                            provider_id: model.provider_id,
                            model_key: model.model_key,
                            input: input,
                            voice: voice
                        }),
                        success: function (res) {
                            layer.close(idx);

                            if (res.code !== 0) {
                                $result.html(buildTestError(res.message, res.data && res.data.detail));
                                return;
                            }

                            var audio = res.data.audio || {};
                            var src = audio.url
                                ? audio.url
                                : (audio.b64 ? 'data:' + (audio.mime || 'audio/mpeg') + ';base64,' + audio.b64 : '');

                            if (!src) {
                                $result.html(buildTestError('上游未返回音频内容，请检查模型是否支持语音合成'));
                                return;
                            }

                            $result.html(
                                '<div class="mt-result-ok"><i class="fa fa-check-circle"></i> 合成成功</div>' +
                                '<audio src="' + src + '" controls style="width:100%;max-width:560px;display:block;margin:0 auto;"></audio>' +
                                '<div class="mt-hint" style="text-align:center;">若浏览器不支持内嵌播放，可将音频地址复制到新窗口打开</div>'
                            );
                        },
                        error: function (xhr) {
                            layer.close(idx);
                            $result.html(buildTestError(readError(xhr)));
                        },
                        complete: function () {
                            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                        }
                    });
                });
            }
        });
    }

    /**
     * 测试弹层统一的头部信息条
     *
     * 各类测试都要显示「测的是哪个模型、属于哪家供应商」，
     * 抽出来避免多份实现细节漂移。
     */
    function buildTestHead(model) {
        return '  <div class="mt-head">' +
            '    <span class="mt-model">' + layui.util.escape(model.name) + '</span>' +
            '    <span class="mt-tag">' + layui.util.escape(model.model_key) + '</span>' +
            '    <span class="mt-tag" style="background:whitesmoke;color:#5f5f5f;">' + layui.util.escape(model.type_label || '') + '</span>' +
            '    <span style="margin-left:8px;">' + layui.util.escape(model.provider_name || '') + '</span>' +
            (model.provider_status === 1 ? '' : '<span style="color:#FF5722;margin-left:6px;"><i class="fa fa-exclamation-triangle"></i> 供应商已停用</span>') +
            '  </div>';
    }

    /**
     * 语言模型：流式对话
     */
    function openChatTest(model) {
        // 会话消息：只保留 role/content，供多轮上下文使用
        var history = [];

        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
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
                        body: JSON.stringify({
                        model_id: model.id,
                        // 未导入的临时测试走 provider_id + model_key（model_id 缺省时后端按此定位）
                        provider_id: model.provider_id,
                        model_key: model.model_key,
                        messages: history
                    }),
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
                                '<div style="margin-top:6px;background:rgba(255,184,0,.1);border:1px solid rgba(255,184,0,.3);' +
                                'color:#5f5f5f;border-radius:3px;padding:6px 10px;font-size:12px;">' +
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
                                els.box.append('<div class="mt-meta" style="color:#ffb800;">原始错误：' +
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

    /**
     * 向量模型：相似度测试
     *
     * 默认填两句语义相近但用词不同的文本：相似度明显偏高才说明模型
     * 真的在算语义；恒定不变或接近 0 往往是模型配错了。
     */
    function openEmbedTest(model) {
        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
            '  <div class="mt-test-body">' +
            '    <div class="mt-field">' +
            '      <label>文本 A <span class="mt-req">*</span></label>' +
            '      <textarea id="etTextA" class="layui-textarea" rows="3">如何重置账号密码</textarea>' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>文本 B <span class="mt-opt">（可留空，填了会算相似度）</span></label>' +
            '      <textarea id="etTextB" class="layui-textarea" rows="3">忘记登录密码了怎么找回</textarea>' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>向量维度 <span class="mt-opt">（由模型决定，一般不用改）</span></label>' +
            '      <input type="number" id="etDim" class="layui-input" value="' + (model.dimensions > 0 ? model.dimensions : 0) + '" placeholder="留空或 0 表示用模型默认">' +
            '    </div>' +
            '    <div class="mt-actions">' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="etRun"><i class="layui-icon layui-icon-play"></i> 开始测试</button>' +
            '    </div>' +
            '    <div id="etResult" class="mt-test-result"></div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: '向量测试 - ' + model.name,
            area: ['720px', '82%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                layero.find('#etRun').on('click', function () {
                    var textA = $.trim(layero.find('#etTextA').val());
                    var textB = $.trim(layero.find('#etTextB').val());
                    var $result = layero.find('#etResult');

                    if (textA === '') {
                        layer.msg('请填写文本 A', { icon: 0 });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
                    var idx = layer.load(2);

                    $.ajax({
                        url: API + '/test-embed',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        data: JSON.stringify({
                            model_id: model.id,
                            provider_id: model.provider_id,
                            model_key: model.model_key,
                            text_a: textA,
                            text_b: textB
                        }),
                        success: function (res) {
                            layer.close(idx);

                            if (res.code !== 0) {
                                $result.html(buildTestError(res.message, res.data && res.data.detail));
                                return;
                            }

                            var d = res.data;
                            var html = '<div class="mt-kv"><span>向量数量</span><b>' + d.count + '</b></div>' +
                                '<div class="mt-kv"><span>向量维度</span><b>' + d.dimensions + '</b></div>';

                            if (d.similarity !== null && d.similarity !== undefined) {
                                var pct = (d.similarity * 100).toFixed(1);
                                var color = d.similarity >= 0.8 ? '#16B777' : (d.similarity >= 0.5 ? '#FFB800' : '#FF5722');

                                html += '<div class="mt-kv"><span>余弦相似度</span><b style="color:' + color + ';">' +
                                    d.similarity + '（' + pct + '%）</b></div>';
                                html += '<div class="mt-hint">两句语义相近的文本，相似度通常在 <b>0.8 以上</b>；' +
                                    '偏低说明模型可能不适合中文，或配错了模型</div>';
                            }

                            html += '<div class="mt-dim-wrap"><div class="mt-dim-title">向量前 8 维</div>' +
                                '<code style="font-family:Consolas,monospace;font-size:12px;color:#5f5f5f;">[' +
                                d.preview.map(function (v) { return Number(v).toFixed(4); }).join(', ') +
                                ', …]</code></div>';

                            $result.html('<div class="mt-result-ok"><i class="fa fa-check-circle"></i> 测试成功（' +
                                d.duration_ms + 'ms）</div>' + html);
                        },
                        error: function (xhr) {
                            layer.close(idx);
                            $result.html(buildTestError(readError(xhr)));
                        },
                        complete: function () {
                            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                        }
                    });
                });
            }
        });
    }

    /**
     * 重排模型：候选排序测试
     *
     * 默认给一句查询 + 三行候选，其中第一行最相关：跑完能直接看出
     * 模型是否把相关文档排到了最前。
     */
    function openRerankTest(model) {
        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
            '  <div class="mt-test-body">' +
            '    <div class="mt-field">' +
            '      <label>查询语句 <span class="mt-req">*</span></label>' +
            '      <input type="text" id="rtQuery" class="layui-input" value="如何提高检索准确率">' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>候选文档 <span class="mt-req">*</span> <span class="mt-opt">（每行一条，至少两行）</span></label>' +
            '      <textarea id="rtDocs" class="layui-textarea" rows="6">使用重排模型对召回结果做精排，可显著提升检索准确率\n今天天气不错适合出门散步\n向量检索通过语义相似度召回相关文档</textarea>' +
            '    </div>' +
            '    <div class="mt-actions">' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="rtRun"><i class="layui-icon layui-icon-play"></i> 开始测试</button>' +
            '    </div>' +
            '    <div id="rtResult" class="mt-test-result"></div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: '重排测试 - ' + model.name,
            area: ['760px', '86%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                layero.find('#rtRun').on('click', function () {
                    var query = $.trim(layero.find('#rtQuery').val());
                    var docs = layero.find('#rtDocs').val();
                    var $result = layero.find('#rtResult');

                    if (query === '' || $.trim(docs) === '') {
                        layer.msg('请填写查询语句与候选文档', { icon: 0 });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
                    var idx = layer.load(2);

                    $.ajax({
                        url: API + '/test-rerank',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        data: JSON.stringify({
                            model_id: model.id,
                            provider_id: model.provider_id,
                            model_key: model.model_key,
                            query: query,
                            documents: docs
                        }),
                        success: function (res) {
                            layer.close(idx);

                            if (res.code !== 0) {
                                $result.html(buildTestError(res.message, res.data && res.data.detail));
                                return;
                            }

                            var d = res.data;
                            var rows = d.items.map(function (item, i) {
                                var score = Number(item.score);
                                var color = i === 0 ? '#16B777' : '#5f5f5f';

                                return '<div class="mt-rank-row">' +
                                    '<span class="mt-rank-no" style="color:' + color + ';">' + (i + 1) + '</span>' +
                                    '<span class="mt-rank-score" style="color:' + color + ';">' + score.toFixed(4) + '</span>' +
                                    '<span class="mt-rank-doc">' + layui.util.escape(item.document) + '</span>' +
                                    '</div>';
                            }).join('');

                            $result.html(
                                '<div class="mt-result-ok"><i class="fa fa-check-circle"></i> 测试成功（' +
                                d.duration_ms + 'ms，共 ' + d.count + ' 条候选）</div>' +
                                '<div class="mt-hint">按得分从高到低排列，第 1 行是模型认为最相关的文档</div>' +
                                '<div class="mt-rank-list">' + rows + '</div>'
                            );
                        },
                        error: function (xhr) {
                            layer.close(idx);
                            $result.html(buildTestError(readError(xhr)));
                        },
                        complete: function () {
                            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                        }
                    });
                });
            }
        });
    }

    /**
     * 图像模型：文生图测试
     *
     * 尺寸给常用几档而非自由输入：多数上游只接受固定枚举，
     * 自由输入换来的是 400。
     */
    function openImageTest(model) {
        var sizes = ['', '1024x1024', '1024x1792', '1792x1024', '512x512'];
        var sizeOptions = sizes.map(function (s) {
            return '<option value="' + s + '">' + (s === '' ? '默认（不指定）' : s) + '</option>';
        }).join('');

        var html =
            '<div class="mt-wrap">' +
            buildTestHead(model) +
            '  <div class="mt-test-body">' +
            '    <div class="mt-field">' +
            '      <label>图像描述 <span class="mt-req">*</span></label>' +
            '      <textarea id="itPrompt" class="layui-textarea" rows="3">一只戴着圆框眼镜的橘猫，坐在窗台上看雨，水彩插画风格</textarea>' +
            '    </div>' +
            '    <div class="mt-field">' +
            '      <label>尺寸</label>' +
            '      <select id="itSize" class="layui-input">' + sizeOptions + '</select>' +
            '    </div>' +
            '    <div class="mt-actions">' +
            '      <button type="button" class="layui-btn layui-btn-sm" id="itRun"><i class="layui-icon layui-icon-play"></i> 生成图像</button>' +
            '      <span class="mt-hint" style="margin-left:8px;">出图通常需要 10~60 秒，且会产生费用</span>' +
            '    </div>' +
            '    <div id="itResult" class="mt-test-result"></div>' +
            '  </div>' +
            '</div>';

        layer.open({
            type: 1,
            title: '图像生成测试 - ' + model.name,
            area: ['760px', '88%'],
            shadeClose: false,
            content: html,
            success: function (layero) {
                layero.find('#itRun').on('click', function () {
                    var prompt = $.trim(layero.find('#itPrompt').val());
                    var size = layero.find('#itSize').val();
                    var $result = layero.find('#itResult');

                    if (prompt === '') {
                        layer.msg('请输入图像描述', { icon: 0 });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
                    var idx = layer.load(2, { content: '正在生成图像…' });

                    $result.html('<div style="color:#5f5f5f;padding:20px;text-align:center;">生成中，请稍候…</div>');

                    $.ajax({
                        url: API + '/test-image',
                        type: 'POST',
                        dataType: 'json',
                        contentType: 'application/json',
                        timeout: 120000,
                        data: JSON.stringify({
                            model_id: model.id,
                            provider_id: model.provider_id,
                            model_key: model.model_key,
                            prompt: prompt,
                            size: size
                        }),
                        success: function (res) {
                            layer.close(idx);

                            if (res.code !== 0) {
                                $result.html(buildTestError(res.message, res.data && res.data.detail));
                                return;
                            }

                            var d = res.data;

                            if (!d.images || d.images.length === 0) {
                                $result.html(buildTestError('上游未返回图像，请检查提示词是否被拒绝或模型是否支持文生图'));
                                return;
                            }

                            var cards = d.images.map(function (img, i) {
                                return '<div class="mt-image-card">' +
                                    '<a href="' + img.url + '" target="_blank" title="点击查看原图">' +
                                    '<img src="' + img.url + '" alt="生成结果 ' + (i + 1) + '"></a>' +
                                    '<div class="mt-image-meta">第 ' + (i + 1) + ' 张 · <a href="' + img.url +
                                    '" target="_blank" style="color:#1E9FFF;">打开原图</a></div>' +
                                    '</div>';
                            }).join('');

                            var meta = '耗时 ' + d.duration_ms + 'ms';
                            if (d.usage) {
                                meta += ' · 用量见调用日志';
                            }

                            $result.html(
                                '<div class="mt-result-ok"><i class="fa fa-check-circle"></i> 生成成功（' + meta + '）</div>' +
                                '<div class="mt-image-grid">' + cards + '</div>' +
                                (d.warnings && d.warnings.length
                                    ? '<div class="mt-warn">' + d.warnings.map(function (w) {
                                        return layui.util.escape(w.message || '');
                                    }).join('<br>') + '</div>'
                                    : '')
                            );
                        },
                        error: function (xhr) {
                            layer.close(idx);

                            if (xhr.status === 0 || xhr.statusText === 'timeout') {
                                $result.html(buildTestError('请求超时。图像生成较慢，可到「基座设置 → 网络与重试」调大请求超时'));
                                return;
                            }

                            $result.html(buildTestError(readError(xhr)));
                        },
                        complete: function () {
                            $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                        }
                    });
                });
            }
        });
    }

    /**
     * 从 xhr 里读出可读错误
     */
    function readError(xhr) {
        var body = xhr.responseJSON;
        var msg = '请求失败';

        if (body) {
            if (body.data && typeof body.data === 'object') {
                var first = Object.keys(body.data)[0];
                if (first) {
                    msg = body.data[first][0] || msg;
                }
            } else if (body.message) {
                msg = body.message;
            }
        }

        return msg;
    }

    /**
     * 统一的错误展示：友好提示 + 原始错误详情
     *
     * 原始错误必须展示——排查时得能分清是「密钥错」「模型名错」还是
     * 「参数不合法」，只给一句友好文案等于什么都说不清。
     */
    function buildTestError(message, detail) {
        var html = '<div class="mt-result-err"><i class="fa fa-times-circle"></i> ' +
            layui.util.escape(message || '测试失败') + '</div>';

        if (detail) {
            html += '<div class="mt-hint" style="color:#ffb800;">原始错误：' +
                layui.util.escape(String(detail).substring(0, 400)) + '</div>';
        }

        return html;
    }

    table.on('toolbar(modelTable)', function (obj) {
        if (obj.event === 'add') {
            openForm(0);
        } else if (obj.event === 'refresh') {
            table.reload('modelTable');
        } else if (obj.event === 'discover') {
            openDiscover();
        } else if (obj.event === 'official') {
            openOfficial();
        } else if (obj.event === 'batchDel') {
            batchDelete();
        }
    });

    /**
     * 批量删除勾选的模型
     *
     * 默认模型由后端整批拒绝（返回 40002 并列出具体名称），前端不做预判，
     * 避免两处规则各写一遍后漂移。
     */
    function batchDelete() {
        var checked = table.checkStatus('modelTable').data || [];

        if (checked.length === 0) {
            layer.msg('请先勾选要删除的模型', { icon: 0, time: 1500 });
            return;
        }

        var names = checked.map(function (row) { return row.name; });
        var preview = names.slice(0, 3).join('、');
        var suffix = names.length > 3 ? ' 等 ' + names.length + ' 个' : '';

        layer.confirm(
            '确定删除「' + layui.util.escape(preview) + suffix + '」？删除后不可恢复。',
            { icon: 3, title: '批量删除' },
            function (index) {
                var ids = checked.map(function (row) { return row.id; });

                $.ajax({
                    url: API + '/batch-delete',
                    type: 'POST',
                    data: { ids: ids },
                    success: function (res) {
                        layer.close(index);

                        if (res.code === 0) {
                            layer.msg(res.message || '已删除', { icon: 1, time: 1200 });
                            table.reload('modelTable');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2, time: 2500 });
                        }
                    },
                    error: function (xhr) {
                        layer.close(index);
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || '删除失败，请稍后重试';
                        layer.msg(msg, { icon: 2, time: 2500 });
                    }
                });
            }
        );
    }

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
     * CMSPRO 官方模型对接（TokenPlan 官网）
     *
     * 取模型前先校验官方登录状态：
     * - 未登录 → 弹出官网统一登录（独立窗口 + postMessage 回传），登录后自动刷新
     * - 已登录 → 直接展示当前套餐与官方模型清单，可一键同步成本地供应商 + 模型行
     *
     * 令牌全程在服务端，浏览器只拿一次性授权地址；本地模型的行为与手工对接完全一致。
     */
    var OFFICIAL_API = '/admin/cmspro/aibase/api/official';

    // 正在进行的官方登录（sid 用于区分这一次发起的弹窗，避免旧消息串进来）
    var officialPending = null;

    /**
     * 官方登录结果回传（结果页 postMessage），全局只注册一次
     */
    window.addEventListener('message', function (e) {
        if (e.origin !== window.location.origin) { return; }

        var d = e.data || {};

        if (d.type !== 'cmspro_aibase_official_login') { return; }
        if (officialPending && d.sid && officialPending.sid && d.sid !== officialPending.sid) { return; }

        var pending = officialPending;
        officialPending = null;

        if (d.ok) {
            layer.msg('已登录 CMSPRO 官方账号', { icon: 1 });
        } else {
            layer.msg(d.message || '官方登录未完成', { icon: 2, time: 6000 });
        }

        if (pending && typeof pending.onDone === 'function') {
            pending.onDone();
        } else {
            table.reload('modelTable');
        }
    });

    function openOfficial() {
        $.get(OFFICIAL_API + '/status', function (res) {
            if (res.code !== 0) {
                layer.msg(res.message || '读取官方状态失败', { icon: 2 });
                return;
            }

            var height = Math.min(Math.max(window.innerHeight - 180, 460), 640);

            layer.open({
                type: 1,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                title: '从 CMSPRO 获取模型',
                area: ['720px', height + 'px'],
                content: '<div id="ofBody" style="padding:16px 20px 8px;"></div>',
                success: function (layero) {
                    renderOfficialBody(layero, res.data || {});
                }
            });
        }, 'json').fail(function () {
            layer.msg('请求失败，请检查网络或稍后重试', { icon: 2 });
        });
    }

    /**
     * 渲染弹层主体：未登录先引导登录，已登录展示套餐与模型清单
     */
    function renderOfficialBody(layero, st) {
        var body = layero.find('#ofBody');
        var esc = layui.util.escape;

        if (!body.length) { return; }

        body.off('.of');

        if (!st.logged_in) {
            renderOfficialLogin(body, st, esc, layero);

            return;
        }

        renderOfficialInfo(body, st, esc, layero);
    }

    /**
     * 未登录：只给一个登录入口 + 官网地址（可改），不要求管理员手工贴令牌
     */
    function renderOfficialLogin(body, st, esc, layero) {
        var base = st.official_base || st.base || 'https://v5.cmspro.cn';
        var siteId = st.site_id || '';
        var error = st.remote_error
            ? '<div style="margin-bottom:14px;padding:10px 12px;background:#fff7f6;border:1px solid #ffd8d2;border-radius:4px;color:#c0392b;font-size:13px;line-height:22px;">'
                + '<i class="layui-icon layui-icon-tips"></i> ' + esc(st.remote_error) + '</div>'
            : '';

        body.html(
            '<div style="font-size:13px;line-height:24px;color:#5f5f5f;margin-bottom:16px;">'
            + '从 CMSPRO 官方获取模型需要先登录官方账号。<br>'
            + '登录后按当前套餐同步可用模型，调用额度与计费均在官网结算；未购买套餐自动使用默认套餐。'
            + '</div>'
            + error
            + '<div style="margin-bottom:18px;">'
            + '  <button type="button" class="layui-btn layui-btn-normal" id="ofLogin">'
            + '    <i class="layui-icon layui-icon-username"></i> 登录 CMSPRO 官方账号'
            + '  </button>'
            + '</div>'
            + '<div style="border-top:1px solid #f2f2f2;padding-top:12px;font-size:12px;color:#999;line-height:26px;">'
            + '  官网地址：<span style="color:#5f5f5f;">' + esc(base) + '</span>'
            + '  <a href="javascript:;" id="ofEditBase" style="color:#1e9fff;margin-left:8px;">修改</a><br>'
            + '  站点标识：<span style="color:#5f5f5f;">' + esc(siteId !== '' ? siteId : '安装后自动生成') + '</span>'
            + '</div>'
            + '<div id="ofBaseBox" style="display:none;margin-top:10px;">'
            + '  <div class="layui-input-inline" style="width:430px;">'
            + '    <input type="text" id="ofBase" class="layui-input" value="' + esc(base) + '" placeholder="https://v5.cmspro.cn">'
            + '  </div>'
            + '  <button type="button" class="layui-btn layui-btn-primary" id="ofSaveBase">保存地址</button>'
            + '</div>'
        );

        body.on('click.of', '#ofLogin', function () {
            officialLogin(layero);
        });

        body.on('click.of', '#ofEditBase', function () {
            body.find('#ofBaseBox').toggle();
        });

        body.on('click.of', '#ofSaveBase', function () {
            var baseUrl = $.trim(body.find('#ofBase').val());

            if (baseUrl === '') {
                layer.msg('请填写官网地址', { icon: 0 });
                return;
            }

            var loadIdx = layer.load(2);

            $.post(OFFICIAL_API + '/base', { base: baseUrl }, function (r) {
                layer.close(loadIdx);

                if (r.code !== 0) {
                    layer.msg(r.message || '保存失败', { icon: 2, time: 6000 });
                    return;
                }

                layer.msg(r.message || '已保存', { icon: 1 });
                refreshOfficial(layero);
            }, 'json').fail(function () {
                layer.close(loadIdx);
                layer.msg('保存失败，请检查网络', { icon: 2 });
            });
        });
    }

    /**
     * 已登录：官方账号 + 当前套餐 + 模型清单 + 同步/断开
     */
    function renderOfficialInfo(body, st, esc, layero) {
        var acc = st.account || {};
        var sub = st.subscription || {};
        var models = st.remote_models || [];
        var name = acc.nickname || '';

        var planName = sub.plan_name || '未返回套餐';
        var defaultTag = sub.is_default ? '（未购买自动使用）' : '';
        var quota = [];

        if (sub.remaining_tokens !== null && sub.remaining_tokens !== undefined) {
            quota.push('剩余 ' + Number(sub.remaining_tokens).toLocaleString() + ' Token');
        }

        if (sub.remaining_sessions !== null && sub.remaining_sessions !== undefined) {
            quota.push('剩余 ' + Number(sub.remaining_sessions).toLocaleString() + ' 次会话');
        }

        var rows = '';

        for (var i = 0; i < models.length; i++) {
            var m = models[i];
            var mult = m.is_free
                ? '<span class="layui-badge layui-bg-green">免费</span>'
                : (m.multiplier !== null && m.multiplier !== undefined ? '×' + m.multiplier : '—');
            var state = m.available
                ? '<span style="color:#16b777;">可用</span>'
                : '<span style="color:#ff5722;">官网未就绪</span>';

            rows += '<tr>'
                + '<td>' + esc(m.id) + '</td>'
                + '<td>' + mult + '</td>'
                + '<td>' + state + '</td>'
                + '</tr>';
        }

        if (rows === '') {
            rows = '<tr><td colspan="3" style="text-align:center;color:#999;">'
                + esc(st.remote_error || '官网未返回可用模型，请先在官网「模型策略」中启用模型')
                + '</td></tr>';
        }

        var localLine = st.connected
            ? '本地已对接：' + st.models + ' 个官方模型（启用 ' + st.enabled_models + ' 个）'
                + (st.synced_at ? '，上次同步 ' + st.synced_at : '')
            : '本地尚未同步官方模型，点「同步到基座」后自动创建「CMSPRO官方」供应商与模型';

        body.html(
            '<div style="padding:12px 14px;background:#f7f9fc;border-radius:6px;font-size:13px;line-height:24px;color:#5f5f5f;">'
            + '  <div>官方账号：<b style="color:#333;">' + esc(name !== '' ? name : '已登录') + '</b>'
            + '    <span style="color:#999;font-size:12px;margin-left:8px;">' + esc(acc.uid || '') + '</span></div>'
            + '  <div>当前套餐：<b style="color:#333;">' + esc(planName) + '</b>' + esc(defaultTag)
            + (quota.length ? '　<span style="color:#999;font-size:12px;">' + esc(quota.join(' · ')) + '</span>' : '') + '</div>'
            + '  <div style="color:#999;font-size:12px;">官网 ' + esc(st.official_base || st.base || '') + '　站点 ' + esc(st.site_id || '') + '</div>'
            + '</div>'
            + '<div style="margin:14px 0 8px;font-size:13px;color:#333;font-weight:600;">官方模型（' + models.length + ' 个）</div>'
            + '<div style="max-height:250px;overflow:auto;border:1px solid #eee;border-radius:4px;">'
            + '  <table class="layui-table" lay-size="sm" style="margin:0;">'
            + '    <thead><tr><th>模型</th><th style="width:100px;">倍率</th><th style="width:110px;">状态</th></tr></thead>'
            + '    <tbody>' + rows + '</tbody>'
            + '  </table>'
            + '</div>'
            + (st.remote_error ? '<div style="margin-top:8px;color:#ff5722;font-size:12px;">' + esc(st.remote_error) + '</div>' : '')
            + '<div style="margin-top:8px;color:#999;font-size:12px;line-height:20px;">' + esc(localLine) + '</div>'
            + '<div style="margin-top:16px;">'
            + '  <button type="button" class="layui-btn layui-btn-sm" id="ofSync">同步到基座</button>'
            + '  <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="ofRefresh">刷新信息</button>'
            + '  <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="ofDisconnect" style="float:right;color:#999;">断开登录</button>'
            + '</div>'
        );

        body.on('click.of', '#ofSync', function () {
            var loadIdx = layer.load(2);

            $.post(OFFICIAL_API + '/sync', { base: '', site_id: '', token: '' }, function (r) {
                layer.close(loadIdx);

                if (r.code !== 0) {
                    layer.msg(r.message || '同步失败', { icon: 2, time: 6000 });
                    return;
                }

                layer.msg(r.message || '同步完成', { icon: 1, time: 4000 });
                table.reload('modelTable');
                refreshOfficial(layero);
            }, 'json').fail(function () {
                layer.close(loadIdx);
                layer.msg('同步请求失败，请检查网络', { icon: 2 });
            });
        });

        body.on('click.of', '#ofRefresh', function () {
            refreshOfficial(layero);
        });

        body.on('click.of', '#ofDisconnect', function () {
            layer.confirm('断开后本地已同步的官方模型会保留，但无法再从官网取新模型。确认断开？', { icon: 3, title: '断开官方登录' }, function (index) {
                layer.close(index);

                $.post(OFFICIAL_API + '/disconnect', {}, function (r) {
                    if (r.code !== 0) {
                        layer.msg(r.message || '断开失败', { icon: 2 });
                        return;
                    }

                    layer.msg(r.message || '已断开', { icon: 1 });
                    refreshOfficial(layero);
                }, 'json').fail(function () {
                    layer.msg('断开失败，请检查网络', { icon: 2 });
                });
            });
        });
    }

    /**
     * 重新拉官方状态并重绘弹层（登录完成、同步完成、断开后调用）
     */
    function refreshOfficial(layero) {
        if (!layero || !layero.find('#ofBody').length) { return; }

        layero.find('#ofBody').html(
            '<div style="padding:30px;text-align:center;color:#999;font-size:13px;">正在读取官方套餐与模型信息…</div>'
        );

        $.get(OFFICIAL_API + '/status', function (res) {
            if (!layero.find('#ofBody').length) { return; }

            if (res.code !== 0) {
                layero.find('#ofBody').html(
                    '<div style="padding:20px;color:#ff5722;font-size:13px;">' + layui.util.escape(res.message || '读取官方状态失败') + '</div>'
                );
                return;
            }

            renderOfficialBody(layero, res.data || {});
        }, 'json');
    }

    /**
     * 打开官网统一登录弹窗
     *
     * 必须同步 window.open 抢占弹窗（异步打开会被浏览器拦截）：
     * 先开一个空白窗口，再取授权地址并跳转，结果由结果页 postMessage 回传。
     */
    function officialLogin(layero) {
        var sid = 'aib' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
        var w = Math.min(1040, window.screen.availWidth - 40);
        var h = Math.min(760, window.screen.availHeight - 60);
        var left = Math.max(0, Math.round((window.screen.availWidth - w) / 2));
        var top = Math.max(0, Math.round((window.screen.availHeight - h) / 2));
        var win = window.open('', 'cmspro_aibase_official_login', 'width=' + w + ',height=' + h
            + ',left=' + left + ',top=' + top + ',scrollbars=yes,resizable=yes');

        if (!win) {
            layer.msg('浏览器拦截了登录窗口，请允许本站弹窗后重试', { icon: 0, time: 5000 });
            return;
        }

        try {
            win.document.body.innerHTML = '<p style="font-family:sans-serif;padding:24px;color:#666;">正在打开 CMSPRO 官方登录…</p>';
        } catch (e) {}

        officialPending = {
            sid: sid,
            onDone: function () { refreshOfficial(layero); }
        };

        $.get(OFFICIAL_API + '/connect-url', { sid: sid }, function (res) {
            if (res.code !== 0 || !res.data || !res.data.url) {
                officialPending = null;
                try { win.close(); } catch (e) {}
                layer.msg(res.message || '获取官方授权地址失败', { icon: 2, time: 6000 });
                return;
            }

            win.location.href = res.data.url;
        }, 'json').fail(function () {
            officialPending = null;
            try { win.close(); } catch (e) {}
            layer.msg('获取官方授权地址失败，请检查网络', { icon: 2 });
        });

        // 兜底：用户手动关窗、没走结果页时，重新拉一次状态确认是否已登录
        var timer = setInterval(function () {
            if (!win || win.closed) {
                clearInterval(timer);

                if (officialPending && officialPending.sid === sid) {
                    officialPending = null;
                    refreshOfficial(layero);
                }
            }
        }, 800);
    }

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

            // 发现列表共享状态：items 供「测试」按钮按行号取数，provider 供测试弹窗头部展示
            var state = { items: [], provider: null };

            var html =
                '<div style="padding:16px;">' +
                '  <div class="layui-form">' +
                '    <div class="layui-form-item">' +
                '      <label class="layui-form-label">供应商</label>' +
                '      <div class="layui-input-block">' +
                '        <select id="discoverProvider">' + options + '</select>' +
                '      </div>' +
                '    </div>' +
                '    <div class="layui-form-item" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
                '      <input type="text" id="discoverFilter" class="layui-input" placeholder="输入关键词筛选模型（拉取后生效）" style="width:240px;margin-right:12px;">' +
                '      <button type="button" class="layui-btn layui-btn-sm" id="btnFetchModels">' +
                '        <i class="layui-icon layui-icon-find-fill"></i> 拉取模型列表' +
                '      </button>' +
                '    </div>' +
                '  </div>' +
                '  <div id="discoverResult" style="max-height:50vh;overflow:auto;border-top:1px solid whitesmoke;padding-top:12px;">' +
                '    <div style="color:#5f5f5f;font-size:13px;text-align:center;padding:20px;">选择供应商后点击「拉取模型列表」</div>' +
                '  </div>' +
                '</div>';

            layer.open({
                type: 1,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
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
                        state.provider = providers.filter(function (p) {
                            return String(p.id) === String(providerId);
                        })[0] || null;
                        fetchModels(providerId, layero, state);
                    });

                    // 关键词筛选：输入即过滤已拉取的列表
                    layero.on('input', '#discoverFilter', function () {
                        applyDiscoverFilter(layero, state);
                    });

                    // 测试按钮事件委托：发现列表会被反复重绘，绑在容器上避免重复绑定
                    layero.find('#discoverResult').on('click', '.discover-test', function () {
                        var item = state.items[$(this).data('index')];
                        if (!item) return;

                        // 已导入：按本地模型 ID 测试；未导入：以临时方式测试
                        //（后端构造未落库模型对象直接驱动上游，不创建模型记录）
                        var model;
                        if (item.imported && item.model_id) {
                            model = {
                                id: item.model_id,
                                name: item.name,
                                model_key: item.model_key,
                                type: item.type,
                                type_label: item.type_label
                            };
                        } else {
                            // 类型取行内下拉当前值（类型可逐项调整后再测）
                            var type = layero.find('.discover-type[data-key="' + item.model_key + '"]').val() || item.type;
                            model = {
                                provisional: true,
                                provider_id: state.provider ? state.provider.id : 0,
                                name: item.name,
                                model_key: item.model_key,
                                type: type,
                                type_label: DISCOVER_TYPE_LABELS[type] || type
                            };
                        }

                        model.provider_name = state.provider ? state.provider.name : '';
                        model.provider_status = state.provider ? state.provider.status : 1;

                        openTest(model);
                    });

                    // 全选/取消全选：放在列表头行（layui 底部按钮条按 a 元素索引绑定
                    // yes/btn 回调，往里插按钮会抢占「导入所选」的回调导致直接关层）
                    // 已导入行的复选框为 disabled，不参与切换；有筛选关键词时只作用于可见行
                    layero.on('click', '.discover-toggle-all', function () {
                        var $checks = layero.find('.discover-row:visible').find('.discover-check:not(:disabled)');
                        if ($checks.length === 0) return;

                        var allChecked = $checks.filter(':checked').length === $checks.length;
                        $checks.prop('checked', !allChecked);
                        $(this).text(allChecked ? '全选' : '取消全选');
                    });
                },
                yes: function (index, layero) {
                    importSelected(layero, index);
                }
            });
        });
    }

    /**
     * 拉取供应商模型列表
     *
     * state 由 openDiscover 注入：测试按钮按行号从 state.items 取数，
     * provider 供测试弹窗头部展示供应商信息。
     */
    function fetchModels(providerId, layero, state) {
        var $box = layero.find('#discoverResult');
        $box.html('<div style="text-align:center;padding:24px;color:#5f5f5f;">正在拉取…</div>');

        $.get(PROVIDER_API + '/' + providerId + '/discover', function (res) {
            if (res.code !== 0) {
                $box.html('<div style="color:#FF5722;padding:16px;">' + layui.util.escape(res.message || '拉取失败') + '</div>');
                return;
            }

            var items = res.data.items || [];
            state.items = items;

            if (items.length === 0) {
                $box.html('<div style="color:#5f5f5f;padding:16px;text-align:center;">该供应商未返回任何模型，可能需要手动添加</div>');
                return;
            }

            var typeOptions = DISCOVER_TYPE_LABELS;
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

                // 每行模型名称后提供「测试」入口：已导入按本地模型测试；
                // 未导入以临时方式测试（后端构造未落库模型对象，不创建模型记录）
                var testBtn = '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal discover-test" data-index="' + index + '" title="' +
                    (item.imported && item.model_id
                        ? '打开该模型的测试弹窗'
                        : '该模型未导入，将以临时方式测试（不创建模型记录）') +
                    '" style="margin-right:8px;flex-shrink:0;"><i class="fa fa-play-circle"></i> 测试</button>';

                return '<div class="discover-row" data-key="' + layui.util.escape(item.model_key) + '" data-name="' + layui.util.escape(item.name) + '"' +
                    ' style="display:flex;align-items:center;padding:6px 4px;border-bottom:1px solid whitesmoke;">' +
                    '<input type="checkbox" class="discover-check" data-key="' + item.model_key + '" data-name="' + layui.util.escape(item.name) + '"' +
                    (item.imported ? ' disabled' : ' checked') + ' style="margin-right:10px;">' +
                    '<div style="flex:1;min-width:0;">' +
                    '  <div style="font-size:13px;color:#5f5f5f;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + layui.util.escape(item.model_key) + '</div>' +
                    catalogHint +
                    '</div>' +
                    testBtn +
                    '<div style="width:140px;display:flex;align-items:center;">' + typeSelect + guessedHint + '</div>' +
                    (item.imported ? '<div style="width:60px;text-align:right;color:#5f5f5f;font-size:12px;">已导入</div>' : '<div style="width:60px;"></div>') +
                    '</div>';
            }).join('');

            $box.html(
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:13px;color:#5f5f5f;">' +
                '<span id="discoverCount">共 ' + items.length + ' 个模型，勾选后导入</span>' +
                '<a href="javascript:;" class="discover-toggle-all" style="color:#1E9FFF;">全选</a>' +
                '</div>' +
                '<div>' + rows + '</div>'
            );

            // 已有关键词时（先输入后拉取/重新拉取），渲染后立即应用筛选
            applyDiscoverFilter(layero, state);
        }).fail(function () {
            $box.html('<div style="color:#FF5722;padding:16px;">请求失败</div>');
        });
    }

    /**
     * 发现列表关键词过滤
     *
     * 只切换行显示、不重绘 DOM，天然保留用户已勾选状态与逐行类型调整；
     * 按 model_key 与显示名匹配，大小写不敏感。
     */
    function applyDiscoverFilter(layero, state) {
        var kw = $.trim(layero.find('#discoverFilter').val()).toLowerCase();
        var $rows = layero.find('.discover-row');
        var matched = 0;

        $rows.each(function () {
            var $row = $(this);
            var hit = kw === ''
                || String($row.data('key')).toLowerCase().indexOf(kw) >= 0
                || String($row.data('name')).toLowerCase().indexOf(kw) >= 0;

            // 行内是 flex 布局，不能用 toggle()（会按 block 显示破坏布局）
            $row.css('display', hit ? 'flex' : 'none');
            if (hit) matched++;
        });

        layero.find('#discoverCount').text('共 ' + state.items.length + ' 个模型' +
            (kw !== '' ? '，匹配 ' + matched + ' 个' : '') + '，勾选后导入');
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