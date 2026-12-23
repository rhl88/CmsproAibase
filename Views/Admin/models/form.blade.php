<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $id > 0 ? '编辑模型' : '新增模型' }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        /* 标签宽度：layui 默认 80px（内容区仅 50px）放不下 4 个汉字（约 56px），
           表现为标签折行或文字压到输入框。这里靠 nowrap 保证单行，
           标签文案统一收敛到 4 个汉字以内，超出的含义放进问号 tips。 */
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
        .section-title {
            font-size: 14px; font-weight: 600; color: #5f5f5f; padding: 4px 0 12px 0;
            border-bottom: 1px solid whitesmoke; margin-bottom: 16px;
        }
        /* 模型选择弹层：与列表页的「自动发现」视觉一致，避免同一功能两套长相 */
        .model-picker { padding: 12px 14px; }
        .model-picker-toolbar { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
        .model-picker-toolbar .layui-input { flex: 1; }
        .model-picker-count { color: #5f5f5f; font-size: 12px; white-space: nowrap; }
        .model-picker-list { max-height: calc(70vh - 110px); overflow-y: auto; margin: 0; padding: 0; list-style: none; }
        .model-pick-item {
            display: flex; align-items: center; padding: 9px 10px; cursor: pointer;
            border-bottom: 1px solid whitesmoke; border-radius: 3px;
        }
        .model-pick-item:hover { background: rgba(30,159,255,.1); }
        .model-pick-main { flex: 1; min-width: 0; }
        .model-pick-key {
            font-size: 13px; color: #5f5f5f; overflow: hidden;
            text-overflow: ellipsis; white-space: nowrap;
        }
        .model-pick-sub { font-size: 12px; color: #5f5f5f; margin-top: 2px; }
        .model-pick-guess { color: #ffb800; font-size: 14px; margin-left: 8px; }
        .model-pick-empty { text-align: center; color: #5f5f5f; font-size: 13px; padding: 30px 0; }
        .model-pick-filled {
            font-size: 12px; color: #16B777; margin-top: 4px;
        }
        /* 支持的能力：多选文字与表单标签必须同一水平线。
           layui 的 .layui-form-label 是 14px/20px + padding:9px，文字中心在 19px；
           复选框在 .layui-form-item 内默认 margin-top:10px，再用 13px 字号会与标签错开。
           这里统一成 14px/20px 的行框，并在一个标签高度（38px）内垂直居中。 */
        .ability-grid {
            display: flex; flex-wrap: wrap; align-items: center; align-content: center;
            gap: 18px; min-height: 38px; padding: 0;
        }
        .ability-item { display: flex; align-items: center; font-size: 14px; color: #5f5f5f; }
        .ability-item .layui-form-checkbox[lay-skin="primary"] { margin-top: 0; }
        .ability-item .layui-form-checkbox[lay-skin="primary"] > div { line-height: 20px; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<form class="layui-form" lay-filter="modelForm">
    <input type="hidden" id="id" name="id" value="{{ $id }}">

    <div class="layui-row">
        <div class="layui-col-md12">
            <div class="layui-card-body">
                <div class="layui-tab layui-tab-brief" lay-filter="modelTabs">
                    <ul class="layui-tab-title">
                        <li class="layui-this">基本信息</li>
                        <li>能力标记</li>
                        <li>参数规格</li>
                        <li>其他</li>
                    </ul>
                    <div class="layui-tab-content">
                        <div class="layui-tab-item layui-show">

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>供应商<i class="layui-icon layui-icon-tips field-tips" data-tips="模型归属的供应商，决定请求走的接口地址与密钥；已停用的供应商会标注提示"></i></label>
                    <div class="layui-input-block">
                        <select id="provider_id" name="provider_id" lay-verify="required">
                            <option value="">请选择供应商</option>
                            @foreach($providers as $provider)
                                <option value="{{ $provider['id'] }}">
                                    {{ $provider['name'] }}{{ $provider['status'] == 1 ? '' : '（已停用）' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>模型标识<i class="layui-icon layui-icon-tips field-tips" data-tips="上游真实的模型名，如 deepseek-chat。「获取模型」可从所选供应商拉取可用模型，点选即回填标识与规格；也可手动填写后点「自动补全规格」从内置目录补全上下文、输出上限与定价"></i></label>
                    <div class="layui-input-block">
                        <div style="display:flex;gap:8px;">
                            <input type="text" id="model_key" name="model_key" lay-verify="required" placeholder="如：deepseek-chat" class="layui-input" autocomplete="off" style="flex:1;">
                            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnFetchModels" style="flex-shrink:0;">
                                <i class="layui-icon layui-icon-find-fill"></i> 获取模型
                            </button>
                            <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnCatalog" style="flex-shrink:0;">
                                <i class="layui-icon layui-icon-tips"></i> 自动补全规格
                            </button>
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label"><span class="required-mark">*</span>显示名称<i class="layui-icon layui-icon-tips field-tips" data-tips="后台与调用方看到的模型名称，如「DeepSeek 对话」，可自由命名"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="name" name="name" lay-verify="required" placeholder="如：DeepSeek 对话" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">模型类型<i class="layui-icon layui-icon-tips field-tips" data-tips="类型决定该模型被哪类能力调用：语言模型用于对话，向量模型用于 RAG 检索，重排模型用于检索精排，图像模型用于绘图，视频模型用于文生视频，音频模型用于语音合成。图文多模态模型请选择「语言模型」，并在「支持能力」中勾选「视觉理解」，列表会显示「多模态」标记"></i></label>
                    <div class="layui-input-block">
                        <select id="type" name="type" lay-filter="typeSelect">
                            @foreach($types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="layui-form-item" id="capabilityItem">
                    <label class="layui-form-label">能力细分<i class="layui-icon layui-icon-tips field-tips" data-tips="在模型类型下的进一步细分，用于基座按能力精确路由"></i></label>
                    <div class="layui-input-block">
                        <select id="capability" name="capability">
                            @foreach($capabilities as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                        </div>
                        <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">支持能力<i class="layui-icon layui-icon-tips field-tips" data-tips="标记必须与实际能力一致：勾选了工具但模型不支持，请求会因参数不合法被上游拒绝；未勾选的项基座会在请求时自动剔除，避免报错。语言模型勾选「视觉理解」后即视为图文多模态模型，列表类型列会显示「多模态」标记"></i></label>
                    <div class="layui-input-block">
                        <div class="ability-grid">
                            <label class="ability-item"><input type="checkbox" name="ability_stream" lay-skin="primary" checked> 流式输出</label>
                            <label class="ability-item"><input type="checkbox" name="ability_tools" lay-skin="primary" checked> 工具调用</label>
                            <label class="ability-item"><input type="checkbox" name="ability_json" lay-skin="primary" checked> JSON 输出</label>
                            <label class="ability-item"><input type="checkbox" name="ability_vision" lay-skin="primary"> 视觉理解</label>
                            <label class="ability-item"><input type="checkbox" name="ability_reasoning" lay-skin="primary"> 深度推理</label>
                        </div>
                    </div>
                </div>

                        </div>
                        <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">禁用参数<i class="layui-icon layui-icon-tips field-tips" data-tips="填本模型明确不支持的统一参数名，调用方传入时基座会自动省略并返回 mapped-parameter-unsupported 告警，而不是透传给上游换来 400。留空表示未知，参数照常发送。可选：temperature、top_p、top_k、min_p、max_tokens、stop、seed、presence_penalty、frequency_penalty、repetition_penalty、logprobs、top_logprobs、parallel_tool_calls、reasoning_effort"></i></label>
                    <div class="layui-input-block">
                        <input type="text" id="unsupported_params" name="unsupported_params" placeholder="多个用英文逗号分隔，如：seed,logprobs" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">扩展参数<i class="layui-icon layui-icon-tips field-tips" data-tips="逐模型固定的自定义参数（JSON），会合并进每次调用请求体透传给上游，适合上游必填参数（如视频模型的 mode）或固定调优项；调用方显式传入的同名参数会覆盖此默认值，JSON 格式非法将无法保存"></i></label>
                    <div class="layui-input-block">
                        <textarea id="ext_params" class="layui-textarea" rows="2" placeholder='{"mode": "standard"}' autocomplete="off"></textarea>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">远程目录<i class="layui-icon layui-icon-tips field-tips" data-tips="内置目录未收录的模型可从 models.dev 补全，需先在「基座设置」开启「启用远程目录」；价格只在供应商锁定成功时采信——同一模型在不同渠道报价差异很大，抓错比不填更危险"></i></label>
                    <div class="layui-input-block">
                        <div id="remoteCatalogBox" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <span id="remoteCatalogStatus" style="font-size:13px;color:#5f5f5f;">检查中…</span>
                        </div>
                        <div class="field-hint">
                            内置目录未收录的模型，可从 <a href="https://models.dev" target="_blank" style="color:#1E9FFF;">models.dev</a> 补全，需先在「基座设置」开启「启用远程目录」
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">上下文窗口<i class="layui-icon layui-icon-tips field-tips" data-tips="单位 token，0 表示未知；仅用于展示，基座不据此截断请求"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="context_window" name="context_window" value="0" min="0" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">token</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">最大输出<i class="layui-icon layui-icon-tips field-tips" data-tips="单位 token，0 表示未知；用于展示与参数校验参考"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="max_output" name="max_output" value="0" min="0" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">token</div>
                </div>

                <div class="layui-form-item" id="dimensionsItem" style="display:none;">
                    <label class="layui-form-label">向量维度<i class="layui-icon layui-icon-tips field-tips" data-tips="向量模型输出的维度，0 表示由供应商决定"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="dimensions" name="dimensions" value="0" min="0" class="layui-input">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">默认温度<i class="layui-icon layui-icon-tips field-tips" data-tips="范围 0~2，越高越发散；留空使用上游默认值"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="param_temperature" name="param_temperature" step="0.1" min="0" max="2" class="layui-input" placeholder="不填使用上游默认">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">输出上限<i class="layui-icon layui-icon-tips field-tips" data-tips="单次响应最多生成的 token 数，不填则用上游默认值"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="param_max_tokens" name="param_max_tokens" min="1" class="layui-input" placeholder="不填使用上游默认">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">输入单价<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：元 / 千 token，仅用于用量费用估算"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="price_input" name="price_input" step="0.000001" min="0" class="layui-input" placeholder="0">
                    </div>
                    <div class="layui-form-mid layui-word-aux">元 / 千 token</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">输出单价<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：元 / 千 token，仅用于用量费用估算"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="price_output" name="price_output" step="0.000001" min="0" class="layui-input" placeholder="0">
                    </div>
                    <div class="layui-form-mid layui-word-aux">元 / 千 token</div>
                </div>

                        </div>
                        <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该模型不参与路由与调用，配置保留"></i></label>
                    <div class="layui-input-block">
                        <input type="checkbox" id="status" name="status" lay-skin="switch" lay-text="启用|禁用" checked>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">排序<i class="layui-icon layui-icon-tips field-tips" data-tips="数值越小越优先被选中，影响默认模型与自动路由的候选顺序"></i></label>
                    <div class="layui-input-inline" style="width:160px;">
                        <input type="number" id="sort" name="sort" value="0" min="0" max="9999" class="layui-input">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">备注<i class="layui-icon layui-icon-tips field-tips" data-tips="用途说明，仅后台可见"></i></label>
                    <div class="layui-input-block">
                        <textarea id="remark" name="remark" placeholder="用途说明" class="layui-textarea" style="min-height:70px;"></textarea>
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
    var API = '/admin/cmspro/aibase/api/models';

    // 类型切换：仅语言模型有细分子类，仅向量模型需要维度
    form.on('select(typeSelect)', function (data) {
        var type = data.value;
        $('#capabilityItem').toggle(type === 'language');
        $('#dimensionsItem').toggle(type === 'embedding');
    });

    if (editId > 0) {
        $.get(API + '/' + editId, function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载失败', { icon: 2 });
                return;
            }

            var d = res.data;

            $('#provider_id').val(d.provider_id);
            $('#model_key').val(d.model_key);
            $('#name').val(d.name);
            $('#type').val(d.type);
            $('#capability').val(d.capability);
            $('#context_window').val(d.context_window);
            $('#max_output').val(d.max_output);
            $('#dimensions').val(d.dimensions);
            $('#sort').val(d.sort);
            $('#remark').val(d.remark || '');
            $('#status').prop('checked', d.status === 1);

            var abilities = d.abilities || {};
            $('input[name="ability_stream"]').prop('checked', abilities.stream !== false);
            $('input[name="ability_tools"]').prop('checked', abilities.tools === true);
            $('input[name="ability_json"]').prop('checked', abilities.json !== false);
            $('input[name="ability_vision"]').prop('checked', abilities.vision === true);
            $('input[name="ability_reasoning"]').prop('checked', abilities.reasoning === true);

            var params = d.params || {};
            if (params.temperature !== undefined) $('#param_temperature').val(params.temperature);
            if (params.max_tokens !== undefined) $('#param_max_tokens').val(params.max_tokens);

            // 扩展参数：params 减去表单已单独呈现的调优键，剩余键以 JSON 编辑
            var extParams = {};
            Object.keys(params).forEach(function (k) {
                if (['temperature', 'max_tokens'].indexOf(k) < 0) {
                    extParams[k] = params[k];
                }
            });
            if (Object.keys(extParams).length > 0) {
                $('#ext_params').val(JSON.stringify(extParams, null, 2));
            }

            // 不支持参数：数组转逗号分隔字符串便于编辑
            var unsupported = d.unsupported_params || [];
            if (unsupported.length > 0) {
                $('#unsupported_params').val(unsupported.join(','));
            }

            var pricing = d.pricing || {};
            if (pricing.input !== undefined) $('#price_input').val(pricing.input);
            if (pricing.output !== undefined) $('#price_output').val(pricing.output);

            $('#capabilityItem').toggle(d.type === 'language');
            $('#dimensionsItem').toggle(d.type === 'embedding');

            form.render();
        });
    }

    form.on('submit(save)', function (data) {
        var params = {};
        if ($('#param_temperature').val() !== '') {
            params.temperature = parseFloat($('#param_temperature').val());
        }
        if ($('#param_max_tokens').val() !== '') {
            params.max_tokens = parseInt($('#param_max_tokens').val(), 10);
        }

        // 扩展参数：JSON 解析后与调优参数合并；非法 JSON 直接拦截提交
        var extRaw = $.trim($('#ext_params').val());
        if (extRaw !== '') {
            var ext;
            try {
                ext = JSON.parse(extRaw);
            } catch (e) {
                layer.msg('扩展参数不是合法的 JSON：' + e.message, { icon: 2 });
                return false;
            }

            if (ext === null || typeof ext !== 'object' || Array.isArray(ext)) {
                layer.msg('扩展参数必须是 JSON 对象（键值对），如 {"mode": "standard"}', { icon: 2 });
                return false;
            }

            Object.keys(ext).forEach(function (k) {
                params[k] = ext[k];
            });
        }

        var pricing = {};
        if ($('#price_input').val() !== '' && parseFloat($('#price_input').val()) > 0) {
            pricing.input = parseFloat($('#price_input').val());
        }
        if ($('#price_output').val() !== '' && parseFloat($('#price_output').val()) > 0) {
            pricing.output = parseFloat($('#price_output').val());
        }

        var payload = {
            provider_id: parseInt(data.field.provider_id, 10) || 0,
            model_key: data.field.model_key,
            name: data.field.name,
            type: data.field.type,
            capability: data.field.capability || 'chat',
            abilities: {
                stream: !!data.field.ability_stream,
                tools: !!data.field.ability_tools,
                json: !!data.field.ability_json,
                vision: !!data.field.ability_vision,
                reasoning: !!data.field.ability_reasoning
            },
            params: Object.keys(params).length > 0 ? params : null,
            unsupported_params: (function () {
                var raw = $.trim($('#unsupported_params').val());
                if (raw === '') return null;
                return raw.split(',').map(function (s) { return $.trim(s); }).filter(function (s) { return s !== ''; });
            })(),
            context_window: parseInt(data.field.context_window || 0, 10),
            max_output: parseInt(data.field.max_output || 0, 10),
            dimensions: parseInt(data.field.dimensions || 0, 10),
            pricing: Object.keys(pricing).length > 0 ? pricing : null,
            status: data.field.status ? 1 : 0,
            sort: parseInt(data.field.sort || 0, 10),
            remark: data.field.remark || ''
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
                var msg = '保存失败';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    var first = Object.keys(errors)[0];
                    msg = errors[first][0] || msg;
                }
                layer.msg(msg, { icon: 2, time: 3000 });
            }
        });

        return false;
    });

    $('#btnCancel').on('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        parent.layer.close(index);
    });

    // ── 获取模型：拉取当前供应商的模型列表，点选回填表单 ──
    //
    // 与「自动补全规格」的分工：这里从上游真实拉取该供应商有哪些模型（联表核对
    // 模型标识不存在时最有用），自动补全则在已有标识的基础上补规格。两者都不
    // 直接入库——本页是表单，填完仍需管理员确认后保存。
    $('#btnFetchModels').on('click', function () {
        var providerId = parseInt($('#provider_id').val(), 10) || 0;

        if (providerId <= 0) {
            layer.msg('请先选择供应商', { icon: 0 });
            return;
        }

        var loadIndex = layer.load(2);

        $.get('/admin/cmspro/aibase/api/providers/' + providerId + '/discover', function (res) {
            layer.close(loadIndex);

            if (res.code !== 0) {
                layer.msg(res.message || '拉取失败', { icon: 2, time: 4000 });
                return;
            }

            var items = (res.data && res.data.items) || [];

            if (items.length === 0) {
                layer.msg('该供应商未返回任何模型，请检查接口地址与密钥', { icon: 0, time: 4000 });
                return;
            }

            openModelPicker(items);
        }).fail(function () {
            layer.close(loadIndex);
            layer.msg('请求失败，请稍后重试', { icon: 2 });
        });
    });

    /**
     * 模型选择弹层：搜索过滤 + 点选回填
     *
     * 已导入的模型仍然可选——管理员可能要给同名模型换个配置重建，
     * 只是标注出来避免误以为没建过。
     */
    function openModelPicker(items) {
        var rows = items.map(function (item, idx) {
            return '<li class="model-pick-item" data-idx="' + idx + '" data-key="' + layui.util.escape(item.model_key) + '">' +
                '  <div class="model-pick-main">' +
                '    <div class="model-pick-key">' + layui.util.escape(item.model_key) + '</div>' +
                '    <div class="model-pick-sub">' +
                '      ' + layui.util.escape(item.type_label || item.type) +
                (item.context_window ? ' · ' + (item.context_window >= 1000
                    ? Math.round(item.context_window / 1000) + 'K' : item.context_window) + ' 上下文' : '') +
                (item.imported ? ' · <span style="color:#ffb800;">已在本供应商下</span>' : '') +
                '    </div>' +
                '  </div>' +
                (item.type_guessed ? '<i class="layui-icon layui-icon-help model-pick-guess" title="类型按模型名推测，请复核"></i>' : '') +
                '</li>';
        }).join('');

        var html =
            '<div class="model-picker">' +
            '  <div class="model-picker-toolbar">' +
            '    <input type="text" id="modelPickSearch" class="layui-input" placeholder="搜索模型标识或名称" autocomplete="off">' +
            '    <span class="model-picker-count" id="modelPickCount">共 ' + items.length + ' 个</span>' +
            '  </div>' +
            '  <ul class="model-picker-list" id="modelPickList">' + rows + '</ul>' +
            '</div>';

        var index = layer.open({
            type: 1,
            title: '选择模型（点击即回填）',
            area: ['640px', '70vh'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            success: function (layero) {
                var $list = layero.find('#modelPickList');
                var $count = layero.find('#modelPickCount');

                // 搜索：按标识与名称过滤，无命中给空状态而不是留空白
                layero.find('#modelPickSearch').on('input', function () {
                    var kw = $.trim($(this).val()).toLowerCase();
                    var shown = 0;

                    $list.find('.model-pick-item').each(function () {
                        var text = $(this).text().toLowerCase();
                        var hit = kw === '' || text.indexOf(kw) !== -1;
                        $(this).toggle(hit);
                        if (hit) shown++;
                    });

                    $count.text('共 ' + items.length + ' 个，匹配 ' + shown + ' 个');
                    $list.find('.model-pick-empty').remove();

                    if (shown === 0) {
                        $list.append('<li class="model-pick-empty">没有匹配的模型</li>');
                    }
                }).trigger('focus');

                // 点选回填
                $list.on('click', '.model-pick-item', function () {
                    var item = items[parseInt($(this).data('idx'), 10)];
                    if (item) {
                        fillFromModel(item);
                        layer.close(index);
                    }
                });
            }
        });
    }

    /**
     * 把选中的模型信息填进表单
     *
     * 只填「能从上游可靠拿到」的字段；温度、上限这类属于调优参数，
     * 上游不会给，硬填反而覆盖管理员已有配置，故不动。
     */
    function fillFromModel(item) {
        $('#model_key').val(item.model_key);

        // 显示名称始终覆盖为新选中的模型名
        // 之前是「仅在为空时填」，但换模型后旧名字会留着，变成「标识是 A、名字是 B」
        // 的自相矛盾配置——管理员以为选错了，实际只是名字没跟着换
        $('#name').val(item.name || item.model_key);

        // 类型以管理员当前选择为准；仅当上游明确声明类型时才覆盖推测值
        if (item.type && !item.type_guessed) {
            $('#type').val(item.type);
            form.render('select');
            $('#capabilityItem').toggle(item.type === 'language');
            $('#dimensionsItem').toggle(item.type === 'embedding');
        }

        if (item.context_window > 0) {
            $('#context_window').val(item.context_window);
        }

        // 价格只在目录锁定供应商时采信（pricing 为 null 表示未锁定）
        if (item.pricing) {
            if (item.pricing.input) $('#price_input').val(item.pricing.input);
            if (item.pricing.output) $('#price_output').val(item.pricing.output);
        }

        // 提示挂在 flex 行的父级之后（挂在 input 后会被 flex 当成 flex item 挤乱），
        // 且先清掉上一次的，避免连续切换模型时提示堆叠
        $('.model-pick-filled').remove();
        var hint = $('<div class="model-pick-filled">已填入：' + layui.util.escape(item.model_key) + '</div>');
        $('#model_key').closest('.layui-input-block').append(hint);
        setTimeout(function () { hint.fadeOut(400, function () { $(this).remove(); }); }, 2000);

        layer.msg('已回填模型信息，请确认后保存', { icon: 1, time: 1800 });
    }

    // 从内置能力目录补全规格
    $('#btnCatalog').on('click', function () {
        var modelKey = $.trim($('#model_key').val());
        var type = $('#type').val();
        var providerId = parseInt($('#provider_id').val(), 10) || 0;

        if (modelKey === '') {
            layer.msg('请先填写模型标识', { icon: 0 });
            return;
        }

        var $btn = $(this).prop('disabled', true);
        var loadIndex = layer.load(2);

        $.get('/admin/cmspro/aibase/api/models/catalog', {
            model_key: modelKey,
            type: type,
            provider_id: providerId
        }, function (res) {
            layer.close(loadIndex);

            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '未收录该模型', { icon: 0, time: 4000 });
                return;
            }

            var d = res.data;

            if (d.context_window > 0) $('#context_window').val(d.context_window);
            if (d.max_output > 0) $('#max_output').val(d.max_output);

            // 价格可能为 null（远程目录未能锁定供应商时不采信价格）
            if (d.pricing) {
                if (d.pricing.input) $('#price_input').val(d.pricing.input);
                if (d.pricing.output) $('#price_output').val(d.pricing.output);
            } else if (d.source === 'remote') {
                $('#price_input').val('');
                $('#price_output').val('');
            }

            if (d.abilities) {
                $('input[name="ability_stream"]').prop('checked', !!d.abilities.stream);
                $('input[name="ability_tools"]').prop('checked', !!d.abilities.tools);
                $('input[name="ability_json"]').prop('checked', !!d.abilities.json);
                $('input[name="ability_vision"]').prop('checked', !!d.abilities.vision);
                $('input[name="ability_reasoning"]').prop('checked', !!d.abilities.reasoning);
            }

            form.render();

            // 远程目录的补充说明（价格暂缺、模型已弃用等）必须展示，
            // 否则管理员会以为价格已正确填入
            var tips = (d.warnings || []).slice();

            if (d.source === 'remote') {
                tips.unshift('来源：远程目录' + (d.remote_provider ? '（' + d.remote_provider + '）' : '')
                    + '，置信度：' + (d.confidence === 'high' ? '供应商已锁定' : '仅全局匹配'));
            }

            if (tips.length > 0) {
                layer.msg(tips.map(function (t) { return '· ' + t; }).join('<br>'), {
                    icon: 1, time: 6000, shift: 0
                });
            } else {
                layer.msg('已补全，请确认后保存', { icon: 1, time: 2000 });
            }
        }).fail(function () {
            layer.close(loadIndex);
            layer.msg('查询失败', { icon: 2 });
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // 远程目录状态
    $.get('/admin/cmspro/aibase/api/models/remote-catalog', function (res) {
        if (res.code !== 0 || !res.data) {
            $('#remoteCatalogStatus').text('状态未知');
            return;
        }

        var s = res.data;
        var html = '';

        if (!s.enabled) {
            html = '<span style="color:#5f5f5f;">已关闭</span>' +
                '<a href="/admin/cmspro/aibase/settings" style="font-size:12px;color:#1E9FFF;">去开启</a>' +
                '<span style="color:#5f5f5f;font-size:12px;">（内置目录 ' + s.builtin_size + ' 条）</span>';
        } else if (s.loaded) {
            html = '<span style="color:#16B777;"><i class="fa fa-check-circle"></i> 已启用</span>' +
                '<span style="color:#5f5f5f;">' + (s.providers || 0) + ' 家供应商 / ' + (s.models || 0) + ' 个模型</span>' +
                '<span style="color:#5f5f5f;font-size:12px;">更新于 ' + (s.fetched_at || '未知') + '</span>' +
                '<button type="button" class="layui-btn layui-btn-primary layui-btn-xs" id="btnRemoteRefresh">刷新</button>';
        } else {
            html = '<span style="color:#ffb800;"><i class="fa fa-exclamation-triangle"></i> 已启用但未加载</span>' +
                '<button type="button" class="layui-btn layui-btn-primary layui-btn-xs" id="btnRemoteRefresh">立即加载</button>';
        }

        $('#remoteCatalogStatus').parent().html(
            '<span id="remoteCatalogStatus" style="font-size:13px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">' + html + '</span>'
        );

        $(document).off('click', '#btnRemoteRefresh').on('click', '#btnRemoteRefresh', function () {
            var $b = $(this).prop('disabled', true);
            var idx = layer.load(2);

            $.get('/admin/cmspro/aibase/api/models/remote-catalog', { action: 'refresh' }, function (r) {
                layer.close(idx);
                layer.msg(r.message || (r.code === 0 ? '已更新' : '更新失败'), {
                    icon: r.code === 0 ? 1 : 2, time: 3000
                });
                if (r.code === 0) {
                    setTimeout(function () { location.reload(); }, 1200);
                }
            }).fail(function () {
                layer.close(idx);
                layer.msg('刷新失败，请检查服务器网络', { icon: 2 });
            }).always(function () {
                $b.prop('disabled', false);
            });
        });
    });
});
</script>
</body>
</html>