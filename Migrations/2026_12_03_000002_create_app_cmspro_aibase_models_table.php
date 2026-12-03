<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_models')) {
            return;
        }

        Schema::create('app_cmspro_aibase_models', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('provider_id')->comment('所属供应商ID，关联 app_cmspro_aibase_providers');
            $table->string('model_key', 150)->comment('供应商侧模型标识，如 deepseek-chat');
            $table->string('name', 100)->comment('模型显示名称，如「DeepSeek 对话」');
            $table->string('type', 20)->default('language')->comment('模型类型：language-语言 embedding-向量 rerank-重排 image-图像');
            $table->string('capability', 20)->default('chat')->comment('能力细分：chat-对话 completion-补全 vision-视觉 reasoning-推理');
            $table->json('abilities')->nullable()->comment('能力标记：{"stream":true,"tools":true,"json":true,"vision":false,"reasoning":false}');
            $table->json('params')->nullable()->comment('默认参数：temperature/max_tokens/top_p 及自定义透传参数');
            $table->json('param_map')->nullable()->comment('参数名映射，用于非标准字段改名，如 {"max_tokens":"max_completion_tokens"}');
            $table->unsignedInteger('context_window')->default(0)->comment('上下文窗口 token 数，0 表示未知');
            $table->unsignedInteger('max_output')->default(0)->comment('单次最大输出 token 数，0 表示未知');
            $table->unsignedSmallInteger('dimensions')->default(0)->comment('向量维度，仅 embedding 类型有效，0 表示未知');
            $table->json('pricing')->nullable()->comment('计价：{"input":0.001,"output":0.002,"unit":"1k"}，用于费用估算');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->integer('sort')->default(0)->comment('排序值，越小越靠前');
            $table->string('remark', 500)->nullable()->comment('备注');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index(['provider_id', 'status'], 'idx_aibase_model_provider');
            $table->index(['type', 'status'], 'idx_aibase_model_type');
            $table->unique(['provider_id', 'model_key', 'type'], 'uniq_aibase_model_provider_key_type');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_models` COMMENT 'AI基座模型表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_models');
    }
};