<?php

use App\Apps\CmsproAibase\Controllers\Admin\ApiTestController;
use App\Apps\CmsproAibase\Controllers\Admin\DashboardController;
use App\Apps\CmsproAibase\Controllers\Admin\ModelController;
use App\Apps\CmsproAibase\Controllers\Admin\OfficialController;
use App\Apps\CmsproAibase\Controllers\Admin\PolicyController;
use App\Apps\CmsproAibase\Controllers\Admin\ProviderController;
use App\Apps\CmsproAibase\Controllers\Admin\ProviderKeyController;
use App\Apps\CmsproAibase\Controllers\Admin\SettingController;
use App\Apps\CmsproAibase\Controllers\Admin\UsageController;
use App\Apps\CmsproAibase\Controllers\Admin\WorkbenchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 后台 JSON 接口
|--------------------------------------------------------------------------
| 与页面路由同前缀（admin/cmspro/aibase），但只返回 JSON。
| 每条路由显式命名，避免同组路由重名（路由名重复会让 URL 生成与
| 日志排查指向错误接口）。完整名字形如 cmspro.aibase.api.providers.list。
*/

Route::prefix('api')->group(function () {
    // 概览
    Route::get('stats', [DashboardController::class, 'stats'])->name('stats');

    // 供应商
    Route::prefix('providers')->name('providers.')->controller(ProviderController::class)->group(function () {
        Route::get('/', 'list')->name('list');
        Route::get('{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->name('update');
        Route::delete('{id}', 'destroy')->name('destroy');
        Route::put('{id}/status', 'updateStatus')->name('status');
        Route::post('{id}/test', 'test')->name('test');
        Route::get('{id}/discover', 'discover')->name('discover');
        Route::post('{id}/import', 'importModels')->name('import');
    });

    // 供应商多 KEY
    Route::prefix('provider-keys')->name('provider_keys.')->controller(ProviderKeyController::class)->group(function () {
        Route::get('/', 'list')->name('list');
        // 批量导入密钥（TXT：每行「名称,Key」，兼容 CmsproKylinidproxy 导出KEY的文件）
        Route::post('import', 'importKeys')->name('import');
        Route::get('{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->name('update');
        Route::delete('{id}', 'destroy')->name('destroy');
        Route::put('{id}/status', 'updateStatus')->name('status');
        Route::put('{id}/reset-cooldown', 'resetCooldown')->name('reset_cooldown');
    });

    // 多 KEY 调度策略
    Route::prefix('policies')->name('policies.')->controller(PolicyController::class)->group(function () {
        Route::get('/', 'list')->name('list');
        Route::get('options', 'options')->name('options');
        Route::get('{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->name('update');
        Route::delete('{id}', 'destroy')->name('destroy');
        Route::put('{id}/status', 'updateStatus')->name('status');
    });

    // 模型
    Route::prefix('models')->name('models.')->controller(ModelController::class)->group(function () {
        Route::get('/', 'list')->name('list');
        Route::get('options', 'options')->name('options');
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('remote-catalog', 'remoteCatalog')->name('remote_catalog');
        // 模型列表操作列的测试（语言=SSE 流式对话，其余类型按能力各自成像/算向量/重排）
        Route::post('test-chat', 'testChat')->name('test_chat');
        Route::post('test-embed', 'testEmbed')->name('test_embed');
        Route::post('test-rerank', 'testRerank')->name('test_rerank');
        Route::post('test-image', 'testImage')->name('test_image');
        Route::post('test-video', 'testVideo')->name('test_video');
        Route::post('test-audio', 'testAudio')->name('test_audio');
        // 批量删除：放在 {id} 系列之前，避免被单条路由抢占
        Route::post('batch-delete', 'batchDestroy')->name('batch_destroy');
        Route::get('{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->name('update');
        Route::delete('{id}', 'destroy')->name('destroy');
        Route::put('{id}/status', 'updateStatus')->name('status');
    });

    // CMSPRO 官方模型对接（TokenPlan 官网 / AI 网关）
    // 模型管理页「从 CMSPRO 获取模型」按钮：取登录态与套餐模型、发起登录授权、同步模型
    Route::prefix('official')->name('official.')->controller(OfficialController::class)->group(function () {
        Route::get('status', 'status')->name('status');
        Route::get('connect-url', 'connectUrl')->name('connect_url');
        Route::post('base', 'saveBase')->name('base');
        Route::post('disconnect', 'disconnect')->name('disconnect');
        Route::post('sync', 'sync')->name('sync');
    });

    // 设置与默认模型
    Route::prefix('settings')->name('settings.')->controller(SettingController::class)->group(function () {
        Route::get('/', 'getSettings')->name('get');
        Route::put('/', 'update')->name('update');
        Route::get('defaults', 'getDefaults')->name('defaults.get');
        Route::put('defaults', 'updateDefaults')->name('defaults.update');
        // 清空对外 API 密钥：留空保存约定为「不修改」，清空需独立动作
        Route::delete('api-key', 'clearApiKey')->name('api_key.clear');
    });

    // 测试工作台
    Route::prefix('workbench')->name('workbench.')->controller(WorkbenchController::class)->group(function () {
        Route::post('chat', 'chat')->name('chat');
        Route::post('stream', 'streamChat')->name('stream');
        Route::post('json', 'json')->name('json');
        Route::post('embed', 'embed')->name('embed');
        Route::post('rerank', 'rerank')->name('rerank');
        Route::post('image', 'image')->name('image');
        Route::post('video', 'video')->name('video');
        Route::post('audio', 'audio')->name('audio');
        Route::post('rag', 'ragAsk')->name('rag');
        Route::post('decision', 'decisionRun')->name('decision');
    });

    // 接口测试代理：对接任意 OpenAI 兼容上游（含本基座对外接口），
    // 解决浏览器直连上游的 CORS / 混合内容限制；上游地址与密钥由
    // 管理员在页面填写，服务端 Guzzle 转发并透传上游响应
    Route::prefix('api-test')->name('api_test.')->controller(ApiTestController::class)->group(function () {
        Route::post('chat', 'chat')->name('chat');
        Route::post('embed', 'embed')->name('embed');
        Route::post('rerank', 'rerank')->name('rerank');
        Route::post('image', 'image')->name('image');
        Route::post('audio', 'audio')->name('audio');
        Route::post('video', 'video')->name('video');
        Route::post('models', 'proxyModels')->name('models');
    });

    // 用量与日志
    Route::prefix('usage')->name('usage.')->controller(UsageController::class)->group(function () {
        Route::get('summary', 'summary')->name('summary');
        Route::get('trend', 'trend')->name('trend');
        Route::get('breakdown', 'breakdown')->name('breakdown');
        Route::get('consumers', 'consumers')->name('consumers');
        Route::get('logs', 'logList')->name('logs');
        // 必须先于 logs/{id} 注册：否则 "artifact" 会被当作日志 ID 捕获
        Route::get('logs/artifact', 'logArtifact')->name('logs.artifact');
        Route::post('logs/{id}/collect', 'logCollect')->name('logs.collect');
        Route::get('logs/{id}', 'logDetail')->name('logs.detail');
    });
});