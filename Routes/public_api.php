<?php

use App\Apps\CmsproAibase\Controllers\Api\InternalController;
use App\Apps\CmsproAibase\Controllers\Api\OpenAIApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 对外 API（OpenAI 兼容）
|--------------------------------------------------------------------------
| 与后台路由不同，这组路由不挂 auth:admin：客户端带的是全局 API 密钥，
| 由控制器自行校验（OpenAIApiService::authenticate）。
|
| 是否可用由设置页「API 服务」开关控制：关闭时统一返回 404，
| 不暴露应用是否安装。
|
| 只做 OpenAI Chat Completions 一种入站协议：基座内部统一请求形状本就是
| OpenAI，其他协议在驱动层已翻译，再引入第二套入站协议只会让排查路径翻倍。
*/

Route::prefix('api/aibase/v1')->group(function () {
    Route::get('models', [OpenAIApiController::class, 'models']);
    Route::post('chat/completions', [OpenAIApiController::class, 'chatCompletions']);
});

/*
|--------------------------------------------------------------------------
| Go 通道内部接口
|--------------------------------------------------------------------------
| 仅供本机「本地服务」应用的 Go AI 透传处理器调用（127.0.0.1:9501 发起）：
| - dispatch      Go 转发前询问上游地址/凭证/改写后的请求体
| - log-callback  流结束后回写用量
|
| 鉴权委托给决策接口：客户端 Authorization 由 Go 原样带过来，
| 由 OpenAIApiService::authenticate 按全局 API 密钥校验。
*/
Route::prefix('api/aibase/internal')->group(function () {
    Route::post('dispatch', [InternalController::class, 'dispatch']);
    Route::post('log-callback', [InternalController::class, 'logCallback']);
});