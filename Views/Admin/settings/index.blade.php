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
        /* 保存按钮常驻页面底部：内容再长也不需要滚到底才能保存 */
        .bottom-bar {
            position: fixed; bottom: 0; left: 0; right: 0; height: 52px;
            background: #fff; border-top: 1px solid #e6e6e6; z-index: 999;
            padding: 0 20px; line-height: 52px; text-align: right;
        }
        /* 给固定底栏留出空间，避免最后一个设置项被压住 */
        .settings-wrap { padding-bottom: 70px; }
        .warn-note {
            background: #fff8e6; border: 1px solid #ffe8b3; color: #8a6d3b;
            border-radius: 3px; padding: 11px 14px; font-size: 12px; line-height: 1.8; margin-top: 6px;
        }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container settings-wrap" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="settingsForm">

                <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                    <ul class="layui-tab-title">
                        <li class="layui-this"><i class="fa fa-power-off"></i> 基础设置</li>
                        <li><i class="fa fa-clock-o"></i> 网络与重试</li>
                        <li><i class="fa fa-list-alt"></i> 日志</li>
                        <li><i class="fa fa-cloud-download"></i> 模型目录</li>
                    </ul>
                    <div class="layui-tab-content">

                    {{-- Tab 1：基础设置 --}}
                    <div class="layui-tab-item layui-show">

                <div class="layui-form-item">
                    <label class="layui-form-label">启用基座</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="enabled" lay-skin="switch" lay-text="启用|停用" checked>
                        <div class="field-hint">
                            关闭后所有应用的 AI 调用会立即返回「基座未启用」错误，已保存的供应商与模型配置不受影响
                        </div>
                    </div>
                </div>

                    </div>

                    {{-- Tab 2：网络与重试 --}}
                    <div class="layui-tab-item">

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

                    </div>

                    {{-- Tab 3：日志 --}}
                    <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">保留天数</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="log_retention_days" min="0" max="3650" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">天，0 表示永久保留；每日 03:20 自动清理</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">记录内容</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="record_payload" lay-skin="switch" lay-text="开启|关闭">
                        <div class="warn-note">
                            <i class="fa fa-exclamation-triangle"></i>
                            开启后调用日志会保存完整提示词与响应正文，便于排查模型输出问题。
                            提示词可能包含用户隐私或业务敏感信息，生产环境请谨慎开启，并配合较短的日志保留天数。
                        </div>
                    </div>
                </div>

                    </div>

                    {{-- Tab 4：模型目录 --}}
                    <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">远程目录</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="catalog_remote_enabled" lay-skin="switch" lay-text="开启|关闭">
                        <div class="field-hint">
                            内置目录收录 43 条主流模型规格，离线可用且经过人工核对。
                            开启后，内置未收录的长尾模型会从
                            <a href="https://models.dev" target="_blank" style="color:#1E9FFF;">models.dev</a>
                            补全上下文窗口、输出上限与能力。
                            <b>价格只在供应商匹配成功时才采信</b>——同一模型在不同渠道报价差异很大（实测 752 个模型跨渠道价格不一致），
                            抓错价格比不填更危险。未匹配时价格留空，请手动填写。
                        </div>
                        <div id="remoteStatus" style="margin-top:8px;font-size:12px;"></div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">美元汇率</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="catalog_usd_rate" step="0.01" min="1" max="20" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">models.dev 报价为美元 / 百万 token，换算为元 / 千 token 时使用</div>
                </div>

                    </div>
                    </div>
                </div>

                <div class="bottom-bar">
                    <span style="float:left;font-size:12px;color:#999;">
                        <i class="fa fa-info-circle"></i> 保存将同时应用四个分页的全部设置
                    </span>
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

    var API = '/admin/cmspro/aibase/api/settings';

    $.get(API, function (res) {
        if (res.code !== 0 || !res.data) return;

        var d = res.data;

        $('input[name="enabled"]').prop('checked', d.enabled === '1');
        $('input[name="record_payload"]').prop('checked', d.record_payload === '1');
        $('input[name="catalog_remote_enabled"]').prop('checked', d.catalog_remote_enabled === '1');
        $('input[name="catalog_usd_rate"]').val(d.catalog_usd_rate !== undefined && d.catalog_usd_rate !== '' ? d.catalog_usd_rate : 7.3);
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
            catalog_remote_enabled: data.field.catalog_remote_enabled ? 1 : 0,
            catalog_usd_rate: data.field.catalog_usd_rate || 7.3,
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

    // 远程目录状态
    $.get('/admin/cmspro/aibase/api/models/remote-catalog', function (res) {
        if (res.code !== 0 || !res.data) return;

        var s = res.data;
        var html = '';

        if (!s.enabled) {
            html = '<span style="color:#999;">未启用，当前仅使用内置目录（' + s.builtin_size + ' 条）</span>';
        } else if (s.loaded) {
            html = '<span style="color:#16B777;">已加载 ' + (s.providers || 0) + ' 家供应商 / ' +
                (s.models || 0) + ' 个模型</span>' +
                '<span style="color:#bbb;">（' + (s.fetched_at || '未知') + ' 更新，' + (s.size_kb || 0) + ' KB）</span>';
        } else if (s.stale) {
            // 缓存丢失但快照还在：数据没解析，按供应商查模型是查不到的，
            // 不能显示成「已加载 0 家」——那会让人以为目录本身就是空的
            html = '<span style="color:#ffb800;">快照存在（' + (s.snapshot_kb || 0) + ' KB）但索引已失效，需要重新解析</span>';
        } else if (s.snapshot_exists) {
            html = '<span style="color:#ffb800;">已启用，本地有快照（' + s.snapshot_kb + ' KB）但尚未加载</span>';
        } else {
            html = '<span style="color:#ffb800;">已启用但尚未下载</span>';
        }

        // 只要不是「未启用」就常驻刷新入口——之前只在「未加载」时给链接，
        // 于是「缓存失效显示 0」这种最需要刷新的状态反而没有按钮可点
        if (s.enabled) {
            var actionText = s.loaded ? '手动更新' : '立即加载';
            html += '<a href="#" id="linkLoadRemote" style="color:#1E9FFF;margin-left:8px;">' + actionText + '</a>';
        }

        $('#remoteStatus').html(html);

        $(document).off('click', '#linkLoadRemote').on('click', '#linkLoadRemote', function (e) {
            e.preventDefault();
            var idx = layer.load(2);

            $.get('/admin/cmspro/aibase/api/models/remote-catalog', { action: 'refresh' }, function (r) {
                layer.close(idx);
                layer.msg(r.message || (r.code === 0 ? '完成' : '更新失败'), {
                    icon: r.code === 0 ? 1 : 2, time: 4000
                });
                if (r.code === 0) {
                    setTimeout(function () { location.reload(); }, 1200);
                }
            }).fail(function () {
                layer.close(idx);
                layer.msg('更新失败，请检查服务器网络连通性', { icon: 2 });
            });
        });
    });
});
</script>
</body>
</html>