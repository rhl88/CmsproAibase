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
        .detail-row { display: flex; padding: 7px 0; border-bottom: 1px dashed #f5f5f5; font-size: 13px; }
        .detail-row:last-child { border-bottom: none; }
        .detail-row .k { width: 130px; color: #999; flex-shrink: 0; }
        .detail-row .v { flex: 1; color: #333; word-break: break-all; }
        .payload-box {
            background: #f7f8fa; border-radius: 3px; padding: 12px; font-size: 12px;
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
        {{# } else { }}
        <span style="color:#bbb;">-</span>
        {{# } }}
    </script>

    <script type="text/html" id="logBar">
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
                    return '<span style="color:#bbb;">' + d.consumer + '</span>';
                }
                return '<span style="color:#1E9FFF;">' + escapeHtml(d.consumer) + '</span>';
            } },
            { title: '操作', field: 'operation', width: 100, align: 'center' },
            { title: '模型', field: 'model_key', width: 170, templet: function (d) {
                var supplier = d.provider_name ? '<div style="color:#bbb;font-size:11px;">' + escapeHtml(d.provider_name) + '</div>' : '';
                return '<div>' + escapeHtml(d.model_key || '-') + '</div>' + supplier;
            } },
            { title: 'Token', width: 130, align: 'center', templet: function (d) {
                return '<div>' + d.total_tokens + '</div>' +
                    '<div style="color:#bbb;font-size:11px;">' + d.prompt_tokens + ' / ' + d.completion_tokens + '</div>';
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

    table.on('tool(logTable)', function (obj) {
        if (obj.event !== 'detail') return;

        $.get(API + '/logs/' + obj.data.id, function (res) {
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
                html += '<div style="margin-top:14px;"><div style="font-size:13px;color:#666;margin-bottom:6px;">请求内容</div>' +
                    '<div class="payload-box">' + escapeHtml(d.request_payload) + '</div></div>';
            }

            if (d.response_payload) {
                html += '<div style="margin-top:12px;"><div style="font-size:13px;color:#666;margin-bottom:6px;">响应内容</div>' +
                    '<div class="payload-box">' + escapeHtml(d.response_payload) + '</div></div>';
            }

            if (!d.request_payload && !d.response_payload) {
                html += '<div style="margin-top:14px;font-size:12px;color:#bbb;padding:10px;background:#fafafa;border-radius:3px;">' +
                    '未记录请求与响应内容。如需排查具体提示词，可在「基座设置」中开启「记录请求内容」（注意可能包含业务隐私）</div>';
            }

            layer.open({
                type: 1,
                title: '调用详情 #' + d.id,
                area: ['760px', '80%'],
                content: '<div style="padding:18px;">' + html + '</div>'
            });
        });
    });
});
</script>
</body>
</html>