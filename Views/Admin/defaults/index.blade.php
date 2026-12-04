<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>默认模型</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        /* Tab 内不再需要独立卡片边框——Tab 本身已在白色卡片内 */
        .type-block { padding: 4px 0 0; }
        .type-block .default-select { width: 100%; max-width: 560px; }
        .type-head { display: flex; align-items: center; margin-bottom: 6px; }
        .type-icon {
            width: 34px; height: 34px; border-radius: 4px; background: rgba(30,159,255,.1); color: #1E9FFF;
            display: flex; align-items: center; justify-content: center; margin-right: 12px; font-size: 15px;
        }
        .type-title { font-size: 15px; font-weight: 600; color: #5f5f5f; }
        .type-desc { font-size: 12px; color: #5f5f5f; margin-top: 2px; line-height: 1.7; }
        .type-body { margin-top: 12px; }
        .current-hint { font-size: 13px; padding: 8px 12px; border-radius: 3px; margin-top: 10px; }
        .current-hint.ok { background: rgba(22,183,119,.1); color: #16B777; }
        .current-hint.warn { background: rgba(255,184,0,.1); color: #ffb800; }
        .current-hint.none { background: whitesmoke; color: #5f5f5f; }
        .bottom-bar {
            margin-top: 20px; background: #fff; border-top: 1px solid #e6e6e6;
            padding: 12px 0; text-align: right;
        }
    </style>
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container" style="padding:15px;">

    <div class="layui-card">
        <div class="layui-card-body">
            <div style="font-size:13px;color:#5f5f5f;line-height:1.9;margin-bottom:18px;">
                默认模型决定业务应用「不指定模型时」使用哪一个。设置后，其他应用只需
                <code>Ai::for('app')->chat('...')</code> 即可工作，不必关心具体模型名称。
            </div>

            <div class="layui-tab layui-tab-brief" lay-filter="defaultTabs">
                <ul class="layui-tab-title">
                    <li class="layui-this">语言模型</li>
                    <li>向量模型</li>
                    <li>重排模型</li>
                    <li>图像模型</li>
                </ul>
                {{-- Layui 只切换 .layui-tab-content 的直接子 .layui-tab-item，
                     所以加载占位和后续 JS 生成的面板都必须直接挂在这一层，不能多包一层 div --}}
                <div class="layui-tab-content" id="typeBlocks">
                    <div class="layui-tab-item layui-show" style="text-align:center;color:#5f5f5f;padding:40px;">加载中…</div>
                </div>
            </div>

            <div class="bottom-bar">
                <button class="layui-btn layui-btn-normal layui-btn-sm" id="btnSave">
                    <i class="layui-icon layui-icon-ok"></i> 保存默认模型
                </button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'util', 'element'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery, element = layui.element;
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
    var modelOptions = {};

    var typeMeta = {
        language: {
            icon: 'fa-comments-o',
            desc: '对话、流式输出、工具调用、结构化输出、决策能力都使用该模型'
        },
        embedding: {
            icon: 'fa-arrows-h',
            desc: '文本向量化，RAG 入库与检索依赖此模型；未配置时 RAG 不可用'
        },
        rerank: {
            icon: 'fa-sort-amount-desc',
            desc: '检索结果精排，可显著提升 RAG 命中精度；未配置时退回向量得分排序'
        },
        image: {
            icon: 'fa-picture-o',
            desc: '文生图能力，未配置时图像生成不可用'
        }
    };

    var typeLabels = {
        language: '语言模型',
        embedding: '向量模型',
        rerank: '重排模型',
        image: '图像模型'
    };

    // 先拉全部可选模型，构造下拉
    var types = Object.keys(typeLabels);
    var loaded = 0;

    types.forEach(function (type) {
        $.get(API + '/models/options', { type: type }, function (res) {
            modelOptions[type] = (res.code === 0 && res.data) ? res.data : [];
            loaded++;

            if (loaded === types.length) {
                renderBlocks();
            }
        });
    });

    var currentDefaults = {};

    function renderBlocks() {
        $.get(API + '/settings/defaults', function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg('加载默认模型失败', { icon: 2 });
                return;
            }

            currentDefaults = res.data;

            // 保存后重渲染会替换全部面板，记住当前展开的 Tab，避免标题停在第 3 项、内容却跳回第 1 项
            var activeIdx = $('.layui-tab[lay-filter="defaultTabs"] .layui-tab-title')
                .children('li.layui-this').index();
            if (activeIdx < 0) activeIdx = 0;

            var html = types.map(function (type, idx) {
                var meta = typeMeta[type] || { icon: 'fa-cube', desc: '' };
                var options = modelOptions[type] || [];
                var current = currentDefaults[type] || {};
                var selectedId = current.model_id || 0;

                var optionHtml = '<option value="0">未设置（使用该类型首个可用模型）</option>';
                options.forEach(function (m) {
                    optionHtml += '<option value="' + m.id + '"' +
                        (m.id === selectedId ? ' selected' : '') + '>' +
                        escapeHtml(m.name) + ' · ' + escapeHtml(m.model_key) +
                        (m.provider_name ? '（' + escapeHtml(m.provider_name) + '）' : '') +
                        '</option>';
                });

                // 默认模型已失效（被停用或删除）时要显式提示，否则管理员以为仍生效
                var hint = '';
                if (selectedId > 0) {
                    hint = current.valid
                        ? '<div class="current-hint ok"><i class="fa fa-check-circle"></i> 当前生效：' + escapeHtml(current.model_name) + '</div>'
                        : '<div class="current-hint warn"><i class="fa fa-exclamation-triangle"></i> 原默认模型已失效（被停用或删除），请重新选择</div>';
                } else {
                    hint = '<div class="current-hint none">未设置默认模型</div>';
                }

                var emptyWarn = options.length === 0
                    ? '<div style="color:#FF5722;font-size:12px;margin-top:8px;"><i class="fa fa-info-circle"></i> 该类型下暂无可用模型，请先到「模型管理」添加</div>'
                    : '';

                // 每个类型渲染为独立 tab 项；标题由 tab 栏承担，块内只留说明
                return '<div class="layui-tab-item' + (idx === activeIdx ? ' layui-show' : '') + '">' +
                    '<div class="type-block">' +
                    '<div class="type-desc" style="margin-bottom:12px;">' + escapeHtml(meta.desc) + '</div>' +
                    '<div class="type-body">' +
                    '  <select class="layui-input default-select" data-type="' + type + '">' + optionHtml + '</select>' +
                    emptyWarn +
                    hint +
                    '</div>' +
                    '</div>' +
                    '</div>';
            }).join('');

            $('#typeBlocks').html(html);

            // 隐藏 Tab 里的 select 渲染时宽度会被算成 0，切到该 Tab 时需重渲染
            form.render('select');
        });
    }

    // Tab 切换后重新渲染 select，修正隐藏 Tab 中下拉的宽度
    layui.element.on('tab(defaultTabs)', function () {
        form.render('select');
    });

    $('#btnSave').on('click', function () {
        var payload = {};

        $('.default-select').each(function () {
            payload[$(this).data('type')] = parseInt($(this).val(), 10) || 0;
        });

        var $btn = $(this).prop('disabled', true).addClass('layui-btn-disabled');
        var loadIndex = layer.load(2);

        $.ajax({
            url: API + '/settings/defaults',
            type: 'PUT',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                layer.close(loadIndex);
                if (res.code === 0) {
                    layer.msg('已保存', { icon: 1, time: 1200 }, function () {
                        renderBlocks();
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 3000 });
                }
            },
            error: function () {
                layer.close(loadIndex);
                layer.msg('请求失败', { icon: 2 });
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
            }
        });
    });
});
</script>
</body>
</html>