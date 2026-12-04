<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>调用日志</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .detail-row { display: flex; padding: 7px 0; border-bottom: 1px dashed whitesmoke; font-size: 13px; }
        .detail-row:last-child { border-bottom: none; }
        .detail-row .k { width: 130px; color: #5f5f5f; flex-shrink: 0; }
        .detail-row .v { flex: 1; color: #5f5f5f; word-break: break-all; }
        .payload-box {
            background: whitesmoke; border-radius: 3px; padding: 12px; font-size: 12px;
            line-height: 1.8; white-space: pre-wrap; word-break: break-all; max-height: 280px; overflow: auto;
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
                        <input type="text" name="keyword" placeholder="模型 / 调用方 / 场景 / 错误" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="consumer" id="searchConsumer">
                            <option value="">全部调用方</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="operation">
                            <option value="">全部操作</option>
                            @foreach($operations as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="status">
                            <option value="">全部状态</option>
                            <option value="1">成功</option>
                            <option value="0">失败</option>
                            <option value="2">处理中</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:220px;">
                        <input type="text" name="range" id="dateRange" placeholder="开始日期 - 结束日期" class="layui-input" autocomplete="off">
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
            <table id="logTable" lay-filter="logTable"></table>
        </div>
    </div>

    @verbatim
    <script type="text/html" id="statusTpl">
        {{# if(d.status === 1){ }}
        <span class="layui-badge layui-bg-green">成功</span>
        {{# } else if(d.status === 2){ }}
        <span class="layui-badge layui-bg-orange" title="上游任务仍在进行，可凭日志中的任务 ID 到供应商查询">处理中</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-red">失败</span>
        {{# } }}
    </script>

    <script type="text/html" id="errorTpl">
        {{# if(d.status === 0){ }}
        <div style="color:#FF5722;font-size:12px;line-height:1.6;">
            {{# if(d.error_type){ }}<span class="layui-badge layui-bg-gray" style="font-weight:400;">{{ d.error_type }}</span>{{# } }}
            <div style="margin-top:3px;word-break:break-all;">{{ d.error_message || '-' }}</div>
        </div>
        {{# } else if(d.status === 2){ }}
        <div style="color:#FFB800;font-size:12px;line-height:1.6;">
            <span class="layui-badge layui-bg-gray" style="font-weight:400;">{{ d.error_type || 'timeout' }}</span>
            <div style="margin-top:3px;word-break:break-all;">{{ d.error_message || '上游任务进行中' }}</div>
        </div>
        {{# } else { }}
        <span style="color:#5f5f5f;">-</span>
        {{# } }}
    </script>

    <script type="text/html" id="logBar">
        {{# if(d.status === 2){ }}<a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="watch" title="反查上游任务进度，完成则自动收结果">查看</a>{{# } }}
        <a class="layui-btn layui-btn-xs" lay-event="detail">详情</a>
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'laydate', 'jquery', 'util'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer;
    var laydate = layui.laydate, $ = layui.jquery;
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

    var API = '/admin/cmspro/aibase/api/usage';

    laydate.render({ elem: '#dateRange', range: '~' });

    // 调用方下拉
    $.get(API + '/consumers', function (res) {
        if (res.code === 0 && res.data) {
            var html = '<option value="">全部调用方</option>';
            res.data.forEach(function (name) {
                html += '<option value="' + escapeHtml(name) + '">' + escapeHtml(name) + '</option>';
            });
            $('#searchConsumer').html(html);
            form.render('select');
        }
    });

    table.render({
        elem: '#logTable',
        url: API + '/logs',
        // 分页参数名与后端保持一致（后端统一读 per_page）
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 20, limits: [20, 50, 100] },
        cols: [[
            { title: 'ID', field: 'id', width: 70, align: 'center' },
            { title: '时间', field: 'create_time', width: 155 },
            { title: '调用方', field: 'consumer', width: 150, templet: function (d) {
                if (d.consumer === '（未识别）') {
                    return '<span style="color:#5f5f5f;">' + d.consumer + '</span>';
                }
                return '<span style="color:#1E9FFF;">' + escapeHtml(d.consumer) + '</span>';
            } },
            { title: '操作', field: 'operation', width: 100, align: 'center' },
            { title: '模型', field: 'model_key', width: 170, templet: function (d) {
                var supplier = d.provider_name ? '<div style="color:#5f5f5f;font-size:11px;">' + escapeHtml(d.provider_name) + '</div>' : '';
                return '<div>' + escapeHtml(d.model_key || '-') + '</div>' + supplier;
            } },
            { title: 'Token', width: 130, align: 'center', templet: function (d) {
                return '<div>' + d.total_tokens + '</div>' +
                    '<div style="color:#5f5f5f;font-size:11px;">' + d.prompt_tokens + ' / ' + d.completion_tokens + '</div>';
            } },
            { title: '耗时', field: 'duration_ms', width: 90, align: 'center', templet: function (d) {
                return d.duration_ms + ' ms';
            } },
            { title: '状态', width: 90, align: 'center', templet: '#statusTpl' },
            { title: '错误', minWidth: 200, templet: '#errorTpl' },
            { title: '操作', toolbar: '#logBar', width: 90, align: 'center', fixed: 'right' }
        ]],
        skin: false,
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter'],
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.count || 0,
                data: res.data || []
            };
        }
    });

    form.on('submit(query)', function (data) {
        table.reload('logTable', { where: data.field, page: { curr: 1 } });
        return false;
    });

    table.on('toolbar(logTable)', function (obj) {
        if (obj.event === 'refresh') {
            table.reload('logTable');
        }
    });

    // 打开日志详情弹窗：操作列「详情」按钮与双击行共用同一入口
    function openLogDetail(id) {
        $.get(API + '/logs/' + id, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;

            var rows = [
                ['请求 ID', d.request_id],
                ['时间', d.create_time],
                ['调用方', d.consumer || '（未识别）'],
                ['业务场景', d.scene || '-'],
                ['操作类型', d.operation],
                ['状态', { 0: '失败', 1: '成功', 2: '处理中' }[d.status] || d.status],
                ['供应商', d.provider_name || '-'],
                ['模型', d.model_key || '-'],
                ['Token 用量', '输入 ' + d.usage.prompt_tokens + ' / 输出 ' + d.usage.completion_tokens + ' / 合计 ' + d.usage.total_tokens],
                ['估算费用', '¥' + d.cost],
                ['耗时', d.duration_ms + ' ms'],
                ['尝试次数', d.attempts],
                ['HTTP 状态', d.http_status > 0 ? d.http_status : '-'],
                ['错误类型', d.error_type || '-'],
                ['错误信息', d.error_message || '-'],
                ['调用方 IP', d.client_ip || '-']
            ];

            var html = rows.map(function (row) {
                return '<div class="detail-row"><div class="k">' + row[0] + '</div><div class="v">' + escapeHtml(row[1]) + '</div></div>';
            }).join('');

            if (d.request_payload) {
                html += '<div style="margin-top:14px;"><div style="font-size:13px;color:#5f5f5f;margin-bottom:6px;">请求内容</div>' +
                    '<div class="payload-box">' + escapeHtml(d.request_payload) + '</div></div>';
            }

            // 生成结果回放：图像/视频/音频类调用的响应里有工件路径或外部 URL，
            // 优先渲染可播放内容，纯 JSON 文本没有观看价值
            var resultMedia = renderLogMedia(d.response_payload);
            if (resultMedia !== '') {
                html += '<div style="margin-top:12px;"><div style="font-size:13px;color:#5f5f5f;margin-bottom:6px;">生成结果</div>' + resultMedia + '</div>';
            }

            if (d.response_payload) {
                html += '<div style="margin-top:12px;"><div style="font-size:13px;color:#5f5f5f;margin-bottom:6px;">响应内容</div>' +
                    '<div class="payload-box">' + escapeHtml(d.response_payload) + '</div></div>';
            }

            if (!d.request_payload && !d.response_payload) {
                html += '<div style="margin-top:14px;font-size:12px;color:#5f5f5f;padding:10px;background:whitesmoke;border-radius:3px;">' +
                    '未记录请求与响应内容。如需排查具体提示词，可在「基座设置」中开启「记录请求内容」（注意可能包含业务隐私）</div>';
            }

            layer.open({
                type: 1,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                title: '调用详情 #' + d.id,
                area: ['760px', '80%'],
                content: '<div style="padding:18px;">' + html + '</div>'
            });
        });
    }

    table.on('tool(logTable)', function (obj) {
        if (obj.event === 'watch') {
            openLogWatch(obj.data.id);
            return;
        }

        if (obj.event === 'detail') openLogDetail(obj.data.id);
    });

    // 「查看」补收弹窗：反查处理中视频任务的上游进度，完成则展示结果
    // （工件已落盘，经受权限保护的 artifact 端点回放）
    function openLogWatch(id) {
        layer.open({
            type: 1,
            title: '任务进度 #' + id,
            area: ['720px', '70%'],
            shade: 0.3,
            content:
                '<div style="padding:16px;">' +
                '<div id="watch-state" style="font-size:13px;color:#5f5f5f;margin-bottom:12px;">正在反查上游任务状态…</div>' +
                '<div id="watch-result"></div>' +
                '<div style="margin-top:12px;text-align:right;">' +
                '<button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="watch-repoll">再查一次</button>' +
                '</div></div>',
            success: function () {
                pollLogWatch(id);

                $('#watch-repoll').on('click', function () {
                    pollLogWatch(id);
                });
            }
        });
    }

    // 反查一次上游任务状态并渲染：completed 展示视频 + 刷新列表（状态已改成功），
    // processing 展示进度文案，failed 展示错误 + 刷新列表（状态已改失败）
    function pollLogWatch(id) {
        var $state = $('#watch-state');
        var $result = $('#watch-result');

        $state.html('正在反查上游任务状态…');
        $result.empty();

        $.ajax({
            url: API + '/logs/' + id + '/collect',
            type: 'POST',
            dataType: 'json',
            success: function (res) {
                if (res.code !== 0 || !res.data) {
                    $state.html('<span style="color:#FF5722;">' + escapeHtml(res.message || '反查失败') + '</span>');
                    return;
                }

                var state = res.data.state;

                if (state === 'completed') {
                    $state.html('<span style="color:var(--global-primary-color);font-weight:600;">任务已完成，结果已补收，日志状态已更新为「成功」</span>');
                    $result.html(renderLogMedia(JSON.stringify(res.data.payload)));
                    table.reload('logTable');
                    return;
                }

                var stateText = { queued: '排队中', in_progress: '生成中', unknown: '状态未知' }[state] || state;
                $state.html('上游任务仍在进行：<b>' + escapeHtml(stateText) + '</b>（任务 ID：<code>' + escapeHtml(res.data.task_id) + '</code>），可稍后点「再查一次」');
            },
            error: function (xhr) {
                var msg = '反查失败';
                try {
                    var body = JSON.parse(xhr.responseText);
                    msg = body.message || msg;
                } catch (e) { /* 保留默认提示 */ }

                // 上游判定任务失败时日志状态已被后端改为「失败」，刷新列表
                table.reload('logTable');
                $state.html('<span style="color:#FF5722;">' + escapeHtml(msg) + '</span>');
            }
        });
    }

    // 双击行直接查看详情（与「详情」按钮等效）
    table.on('rowDouble(logTable)', function (obj) {
        openLogDetail(obj.data.id);
    });

    /**
     * 解析响应载荷中的生成结果（图像/视频/音频），渲染内嵌播放器
     *
     * 工件（artifact）经受权限保护的 logs/artifact 端点取文件；
     * 外部 URL（如 agnes 完成响应的顶层 url）直接引用，注意可能过期。
     *
     * @returns {string} HTML；非图像/视频/音频调用返回空串
     */
    function renderLogMedia(payloadText) {
        if (!payloadText) return '';

        var media;
        try {
            media = JSON.parse(payloadText);
        } catch (e) {
            return '';
        }

        if (!media || typeof media !== 'object') return '';

        // 工件/外部 URL → 可访问的 src
        function srcOf(item) {
            if (!item) return '';
            if (item.artifact) return API + '/logs/artifact?file=' + encodeURIComponent(item.artifact);
            return item.url || '';
        }

        var html = '';

        // 视频任务 ID 提示
        if (media.task_id) {
            html += '<div class="detail-row"><div class="k">上游任务 ID</div><div class="v"><code>' +
                escapeHtml(media.task_id) + '</code>（轮询超时或异常时，可凭此 ID 到供应商控制台查询任务）</div></div>';
        }

        (media.images || []).forEach(function (img, i) {
            var src = srcOf(img);
            if (src === '') return;
            html += '<div style="margin-bottom:10px;">' +
                '<a href="' + src + '" target="_blank" title="点击查看原图">' +
                '<img src="' + src + '" alt="生成结果 ' + (i + 1) + '" style="max-width:100%;max-height:320px;border-radius:4px;border:1px solid whitesmoke;">' +
                '</a></div>';
        });

        (media.videos || []).forEach(function (v) {
            var src = srcOf(v);
            if (src === '') return;
            html += '<video src="' + src + '" controls style="width:100%;max-width:640px;display:block;margin-bottom:10px;border-radius:4px;background:#000;"></video>';
        });

        if (media.audio) {
            var aSrc = srcOf(media.audio);
            if (aSrc !== '') {
                html += '<audio src="' + aSrc + '" controls style="width:100%;max-width:560px;display:block;"></audio>';
            }
        }

        return html;
    }
});
</script>
</body>
</html>