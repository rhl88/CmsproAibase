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
| 后台页面路由
|--------------------------------------------------------------------------
| 统一前缀 admin/cmspro/aibase，中间件由 ServiceProvider 统一挂载。
*/

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard', [DashboardController::class, 'index']);

// 供应商
Route::get('/providers', [ProviderController::class, 'index'])->name('providers');
Route::get('/providers/form', [ProviderController::class, 'form'])->name('providers.form');

// 供应商多 KEY（弹窗页）
Route::get('/provider-keys', [ProviderKeyController::class, 'index'])->name('provider_keys');
Route::get('/provider-keys/form', [ProviderKeyController::class, 'form'])->name('provider_keys.form');

// 多 KEY 调度策略（弹窗页）
Route::get('/policies', [PolicyController::class, 'index'])->name('policies');

// 模型
Route::get('/models', [ModelController::class, 'index'])->name('models');
Route::get('/models/form', [ModelController::class, 'form'])->name('models.form');

// 默认模型
Route::get('/defaults', [SettingController::class, 'defaults'])->name('defaults');

// 测试工作台
Route::get('/workbench', [WorkbenchController::class, 'index'])->name('workbench');

// 决策工作台
Route::get('/workbench/decision', [WorkbenchController::class, 'decision'])->name('workbench.decision');

// 用量统计
Route::get('/usage', [UsageController::class, 'index'])->name('usage');

// 调用日志
Route::get('/logs', [UsageController::class, 'logs'])->name('logs');

// 接口测试（六类模型测试加强版）
Route::get('/api-test', [ApiTestController::class, 'index'])->name('api_test');

// 设置
Route::get('/settings', [SettingController::class, 'index'])->name('settings');

// CMSPRO 官方登录回跳与结果页（OAuth：固定路径，官网侧按站点点位回跳）
Route::get('/official/callback', [OfficialController::class, 'callback'])->name('official.callback');
Route::get('/official/done', [OfficialController::class, 'done'])->name('official.done');