<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_providers')) {
            return;
        }

        Schema::create('app_cmspro_aibase_providers', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('供应商名称，如「DeepSeek 官方」');
            $table->string('driver', 50)->comment('适配器驱动标识，如 openai/anthropic/gemini/ollama');
            $table->string('base_url', 500)->comment('API 基础地址，不含末尾斜杠');
            $table->text('api_key')->nullable()->comment('API 密钥，Crypt 加密存储');
            $table->json('headers')->nullable()->comment('附加请求头，键值对，用于中转站自定义认证');
            $table->json('options')->nullable()->comment('扩展选项，如 openrouter 的 referer/title、organization');
            $table->string('models_endpoint', 200)->nullable()->comment('模型发现接口路径，留空则用驱动默认值');
            $table->unsignedSmallInteger('connect_timeout')->default(15)->comment('连接超时秒');
            $table->unsignedSmallInteger('request_timeout')->default(120)->comment('请求超时秒');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->integer('sort')->default(0)->comment('排序值，越小越靠前');
            $table->string('remark', 500)->nullable()->comment('备注');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('status', 'idx_aibase_provider_status');
            $table->index('driver', 'idx_aibase_provider_driver');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_providers` COMMENT 'AI基座供应商表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_providers');
    }
};