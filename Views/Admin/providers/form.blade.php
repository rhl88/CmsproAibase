<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $id > 0 ? '编辑供应商' : '新增供应商' }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        /* 标签宽度：layui 默认 80px（内容区仅 50px）放不下 4 个汉字（约 56px），
           表现为标签折行或文字压到输入框。这里保持 layui 默认宽度，靠 nowrap
           保证单行，标签文案统一收敛到 4 个汉字以内。
           只加 nowrap 不调宽度会把文字挤成溢出，同样是坏的。 */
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
        .preset-list { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
        .preset-item {
            font-size: 12px; padding: 3px 9px; border: 1px solid #e6e6e6; border-radius: 3px;
            cursor: pointer; color: #5f5f5f; background: whitesmoke;
        }
        .preset-item:hover { border-color: #1E9FFF; color: #1E9FFF; background: rgba(30,159,255,.1); }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.6; margin-top: 4px; }
        .section-title {
            font-size: 14px; font-weight: 600; color: #5f5f5f; padding: 4px 0 12px 0;
            border-bottom: 1px solid whitesmoke; margin-bottom: 16px;
        }
        .header-row { margin-bottom: 8px; }
        .header-row input { margin-bottom: 4px; }

        /* 密钥行：输入框占满剩余宽度，多KEY开关固定在最右侧 */
        .key-row { display: flex; align-items: center; gap: 12px; }
        .key-row > input { flex: 1; min-width: 0; }
        .key-switch { flex-shrink: 0; }
        /* Layui 开关默认 margin-top:8px，与输入框并排时要归零，否则上下错位 */
        .key-switch .layui-form-switch { margin-top: 0; }

        .multi-key-panel {
            margin-top: 10px; padding: 10px 12px; background: whitesmoke;
            border: 1px solid rgba(30,159,255,.35); border-radius: 3px;
        }
        .multi-key-summary { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .multi-key-summary .layui-btn { margin: 0; }
        /* 嵌套的 form-item 在 input-block 内要收掉左右内边距，否则会缩进两次 */
        .key-policy-item { margin: 12px 0 0; }
        .key-policy-item > .layui-form-label {
            width: 78px; padding-left: 0; text-align: left; color: #5f5f5f;
        }
        .key-policy-item > .layui-input-block { margin-left: 78px; }
        .policy-row { display: flex; align-items: center; gap: 10px; }
        /* layui 会把 select 换成 .layui-form-select 并给内部 input 设 width:100%，
           若只写 flex:1，元素按内容宽（=父级 100%）参与分配，按钮会被压在下面。
           这里把 flex-basis 归零并允许收缩，剩余空间才真正让给按钮。 */
        .policy-row > .layui-form-select { flex: 1 1 0; min-width: 0; width: auto; }
        .policy-row .layui-form-select .layui-input { width: 100%; }
        .policy-row .layui-btn { margin: 0; flex-shrink: 0; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<form class="layui-form" lay-filter="providerForm">
    <input type="hidden" id="id" name="id" value="{{ $id }}">

    <div class="layui-row">
        <div class="layui-col-md12">
            <div class="layui-card-body">
                <div class="layui-tab layui-tab-brief" lay-filter="providerTabs">
                    <ul class="layui-tab-title">
                        <li class="layui-this">基础信息</li>
                        <li>高级选项</li>
                    </ul>
                    <div class="layui-tab-content">
                        <div class="layui-tab-item layui-show">

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>名称<i class="layui-icon layui-icon-tips field-tips" data-tips="供应商展示名称，用于后台列表与模型归属识别，如「DeepSeek 官方」"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="name" name="name" lay-verify="required" placeholder="如：DeepSeek 官方" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">常用预设<i class="layui-icon layui-icon-tips field-tips" data-tips="点击预设可自动填入名称、协议与接口地址，再补上密钥即可"></i></label>
                    <div class="layui-input-block">
                        <div class="preset-list">
                            @foreach($presets as $preset)
                                <span class="preset-item"
                                      data-name="{{ $preset['name'] }}"
                                      data-driver="{{ $preset['driver'] }}"
                                      data-url="{{ $preset['base_url'] }}">{{ $preset['name'] }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>协议驱动<i class="layui-icon layui-icon-tips field-tips" data-tips="绝大多数供应商（DeepSeek、Kimi、硅基流动、百炼、豆包、智谱、各类中转站）选「OpenAI 兼容」即可"></i></label>
                    <div class="layui-input-block">
                        <select id="driver" name="driver" lay-verify="required" lay-filter="driverSelect">
                            @foreach($drivers as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>接口地址<i class="layui-icon layui-icon-tips field-tips" data-tips="填到版本号为止，例如 https://api.deepseek.com/v1，不要带 /chat/completions"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="base_url" name="base_url" lay-verify="required" placeholder="https://api.deepseek.com/v1" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">密钥</label>
                    <div class="layui-input-block">
                        <div class="key-row">
                            <input type="text" id="api_key" name="api_key" placeholder="留空表示不修改" class="layui-input" autocomplete="off">
                            {{-- 多KEY开关放密钥右侧：它是「这把密钥换成一组密钥」的模式切换，
                                 离密钥越近越不容易被漏看 --}}
                            <div class="key-switch">
                                <input type="checkbox" id="multi_key" name="multi_key" lay-skin="switch" lay-text="多KEY|单KEY" lay-filter="multiKeySwitch">
                            </div>
                        </div>
                        <div class="field-hint" id="keyHint">密钥将加密存储，读取时自动解密；Ollama 本地模型可留空</div>

                        {{-- 多KEY专属：密钥池入口 + 调度策略 --}}
                        <div id="multiKeyBox" style="display:none;">
                            <div class="multi-key-panel">
                                <div class="multi-key-summary">
                                    <span id="keyPoolSummary" style="color:#5f5f5f;">
                                        <i class="fa fa-key" style="color:#1E9FFF;"></i> 尚未添加密钥
                                    </span>
                                    <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnManageKeys">
                                        <i class="layui-icon layui-icon-set"></i> KEY 管理
                                    </button>
                                </div>
                                <div class="field-hint">
                                    开启后不再使用上面的单个密钥，改由密钥池按策略调度；
                                    密钥鉴权失败或被限流时自动切下一把
                                </div>
                            </div>

                            <div class="layui-form-item key-policy-item">
                                <label class="layui-form-label">调度策略<i class="layui-icon layui-icon-tips field-tips" data-tips="策略决定多把密钥之间怎么挑、出错后怎么切换"></i></label>
                                <div class="layui-input-block">
                                    <div class="policy-row">
                                        <select id="key_policy_id" name="key_policy_id">
                                            <option value="0">内置默认（加权轮询，出错切换，冷却 60 秒）</option>
                                            @foreach($policies ?? [] as $policy)
                                                <option value="{{ $policy['id'] }}">
                                                    {{ $policy['name'] }} · {{ $policy['algorithm_label'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnManagePolicies">
                                            <i class="layui-icon layui-icon-util"></i> 策略管理
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                        </div>
                        <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">发现路径<i class="layui-icon layui-icon-tips field-tips" data-tips="留空使用协议默认值：OpenAI 兼容为 /models，Ollama 为 /api/tags"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="models_endpoint" name="models_endpoint" placeholder="留空使用协议默认值" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">连接超时<i class="layui-icon layui-icon-tips field-tips" data-tips="建立连接的超时时间，单位：秒，范围 3-120"></i></label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="connect_timeout" name="connect_timeout" value="15" min="3" max="120" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">请求超时<i class="layui-icon layui-icon-tips field-tips" data-tips="单次上游请求超时时间，单位：秒，范围 5-600；生成长文本时建议 120 以上"></i></label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="request_timeout" name="request_timeout" value="120" min="5" max="600" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">请求头<i class="layui-icon layui-icon-tips field-tips" data-tips="部分中转站要求额外请求头，如 OpenRouter 的 HTTP-Referer；这里配置会覆盖默认鉴权头"></i></label>
                    <div class="layui-input-block">
                        <div id="headersBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addHeader">
                            <i class="layui-icon layui-icon-add-1"></i> 添加请求头
                        </button>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">参数映射<i class="layui-icon layui-icon-tips field-tips" data-tips="本供应商下所有模型共用：左侧填基座标准参数名（如 max_tokens），右侧填上游真实字段名（如 max_new_tokens）；模型级映射优先级更高"></i></label>
                    <div class="layui-input-block">
                        <div id="paramMapBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addParamMap">
                            <i class="layui-icon layui-icon-add-1"></i> 添加映射
                        </button>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">默认参数<i class="layui-icon layui-icon-tips field-tips" data-tips="本供应商下所有模型的默认参数，会被模型配置覆盖；值支持数字、true/false、字符串"></i></label>
                    <div class="layui-input-block">
                        <div id="defaultParamsBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addDefaultParam">
                            <i class="layui-icon layui-icon-add-1"></i> 添加参数
                        </button>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该供应商下的模型不参与路由与调用，配置保留"></i></label>
                    <div class="layui-input-block">
                        <input type="checkbox" id="status" name="status" lay-skin="switch" lay-text="启用|禁用" checked>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">排序<i class="layui-icon layui-icon-tips field-tips" data-tips="数值越小越靠前，仅影响后台列表顺序"></i></label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="sort" name="sort" value="0" min="0" max="9999" class="layui-input">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">备注<i class="layui-icon layui-icon-tips field-tips" data-tips="用途说明，仅后台可见，如「主力对话模型，按量付费」"></i></label>
                    <div class="layui-input-block">
                        <textarea id="remark" name="remark" placeholder="用途说明，如：主力对话模型，按量付费" class="layui-textarea" style="min-height:70px;"></textarea>
                    </div>
                </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bottom">
        <div class="button-container">
            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnTest">
                <i class="fa fa-plug"></i> 测试连接
            </button>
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

    var editId = {{ $id }};
    var API = '/admin/cmspro/aibase/api/providers';

    /**
     * 多KEY模式联动
     *
     * 开启后单密钥输入框置为只读并变灰：它不是「被禁用」，而是「本供应商
     * 已改用密钥池」，留着可编辑会让人以为两处都会生效。
     */
    function syncMultiKeyUI(multi) {
        $('#multiKeyBox').toggle(multi);
        $('#api_key').prop('readonly', multi)
            .css({ background: multi ? 'whitesmoke' : '', color: multi ? '#5f5f5f' : '' });

        if (multi) {
            $('#keyHint').html('已开启多KEY，单密钥不再生效；密钥在「KEY 管理」中维护');
        } else {
            $('#keyHint').text('密钥将加密存储，读取时自动解密；Ollama 本地模型可留空');
        }
    }

    form.on('switch(multiKeySwitch)', function (obj) {
        syncMultiKeyUI(obj.elem.checked);
    });

    // 密钥池概况：只有已保存的供应商才有 ID 去查池子
    function loadKeyPoolSummary() {
        if (editId <= 0) {
            $('#keyPoolSummary').html('<i class="fa fa-info-circle" style="color:#ffb800;"></i> 保存后可添加密钥');
            return;
        }

        $.get('/admin/cmspro/aibase/api/provider-keys', { provider_id: editId, per_page: 100 }, function (res) {
            if (res.code !== 0) {
                $('#keyPoolSummary').text('密钥池读取失败');
                return;
            }

            var items = res.data || [];

            if (items.length === 0) {
                $('#keyPoolSummary').html('<i class="fa fa-exclamation-triangle" style="color:#ffb800;"></i> 密钥池为空，调用会直接失败');
                return;
            }

            var enabled = 0, cooling = 0;

            items.forEach(function (k) {
                if (k.status === 1) {
                    enabled++;
                    if (k.cooling) cooling++;
                }
            });

            var html = '<i class="fa fa-key" style="color:#1E9FFF;"></i> 共 ' + items.length + ' 把，可用 ' + (enabled - cooling) + ' 把';

            if (cooling > 0) {
                html += '<span style="color:#ffb800;margin-left:6px;">（' + cooling + ' 把冷却中）</span>';
            }

            $('#keyPoolSummary').html(html);
        });
    }

    // KEY 管理（弹层）
    $('#btnManageKeys').on('click', function () {
        if (editId <= 0) {
            layer.msg('请先保存供应商，再管理密钥', { icon: 0 });
            return;
        }

        layer.open({
            type: 2,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: '「' + ($('#name').val() || '供应商') + '」的 KEY 管理',
            area: ['92%', '88%'],
            content: '/admin/cmspro/aibase/provider-keys?provider_id=' + editId,
            end: loadKeyPoolSummary
        });
    });

    // 策略管理（弹层）
    $('#btnManagePolicies').on('click', function () {
        layer.open({
            type: 2,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: '策略管理',
            area: ['92%', '88%'],
            content: '/admin/cmspro/aibase/policies',
            end: reloadPolicyOptions
        });
    });

    /**
     * 策略下拉重载
     *
     * 在策略弹层里新建/改名的策略要能立刻选中，否则管理员得关掉表单
     * 重新打开才看得到——那种体验会让人以为策略没保存成功。
     */
    function reloadPolicyOptions() {
        $.get('/admin/cmspro/aibase/api/policies/options', function (res) {
            if (res.code !== 0 || !res.data) return;

            var current = parseInt($('#key_policy_id').val(), 10) || 0;
            var html = '<option value="0">内置默认（加权轮询，出错切换，冷却 60 秒）</option>';

            res.data.forEach(function (p) {
                html += '<option value="' + p.id + '">' + layui.util.escape(p.name) +
                    ' · ' + layui.util.escape(p.algorithm_label) + '</option>';
            });

            $('#key_policy_id').html(html);

            // 原策略可能已被删除：退回内置默认而不是留一个不存在的选中值
            var stillExists = res.data.some(function (p) { return p.id === current; });
            $('#key_policy_id').val(stillExists ? current : 0);

            form.render('select');
        });
    }

    // 请求头动态行
    function addHeaderRow(key, value) {
        var row = $(
            '<div class="header-row layui-form-item" style="margin-bottom:0;">' +
            '  <div class="layui-input-inline" style="width:38%;"><input type="text" class="layui-input header-key" placeholder="头名称，如 HTTP-Referer"></div>' +
            '  <div class="layui-input-inline" style="width:48%;"><input type="text" class="layui-input header-value" placeholder="值"></div>' +
            '  <div class="layui-input-inline" style="width:10%;"><button type="button" class="layui-btn layui-btn-primary layui-btn-sm remove-header"><i class="layui-icon layui-icon-delete"></i></button></div>' +
            '</div>'
        );
        row.find('.header-key').val(key || '');
        row.find('.header-value').val(value || '');
        $('#headersBox').append(row);
    }

    $('#addHeader').on('click', function () { addHeaderRow('', ''); });

    $(document).on('click', '.remove-header', function () {
        $(this).closest('.header-row').remove();
    });

    function collectHeaders() {
        var headers = {};
        $('#headersBox .header-row').each(function () {
            var key = $.trim($(this).find('.header-key').val());
            var value = $.trim($(this).find('.header-value').val());
            if (key !== '' && value !== '') {
                headers[key] = value;
            }
        });
        return headers;
    }

    // 通用键值行（参数映射与默认参数共用）
    function addKvRow(boxId, leftPlaceholder, rightPlaceholder, key, value) {
        var row = $(
            '<div class="header-row layui-form-item" style="margin-bottom:0;">' +
            '  <div class="layui-input-inline" style="width:38%;"><input type="text" class="layui-input kv-key" placeholder="' + leftPlaceholder + '"></div>' +
            '  <div class="layui-input-inline" style="width:48%;"><input type="text" class="layui-input kv-value" placeholder="' + rightPlaceholder + '"></div>' +
            '  <div class="layui-input-inline" style="width:10%;"><button type="button" class="layui-btn layui-btn-primary layui-btn-sm remove-kv"><i class="layui-icon layui-icon-delete"></i></button></div>' +
            '</div>'
        );
        row.find('.kv-key').val(key || '');
        row.find('.kv-value').val(value === undefined || value === null ? '' : value);
        $('#' + boxId).append(row);
    }

    function collectKv(boxId) {
        var result = {};
        $('#' + boxId + ' .header-row').each(function () {
            var key = $.trim($(this).find('.kv-key').val());
            var raw = $.trim($(this).find('.kv-value').val());
            if (key === '' || raw === '') return;

            // 参数值需要保留类型：数字与布尔还原，其余按字符串
            var value;
            if (raw === 'true') value = true;
            else if (raw === 'false') value = false;
            else if (raw !== '' && !isNaN(Number(raw))) value = Number(raw);
            else value = raw;

            result[key] = value;
        });
        return result;
    }

    $('#addParamMap').on('click', function () {
        addKvRow('paramMapBox', '基座参数名，如 max_tokens', '上游字段名，如 max_new_tokens');
    });

    $('#addDefaultParam').on('click', function () {
        addKvRow('defaultParamsBox', '参数名，如 temperature', '值，如 0.7');
    });

    $(document).on('click', '.remove-kv', function () {
        $(this).closest('.header-row').remove();
    });

    // 参数值回填时需要把布尔/数字转成字符串
    function stringifyValue(v) {
        if (v === true) return 'true';
        if (v === false) return 'false';
        return v === null || v === undefined ? '' : String(v);
    }

    // 预设一键填充
    $('.preset-item').on('click', function () {
        var $el = $(this);
        $('#name').val($el.data('name'));
        $('#base_url').val($el.data('url'));
        $('#driver').val($el.data('driver'));
        form.render('select');
        $('#api_key').focus();
    });

    // 回填编辑数据
    if (editId > 0) {
        $.get(API + '/' + editId, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;

            $('#name').val(d.name);
            $('#driver').val(d.driver);
            $('#base_url').val(d.base_url);
            $('#models_endpoint').val(d.models_endpoint || '');
            $('#connect_timeout').val(d.connect_timeout);
            $('#request_timeout').val(d.request_timeout);
            $('#sort').val(d.sort);
            $('#remark').val(d.remark || '');
            $('#status').prop('checked', d.status === 1);

            // 后端返回的是 api_key_set（不是 has_key），字段名写错会导致永远不回显
            if (d.api_key_set && !d.multi_key) {
                // 回填完整密钥，便于核对与复制；清空提交则保持原值不变
                $('#api_key').val(d.api_key || '');
                $('#keyHint').html('已配置密钥，可直接查看与复制；清空保存则不修改');
            }

            // 多KEY：开关与策略要跟着回显，否则打开表单看着是单KEY，
            // 一保存就把供应商从多KEY模式改回单KEY了
            var multi = d.multi_key === 1;
            $('#multi_key').prop('checked', multi);
            $('#key_policy_id').val(d.key_policy_id || 0);
            syncMultiKeyUI(multi);

            if (multi) {
                loadKeyPoolSummary();
            }

            var headers = d.headers || {};
            Object.keys(headers).forEach(function (key) {
                addHeaderRow(key, headers[key]);
            });

            var paramMap = d.param_map || {};
            Object.keys(paramMap).forEach(function (key) {
                addKvRow('paramMapBox', '基座参数名', '上游字段名', key, stringifyValue(paramMap[key]));
            });

            var defaultParams = d.default_params || {};
            Object.keys(defaultParams).forEach(function (key) {
                addKvRow('defaultParamsBox', '参数名', '值', key, stringifyValue(defaultParams[key]));
            });

            form.render();
        });
    }

    // 提交
    form.on('submit(save)', function (data) {
        var payload = {
            name: data.field.name,
            driver: data.field.driver,
            base_url: data.field.base_url,
            api_key: data.field.api_key || '',
            multi_key: data.field.multi_key ? 1 : 0,
            key_policy_id: parseInt(data.field.key_policy_id || 0, 10),
            models_endpoint: data.field.models_endpoint || '',
            connect_timeout: parseInt(data.field.connect_timeout || 15, 10),
            request_timeout: parseInt(data.field.request_timeout || 120, 10),
            status: data.field.status ? 1 : 0,
            sort: parseInt(data.field.sort || 0, 10),
            remark: data.field.remark || '',
            headers: collectHeaders(),
            param_map: collectKv('paramMapBox'),
            default_params: collectKv('defaultParamsBox')
        };

        var url = editId > 0 ? API + '/' + editId : API;
        var method = editId > 0 ? 'PUT' : 'POST';

        $.ajax({
            url: url,
            type: method,
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(editId > 0 ? '已保存' : '已创建', { icon: 1, time: 1000 }, function () {
                        var index = parent.layer.getFrameIndex(window.name);
                        parent.layer.close(index);
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function (xhr) {
                // Laravel 校验失败返回 422，逐字段展示第一条错误
                var msg = '保存失败';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    var first = Object.keys(errors)[0];
                    msg = errors[first][0] || msg;
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                layer.msg(msg, { icon: 2, time: 3000 });
            }
        });

        return false;
    });

    // 测试连接（需先保存，未保存时提示）
    $('#btnTest').on('click', function () {
        if (editId <= 0) {
            layer.msg('请先保存供应商，再测试连接', { icon: 0 });
            return;
        }

        var loadIndex = layer.load(2);
        $.post(API + '/' + editId + '/test', function (res) {
            layer.close(loadIndex);
            if (res.code === 0) {
                layer.msg(res.message, { icon: 1, time: 2500 });
            } else {
                layer.alert(res.message, { icon: 2, title: '连接测试失败' });
            }
        }).fail(function () {
            layer.close(loadIndex);
            layer.msg('请求失败', { icon: 2 });
        });
    });

    // 取消
    $('#btnCancel').on('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        parent.layer.close(index);
    });
});
</script>
</body>
</html>