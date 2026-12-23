<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>策略管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .pear-container { padding: 15px; }
        /* 弹层表单：纵向三段式——字段区滚动，保存栏固定底部。
          高度用「弹层内容区高度」而不是百分比：layer 的 .layui-layer-content
          在 type:1 下不一定有确定高度，height:100% 会退化成 auto 导致支撑失效，
           反过来让外层撑高、整层出现滚动条。 */
        .policy-form {
            display: flex; flex-direction: column;
            flex: 1; min-height: 0;
            height: 100%; box-sizing: border-box;
        }
        .policy-form .layui-form {
            display: flex; flex-direction: column;
            flex: 1; min-height: 0; height: 100%;
        }
        .policy-form-body {
            flex: 1; min-height: 0; overflow-y: auto;
            padding: 4px 20px 12px;
        }
        .policy-form-footer {
            flex-shrink: 0; text-align: right; padding: 12px 20px;
            border-top: 1px solid #e6e6e6; background: #f5f5f5;
        }
        .policy-form-footer .layui-btn + .layui-btn { margin-left: 8px; }
        /* 弹层关闭按钮固定在右上角外沿，与模型编辑等 type:2 弹层保持一致的角标效果 */
        .policy-layer .layui-layer-title { padding-right: 16px; }
        .policy-layer .layui-layer-setwin {
            top: 0 !important; right: 0 !important;
            width: 0 !important; height: 0 !important; line-height: 0 !important;
        }
        .policy-layer .layui-layer-setwin .layui-layer-close1 {
            position: absolute !important;
            right: -14px !important; top: -14px !important;
            margin-left: 0 !important;
        }
        .policy-layer .layui-layer-content {
            padding: 0 !important; overflow: hidden !important;
            display: flex; flex-direction: column;
        }
        .policy-form .layui-form-label { white-space: nowrap; }
        .policy-form .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.6; margin-top: 4px; }
        .policy-form .layui-form-item { margin-bottom: 12px; margin-top: 14px; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="policyFilter">
                <div class="layui-form-item layui-inline-group" style="margin-bottom:10px;">
                    <div class="layui-inline">
                        <label class="layui-form-label">关键词</label>
                        <div class="layui-input-inline" style="width:200px;">
                            <input type="text" name="keyword" id="keyword" placeholder="策略名称 / 备注" autocomplete="off" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 搜索</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary" id="btnReset"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                </div>
            </form>
            <div class="layui-form-item layui-inline-group" style="margin-bottom:10px;">
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm layui-btn-normal" id="btnAdd"><i class="fa fa-plus"></i> 新增策略</button>
                </div>
                <div class="layui-inline" style="margin-left:8px;">
                    <span style="color:#5f5f5f;font-size:12px;">
                        <i class="fa fa-info-circle"></i> 供应商开启多 KEY 后可选择这里启用的策略
                    </span>
                </div>
            </div>
            <table id="policyTable" lay-filter="policyTable"></table>
        </div>
    </div>
</div>

{{-- 弹层内的表单：上方字段区可滚动，保存栏固定在底部，
     避免「滚动到底才能看到保存按钮」以及关闭按钮被卷走 --}}
<script type="text/html" id="policyFormTpl">
@verbatim
<div class="policy-form">
    <form class="layui-form" lay-filter="policyEditForm">
        <input type="hidden" name="id" value="{{ d.id || 0 }}">

        <div class="policy-form-body">

        <div class="layui-form-item">
            <label class="layui-form-label">策略名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" value="{{ d.name || '' }}" placeholder="如：主备切换" autocomplete="off" class="layui-input" lay-verify="required">
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">调度算法</label>
            <div class="layui-input-block">
                <select name="algorithm" lay-verify="required">
                    <option value="round_robin" {{ d.algorithm === 'round_robin' ? 'selected' : '' }}>加权轮询（按权重轮流使用）</option>
                    <option value="random" {{ d.algorithm === 'random' ? 'selected' : '' }}>加权随机（按权重随机命中）</option>
                    <option value="fallback" {{ d.algorithm === 'fallback' ? 'selected' : '' }}>优先级故障转移（权重大的先用）</option>
                </select>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">出错切换</label>
            <div class="layui-input-block">
                <input type="checkbox" name="switch_on_fail" lay-skin="switch" lay-text="切换|不切换" {{ d.switch_on_fail !== 0 ? 'checked' : '' }}>
                <div class="field-hint">密钥鉴权失败或被限流时，是否自动换下一把密钥重试</div>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">冷却秒数</label>
            <div class="layui-input-block">
                <input type="number" name="cooldown_seconds" value="{{ d.cooldown_seconds === 0 ? 0 : (d.cooldown_seconds || 60) }}" min="0" max="86400" class="layui-input">
                <div class="field-hint">出错的密钥在该时间内不参与调度，0 表示不冷却</div>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">排序</label>
            <div class="layui-input-block">
                <input type="number" name="sort" value="{{ d.sort || 0 }}" min="0" max="9999" class="layui-input">
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" {{ d.status !== 0 ? 'checked' : '' }}>
            </div>
        </div>

        <div class="layui-form-item">
            <label class="layui-form-label">备注</label>
            <div class="layui-input-block">
                <textarea name="remark" placeholder="用途说明" class="layui-textarea" style="min-height:60px;">{{ d.remark || '' }}</textarea>
            </div>
        </div>

        </div>

        <div class="policy-form-footer">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="policySave">
                <i class="layui-icon layui-icon-ok"></i> 保存
            </button>
            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="policyCancel">
                取消
            </button>
        </div>
    </form>
</div>
@endverbatim
</script>

@verbatim
<script type="text/html" id="statusTpl">
    <input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="policyStatus" data-id="{{ d.id }}" {{ d.status === 1 ? 'checked' : '' }}>
</script>

<script type="text/html" id="usedTpl">
    {{# if(d.used_count > 0){ }}
    <span style="color:#1E9FFF;">{{ d.used_count }} 家供应商</span>
    {{# } else { }}
    <span style="color:#5f5f5f;">未使用</span>
    {{# } }}
</script>

<script type="text/html" id="policyBar">
    <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a data-permission="cmspro.aibase.provider.manage" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
</script>
@endverbatim

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;

    var API = '/admin/cmspro/aibase/api/policies';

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
        elem: '#policyTable',
        url: API,
        request: { pageName: 'page', limitName: 'per_page' },
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { title: 'ID', field: 'id', width: 70, align: 'center' },
            { title: '策略名称', field: 'name', minWidth: 140, templet: function (d) {
                return '<strong style="color:#1E9FFF;">' + layui.util.escape(d.name) + '</strong>';
            } },
            { title: '调度算法', field: 'algorithm_label', width: 150, align: 'center' },
            { title: '出错切换', field: 'switch_on_fail', width: 95, align: 'center', templet: function (d) {
                return d.switch_on_fail === 1
                    ? '<span style="color:#16B777;">切换</span>'
                    : '<span style="color:#5f5f5f;">不切换</span>';
            } },
            { title: '冷却秒数', field: 'cooldown_seconds', width: 95, align: 'center', templet: function (d) {
                return d.cooldown_seconds > 0 ? d.cooldown_seconds : '<span style="color:#5f5f5f;">不冷却</span>';
            } },
            { title: '使用情况', width: 120, align: 'center', templet: '#usedTpl' },
            { title: '状态', width: 105, align: 'center', templet: '#statusTpl' },
            { title: '排序', field: 'sort', width: 75, align: 'center' },
            { title: '备注', field: 'remark', minWidth: 160, templet: function (d) {
                return d.remark ? layui.util.escape(d.remark) : '<span style="color:#5f5f5f;">-</span>';
            } },
            { title: '操作', toolbar: '#policyBar', width: 150, align: 'center', fixed: 'right' }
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
        table.reload('policyTable', { where: where || {}, page: { curr: 1 } });
    }

    form.on('submit(btnSearch)', function (data) {
        reload({ keyword: data.field.keyword });
        return false;
    });

    $('#btnReset').on('click', function () {
        $('#keyword').val('');
        reload({ keyword: '' });
    });

    /**
     * 打开策略编辑弹层
     *
     * 表单模板放在页面里用 laytpl 渲染：策略字段少，单开一个 type:2 的
     * iframe 页面要多一次请求、多一份几乎重复的 HTML，不划算。
     * laytpl 是 layui 内置模块，直接取用即可，无需额外 use。
     */
    function openEdit(policy) {
        var tpl = layui.laytpl($('#policyFormTpl').html());
        var isEdit = !!(policy && policy.id);

        var idx = layer.open({
            type: 1,
            title: isEdit ? '编辑策略 - ' + policy.name : '新增策略',
            // 固定高度而非 auto：auto 时内容一旦比视口高，layer 会自行撑高
            // 并出现整层滚动条；固定高度 + 内容区滚动才是标准弹层行为
            area: ['620px', '540px'],
            skin: 'policy-layer',
            closeBtn: 1,
            shadeClose: false,
            content: tpl.render(policy || { status: 1, sort: 0, algorithm: 'round_robin', cooldown_seconds: 60 }),
            success: function (layero) {
                // 内容区不再滚动：滚动交给内部的 .policy-form-body，
                // 这样标题栏与右上角关闭按钮始终可见。
                // display:flex 是为了给内部的 height:100% 一个确定的高度参照，
                // 否则子元素高度退化为 auto，底部保存栏会跟着内容漂走
                layero.find('.layui-layer-content').css({
                    overflow: 'hidden',
                    padding: '0',
                    display: 'flex',
                    flexDirection: 'column'
                });

                form.render(null, 'policyEditForm');

                layero.find('#policyCancel').on('click', function () {
                    layer.close(idx);
                });

                form.on('submit(policySave)', function (data) {
                    var f = data.field;
                    var payload = {
                        name: f.name,
                        algorithm: f.algorithm,
                        switch_on_fail: f.switch_on_fail ? 1 : 0,
                        cooldown_seconds: parseInt(f.cooldown_seconds || 0, 10),
                        sort: parseInt(f.sort || 0, 10),
                        status: f.status ? 1 : 0,
                        remark: f.remark || ''
                    };

                    var url = isEdit ? API + '/' + policy.id : API;
                    var method = isEdit ? 'PUT' : 'POST';
                    var loadIdx = layer.load(2);

                    $.ajax({
                        url: url,
                        type: method,
                        dataType: 'json',
                        contentType: 'application/json',
                        data: JSON.stringify(payload),
                        success: function (res) {
                            layer.close(loadIdx);
                            if (res.code === 0) {
                                layer.close(idx);
                                layer.msg(isEdit ? '已保存' : '已创建', { icon: 1, time: 1000 });
                                table.reload('policyTable');
                            } else {
                                layer.msg(res.message || '保存失败', { icon: 2 });
                            }
                        },
                        error: function (xhr) {
                            layer.close(loadIdx);
                            var msg = '保存失败';
                            var body = xhr.responseJSON;
                            if (body && body.data) {
                                var first = Object.keys(body.data)[0];
                                msg = body.data[first][0] || msg;
                            } else if (body && body.message) {
                                msg = body.message;
                            }
                            layer.msg(msg, { icon: 2, time: 3000 });
                        }
                    });

                    return false;
                });
            }
        });
    }

    $('#btnAdd').on('click', function () { openEdit(null); });

    // 行内状态开关
    form.on('switch(policyStatus)', function (obj) {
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
                    var row = table.cache['policyTable'].filter(function (item) { return item.id === id; })[0];
                    if (row) {
                        row.status = newStatus;
                        table.updateRow('policyTable', { index: $tr.data('index'), data: row });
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

    table.on('tool(policyTable)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            openEdit(data);
        } else if (obj.event === 'del') {
            layer.confirm(
                '确定删除策略「' + layui.util.escape(data.name) + '」？',
                { icon: 3, title: '确认删除' },
                function (index) {
                    $.ajax({
                        url: API + '/' + data.id,
                        type: 'DELETE',
                        success: function (res) {
                            layer.close(index);
                            if (res.code === 0) {
                                layer.msg('已删除', { icon: 1, time: 1000 });
                                table.reload('policyTable');
                            } else {
                                layer.msg(res.message || '删除失败', { icon: 2, time: 3000 });
                            }
                        }
                    });
                }
            );
        }
    });
});
</script>
</body>
</html>