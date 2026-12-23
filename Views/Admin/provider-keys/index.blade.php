<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KEY 管理 - {{ $provider->name }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .pear-container { padding: 15px; }
        .provider-head {
            display: flex; align-items: center; flex-wrap: wrap; gap: 10px;
            font-size: 13px; color: #5f5f5f; margin-bottom: 12px;
        }
        .provider-head .name { font-size: 15px; font-weight: 600; color: #5f5f5f; }
        .policy-badge {
            display: inline-block; background: rgba(30,159,255,.1); color: #1E9FFF;
            border: 1px solid rgba(30,159,255,.35); border-radius: 3px; padding: 2px 8px; font-size: 12px;
        }
        /* 密钥列要完整显示长密钥：Layui 单元格默认 nowrap + 省略号，
           这里放开换行并让行高自适应，否则密钥会被截断到看不出尾部 */
        .layui-table-cell { height: auto; }
        .layui-table-cell .key-plain {
            display: block; white-space: normal; word-break: break-all; line-height: 1.6;
        }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="provider-head">
        <span class="name"><i class="fa fa-key" style="color:#1E9FFF;"></i> {{ $provider->name }}</span>
        <span class="policy-badge">
            调度策略：{{ $policy->name }} · {{ $policy->algorithmLabel() }}
        </span>
        <span style="color:#5f5f5f;">
            出错{{ $policy->switch_on_fail === 1 ? '自动切换下一把' : '不切换' }}，
            冷却 {{ $policy->cooldown_seconds }} 秒
        </span>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="keyFilter">
                <div class="layui-form-item layui-inline-group" style="margin-bottom:10px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap;">
                    <div class="layui-inline">
                        <label class="layui-form-label">名称</label>
                        <div class="layui-input-inline" style="width:170px;">
                            <input type="text" name="keyword" id="keyword" placeholder="密钥备注名" autocomplete="off" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline" style="width:110px;">
                            <select name="status" id="status">
                                <option value="">全部</option>
                                <option value="1">启用</option>
                                <option value="0">禁用</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 搜索</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary" id="btnReset"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                    <div class="layui-inline" style="margin-left:auto;">
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnImportKeys" title="导入 KEY（TXT，每行：账号名称,API Key），已存在的密钥自动跳过"><i class="fa fa-upload"></i> 导入KEY</button>
                    </div>
                </div>
            </form>
            <div class="layui-form-item layui-inline-group" style="margin-bottom:10px;">
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm layui-btn-normal" id="btnAdd"><i class="fa fa-plus"></i> 新增 KEY</button>
                </div>
                <div class="layui-inline" style="margin-left:8px;">
                    <span style="color:#5f5f5f;font-size:12px;">
                        <i class="fa fa-info-circle"></i> 调度的是一把「可用」密钥：启用且不在冷却期
                    </span>
                </div>
            </div>
            <table id="keyTable" lay-filter="keyTable"></table>
        </div>
    </div>
</div>

@verbatim
<script type="text/html" id="statusTpl">
    <input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="keyStatus" data-id="{{ d.id }}" {{ d.status === 1 ? 'checked' : '' }}>
</script>

<script type="text/html" id="coldTpl">
    {{# if(d.cooling){ }}
    <span class="layui-badge layui-bg-orange" title="{{ d.last_error || '' }}">冷却至 {{ d.cold_until }}</span>
    {{# } else if(d.status === 1){ }}
    <span class="layui-badge layui-bg-green">正常</span>
    {{# } else { }}
    <span class="layui-badge layui-bg-gray">已禁用</span>
    {{# } }}
</script>

<script type="text/html" id="keyBar">
    <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    {{# if(d.cooling){ }}
    <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-warm" lay-event="reset">解冻</a>
    {{# } }}
    <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
</script>
@endverbatim

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery', 'upload'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery, upload = layui.upload;

    var API = '/admin/cmspro/aibase/api/provider-keys';
    var PROVIDER_ID = {{ $provider->id }};

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    location.href = '/admin/login?redirect=' + encodeURIComponent(location.href);
                });
            }
        }
    });

    table.render({
        elem: '#keyTable',
        url: API,
        where: { provider_id: PROVIDER_ID },
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { title: 'ID', field: 'id', width: 70, align: 'center' },
            { title: '名称', field: 'name', minWidth: 130, templet: function (d) {
                return d.name ? layui.util.escape(d.name) : '<span style="color:#5f5f5f;">未命名</span>';
            } },
            { title: '密钥', field: 'api_key', minWidth: 260, templet: function (d) {
                if (!d.api_key) {
                    return '<span style="color:#5f5f5f;">-</span>';
                }
                // 明文展示：密钥池页的用途就是核对与排障，脱敏会强迫管理员
                // 逐个进编辑页取值。长密钥靠 .key-plain 换行，保证完整可见
                return '<span class="key-plain" style="font-family:Consolas,monospace;font-size:12px;' +
                    'color:#5f5f5f;">' + layui.util.escape(d.api_key) + '</span>';
            } },
            { title: '权重', field: 'weight', width: 80, align: 'center', sort: true },
            { title: '状态', width: 105, align: 'center', templet: '#statusTpl' },
            { title: '调度状态', width: 175, align: 'center', templet: '#coldTpl' },
            { title: '失败次数', field: 'fail_count', width: 95, align: 'center', templet: function (d) {
                return d.fail_count > 0
                    ? '<span class="layui-badge layui-bg-orange">' + d.fail_count + '</span>'
                    : '<span style="color:#5f5f5f;">0</span>';
            } },
            { title: '最近使用', field: 'last_used_at', width: 165, align: 'center', templet: function (d) {
                return d.last_used_at || '<span style="color:#5f5f5f;">未使用</span>';
            } },
            { title: '操作', toolbar: '#keyBar', width: 190, align: 'center', fixed: 'right' }
        ]],
        skin: false,
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.count || 0,
                data: res.data || []
            };
        },
        done: function () {
            $('.layui-table-body a[data-permission]').each(function () {
                if (!window.hasPermission($(this).data('permission'))) {
                    $(this).hide();
                }
            });
        }
    });

    function reload(where) {
        table.reload('keyTable', {
            where: Object.assign({ provider_id: PROVIDER_ID }, where || {}),
            page: { curr: 1 }
        });
    }

    form.on('submit(btnSearch)', function (data) {
        reload({ keyword: data.field.keyword, status: data.field.status });
        return false;
    });

    $('#btnReset').on('click', function () {
        $('#keyword').val('');
        $('#status').val('');
        form.render('select');
        reload({ keyword: '', status: '' });
    });

    function openForm(id) {
        var url = '/admin/cmspro/aibase/provider-keys/form?provider_id=' + PROVIDER_ID + (id ? '&id=' + id : '');
        layer.open({
            type: 2,
            title: id ? '编辑 KEY' : '新增 KEY',
            area: ['560px', '460px'],
            shadeClose: false,
            content: url,
            end: function () { table.reload('keyTable'); }
        });
    }

    $('#btnAdd').on('click', function () { openForm(0); });

    // 导入 KEY：弹窗内选择 TXT（layui upload 渲染，内容读入 textarea）或直接粘贴，确认后批量提交
    $('#btnImportKeys').on('click', function () {
        var boxHtml = [
            '<div style="padding:15px;">',
            '    <div style="margin-bottom:10px; color:#5f5f5f; font-size:12px; line-height:1.6;">',
            '        <i class="fa fa-file-text-o"></i> 导入格式（TXT，每行一条）：账号名称,API Key；已存在的密钥自动跳过，不会覆盖。',
            '    </div>',
            '    <div style="margin-bottom:10px;">',
            '        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="importKeyPick"><i class="fa fa-folder-open-o"></i> 选择 TXT 文件</button>',
            '    </div>',
            '    <textarea id="importKeyContent" class="layui-textarea" placeholder="账号名称,sk-xxx（每行一条）" style="height:190px; font-family:Consolas,monospace; font-size:12px;"></textarea>',
            '</div>'
        ].join('');

        layer.open({
            type: 1,
            title: '导入 KEY',
            area: ['560px', '420px'],
            shadeClose: false,
            content: boxHtml,
            btn: ['确认导入', '取消'],
            success: function () {
                // 弹层 DOM 每次打开都是新插入的，layui 上传组件需重新渲染
                upload.render({
                    elem: '#importKeyPick',
                    accept: 'file',
                    acceptMime: '.txt',
                    auto: false,
                    choose: function (obj) {
                        // 取最新选中的文件，读为 UTF-8 文本填入 textarea（兼容带 BOM 的导出文件）
                        var files = obj.pushFile();
                        var keys = Object.keys(files);
                        var file = files[keys[keys.length - 1]];
                        if (!file) return;
                        var reader = new FileReader();
                        reader.onload = function (e) {
                            $('#importKeyContent').val(e.target.result);
                        };
                        reader.readAsText(file, 'UTF-8');
                    }
                });
            },
            yes: function (idx) {
                var content = $.trim($('#importKeyContent').val());
                if (!content) {
                    layer.msg('请选择 TXT 文件或粘贴导入内容', { icon: 0, time: 2000 });
                    return;
                }
                var loadIdx = layer.load(1, { shade: [0.3, '#000'] });
                $.ajax({
                    url: API + '/import',
                    type: 'POST',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: JSON.stringify({ provider_id: PROVIDER_ID, content: content }),
                    success: function (res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.close(idx);
                            layer.msg(res.message || '导入完成', { icon: 1, time: 2500 });
                            table.reload('keyTable');
                        } else {
                            layer.msg(res.message || '导入失败', { icon: 2, time: 3000 });
                        }
                    },
                    error: function (xhr) {
                        layer.close(loadIdx);
                        if (xhr.status === 401) return;
                        var msg = '导入请求失败';
                        try {
                            var er = JSON.parse(xhr.responseText);
                            if (er.message) msg = er.message;
                        } catch (e) {}
                        layer.msg(msg, { icon: 2, time: 3000 });
                    }
                });
            }
        });
    });

    // 行内状态开关
    form.on('switch(keyStatus)', function (obj) {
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
                    layer.msg(newStatus === 1 ? '已启用' : '已禁用', { icon: 1, time: 1000 });
                    var row = table.cache['keyTable'].filter(function (item) { return item.id === id; })[0];
                    if (row) {
                        row.status = newStatus;
                        table.updateRow('keyTable', { index: $tr.data('index'), data: row });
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

    table.on('tool(keyTable)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            openForm(data.id);
        } else if (obj.event === 'reset') {
            var idx = layer.load(2);
            $.ajax({
                url: API + '/' + data.id + '/reset-cooldown',
                type: 'PUT',
                dataType: 'json',
                success: function (res) {
                    layer.close(idx);
                    layer.msg(res.message || '已解除冷却', { icon: res.code === 0 ? 1 : 2 });
                    if (res.code === 0) table.reload('keyTable');
                },
                error: function () {
                    layer.close(idx);
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除该密钥？删除后不可恢复。', { icon: 3, title: '确认删除' }, function (index) {
                $.ajax({
                    url: API + '/' + data.id,
                    type: 'DELETE',
                    success: function (res) {
                        layer.close(index);
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1000 });
                            table.reload('keyTable');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    }
                });
            });
        }
    });
});
</script>
</body>
</html>