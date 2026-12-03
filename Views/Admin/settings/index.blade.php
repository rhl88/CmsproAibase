<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>基座设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .section-title {
            font-size: 14px; font-weight: 600; color: #333; padding: 4px 0 14px 0;
            border-bottom: 1px solid #f0f0f0; margin-bottom: 18px;
        }
        .field-hint { color: #999; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        .bottom-bar {
            position: sticky; bottom: 0; background: #fff; border-top: 1px solid #eee;
            padding: 14px 0 0; text-align: right; margin-top: 8px;
        }
        .warn-note {
            background: #fff8e6; border: 1px solid #ffe8b3; color: #8a6d3b;
            border-radius: 3px; padding: 11px 14px; font-size: 12px; line-height: 1.8; margin-top: 6px;
        }
    </style>
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form">

                <div class="section-title"><i class="fa fa-power-off"></i> 基础开关</div>

                <div class="layui-form-item">
                    <label class="layui-form-label">启用基座</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="enabled" lay-skin="switch" lay-text="启用|停用" checked>
                        <div class="field-hint">
                            关闭后所有应用的 AI 调用会立即返回「基座未启用」错误，已保存的供应商与模型配置不受影响
                        </div>
                    </div>
                </div>

                <div class="section-title" style="margin-top:26px;"><i class="fa fa-clock-o"></i> 网络与重试</div>

                <div class="layui-form-item">
                    <label class="layui-form-label">连接超时</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="connect_timeout" min="3" max="120" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒（3~120）</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">请求超时</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="request_timeout" min="5" max="600" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒（5~600），生成长文建议 120 以上</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">失败重试</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="max_retries" min="0" max="5" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">次（0~5），仅对超时、5xx、限流生效</div>
                </div>

                <div class="section-title" style="margin-top:26px;"><i class="fa fa-list-alt"></i> 日志</div>

                <div class="layui-form-item">
                    <label class="layui-form-label">保留天数</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="log_retention_days" min="0" max="3650" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">天，0 表示永久保留；每日 03:20 自动清理</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">记录请求内容</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="record_payload" lay-skin="switch" lay-text="开启|关闭">
                        <div class="warn-note">
                            <i class="fa fa-exclamation-triangle"></i>
                            开启后调用日志会保存完整提示词与响应正文，便于排查模型输出问题。
                            提示词可能包含用户隐私或业务敏感信息，生产环境请谨慎开启，并配合较短的日志保留天数。
                        </div>
                    </div>
                </div>

                <div class="bottom-bar">
                    <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save">
                        <i class="layui-icon layui-icon-ok"></i> 保存设置
                    </button>
                    <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnPruneHint">
                        <i class="fa fa-trash-o"></i> 关于日志清理
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var API = '/admin/cmspro/aibase/api/settings';

    $.get(API, function (res) {
        if (res.code !== 0 || !res.data) return;

        var d = res.data;

        $('input[name="enabled"]').prop('checked', d.enabled === '1');
        $('input[name="record_payload"]').prop('checked', d.record_payload === '1');
        $('input[name="connect_timeout"]').val(d.connect_timeout || 15);
        $('input[name="request_timeout"]').val(d.request_timeout || 120);
        $('input[name="max_retries"]').val(d.max_retries !== undefined ? d.max_retries : 2);
        $('input[name="log_retention_days"]').val(d.log_retention_days !== undefined ? d.log_retention_days : 30);

        form.render();
    });

    form.on('submit(save)', function (data) {
        var payload = {
            enabled: data.field.enabled ? 1 : 0,
            record_payload: data.field.record_payload ? 1 : 0,
            connect_timeout: parseInt(data.field.connect_timeout, 10) || 15,
            request_timeout: parseInt(data.field.request_timeout, 10) || 120,
            max_retries: parseInt(data.field.max_retries, 10) || 0,
            log_retention_days: parseInt(data.field.log_retention_days, 10) || 0
        };

        $.ajax({
            url: API,
            type: 'PUT',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                if (res.code === 0) {
                    layer.msg('设置已保存', { icon: 1, time: 1200 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function (xhr) {
                var msg = '保存失败';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    msg = errors[Object.keys(errors)[0]][0];
                }
                layer.msg(msg, { icon: 2, time: 3000 });
            }
        });

        return false;
    });

    $('#btnPruneHint').on('click', function () {
        layer.open({
            type: 1,
            title: '日志清理说明',
            area: ['560px', 'auto'],
            content:
                '<div style="padding:20px;font-size:13px;line-height:2;color:#555;">' +
                '<p>系统每日 03:20 自动清理超过保留天数的调用日志。</p>' +
                '<p style="margin-top:10px;">也可手动执行命令立即清理：</p>' +
                '<pre style="background:#f7f8fa;padding:12px;border-radius:3px;margin-top:8px;font-size:12px;overflow-x:auto;">php artisan cmspro:aibase-prune-logs</pre>' +
                '<p style="margin-top:10px;color:#999;font-size:12px;">指定天数：</p>' +
                '<pre style="background:#f7f8fa;padding:12px;border-radius:3px;margin-top:4px;font-size:12px;overflow-x:auto;">php artisan cmspro:aibase-prune-logs --days=7</pre>' +
                '<p style="margin-top:14px;color:#FF5722;font-size:12px;">' +
                '<i class="fa fa-exclamation-triangle"></i> 清理不可恢复。用量统计依赖日志表，清理后对应时段数据也会消失。' +
                '</p>' +
                '</div>'
        });
    });
});
</script>
</body>
</html>