<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>供应商管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .provider-detail { padding: 16px 20px; font-size: 13px; color: #5f5f5f; max-height: calc(80vh - 60px); overflow-y: auto; }
        .provider-detail .detail-section-title { font-size: 13px; font-weight: 600; color: #1e9fff; margin: 14px 0 8px; }
        .provider-detail .detail-section-title:first-child { margin-top: 0; }
        .provider-detail .detail-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px;
            border: 1px solid #e6e6e6; border-radius: 3px; padding: 4px 14px; background: #fff;
        }
        .provider-detail .detail-cell { display: flex; padding: 8px 0; border-bottom: 1px dashed #e6e6e6; line-height: 1.6; }
        .provider-detail .detail-cell .k { width: 96px; flex-shrink: 0; color: #5f5f5f; }
        .provider-detail .detail-cell .v { flex: 1; min-width: 0; color: #5f5f5f; word-break: break-all; }
        .provider-detail .detail-json {
            margin: 0; padding: 10px 12px; background: #f5f5f5; border: 1px solid #e6e6e6;
            border-radius: 3px; color: #5f5f5f; font-size: 12px; line-height: 1.7;
            white-space: pre-wrap; word-break: break-all; max-height: 160px; overflow: auto;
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
                        <input type="text" name="keyword" placeholder="名称 / 地址 / 备注" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <select name="driver">
                            <option value="">全部协议</option>
                            @foreach($drivers as $name => $label)
                                <option value="{{ $name }}">{{ $label }}</option>
                            @endforeach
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
                {{-- 策略管理靠右：它管理的是全站多KEY调度规则，不属于某一家供应商，
                     与筛选条件放一起会被误解为「本行操作」 --}}
                <div class="layui-inline" style="float:right;">
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnPolicies"
                            data-permission="cmspro.aibase.provider.manage">
                        <i class="layui-icon layui-icon-util"></i> 策略管理
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="providerTable" lay-filter="providerTable"></table>
        </div>
    </div>

    <script type="text/html" id="providerToolbar">
        <button class="layui-btn layui-btn-sm" lay-event="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增供应商
        </button>
    </script>

    @verbatim
    <script type="text/html" id="statusTpl">
        <input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="providerStatus" data-id="{{ d.id }}" {{ d.status === 1 ? 'checked' : '' }}>
    </script>

    <!-- 密钥列：多KEY 供应商显示可用/总数与 KEY 按钮，单KEY 仍显示脱敏值 -->
    <script type="text/html" id="keyTpl">
        {{# if(d.multi_key === 1){ }}
            {{# if(d.key_total > 0){ }}
            <span class="layui-badge layui-bg-green">多KEY</span>
            <span style="color:#5f5f5f;margin-left:4px;">{{ d.key_available }}/{{ d.key_total }} 可用</span>
            {{# } else { }}
            <span class="layui-badge layui-bg-orange">多KEY</span>
            <span style="color:#FF5722;margin-left:4px;">未添加密钥</span>
            {{# } }}
            <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-normal"
               lay-event="keys" style="margin-left:6px;">KEY</a>
        {{# } else if(d.has_key){ }}
            <span class="layui-badge layui-bg-green">已配置</span>
            <span style="color:#5f5f5f;margin-left:4px;">{{ d.api_key_masked }}</span>
        {{# } else { }}
            <span class="layui-badge layui-bg-gray">未配置</span>
        {{# } }}
    </script>

    <script type="text/html" id="modelTpl">
        {{# if(d.model_count > 0){ }}
        <a data-permission="cmspro.aibase.provider.manage" style="color:#1E9FFF;cursor:pointer;" lay-event="models">{{ d.model_count }} 个</a>
        {{# } else { }}
        <span style="color:#5f5f5f;">0 个</span>
        {{# } }}
    </script>

    <!-- 策略列：只有多KEY 供应商有策略，单KEY 显示占位 -->
    <script type="text/html" id="policyTpl">
        {{# if(d.multi_key === 1){ }}
        <span style="color:#5f5f5f;font-size:12px;">{{ d.key_policy_name }}</span>
        {{# } else { }}
        <span style="color:#5f5f5f;">-</span>
        {{# } }}
    </script>

    <script type="text/html" id="providerBar">
        <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
        <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-normal" lay-event="test">测试</a>
        <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery', 'util'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    var API = '/admin/cmspro/aibase/api/providers';

    // 页面级按钮（策略管理）按权限隐藏：后端仍有校验，这里只减少误点
    if (window.hasPermission && !window.hasPermission('cmspro.aibase.provider.manage')) {
        $('#btnPolicies').hide();
    }

    table.render({
        elem: '#providerTable',
        url: API,
        // 分页参数名与后端保持一致（后端统一读 per_page）
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { title: 'ID', field: 'id', width: 70, align: 'center', sort: true },
            { title: '名称', field: 'name', minWidth: 150 },
            { title: '协议', field: 'driver_label', width: 130, align: 'center' },
            { title: '接口地址', field: 'base_url', minWidth: 240, templet: function (d) {
                return '<span style="color:#5f5f5f;font-size:12px;">' + layui.util.escape(d.base_url) + '</span>';
            } },
            { title: '密钥', width: 230, templet: '#keyTpl' },
            { title: '调度策略', width: 130, align: 'center', templet: '#policyTpl' },
            { title: '模型', width: 85, align: 'center', templet: '#modelTpl' },
            { title: '状态', width: 105, align: 'center', templet: '#statusTpl' },
            { title: '排序', field: 'sort', width: 75, align: 'center' },
            { title: '操作', toolbar: '#providerBar', width: 185, align: 'center', fixed: 'right' }
        ]],
        skin: false,
        toolbar: '#providerToolbar',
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
        table.reload('providerTable', { where: data.field, page: { curr: 1 } });
        return false;
    });

    // 供应商详情：双击列表行或调用统一入口打开
    function openDetail(id) {
        $.get(API + '/' + id, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;
            var multi = Number(d.multi_key) === 1;

            function renderCells(rows) {
                return '<div class="detail-grid">' + rows.map(function (row) {
                    return '<div class="detail-cell"><div class="k">' + escapeHtml(row[0]) +
                        '</div><div class="v">' + escapeHtml(row[1]) + '</div></div>';
                }).join('') + '</div>';
            }

            function renderJson(title, value) {
                if (!value || (typeof value === 'object' && Object.keys(value).length === 0)) {
                    return '';
                }
                var text = typeof value === 'string' ? value : JSON.stringify(value, null, 2);
                return '<div class="detail-section-title">' + escapeHtml(title) + '</div>' +
                    '<pre class="detail-json">' + escapeHtml(text) + '</pre>';
            }

            var basicRows = [
                ['ID', d.id],
                ['供应商名称', d.name || '-'],
                ['协议驱动', d.driver_label || d.driver || '-'],
                ['接口地址', d.base_url || '-'],
                ['状态', Number(d.status) === 1 ? '启用' : '禁用'],
                ['排序', d.sort],
                ['模型数量', (d.model_count || 0) + ' 个'],
                ['添加时间', d.create_time || '-'],
                ['更新时间', d.update_time || '-']
            ];

            var configRows = [
                ['密钥模式', multi ? '多 KEY' : '单 KEY'],
                ['发现路径', d.models_endpoint || '使用协议默认值'],
                ['连接超时', (d.connect_timeout || 0) + ' 秒'],
                ['请求超时', (d.request_timeout || 0) + ' 秒'],
                ['备注', d.remark || '-']
            ];

            if (multi) {
                configRows.splice(1, 0,
                    ['密钥池', (d.key_available || 0) + ' 可用 / ' + (d.key_total || 0) + ' 总数'],
                    ['调度策略', d.key_policy_name || '内置默认']
                );
            } else {
                configRows.splice(1, 0,
                    ['密钥状态', d.api_key_set ? '已配置' : '未配置'],
                    ['密钥', d.api_key_masked || '-']
                );
            }

            var html = '<div class="provider-detail">' +
                '<div class="detail-section-title">基本信息</div>' + renderCells(basicRows) +
                '<div class="detail-section-title">接入配置</div>' + renderCells(configRows) +
                renderJson('请求头', d.headers) +
                renderJson('参数映射', d.param_map) +
                renderJson('默认参数', d.default_params) +
                '</div>';

            layer.open({
                type: 1,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                title: '供应商详情 - ' + escapeHtml(d.name || ''),
                area: ['720px', '80%'],
                content: html
            });
        }).fail(function () {
            layer.msg('请求失败', { icon: 2 });
        });
    }

    // 双击行查看供应商详情
    table.on('rowDouble(providerTable)', function (obj) {
        openDetail(obj.data.id);
    });

    // 打开表单弹窗
    function openForm(id) {
        var url = '/admin/cmspro/aibase/providers/form' + (id ? '?id=' + id : '');
        layer.open({
            type: 2,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: id ? '编辑供应商' : '新增供应商',
            area: ['96%', '96%'],
            content: url,
            end: function () {
                table.reload('providerTable');
            }
        });
    }

    /**
     * KEY 管理弹层
     *
     * 关掉后必须刷新表格：可用数量与调度状态都可能变了，
     * 不刷新会看到「明明加了密钥还是未添加」。
     */
    function openKeys(data) {
        layer.open({
            type: 2,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: '「' + data.name + '」的 KEY 管理',
            area: ['92%', '88%'],
            content: '/admin/cmspro/aibase/provider-keys?provider_id=' + data.id,
            end: function () {
                table.reload('providerTable');
            }
        });
    }

    // 策略管理弹层（全局规则，与具体供应商无关）
    $('#btnPolicies').on('click', function () {
        layer.open({
            type: 2,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: '多KEY 调度策略',
            area: ['92%', '88%'],
            content: '/admin/cmspro/aibase/policies',
            end: function () {
                table.reload('providerTable');
            }
        });
    });

    table.on('toolbar(providerTable)', function (obj) {
        if (obj.event === 'add') {
            openForm(0);
        } else if (obj.event === 'refresh') {
            table.reload('providerTable');
        }
    });

    table.on('tool(providerTable)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            openForm(data.id);
        } else if (obj.event === 'keys') {
            openKeys(data);
        } else if (obj.event === 'models') {
            // 跳模型管理并按供应商过滤
            layer.open({
                type: 2,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                title: '「' + data.name + '」的模型',
                area: ['96%', '96%'],
                content: '/admin/cmspro/aibase/models?provider_id=' + data.id
            });
        } else if (obj.event === 'test') {
            var loadIndex = layer.load(2);
            $.post(API + '/' + data.id + '/test', function (res) {
                layer.close(loadIndex);
                if (res.code === 0) {
                    layer.msg(res.message, { icon: 1, time: 2500 });
                } else {
                    layer.alert(res.message, { icon: 2, title: '连接测试失败' });
                }
            }).fail(function () {
                layer.close(loadIndex);
                layer.msg('请求失败', { icon: 2 });
            });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除供应商「' + layui.util.escape(data.name) + '」？', { icon: 3, title: '确认删除' }, function (index) {
                $.ajax({
                    url: API + '/' + data.id,
                    type: 'DELETE',
                    success: function (res) {
                        layer.close(index);
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            table.reload('providerTable');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2, time: 2500 });
                        }
                    }
                });
            });
        }
    });

    // 状态开关：无感知更新单行
    form.on('switch(providerStatus)', function (obj) {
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
                    var row = table.cache['providerTable'].filter(function (item) { return item.id === id; })[0];
                    if (row) {
                        row.status = newStatus;
                        table.updateRow('providerTable', { index: $tr.data('index'), data: row });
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
});
</script>
</body>
</html>