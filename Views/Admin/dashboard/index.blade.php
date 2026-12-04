<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI基座 · 概览</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .stat-card {
            background: #fff; border-radius: 4px; padding: 18px 20px;
            border-left: 3px solid #1E9FFF; box-shadow: 0 1px 3px rgba(0,0,0,.04);
        }
        .stat-card .label { font-size: 13px; color: #5f5f5f; margin-bottom: 8px; }
        .stat-card .value { font-size: 26px; font-weight: 600; color: #5f5f5f; line-height: 1.2; }
        .stat-card .sub { font-size: 12px; color: #5f5f5f; margin-top: 6px; }
        .stat-card.green { border-left-color: #16B777; }
        .stat-card.orange { border-left-color: #FFB800; }
        .stat-card.red { border-left-color: #FF5722; }
        .checklist-item { display: flex; align-items: flex-start; padding: 11px 0; border-bottom: 1px dashed whitesmoke; }
        .checklist-item:last-child { border-bottom: none; }
        .checklist-icon { width: 24px; font-size: 16px; flex-shrink: 0; }
        .checklist-body { flex: 1; min-width: 0; }
        .checklist-label { font-size: 14px; color: #5f5f5f; }
        .checklist-hint { font-size: 12px; color: #5f5f5f; margin-top: 3px; line-height: 1.6; }
        .ability-row { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
        .ability-chip {
            display: inline-flex; align-items: center; gap: 6px; font-size: 13px;
            padding: 5px 12px; border-radius: 3px; background: whitesmoke; color: #5f5f5f;
        }
        .ability-chip.ok { background: rgba(22,183,119,.1); color: #16B777; }
        .ability-chip.miss { background: rgba(255,87,34,.08); color: #FF5722; }
        .consumer-row { display: flex; align-items: center; padding: 8px 0; font-size: 13px; }
        .consumer-row .name { flex: 1; color: #5f5f5f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .consumer-row .num { color: #1E9FFF; font-weight: 600; margin-left: 12px; }
        .consumer-row .tk { color: #5f5f5f; font-size: 12px; margin-left: 10px; width: 80px; text-align: right; }
        .empty-hint { color: #5f5f5f; font-size: 13px; padding: 16px 0; text-align: center; }
        .err-item { padding: 8px 0; border-bottom: 1px dashed whitesmoke; font-size: 12px; }
        .err-item:last-child { border-bottom: none; }
        .err-item .meta { color: #5f5f5f; margin-bottom: 3px; }
        .err-item .msg { color: #FF5722; line-height: 1.6; word-break: break-all; }
        .status-banner {
            display: flex; align-items: center; padding: 14px 18px; border-radius: 4px;
            font-size: 14px; margin-bottom: 15px;
        }
        .status-banner.on { background: rgba(22,183,119,.1); color: #16B777; border: 1px solid rgba(22,183,119,.3); }
        .status-banner.off { background: rgba(255,87,34,.08); color: #FF5722; border: 1px solid rgba(255,87,34,.3); }
        .status-banner i { margin-right: 10px; font-size: 16px; }
        .status-banner .action { margin-left: auto; }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div id="statusBanner"></div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div class="stat-grid" id="statGrid">
                <div class="stat-card"><div class="label">供应商</div><div class="value">-</div></div>
                <div class="stat-card"><div class="label">模型</div><div class="value">-</div></div>
                <div class="stat-card"><div class="label">近 7 天调用</div><div class="value">-</div></div>
                <div class="stat-card"><div class="label">近 7 天 Token</div><div class="value">-</div></div>
            </div>
        </div>
    </div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md7">
            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-check-circle-o"></i> 配置检查
                </div>
                <div class="layui-card-body">
                    <div id="checklist"><div class="empty-hint">加载中…</div></div>
                </div>
            </div>

            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-cubes"></i> 各能力可用模型
                </div>
                <div class="layui-card-body">
                    <div class="ability-row" id="typeChips"><div class="empty-hint">加载中…</div></div>
                    <div style="margin-top:14px;font-size:12px;color:#5f5f5f;line-height:1.8;">
                        语言模型供对话与工具调用；向量模型供 RAG 入库与检索；重排模型用于精排；
                        图像模型用于文生图。某类型为 0 时，对应能力不可用。
                    </div>
                </div>
            </div>

            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-exclamation-triangle"></i> 最近失败调用
                </div>
                <div class="layui-card-body">
                    <div id="recentErrors"><div class="empty-hint">加载中…</div></div>
                </div>
            </div>
        </div>

        <div class="layui-col-md5">
            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-star"></i> 默认模型
                </div>
                <div class="layui-card-body">
                    <div id="defaults"><div class="empty-hint">加载中…</div></div>
                </div>
            </div>

            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-plug"></i> 近 7 天调用方 TOP5
                </div>
                <div class="layui-card-body">
                    <div id="topConsumers"><div class="empty-hint">加载中…</div></div>
                    <div style="margin-top:10px;text-align:right;">
                        <a href="/admin/cmspro/aibase/usage" style="font-size:12px;color:#1E9FFF;">查看完整统计 <i class="fa fa-angle-right"></i></a>
                    </div>
                </div>
            </div>

            <div class="layui-card">
                <div class="layui-card-header">
                    <i class="fa fa-code"></i> 业务应用如何接入
                </div>
                <div class="layui-card-body">
                    <div style="font-size:13px;color:#5f5f5f;line-height:1.9;">
                        其他应用只需一行代码即可调用，不必配置密钥：
                    </div>
                    <pre style="background:whitesmoke;padding:12px;border-radius:3px;font-size:12px;line-height:1.8;margin-top:10px;overflow-x:auto;">use App\Apps\CmsproAibase\Support\Ai;

// 检查是否可用
if (Ai::available()) {
    $result = Ai::for('cmspro.aicontent')
        ->chat('写一段产品简介');
    $text = $result->text;
}</pre>
                    <div style="margin-top:10px;font-size:12px;color:#5f5f5f;line-height:1.8;">
                        详细接入方式见应用 <code>doc/CmsPro-AI基座-扩展指南.md</code>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'util'], function () {
    var $ = layui.jquery;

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

    var typeLabels = { language: '语言模型', embedding: '向量模型', rerank: '重排模型', image: '图像模型' };

    function escapeHtml(str) {
        return layui.util.escape(String(str === null || str === undefined ? '' : str));
    }

    function formatNumber(num) {
        num = Number(num) || 0;
        if (num >= 1000000) return (num / 1000000).toFixed(2) + 'M';
        if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
        return String(num);
    }

    function load() {
        $.get('/admin/cmspro/aibase/api/stats', function (res) {
            if (res.code !== 0 || !res.data) {
                layui.layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;

            renderBanner(d);
            renderStats(d);
            renderChecklist(d.checklist);
            renderTypeChips(d.models.by_type);
            renderErrors(d.recent_errors);
            renderDefaults(d.defaults);
            renderConsumers(d.top_consumers);
        });
    }

    function renderBanner(d) {
        if (d.enabled) {
            $('#statusBanner').html(
                '<div class="status-banner on">' +
                '<i class="fa fa-check-circle"></i>' +
                '<span>AI 基座已启用，其他应用可直接调用 AI 能力</span>' +
                '<span class="action"><a href="/admin/cmspro/aibase/workbench" class="layui-btn layui-btn-sm layui-btn-normal">去测试</a></span>' +
                '</div>'
            );
        } else {
            $('#statusBanner').html(
                '<div class="status-banner off">' +
                '<i class="fa fa-exclamation-circle"></i>' +
                '<span>AI 基座当前已停用，所有调用会直接返回「未启用」错误</span>' +
                '<span class="action"><a href="/admin/cmspro/aibase/settings" class="layui-btn layui-btn-sm layui-btn-danger">去开启</a></span>' +
                '</div>'
            );
        }
    }

    function renderStats(d) {
        var rateColor = d.recent.success_rate >= 95 ? 'green' : (d.recent.success_rate >= 80 ? 'orange' : 'red');

        $('#statGrid').html(
            '<div class="stat-card"><div class="label">供应商</div><div class="value">' + d.providers.enabled + '</div>' +
            '<div class="sub">共 ' + d.providers.total + ' 个，启用 ' + d.providers.enabled + ' 个</div></div>' +

            '<div class="stat-card green"><div class="label">可用模型</div><div class="value">' + d.models.enabled + '</div>' +
            '<div class="sub">共 ' + d.models.total + ' 个</div></div>' +

            '<div class="stat-card"><div class="label">近 7 天调用</div><div class="value">' + formatNumber(d.recent.calls) + '</div>' +
            '<div class="sub">成功率 ' + d.recent.success_rate + '%（失败 ' + d.recent.failed + '）</div></div>' +

            '<div class="stat-card ' + rateColor + '"><div class="label">近 7 天 Token</div><div class="value">' + formatNumber(d.recent.tokens) + '</div>' +
            '<div class="sub">估算费用 ¥' + d.recent.cost + '</div></div>'
        );
    }

    function renderChecklist(items) {
        if (!items || items.length === 0) {
            $('#checklist').html('<div class="empty-hint">暂无检查项</div>');
            return;
        }

        var html = items.map(function (item) {
            var icon = item.done
                ? '<i class="fa fa-check-circle" style="color:#16B777;"></i>'
                : '<i class="fa fa-circle-o" style="color:#5f5f5f;"></i>';

            var action = item.done
                ? ''
                : '<a href="' + item.url + '" class="layui-btn layui-btn-xs layui-btn-normal" style="margin-left:10px;">去配置</a>';

            return '<div class="checklist-item">' +
                '<div class="checklist-icon">' + icon + '</div>' +
                '<div class="checklist-body">' +
                '  <div class="checklist-label" style="display:flex;align-items:center;">' +
                '    <span style="flex:1;' + (item.done ? 'color:#5f5f5f;text-decoration:line-through;' : '') + '">' + escapeHtml(item.label) + '</span>' +
                action +
                '  </div>' +
                '  <div class="checklist-hint">' + escapeHtml(item.hint) + '</div>' +
                '</div>' +
                '</div>';
        }).join('');

        $('#checklist').html(html);
    }

    function renderTypeChips(byType) {
        var html = Object.keys(typeLabels).map(function (type) {
            var count = byType[type] || 0;
            var cls = count > 0 ? 'ok' : 'miss';
            var icon = count > 0 ? 'fa-check-circle' : 'fa-times-circle';
            return '<span class="ability-chip ' + cls + '">' +
                '<i class="fa ' + icon + '"></i>' + typeLabels[type] +
                '<strong style="margin-left:4px;">' + count + '</strong></span>';
        }).join('');

        $('#typeChips').html(html);
    }

    function renderErrors(errors) {
        if (!errors || errors.length === 0) {
            $('#recentErrors').html('<div class="empty-hint">暂无失败调用，一切正常</div>');
            return;
        }

        var html = errors.map(function (err) {
            return '<div class="err-item">' +
                '<div class="meta">' +
                escapeHtml(err.create_time || '') + ' · ' +
                escapeHtml(err.model_key || '未知模型') +
                (err.consumer ? ' · ' + escapeHtml(err.consumer) : '') +
                (err.error_type ? ' · ' + escapeHtml(err.error_type) : '') +
                '</div>' +
                '<div class="msg">' + escapeHtml(err.error_message || '（无错误详情）') + '</div>' +
                '</div>';
        }).join('');

        $('#recentErrors').html(html);
    }

    function renderDefaults(defaults) {
        var html = Object.keys(typeLabels).map(function (type) {
            var d = defaults[type] || {};
            var has = d.model_id > 0;
            var valid = d.valid;

            var status = !has
                ? '<span style="color:#5f5f5f;font-size:12px;">未设置</span>'
                : (valid
                    ? '<span style="color:#16B777;font-size:12px;">生效中</span>'
                    : '<span style="color:#FF5722;font-size:12px;">已失效</span>');

            return '<div class="consumer-row">' +
                '<span class="name">' + typeLabels[type] + '：' +
                (has ? escapeHtml(d.name) : '<span style="color:#5f5f5f;">未设置</span>') +
                '</span>' + status + '</div>';
        }).join('');

        $('#defaults').html(html +
            '<div style="margin-top:10px;text-align:right;">' +
            '<a href="/admin/cmspro/aibase/defaults" style="font-size:12px;color:#1E9FFF;">设置默认模型 <i class="fa fa-angle-right"></i></a>' +
            '</div>');
    }

    function renderConsumers(items) {
        if (!items || items.length === 0) {
            $('#topConsumers').html('<div class="empty-hint">近 7 天暂无调用记录</div>');
            return;
        }

        var html = items.map(function (item) {
            return '<div class="consumer-row">' +
                '<span class="name" title="' + escapeHtml(item.consumer) + '">' + escapeHtml(item.consumer) + '</span>' +
                '<span class="num">' + item.calls + ' 次</span>' +
                '<span class="tk">' + formatNumber(item.tokens) + ' tk</span>' +
                '</div>';
        }).join('');

        $('#topConsumers').html(html);
    }

    load();
});
</script>
</body>
</html>