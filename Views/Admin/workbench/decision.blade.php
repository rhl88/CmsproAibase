<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>决策工作台</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .mode-nav { display: flex; gap: 6px; margin-bottom: 18px; flex-wrap: wrap; }
        .mode-card {
            flex: 1; min-width: 200px; border: 1px solid #e6e6e6; border-radius: 4px;
            padding: 14px 16px; cursor: pointer; background: #fff; transition: background-color .15s, border-color .15s, color .15s;
        }
        .mode-card:hover { border-color: rgba(30,159,255,.35); }
        .mode-card.active { border-color: #1E9FFF; background: rgba(30,159,255,.1); }
        .mode-card .title { font-size: 14px; font-weight: 600; color: #5f5f5f; margin-bottom: 5px; }
        .mode-card .desc { font-size: 12px; color: #5f5f5f; line-height: 1.6; }
        .mode-card.active .title { color: #1E9FFF; }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        .result-wrap { margin-top: 16px; display: none; }
        .verdict {
            display: flex; align-items: center; gap: 18px; padding: 20px;
            border-radius: 4px; background: whitesmoke; margin-bottom: 14px;
        }
        .verdict .big { font-size: 34px; font-weight: 600; line-height: 1; }
        .verdict .meta { flex: 1; }
        .verdict .label { font-size: 13px; color: #5f5f5f; margin-bottom: 6px; }
        .verdict .conclusion { font-size: 15px; font-weight: 600; }
        .verdict.yes { background: rgba(22,183,119,.1); }
        .verdict.yes .big, .verdict.yes .conclusion { color: #16B777; }
        .verdict.no { background: rgba(255,87,34,.08); }
        .verdict.no .big, .verdict.no .conclusion { color: #FF5722; }
        .verdict.neutral { background: rgba(255,184,0,.1); }
        .verdict.neutral .big, .verdict.neutral .conclusion { color: #ffb800; }
        .reason-box {
            background: whitesmoke; border-radius: 3px; padding: 12px 14px;
            font-size: 13px; line-height: 1.8; color: #5f5f5f;
        }
        .score-item {
            display: flex; align-items: center; padding: 10px 0;
            border-bottom: 1px dashed whitesmoke; font-size: 13px;
        }
        .score-item:last-child { border-bottom: none; }
        .score-item .rank {
            width: 26px; height: 26px; border-radius: 50%; background: whitesmoke;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; color: #5f5f5f; margin-right: 12px; flex-shrink: 0;
        }
        .score-item.top .rank { background: #1E9FFF; color: #fff; }
        .score-item .text { flex: 1; color: #5f5f5f; line-height: 1.6; }
        .score-item .bar-track { width: 160px; height: 6px; background: whitesmoke; border-radius: 3px; margin: 0 14px; overflow: hidden; }
        .score-item .bar-fill { height: 100%; background: #1E9FFF; border-radius: 3px; }
        .score-item .val { width: 64px; text-align: right; color: #5f5f5f; font-weight: 600; }
        .chosen-card {
            display: inline-flex; align-items: center; gap: 10px;
            background: rgba(22,183,119,.1); color: #16B777; border-radius: 4px;
            padding: 12px 18px; font-size: 15px; font-weight: 600;
        }
        .api-hint {
            background: whitesmoke; border-radius: 3px; padding: 12px 14px;
            font-size: 12px; line-height: 1.9; color: #5f5f5f; margin-top: 14px;
        }
        .api-hint code { color: #1E9FFF; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">

            <div class="mode-nav" id="modeNav">
                <div class="mode-card active" data-mode="probability">
                    <div class="title"><i class="fa fa-percent"></i> 概率判断</div>
                    <div class="desc">是 / 否判断，返回 0~1 概率与理由</div>
                </div>
                <div class="mode-card" data-mode="choice">
                    <div class="title"><i class="fa fa-dot-circle-o"></i> 单选</div>
                    <div class="desc">从候选中选一个，返回索引与置信度</div>
                </div>
                <div class="mode-card" data-mode="score">
                    <div class="title"><i class="fa fa-sort-amount-desc"></i> 批量打分</div>
                    <div class="desc">按标准给候选打分并排序</div>
                </div>
            </div>

            <form class="layui-form">
                <div class="layui-form-item">
                    <label class="layui-form-label">模型</label>
                    <div class="layui-input-block">
                        <select id="modelSelect">
                            <option value="0">使用默认语言模型</option>
                        </select>
                    </div>
                </div>

                <div class="layui-form-item layui-form-text">
                    <label class="layui-form-label" id="questionLabel">判断问题</label>
                    <div class="layui-input-block">
                        <textarea id="question" class="layui-textarea" style="min-height:72px;">这条评论是否包含广告推广</textarea>
                        <div class="field-hint" id="questionHint">用一句明确的是/否问题描述判断目标</div>
                    </div>
                </div>

                <div class="layui-form-item layui-form-text">
                    <label class="layui-form-label">判定依据</label>
                    <div class="layui-input-block">
                        <textarea id="context" class="layui-textarea" style="min-height:100px;">加我微信 xxx，免费领取优惠券，名额有限先到先得！</textarea>
                        <div class="field-hint">模型只依据这段内容作判断，避免凭空猜测</div>
                    </div>
                </div>

                <div class="layui-form-item layui-form-text" id="optionsItem" style="display:none;">
                    <label class="layui-form-label">候选项</label>
                    <div class="layui-input-block">
                        <textarea id="options" class="layui-textarea" style="min-height:110px;">技术
产品
运营
生活</textarea>
                        <div class="field-hint">每行一个候选项</div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <div class="layui-input-block">
                        <button type="button" class="layui-btn layui-btn-sm" id="btnRun">
                            <i class="layui-icon layui-icon-play"></i> 执行判断
                        </button>
                        <span style="color:#5f5f5f;font-size:12px;margin-left:8px;">需要配置可用的语言模型</span>
                    </div>
                </div>
            </form>

            <div class="result-wrap" id="resultWrap"></div>

            <div class="api-hint">
                业务应用直接调用即可，无需自己写提示词：<br>
                <code>Ai::decide()->probability('问题', ['context' => $text])</code><br>
                <code>Ai::decide()->choice('问题', ['选项A', '选项B'], ['context' => $text])</code><br>
                <code>Ai::decide()->score('打分标准', ['候选1', '候选2'], ['limit' => 2])</code>
            </div>

        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'util'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    var API = '/admin/cmspro/aibase/api';
    var currentMode = 'probability';

    // 语言模型下拉
    $.get(API + '/models/options', { type: 'language' }, function (res) {
        if (res.code !== 0 || !res.data) return;

        var html = '<option value="0">使用默认语言模型</option>';
        res.data.forEach(function (m) {
            html += '<option value="' + m.id + '">' + escapeHtml(m.name) + '（' + escapeHtml(m.provider_name) + '）</option>';
        });
        $('#modelSelect').html(html);
        form.render('select');
    });

    // 模式切换：单选与打分需要候选项，概率判断不需要
    $('#modeNav .mode-card').on('click', function () {
        $('#modeNav .mode-card').removeClass('active');
        $(this).addClass('active');
        currentMode = $(this).data('mode');

        $('#resultWrap').hide().empty();

        if (currentMode === 'probability') {
            $('#optionsItem').hide();
            $('#questionLabel').text('判断问题');
            $('#questionHint').text('用一句明确的是/否问题描述判断目标');
            $('#question').val('这条评论是否包含广告推广');
        } else if (currentMode === 'choice') {
            $('#optionsItem').show();
            $('#questionLabel').text('选择问题');
            $('#questionHint').text('描述需要做出选择的场景');
            $('#question').val('这篇文章属于哪个分类');
        } else {
            $('#optionsItem').show();
            $('#questionLabel').text('打分标准');
            $('#questionHint').text('描述打分依据，如「与用户兴趣的匹配程度」');
            $('#question').val('与用户兴趣的匹配程度');
        }
    });

    $('#btnRun').on('click', function () {
        var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
        var loadIndex = layer.load(2);

        var payload = {
            mode: currentMode,
            question: $.trim($('#question').val()),
            context: $.trim($('#context').val()),
            options: $.trim($('#options').val()),
            model_id: parseInt($('#modelSelect').val(), 10) || 0
        };

        var started = Date.now();

        $.ajax({
            url: API + '/workbench/decision',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);

                if (res.code !== 0) {
                    $('#resultWrap').show().html(
                        '<div class="verdict no"><div class="big">!</div><div class="meta">' +
                        '<div class="label">执行失败</div>' +
                        '<div class="conclusion">' + escapeHtml(res.message || '未知错误') + '</div>' +
                        '</div></div>'
                    );
                    return;
                }

                render(currentMode, res.data, Date.now() - started);
            },
            error: function (xhr) {
                layer.close(loadIndex);
                var msg = '请求失败';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    msg = errors[Object.keys(errors)[0]][0];
                }
                layer.msg(msg, { icon: 2, time: 3000 });
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            }
        });
    });

    function render(mode, d, elapsed) {
        var html = '';

        if (mode === 'probability') {
            var p = Number(d.probability) || 0;
            var percent = (p * 100).toFixed(1);
            // 0.5 附近说明模型无法明确判断，单独标注避免误读
            var cls = p >= 0.7 ? 'yes' : (p <= 0.3 ? 'no' : 'neutral');
            var conclusion = p >= 0.7 ? '倾向于「是」' : (p <= 0.3 ? '倾向于「否」' : '无法明确判断');

            html =
                '<div class="verdict ' + cls + '">' +
                '  <div class="big">' + percent + '%</div>' +
                '  <div class="meta">' +
                '    <div class="label">判定为「是」的概率</div>' +
                '    <div class="conclusion">' + conclusion + '</div>' +
                '  </div>' +
                '</div>' +
                '<div class="reason-box"><strong>理由：</strong>' + escapeHtml(d.reason || '（模型未给出理由）') + '</div>' +
                metaLine(d.usage, elapsed);
        } else if (mode === 'choice') {
            var conf = Number(d.confidence) || 0;

            html =
                '<div class="verdict yes" style="display:block;">' +
                '  <div class="label" style="margin-bottom:10px;">模型选择</div>' +
                '  <div class="chosen-card"><i class="fa fa-check-circle"></i> ' + escapeHtml(d.choice) +
                '    <span style="font-weight:400;font-size:13px;color:#5f5f5f;margin-left:6px;">置信度 ' + (conf * 100).toFixed(1) + '%</span>' +
                '  </div>' +
                '</div>' +
                '<div class="reason-box"><strong>理由：</strong>' + escapeHtml(d.reason || '（模型未给出理由）') + '</div>' +
                metaLine(d.usage, elapsed);
        } else {
            var items = d.items || [];
            var max = 1;

            var rows = items.map(function (item, index) {
                var score = Number(item.score) || 0;
                var width = Math.max(2, Math.round(score * 100));
                var text = d.options[item.index] || '';

                return '<div class="score-item' + (index === 0 ? ' top' : '') + '">' +
                    '<div class="rank">' + (index + 1) + '</div>' +
                    '<div class="text">' + escapeHtml(text) +
                    (item.reason ? '<div style="font-size:12px;color:#5f5f5f;margin-top:3px;">' + escapeHtml(item.reason) + '</div>' : '') +
                    '</div>' +
                    '<div class="bar-track"><div class="bar-fill" style="width:' + width + '%;"></div></div>' +
                    '<div class="val">' + (score * 100).toFixed(1) + '</div>' +
                    '</div>';
            }).join('');

            html = '<div class="reason-box" style="padding:0 14px;">' + rows + '</div>' + metaLine(null, elapsed);
        }

        $('#resultWrap').show().html(html);
    }

    function metaLine(usage, elapsed) {
        var parts = ['<span>耗时 <strong>' + elapsed + ' ms</strong></span>'];

        if (usage) {
            parts.push('<span>Token <strong>' + (usage.total_tokens || 0) + '</strong></span>');
            if (usage.cost > 0) {
                parts.push('<span>费用 <strong>¥' + usage.cost + '</strong></span>');
            }
        }

        return '<div style="margin-top:12px;font-size:12px;color:#5f5f5f;padding-top:10px;border-top:1px dashed whitesmoke;">' +
            parts.join('　') + '</div>';
    }
});
</script>
</body>
</html>