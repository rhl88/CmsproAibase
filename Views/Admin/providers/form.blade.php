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
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; }
        *, *::before, *::after { box-sizing: border-box; }
        /* 标签宽度：layui 默认 80px（内容区仅 50px）放不下 4 个汉字（约 56px），
           表现为标签折行或文字压到输入框。放宽到 100px 并同步 input-block 左边距。
           只加 nowrap 不调宽度会把文字挤成溢出，同样是坏的。 */
        .layui-form-label { width: 100px; white-space: nowrap; }
        .layui-input-block { margin-left: 130px; }
        .layui-form { height: 100%; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; }
        .bottom .button-container button { margin-left: 10px; }
        .preset-list { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
        .preset-item {
            font-size: 12px; padding: 3px 9px; border: 1px solid #e2e2e2; border-radius: 3px;
            cursor: pointer; color: #555; background: #fafafa;
        }
        .preset-item:hover { border-color: #1E9FFF; color: #1E9FFF; background: #f0f8ff; }
        .field-hint { color: #999; font-size: 12px; line-height: 1.6; margin-top: 4px; }
        .section-title {
            font-size: 14px; font-weight: 600; color: #333; padding: 4px 0 12px 0;
            border-bottom: 1px solid #f0f0f0; margin-bottom: 16px;
        }
        .header-row { margin-bottom: 8px; }
        .header-row input { margin-bottom: 4px; }
    </style>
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
                    <label class="layui-form-label">名称</label>
                    <div class="layui-input-block">
                        <input type="text" id="name" name="name" lay-verify="required" placeholder="如：DeepSeek 官方" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">常用预设</label>
                    <div class="layui-input-block">
                        <div class="preset-list">
                            @foreach($presets as $preset)
                                <span class="preset-item"
                                      data-name="{{ $preset['name'] }}"
                                      data-driver="{{ $preset['driver'] }}"
                                      data-url="{{ $preset['base_url'] }}">{{ $preset['name'] }}</span>
                            @endforeach
                        </div>
                        <div class="field-hint">点击预设可自动填入名称、协议与接口地址，再补上密钥即可</div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">协议驱动</label>
                    <div class="layui-input-block">
                        <select id="driver" name="driver" lay-verify="required" lay-filter="driverSelect">
                            @foreach($drivers as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="field-hint">
                            绝大多数供应商（DeepSeek、Kimi、硅基流动、百炼、豆包、智谱、各类中转站）选「OpenAI 兼容」即可
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">接口地址</label>
                    <div class="layui-input-block">
                        <input type="text" id="base_url" name="base_url" lay-verify="required" placeholder="https://api.deepseek.com/v1" class="layui-input" autocomplete="off">
                        <div class="field-hint">填到版本号为止，例如 <code>https://api.deepseek.com/v1</code>，不要带 <code>/chat/completions</code></div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">密钥</label>
                    <div class="layui-input-block">
                        <input type="text" id="api_key" name="api_key" placeholder="留空表示不修改" class="layui-input" autocomplete="off">
                        <div class="field-hint" id="keyHint">密钥将加密存储，读取时自动解密；Ollama 本地模型可留空</div>
                    </div>
                </div>

                        </div>
                        <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">发现路径</label>
                    <div class="layui-input-block">
                        <input type="text" id="models_endpoint" name="models_endpoint" placeholder="留空使用协议默认值" class="layui-input" autocomplete="off">
                        <div class="field-hint">默认：OpenAI 兼容为 <code>/models</code>，Ollama 为 <code>/api/tags</code></div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">连接超时</label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="connect_timeout" name="connect_timeout" value="15" min="3" max="120" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">请求超时</label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="request_timeout" name="request_timeout" value="120" min="5" max="600" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒，生成长文本时建议 120 以上</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">附加请求头</label>
                    <div class="layui-input-block">
                        <div id="headersBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addHeader">
                            <i class="layui-icon layui-icon-add-1"></i> 添加请求头
                        </button>
                        <div class="field-hint">
                            部分中转站要求额外头，如 OpenRouter 的 <code>HTTP-Referer</code>。这里配置会覆盖默认鉴权头
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">参数名映射</label>
                    <div class="layui-input-block">
                        <div id="paramMapBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addParamMap">
                            <i class="layui-icon layui-icon-add-1"></i> 添加映射
                        </button>
                        <div class="field-hint">
                            本供应商下所有模型共用。左侧填基座标准参数名（如 <code>max_tokens</code>），
                            右侧填上游真实字段名（如 <code>max_new_tokens</code>）。模型级映射优先级更高
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">默认参数</label>
                    <div class="layui-input-block">
                        <div id="defaultParamsBox"></div>
                        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="addDefaultParam">
                            <i class="layui-icon layui-icon-add-1"></i> 添加参数
                        </button>
                        <div class="field-hint">
                            本供应商下所有模型的默认参数，会被模型配置覆盖。值支持数字、true/false、字符串
                        </div>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">状态</label>
                    <div class="layui-input-block">
                        <input type="checkbox" id="status" name="status" lay-skin="switch" lay-text="启用|禁用" checked>
                    </div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">排序</label>
                    <div class="layui-input-inline" style="width:140px;">
                        <input type="number" id="sort" name="sort" value="0" min="0" max="9999" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">越小越靠前</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">备注</label>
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
            if (d.api_key_set) {
                // 回填完整密钥，便于核对与复制；清空提交则保持原值不变
                $('#api_key').val(d.api_key || '');
                $('#keyHint').html('已配置密钥，可直接查看与复制；清空保存则不修改');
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