<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $id > 0 ? '编辑 KEY' : '新增 KEY' }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        /* 与供应商表单一致：Layui 默认 80px 标签宽放不下 4 个汉字 */
        .layui-form-label { white-space: nowrap; }
        .layui-form { height: 100%; background: #fff; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; background: #fff; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; line-height: 52px; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
        /* 字段说明：label 后问号图标，悬停展示 tips */
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .required-mark { color: #ff5722; }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.6; margin-top: 4px; }
        .provider-tip {
            font-size: 13px; color: #5f5f5f; background: whitesmoke; border-radius: 3px;
            padding: 9px 12px; margin-bottom: 14px;
        }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<form class="layui-form" lay-filter="keyForm">
    <input type="hidden" id="id" name="id" value="{{ $id }}">

    <div class="layui-row">
        <div class="layui-col-md12">
            <div class="layui-card-body">

                <div class="provider-tip">
                    <i class="fa fa-plug" style="color:#1E9FFF;"></i>
                    所属供应商：<b>{{ $provider->name }}</b>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">@if($id <= 0)<span class="required-mark">*</span>@endif API Key<i class="layui-icon layui-icon-tips field-tips" data-tips="上游供应商的真实密钥，加密存储；编辑页按明文回显便于核对与复制"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="api_key" name="api_key" placeholder="{{ $id > 0 ? '留空表示不修改' : '请输入上游 API Key' }}"
                               autocomplete="off" class="layui-input" @if($id <= 0) lay-verify="required" @endif>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">名称<i class="layui-icon layui-icon-tips field-tips" data-tips="可选，便于在多把密钥中区分，如：主Key / 备用Key"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="name" name="name" placeholder="可选，如：主Key / 备用Key" autocomplete="off" class="layui-input">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">权重<i class="layui-icon layui-icon-tips field-tips" data-tips="加权轮询下的权重，数值越大被选中概率越高，范围 1-10000"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" id="weight" name="weight" value="1" min="1" max="10000" class="layui-input">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该密钥不参与调度，配置保留"></i></label>
                    <div class="layui-input-block">
                        <input type="checkbox" id="status" name="status" lay-skin="switch" lay-text="启用|禁用" checked>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <div class="bottom">
        <div class="button-container">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save">
                <i class="layui-icon layui-icon-ok"></i> 保存
            </button>
            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnCancel">
                <i class="layui-icon layui-icon-close"></i> 取消
            </button>
        </div>
    </div>
</form>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    var editId = {{ $id }};
    var PROVIDER_ID = {{ $provider->id }};
    var API = '/admin/cmspro/aibase/api/provider-keys';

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

    // 编辑回显：密钥走明文接口，其他字段直接取详情
    if (editId > 0) {
        $.get(API + '/' + editId, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;

            $('#api_key').val(d.api_key || '');
            $('#name').val(d.name || '');
            $('#weight').val(d.weight || 1);
            $('#status').prop('checked', d.status === 1);

            form.render();
        });
    }

    form.on('submit(save)', function (data) {
        var payload = {
            provider_id: PROVIDER_ID,
            api_key: data.field.api_key || '',
            name: data.field.name || '',
            weight: parseInt(data.field.weight || 1, 10),
            status: data.field.status ? 1 : 0
        };

        var url = editId > 0 ? API + '/' + editId : API;
        var method = editId > 0 ? 'PUT' : 'POST';

        var idx = layer.load(2);

        $.ajax({
            url: url,
            type: method,
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(idx);
                if (res.code === 0) {
                    layer.msg(editId > 0 ? '已保存' : '已添加', { icon: 1, time: 1000 }, function () {
                        parent.layer.close(parent.layer.getFrameIndex(window.name));
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function (xhr) {
                layer.close(idx);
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

    $('#btnCancel').on('click', function () {
        parent.layer.close(parent.layer.getFrameIndex(window.name));
    });
});
</script>
</body>
</html>