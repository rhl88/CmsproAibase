<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_messages')) {
            return;
        }

        Schema::create('app_cmspro_aibase_messages', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('conversation_id')->comment('会话ID，关联 app_cmspro_aibase_conversations');
            $table->string('role', 20)->default('user')->comment('角色：system/user/assistant/tool');
            $table->mediumText('content')->nullable()->comment('消息正文，工具调用消息可为空');
            $table->json('parts')->nullable()->comment('结构化消息片段，多模态与工具调用用，UI Message 协议');
            $table->json('tool_calls')->nullable()->comment('助手发起的工具调用列表');
            $table->string('tool_call_id', 100)->default('')->comment('工具结果消息对应的调用ID');
            $table->string('tool_name', 100)->default('')->comment('工具名称');
            $table->json('reasoning')->nullable()->comment('推理过程内容，部分模型返回 reasoning_content');
            $table->json('usage')->nullable()->comment('本条消息的 token 用量');
            $table->string('finish_reason', 30)->default('')->comment('结束原因：stop/length/tool_calls/content_filter');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-失败 1-正常 2-已取消');
            $table->string('error_message', 500)->default('')->comment('失败原因');
            $table->unsignedInteger('sort')->default(0)->comment('会话内顺序号，从 1 递增');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index(['conversation_id', 'sort'], 'idx_aibase_msg_conv');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_messages` COMMENT 'AI基座会话消息表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_messages');
    }
};