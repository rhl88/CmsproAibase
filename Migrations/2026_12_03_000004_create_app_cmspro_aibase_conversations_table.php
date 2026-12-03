<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_conversations')) {
            return;
        }

        Schema::create('app_cmspro_aibase_conversations', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('title', 200)->default('')->comment('会话标题，首条用户消息摘要');
            $table->string('consumer', 100)->default('')->comment('所属应用标识');
            $table->string('scene', 100)->default('')->comment('业务场景标识');
            $table->string('biz_type', 50)->default('')->comment('业务对象类型，调用方自定义');
            $table->unsignedBigInteger('biz_id')->default(0)->comment('业务对象ID，调用方自定义');
            $table->unsignedBigInteger('user_id')->default(0)->comment('用户ID，0 表示系统或匿名');
            $table->unsignedBigInteger('model_id')->default(0)->comment('本会话使用的模型ID');
            $table->json('metadata')->nullable()->comment('会话元数据，调用方自由存取');
            $table->unsignedInteger('message_count')->default(0)->comment('消息条数');
            $table->unsignedInteger('total_tokens')->default(0)->comment('会话累计 token');
            $table->timestamp('last_message_time')->nullable()->comment('最后消息时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index(['consumer', 'biz_type', 'biz_id'], 'idx_aibase_conv_biz');
            $table->index(['user_id', 'update_time'], 'idx_aibase_conv_user');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_conversations` COMMENT 'AI基座会话表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_conversations');
    }
};