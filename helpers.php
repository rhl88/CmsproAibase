<?php

/*
|--------------------------------------------------------------------------
| AI 基座辅助函数
|--------------------------------------------------------------------------
| 供其他应用以函数式方式快速调用，无需 use 类：
|
|   cmspro_ai()->chat('写一段简介');
|   if (cmspro_ai_available()) { ... }
|
| 所有函数均做 function_exists 保护，重复加载不会致命错误。
*/

use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Support\Ai;

if (! function_exists('cmspro_ai')) {
    /**
     * 获取 AI 门面实例
     *
     * @param string $consumer 调用方 app_id，用于用量归因（可选）
     * @param string $scene    业务场景标识（可选）
     */
    function cmspro_ai(string $consumer = '', string $scene = ''): Ai
    {
        return $consumer === '' ? new Ai() : Ai::for($consumer, $scene);
    }
}

if (! function_exists('cmspro_ai_available')) {
    /**
     * AI 基座当前是否可用
     */
    function cmspro_ai_available(string $type = 'language'): bool
    {
        return Ai::available($type);
    }
}

if (! function_exists('cmspro_ai_reason')) {
    /**
     * AI 基座不可用原因（用于界面提示）
     */
    function cmspro_ai_reason(): string
    {
        return Ai::reason();
    }
}

if (! function_exists('cmspro_ai_manager')) {
    /**
     * 底层 AI 管理器（需要管理类能力时使用）
     */
    function cmspro_ai_manager(): AiManager
    {
        return app(AiManager::class);
    }
}