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
            font-size: 14px; font-weight: 600; color: #5f5f5f; padding: 4px 0 14px 0;
            border-bottom: 1px solid whitesmoke; margin-bottom: 18px;
        }
        .field-hint { color: #5f5f5f; font-size: 12px; line-height: 1.7; margin-top: 5px; }
        /* 字段说明：label 后问号图标，悬停展示 tips */
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .layui-form-label { white-space: nowrap; }
        /* 保存栏跟进内容流：不再用 fixed 悬浮，长页面滚到底即可保存，避免遮挡设置项 */
        /* UI 规范 5.2.5：独立设置页（整页滚动）底栏固定 52px 贴底，内容区留 70px */
        .bottom-bar {
            position: fixed; left: 0; right: 0; bottom: 0; height: 52px; z-index: 100;
            background: #fff; border-top: 1px solid #e6e6e6;
            line-height: 52px; padding-right: 20px; text-align: right;
        }
        .settings-wrap { padding-bottom: 70px; }
        .warn-note {
            background: rgba(255,184,0,.1); border: 1px solid rgba(255,184,0,.3); color: #5f5f5f;
            border-radius: 3px; padding: 11px 14px; font-size: 12px; line-height: 1.8; margin-top: 6px;
        }
            /* 远程目录更新进度 */
        .remote-progress { padding: 2px 0; }
        .remote-progress-head {
            display: flex; justify-content: space-between; align-items: baseline;
            margin-bottom: 8px; font-size: 13px; color: #5f5f5f;
        }
        .remote-progress-percent { color: #1E9FFF; font-weight: 600; font-variant-numeric: tabular-nums; }
        .remote-progress-bar {
            height: 8px; background: whitesmoke; border-radius: 4px; overflow: hidden;
        }
        .remote-progress-fill {
            height: 100%; background: #1E9FFF; border-radius: 4px;
            /* 只动 width 会触发重排，进度条这个场景每 500ms 一次、宽度仅 8px 高，
               实测无感知；改用 transform 反而要处理百分比换算，不值得 */
            transition: width 0.4s ease;
        }
        .remote-progress-detail {
            margin-top: 8px; font-size: 12px; color: #5f5f5f; line-height: 1.6;
        }

        /* API 服务：密钥行与地址行——输入框占满，按钮固定右侧不换行 */
        .api-key-row, .api-url-row { display: flex; align-items: center; gap: 8px; }
        .api-key-row > .layui-input, .api-url-row > .layui-input { flex: 1; min-width: 0; }
        .api-key-row .layui-btn, .api-url-row .layui-btn { margin: 0; flex-shrink: 0; white-space: nowrap; }

        .go-card { margin: 8px 0 18px; border: 1px solid rgba(30,159,255,.35); border-radius: 4px; }
        .go-card .layui-card-header {
            background: whitesmoke; font-size: 13px; font-weight: 600; color: #5f5f5f;
            border-bottom: 1px solid rgba(30,159,255,.35); height: 42px; line-height: 42px;
        }
        .go-card .layui-card-body { padding: 14px 15px 16px; }

        .status-online { color: #16B777; font-weight: 600; }
        .status-offline { color: #FF5722; font-weight: 600; }
    </style>
    @include('cmspro.aibase::Admin.partials.form-label')
    @include('cmspro.aibase::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container settings-wrap" style="padding:15px 15px 70px;">
    @php
        // 视图可能被直接渲染（视图冒烟测试、自定义入口），缺省时给安全默认值，
        // 避免「变量未定义」这类与业务无关的报错掩盖真正问题
        $localserviceInstalled = $localserviceInstalled ?? false;
        $localserviceRunning = $localserviceRunning ?? false;
        $goRelayUrl = $goRelayUrl ?? null;
        $goModelsUrl = $goModelsUrl ?? null;
        $phpRelayUrl = $phpRelayUrl ?? url('/api/aibase/v1');
        $apiKeySet = $apiKeySet ?? false;
    @endphp

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="settingsForm">

                <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                    <ul class="layui-tab-title">
                        <li class="layui-this"><i class="fa fa-power-off"></i> 基础设置</li>
                        <li><i class="fa fa-plug"></i> API 服务</li>
                        <li><i class="fa fa-clock-o"></i> 网络与重试</li>
                        <li><i class="fa fa-list-alt"></i> 日志</li>
                        <li><i class="fa fa-cloud-download"></i> 模型目录</li>
                    </ul>
                    <div class="layui-tab-content">

                    {{-- Tab 1：基础设置 --}}
                    <div class="layui-tab-item layui-show">

                <div class="layui-form-item">
                    <label class="layui-form-label">启用基座<i class="layui-icon layui-icon-tips field-tips" data-tips="关闭后所有应用的 AI 调用会立即返回「基座未启用」错误，已保存的供应商与模型配置不受影响"></i></label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="enabled" lay-skin="switch" lay-text="启用|停用" checked>
                    </div>
                </div>

                    </div>

                    {{-- Tab 2：API 服务（对外 OpenAI 兼容入口 + Go 通道） --}}
                    <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">API 服务</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="api_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="apiEnabledSwitch">
                        <div class="field-hint">
                            开启后对外提供 OpenAI 兼容接口，外部客户端（各类 AI 工具、其他系统）可直接使用本基座配置的供应商与密钥。
                            关闭时所有对外入口返回 404，不暴露服务存在。
                        </div>
                        <div class="warn-note">
                            <i class="fa fa-exclamation-triangle"></i>
                            开启前请配置下方「API 密钥」。留空表示不鉴权——任何能访问该地址的人都能消耗你的上游额度，
                            <b>仅限内网调试使用</b>。
                        </div>
                    </div>
                </div>

                {{-- API 服务专属配置：只在开启时展开 --}}
                <div id="apiServiceBox" style="display:none;">

                    <div class="layui-form-item">
                        <label class="layui-form-label">API 密钥</label>
                        <div class="layui-input-block">
                            <div class="api-key-row">
                                <input type="text" id="api_key" name="api_key" placeholder="客户端需带 Authorization: Bearer {密钥}"
                                       class="layui-input" autocomplete="off">
                                <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnGenApiKey"
                                        data-permission="cmspro.aibase.settings.manage">
                                    <i class="layui-icon layui-icon-refresh"></i> 生成
                                </button>
                                <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnClearApiKey"
                                        data-permission="cmspro.aibase.settings.manage">
                                    <i class="layui-icon layui-icon-delete"></i> 清空
                                </button>
                            </div>
                            <div class="field-hint" id="apiKeyHint">
                                密钥加密存储；客户端调用时携带 <code>Authorization: Bearer {API 密钥}</code>
                            </div>
                        </div>
                    </div>

                    {{-- 接入地址：PHP 直连与 Go 通道二选一 --}}
                    <div class="layui-form-item">
                        <label class="layui-form-label">PHP 地址</label>
                        <div class="layui-input-block">
                            <div class="api-url-row">
                                <input type="text" class="layui-input" readonly value="{{ $phpRelayUrl }}"
                                       style="background:whitesmoke;font-family:Consolas,monospace;font-size:12px;">
                                <button type="button" class="layui-btn layui-btn-normal layui-btn-sm btn-copy-url"
                                        data-url="{{ $phpRelayUrl }}">
                                    <i class="fa fa-clipboard"></i> 复制
                                </button>
                            </div>
                            <div class="field-hint">
                                Chat 端点：<code>{{ $phpRelayUrl }}/chat/completions</code>；
                                Models 端点：<code>{{ $phpRelayUrl }}/models</code>。
                                请求由 PHP 进程转发，长流式对话会占用一个 php-cgi worker
                            </div>
                        </div>
                    </div>

                    {{-- Go 通道接入（依赖本地服务应用） --}}
                    <div class="layui-card go-card">
                        <div class="layui-card-header">
                            <i class="fa fa-exchange"></i> Go 通道接入（本地服务 AI 透传扩展）
                        </div>
                        <div class="layui-card-body">
                            @if(!$localserviceInstalled)
                            <div class="field-hint" style="margin:0 0 10px;">
                                Go 通道依赖「本地服务」应用（<code>cmspro.localservice</code>），当前未安装或未启用。
                                安装并启动该服务后，SSE 流将由 Go 进程承接，不再占用 php-cgi worker。
                            </div>
                            <a href="{{ route('admin.app.market') }}" target="_blank" class="layui-btn layui-btn-normal layui-btn-sm">
                                <i class="fa fa-cloud-download"></i> 前往应用市场安装
                            </a>
                            @else
                            <div class="field-hint" style="margin:0 0 10px;">
                                服务运行状态：
                                @if($localserviceRunning)
                                <span class="status-online"><i class="fa fa-check-circle"></i> 在线</span>
                                @else
                                <span class="status-offline"><i class="fa fa-times-circle"></i> 离线</span>
                                —— 请到「本地服务」应用内启动服务，否则 Go 通道不可用
                                @endif
                            </div>

                            <div class="layui-form-item" style="margin-bottom:10px;">
                                <label class="layui-form-label">GO 地址</label>
                                <div class="layui-input-block">
                                    <div class="api-url-row">
                                        <input type="text" class="layui-input" readonly value="{{ $goRelayUrl }}"
                                               style="background:whitesmoke;font-family:Consolas,monospace;font-size:12px;">
                                        <button type="button" class="layui-btn layui-btn-normal layui-btn-sm btn-copy-url"
                                                data-url="{{ $goRelayUrl }}">
                                            <i class="fa fa-clipboard"></i> 复制
                                        </button>
                                    </div>
                                    <div class="field-hint">
                                        Models 端点：<code>{{ $goModelsUrl }}</code>。
                                        将客户端的代理地址替换为该端点即可走 Go 通道，鉴权密钥与 PHP 通道相同
                                    </div>
                                </div>
                            </div>
                            @endif

                            <div class="field-hint" style="margin:0;">
                                <b>两条通道的差别</b>：PHP 通道由本站进程直接转发，部署简单；
                                Go 通道由本地服务（127.0.0.1:9501）的 goroutine 承接 SSE，
                                高并发长对话时不会占满 php-cgi worker。两者的账号调度、
                                模型解析与调用日志逻辑完全一致（决策都在 PHP 侧完成）。
                            </div>
                        </div>
                    </div>

                </div>

                    </div>

                    {{-- Tab 3：网络与重试 --}}
                    <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">连接超时<i class="layui-icon layui-icon-tips field-tips" data-tips="建立连接的超时时间，范围 3~120 秒"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="connect_timeout" min="3" max="120" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">请求超时<i class="layui-icon layui-icon-tips field-tips" data-tips="单次上游请求的超时时间，范围 5~600 秒；生成长文本时建议 120 以上"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="request_timeout" min="5" max="600" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">秒</div>
                </div>

                <div class="layui-form-item">
                    <label class="layui-form-label">失败重试<i class="layui-icon layui-icon-tips field-tips" data-tips="范围 0~5 次，仅对超时、5xx、限流等可重试错误生效"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="max_retries" min="0" max="5" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">次</div>
                </div>

                    </div>

                    {{-- Tab 3：日志 --}}
                    <div class="layui-tab-item">

                <div class="layui-form-item">
                    <label class="layui-form-label">保留天数<i class="layui-icon layui-icon-tips field-tips" data-tips="调用日志与用量记录保留天数，0 表示永久保留；每日 03:20 自动清理"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="log_retention_days" min="0" max="3650" class="layui-input">
                    </div>
                    <div class="layui-form-mid layui-word-aux">天</div>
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
                    <label class="layui-form-label">美元汇率<i class="layui-icon layui-icon-tips field-tips" data-tips="models.dev 报价为美元 / 百万 token，此处填写换算为元 / 千 token 时使用的汇率"></i></label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="number" name="catalog_usd_rate" step="0.01" min="1" max="20" class="layui-input">
                    </div>
                </div>

                    </div>
                    </div>
                </div>

                <div class="bottom-bar">
                    <span style="float:left;font-size:12px;color:#5f5f5f;">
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
layui.use(['form', 'layer', 'jquery', 'util'], function () {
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

    var API = '/admin/cmspro/aibase/api/settings';

    /**
     * API 服务开关联动
     *
     * 关闭时把整块配置收起：地址与密钥只在开启后才有意义，
     * 常驻展示会让「这个页面怎么一堆用不上的东西」。
     */
    function syncApiServiceUI(enabled) {
        $('#apiServiceBox').toggle(!!enabled);
    }

    form.on('switch(apiEnabledSwitch)', function (obj) {
        syncApiServiceUI(obj.elem.checked);
    });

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

        var apiEnabled = d.api_enabled === '1';
        $('input[name="api_enabled"]').prop('checked', apiEnabled);
        syncApiServiceUI(apiEnabled);

        // 密钥按规范明文回显，管理员可直接核对与复制完整值；
        // 保存时留空表示「不修改」，清空需点右侧「清空」按钮
        $('#api_key').val(d.api_key || '');
        $('#apiKeyHint').html(d.api_key_set
            ? '已配置密钥，留空保存则不修改；修改后请同步更新客户端配置'
            : '尚未配置密钥，当前<b style="color:#ff5722;">不做鉴权</b>，仅限内网调试使用');

        // 页面级按钮按权限隐藏（后端仍有校验，这里只减少误点）
        $('[data-permission]').each(function () {
            if (!window.hasPermission($(this).data('permission'))) {
                $(this).hide();
            }
        });

        form.render();
    });

    // 生成随机密钥：sk- 前缀便于与上游密钥区分，32 位随机足够
    $('#btnGenApiKey').on('click', function () {
        var chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        var out = 'sk-aibase-';
        var buf = new Uint8Array(32);

        (window.crypto || window.msCrypto).getRandomValues(buf);

        for (var i = 0; i < buf.length; i++) {
            out += chars[buf[i] % chars.length];
        }

        $('#api_key').val(out).removeData('masked').focus();
        $('#apiKeyHint').html('已生成新密钥，<b>点击底部「保存设置」后生效</b>；请立即复制给客户端');
    });

    // 清空密钥：单独接口，避免「保存空值 = 不修改」的约定把误清空吞掉
    $('#btnClearApiKey').on('click', function () {
        layer.confirm(
            '清空后对外接口将<b>不做任何鉴权</b>，任何能访问该地址的人都能消耗上游额度。确定清空？',
            { icon: 3, title: '确认清空 API 密钥' },
            function (index) {
                layer.close(index);

                $.ajax({
                    url: API + '/api-key',
                    type: 'DELETE',
                    success: function (r) {
                        if (r.code === 0) {
                            $('#api_key').val('').removeData('masked');
                            $('#apiKeyHint').html('尚未配置密钥，当前<b style="color:#FF5722;">不做鉴权</b>，仅限内网调试使用');
                            layer.msg('已清空', { icon: 1, time: 1200 });
                        } else {
                            layer.msg(r.message || '清空失败', { icon: 2 });
                        }
                    }
                });
            }
        );
    });

    // 复制接入地址
    $(document).on('click', '.btn-copy-url', function () {
        var $btn = $(this);
        var url = $btn.data('url');

        function done() {
            var old = $btn.html();
            $btn.html('<i class="fa fa-check"></i> 已复制');
            setTimeout(function () { $btn.html(old); }, 1500);
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(done).catch(fallback);
        } else {
            fallback();
        }

        // 非 HTTPS（内网 http 部署很常见）时 navigator.clipboard 不可用，
        // 退回 textarea + execCommand，这是唯一还能用的方案
        function fallback() {
            var $tmp = $('<textarea style="position:fixed;left:-9999px;">').val(url).appendTo('body');
            $tmp[0].select();

            try {
                document.execCommand('copy');
                done();
            } catch (e) {
                layer.msg('复制失败，请手动选中地址复制', { icon: 2 });
            }

            $tmp.remove();
        }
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
            log_retention_days: parseInt(data.field.log_retention_days, 10) || 0,
            api_enabled: data.field.api_enabled ? 1 : 0
        };

        // 密钥只在真的改了才提交：回显的是脱敏值，原样提交会被后端忽略，
        // 但显式不提交更清晰，也避免误判
        var apiKey = $.trim($('#api_key').val() || '');
        if (apiKey !== '' && !$('#api_key').data('masked')) {
            payload.api_key = apiKey;
        }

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
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            title: '日志清理说明',
            area: ['560px', 'auto'],
            content:
                '<div style="padding:20px;font-size:13px;line-height:2;color:#5f5f5f;">' +
                '<p>系统每日 03:20 自动清理超过保留天数的调用日志。</p>' +
                '<p style="margin-top:10px;">也可手动执行命令立即清理：</p>' +
                '<pre style="background:whitesmoke;padding:12px;border-radius:3px;margin-top:8px;font-size:12px;overflow-x:auto;">php artisan cmspro:aibase-prune-logs</pre>' +
                '<p style="margin-top:10px;color:#5f5f5f;font-size:12px;">指定天数：</p>' +
                '<pre style="background:whitesmoke;padding:12px;border-radius:3px;margin-top:4px;font-size:12px;overflow-x:auto;">php artisan cmspro:aibase-prune-logs --days=7</pre>' +
                '<p style="margin-top:14px;color:#FF5722;font-size:12px;">' +
                '<i class="fa fa-exclamation-triangle"></i> 清理不可恢复。用量统计依赖日志表，清理后对应时段数据也会消失。' +
                '</p>' +
                '</div>'
        });
    });

    // ── 远程目录：状态展示 + 带进度的更新 ──
    //
    // 更新是一次 6.5MB 下载 + 解析，同步接口要跑十几秒到一分钟。没有进度时
    // 管理员只看到按钮转圈，无法判断是在下载、解析还是已经卡死。
    //
    // 实现上「同步 refresh + 并发轮询 progress」：PHP-FPM 没有后台执行能力，
    // 队列/常驻进程都要额外基础设施。前端一个请求等结果，另一个每 500ms 读进度，
    // 各占一个 worker。轮询失败时自动退化为只等结果，不影响更新本身。
    var REMOTE_API = '/admin/cmspro/aibase/api/models/remote-catalog';
    var progressTimer = null;

    function loadRemoteStatus() {
        $.get(REMOTE_API, function (res) {
            if (res.code !== 0 || !res.data) return;

            var s = res.data;
            var html = '';

            if (!s.enabled) {
                html = '<span style="color:#5f5f5f;">未启用，当前仅使用内置目录（' + s.builtin_size + ' 条）</span>';
            } else if (s.loaded) {
                html = '<span style="color:#16B777;">已加载 ' + (s.providers || 0) + ' 家供应商 / ' +
                    (s.models || 0) + ' 个模型</span>' +
                    '<span style="color:#5f5f5f;">（' + (s.fetched_at || '未知') + ' 更新，' + (s.size_kb || 0) + ' KB）</span>';
            } else if (s.stale) {
                // 缓存丢失但快照还在：数据没解析，按供应商查模型是查不到的，
                // 不能显示成「已加载 0 家」——那会让人以为目录本身就是空的
                html = '<span style="color:#ffb800;">快照存在（' + (s.snapshot_kb || 0) + ' KB）但索引已失效，需要重新解析</span>';
            } else if (s.snapshot_exists) {
                html = '<span style="color:#ffb800;">已启用，本地有快照（' + s.snapshot_kb + ' KB）但尚未加载</span>';
            } else {
                html = '<span style="color:#ffb800;">已启用但尚未下载</span>';
            }

            if (s.enabled) {
                var actionText = s.loaded ? '手动更新' : '立即加载';
                html += '<a href="#" id="linkLoadRemote" style="color:#1E9FFF;margin-left:8px;">' + actionText + '</a>';
            }

            $('#remoteStatus').html(html);

            $(document).off('click', '#linkLoadRemote').on('click', '#linkLoadRemote', function (e) {
                e.preventDefault();
                startRemoteUpdate();
            });
        });
    }

    /**
     * 进度条 HTML
     */
    function buildProgressHtml(p) {
        var percent = Math.max(0, Math.min(100, parseInt(p.percent, 10) || 0));
        var stageLabel = p.stage_label || '处理中';
        var msg = p.message || '';

        var detail = '';
        if (p.total > 0 && p.downloaded > 0) {
            detail = '<span style="color:#5f5f5f;">' + msg + '</span>';
        } else if (msg && msg !== stageLabel) {
            detail = '<span style="color:#5f5f5f;">' + layui.util.escape(msg) + '</span>';
        }

        return '<div class="remote-progress">' +
            '  <div class="remote-progress-head">' +
            '    <span class="remote-progress-stage">' + layui.util.escape(stageLabel) + '</span>' +
            '    <span class="remote-progress-percent">' + percent + '%</span>' +
            '  </div>' +
            '  <div class="remote-progress-bar"><div class="remote-progress-fill" style="width:' + percent + '%;"></div></div>' +
            (detail ? '  <div class="remote-progress-detail">' + detail + '</div>' : '') +
            '</div>';
    }

    /**
     * 启动更新并轮询进度
     */
    function startRemoteUpdate() {
        var idx = layer.open({
            type: 1,
            title: '更新远程模型目录',
            area: ['460px', 'auto'],
            shade: [0.3, '#000'],
            shadeClose: false,
            closeBtn: 0,
            content: '<div style="padding:18px 20px;" id="remoteProgressBox">' +
                buildProgressHtml({ percent: 0, stage_label: '准备中', message: '' }) +
                '</div>',
        });

        var $box = $('#remoteProgressBox');
        var finished = false;

        // 轮询：每 500ms 拉一次进度
        function poll() {
            if (finished) return;

            $.get(REMOTE_API, { action: 'progress' }, function (res) {
                if (finished) return;

                var p = (res.data && res.data.progress) || null;
                if (!p) return;

                $box.html(buildProgressHtml(p));

                if (p.status === 'error') {
                    finish(false, p.error || p.message || '更新失败');
                }
            }).fail(function () {
                // 轮询失败不打断更新，下一次继续
            });
        }

        progressTimer = setInterval(poll, 500);
        poll();

        function finish(ok, message) {
            if (finished) return;
            finished = true;

            if (progressTimer) {
                clearInterval(progressTimer);
                progressTimer = null;
            }

            layer.close(idx);

            if (ok) {
                layer.msg(message || '更新完成', { icon: 1, time: 1500 }, function () {
                    location.reload();
                });
            } else {
                layer.alert(message || '更新失败', { icon: 2, title: '更新失败' }, function () {
                    loadRemoteStatus();
                });
            }
        }

        $.get(REMOTE_API, { action: 'refresh' }, function (r) {
            finish(r.code === 0, r.message);
        }).fail(function (xhr) {
            var msg = '更新失败';

            if (xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            }

            finish(false, msg);
        });
    }

    loadRemoteStatus();
});
</script>
</body>
</html>