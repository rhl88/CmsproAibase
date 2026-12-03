<?php

/*
|--------------------------------------------------------------------------
| AI 基座默认配置（数据库 config_items 无记录时的兜底值）
|--------------------------------------------------------------------------
| 配置项读取统一走 SettingService（code 前缀 app_cmspro_aibase_），
| 本文件仅提供 mergeConfigFrom 的兜底默认值，不作为运行时真值来源。
*/

return [
    // 基座总开关
    'enabled' => 1,

    // 网络超时与重试
    'request_timeout' => 120,
    'connect_timeout' => 15,
    'max_retries' => 2,

    // 日志
    'log_retention_days' => 30,
    'record_payload' => 0,

    // 默认模型（对应 app_cmspro_aibase_models.id，0 表示未设置）
    'default_language_model_id' => 0,
    'default_embedding_model_id' => 0,
    'default_rerank_model_id' => 0,
    'default_image_model_id' => 0,
];