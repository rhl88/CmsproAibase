<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>用量统计</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .metric-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; }
        .metric {
            background: #fff; border-radius: 4px; padding: 16px 18px;
            border: 1px solid whitesmoke;
        }
        .metric .label { font-size: 12px; color: #5f5f5f; margin-bottom: 7px; }
        .metric .value { font-size: 24px; font-weight: 600; color: #5f5f5f; }
        .metric .sub { font-size: 12px; color: #5f5f5f; margin-top: 5px; }
        .chart-wrap { position: relative; height: 260px; margin-top: 8px; }
        .dim-nav { display: flex; gap: 4px; }
        .dim-nav .dim {
            padding: 6px 14px; font-size: 13px; color: #5f5f5f; cursor: pointer;
            border: 1px solid #e6e6e6; border-radius: 3px; background: #fff;
        }
        .dim-nav .dim:hover { color: #1E9FFF; border-color: rgba(30,159,255,.35); }
        .dim-nav .dim.active { color: #fff; background: #1E9FFF; border-color: #1E9FFF; }
        .bar-row { display: flex; align-items: center; padding: 9px 0; font-size: 13px; }
        .bar-row .name { width: 190px; color: #5f5f5f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .bar-row .bar-track { flex: 1; height: 8px; background: whitesmoke; border-radius: 4px; margin: 0 14px; overflow: hidden; }
        .bar-row .bar-fill { height: 100%; background: #1E9FFF; border-radius: 4px; }
        .bar-row .num { width: 90px; text-align: right; color: #5f5f5f; }
        .bar-row .num small { color: #5f5f5f; display: block; font-size: 11px; }
        .empty-hint { text-align: center; color: #5f5f5f; padding: 30px; font-size: 13px; }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" action="">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:240px;">
                        <input type="text" name="range" id="dateRange" placeholder="开始日期 - 结束日期" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm" lay-submit lay-filter="query">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="quick7">近 7 天</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="quick30">近 30 天</button>
                </div>
                <div class="layui-inline" style="margin-left:8px;">
                    <div class="layui-input-inline" style="width:130px;">
                        <select id="autoRefresh">
                            <option value="0">不自动刷新</option>
                            <option value="30">每 30 秒</option>
                            <option value="60">每 1 分钟</option>
                            <option value="300">每 5 分钟</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div class="metric-grid" id="metrics">
                <div class="metric"><div class="label">调用次数</div><div class="value">-</div></div>
            </div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header"><i class="fa fa-line-chart"></i> 每日调用趋势</div>
        <div class="layui-card-body">
            <div class="chart-wrap"><canvas id="trendChart"></canvas></div>
            <div id="trendEmpty" style="display:none;" class="empty-hint">所选时间范围内暂无调用记录</div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header" style="display:flex;align-items:center;">
            <span style="flex:1;"><i class="fa fa-pie-chart"></i> 分组统计</span>
            <div class="dim-nav" id="dimNav">
                <div class="dim active" data-dim="consumer">按调用方</div>
                <div class="dim" data-dim="provider">按供应商</div>
                <div class="dim" data-dim="model">按模型</div>
                <div class="dim" data-dim="operation">按操作</div>
            </div>
        </div>
        <div class="layui-card-body">
            <div id="breakdown"><div class="empty-hint">加载中…</div></div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'laydate', 'util'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var laydate = layui.laydate;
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
    var currentRange = '';
    var currentDim = 'consumer';

    laydate.render({
        elem: '#dateRange',
        range: '~',
        done: function (value) {
            currentRange = value;
            loadAll();
        }
    });

    // 近 7 天 / 近 30 天快捷区间
    function daysAgo(n) {
        var d = new Date();
        d.setDate(d.getDate() - n + 1);
        return d;
    }

    function formatDate(d) {
        var m = ('0' + (d.getMonth() + 1)).slice(-2);
        var day = ('0' + d.getDate()).slice(-2);
        return d.getFullYear() + '-' + m + '-' + day;
    }

    $('#quick7').on('click', function () {
        currentRange = formatDate(daysAgo(7)) + ' ~ ' + formatDate(new Date());
        $('#dateRange').val(currentRange);
        loadAll();
    });

    $('#quick30').on('click', function () {
        currentRange = formatDate(daysAgo(30)) + ' ~ ' + formatDate(new Date());
        $('#dateRange').val(currentRange);
        loadAll();
    });

    form.on('submit(query)', function () {
        loadAll();
        return false;
    });

    $('#dimNav .dim').on('click', function () {
        $('#dimNav .dim').removeClass('active');
        $(this).addClass('active');
        currentDim = $(this).data('dim');
        loadBreakdown();
    });

    function params(extra) {
        var p = {};
        if (currentRange !== '') {
            p.range = currentRange;
        }
        return $.extend(p, extra || {});
    }

    function formatNumber(num) {
        num = Number(num) || 0;
        if (num >= 1000000) return (num / 1000000).toFixed(2) + 'M';
        if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
        return String(num);
    }

    function loadAll() {
        loadSummary();
        loadTrend();
        loadBreakdown();
    }

    function loadSummary() {
        $.get(API + '/summary', params(), function (res) {
            if (res.code !== 0 || !res.data) return;

            var d = res.data;
            var rateClass = d.success_rate >= 95 ? '#16B777' : (d.success_rate >= 80 ? '#ffb800' : '#FF5722');

            $('#metrics').html(
                '<div class="metric"><div class="label">调用次数</div><div class="value">' + formatNumber(d.total) + '</div>' +
                '<div class="sub">成功 ' + d.success + ' · 失败 ' + d.failed + '</div></div>' +

                '<div class="metric"><div class="label">成功率</div><div class="value" style="color:' + rateClass + ';">' + d.success_rate + '%</div>' +
                '<div class="sub">平均耗时 ' + d.avg_duration_ms + ' ms</div></div>' +

                '<div class="metric"><div class="label">Token 总量</div><div class="value">' + formatNumber(d.total_tokens) + '</div>' +
                '<div class="sub">输入 ' + formatNumber(d.prompt_tokens) + ' · 输出 ' + formatNumber(d.completion_tokens) + '</div></div>' +

                '<div class="metric"><div class="label">估算费用</div><div class="value">¥' + d.cost + '</div>' +
                '<div class="sub">按模型单价计算</div></div>'
            );
        });
    }

    /**
     * 趋势图：用 Canvas 手绘折线，避免额外引入图表库
     */
    var trendData = null;

    function loadTrend() {
        $.get(API + '/trend', params(), function (res) {
            if (res.code !== 0 || !res.data) return;

            trendData = res.data;

            if (!trendData.days || trendData.days.length === 0) {
                $('#trendChart').hide();
                $('#trendEmpty').show();
                return;
            }

            $('#trendChart').show();
            $('#trendEmpty').hide();
            drawTrend();
        });
    }

    function drawTrend() {
        var canvas = document.getElementById('trendChart');
        if (!canvas || !trendData) return;

        var dpr = window.devicePixelRatio || 1;
        var wrap = canvas.parentNode;
        var width = wrap.clientWidth;
        var height = wrap.clientHeight;

        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        var ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        ctx.clearRect(0, 0, width, height);

        var padding = { top: 20, right: 20, bottom: 34, left: 50 };
        var chartW = width - padding.left - padding.right;
        var chartH = height - padding.top - padding.bottom;

        var data = trendData.calls || [];
        var max = Math.max.apply(null, data.concat([1]));
        // Y 轴取整到较好看的刻度
        var step = Math.ceil(max / 4) || 1;
        var yMax = step * 4;

        // 网格与 Y 轴标签
        ctx.strokeStyle = 'whitesmoke';
        ctx.fillStyle = '#5f5f5f';
        ctx.font = '11px sans-serif';
        ctx.lineWidth = 1;
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';

        for (var i = 0; i <= 4; i++) {
            var y = padding.top + chartH - (chartH / 4) * i;
            ctx.beginPath();
            ctx.moveTo(padding.left, y);
            ctx.lineTo(padding.left + chartW, y);
            ctx.stroke();
            ctx.fillText(String(step * i), padding.left - 8, y);
        }

        if (data.length === 0) return;

        var pointX = function (index) {
            return data.length === 1
                ? padding.left + chartW / 2
                : padding.left + (chartW / (data.length - 1)) * index;
        };

        var pointY = function (value) {
            return padding.top + chartH - (value / yMax) * chartH;
        };

        // 面积渐变
        var gradient = ctx.createLinearGradient(0, padding.top, 0, padding.top + chartH);
        gradient.addColorStop(0, 'rgba(30,159,255,0.22)');
        gradient.addColorStop(1, 'rgba(30,159,255,0.01)');

        ctx.beginPath();
        ctx.moveTo(pointX(0), padding.top + chartH);
        data.forEach(function (value, index) {
            ctx.lineTo(pointX(index), pointY(value));
        });
        ctx.lineTo(pointX(data.length - 1), padding.top + chartH);
        ctx.closePath();
        ctx.fillStyle = gradient;
        ctx.fill();

        // 折线
        ctx.beginPath();
        data.forEach(function (value, index) {
            var x = pointX(index), y = pointY(value);
            if (index === 0) {
                ctx.moveTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
        });
        ctx.strokeStyle = '#1E9FFF';
        ctx.lineWidth = 2;
        ctx.stroke();

        // 数据点
        data.forEach(function (value, index) {
            ctx.beginPath();
            ctx.arc(pointX(index), pointY(value), 3, 0, Math.PI * 2);
            ctx.fillStyle = '#fff';
            ctx.fill();
            ctx.strokeStyle = '#1E9FFF';
            ctx.lineWidth = 1.6;
            ctx.stroke();
        });

        // X 轴日期标签：点位过多时抽稀，避免文字重叠
        ctx.fillStyle = '#5f5f5f';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';

        var labelStep = Math.max(1, Math.ceil(data.length / 8));
        trendData.days.forEach(function (day, index) {
            if (index % labelStep !== 0 && index !== data.length - 1) return;
            var text = String(day).slice(5);
            ctx.fillText(text, pointX(index), padding.top + chartH + 10);
        });
    }

    $(window).on('resize', function () {
        if (trendData) drawTrend();
    });

    function loadBreakdown() {
        $('#breakdown').html('<div class="empty-hint">加载中…</div>');

        $.get(API + '/breakdown', params({ dimension: currentDim }), function (res) {
            if (res.code !== 0 || !res.data) return;

            var items = res.data.items || [];
            if (items.length === 0) {
                $('#breakdown').html('<div class="empty-hint">暂无数据</div>');
                return;
            }

            var max = Math.max.apply(null, items.map(function (i) { return i.calls; }).concat([1]));

            var html = items.map(function (item) {
                var percent = Math.max(2, Math.round(item.calls / max * 100));
                var rateColor = item.success_rate >= 95 ? '#16B777' : (item.success_rate >= 80 ? '#ffb800' : '#FF5722');

                return '<div class="bar-row">' +
                    '<div class="name" title="' + escapeHtml(item.name) + '">' + escapeHtml(item.name) + '</div>' +
                    '<div class="bar-track"><div class="bar-fill" style="width:' + percent + '%;"></div></div>' +
                    '<div class="num">' + item.calls + '<small>成功率 ' + item.success_rate + '% · ' + formatNumber(item.tokens) + ' tk</small></div>' +
                    '</div>';
            }).join('');

            $('#breakdown').html(html);
        });
    }

    // 默认近 7 天
    currentRange = formatDate(daysAgo(7)) + ' ~ ' + formatDate(new Date());
    $('#dateRange').val(currentRange);
    loadAll();

    /**
     * 自动刷新
     *
     * 关闭页面 / 切到后台时暂停，避免无谓请求；
     * 回到前台立即刷新一次，保证看到的是最新数据。
     */
    var refreshTimer = null;
    var refreshInterval = 0;

    function stopAutoRefresh() {
        if (refreshTimer !== null) {
            clearInterval(refreshTimer);
            refreshTimer = null;
        }
    }

    function startAutoRefresh(seconds) {
        stopAutoRefresh();

        refreshInterval = seconds;

        if (seconds <= 0) {
            return;
        }

        refreshTimer = setInterval(function () {
            // 页签不可见时跳过这一轮，省掉后台请求
            if (document.hidden) {
                return;
            }
            loadAll();
        }, seconds * 1000);
    }

    $('#autoRefresh').on('change', function () {
        var seconds = parseInt($(this).val(), 10) || 0;
        startAutoRefresh(seconds);

        if (seconds > 0) {
            layui.layer.msg('已开启自动刷新：每 ' + (seconds >= 60 ? (seconds / 60) + ' 分钟' : seconds + ' 秒'), { icon: 1, time: 1500 });
        }
    });

    document.addEventListener('visibilitychange', function () {
        // 从后台回到前台：补一次刷新，避免看到过期数据
        if (!document.hidden && refreshInterval > 0) {
            loadAll();
        }
    });

    // 页面卸载时清理定时器
    window.addEventListener('beforeunload', stopAutoRefresh);
});
</script>
</body>
</html>