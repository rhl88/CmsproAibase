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
        <a data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
        <a data-permission="cmspro.aibase.model.manage" class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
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
            { title: '操作', toolbar: '#modelBar', width: 130, align: 'center', fixed: 'right' }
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