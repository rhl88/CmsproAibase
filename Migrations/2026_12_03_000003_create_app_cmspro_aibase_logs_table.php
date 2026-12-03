<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_logs')) {
            return;
        }

        Schema::create('app_cmspro_aibase_logs', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('request_id', 40)->comment('请求唯一标识，同一次调用的多步共用');
            $table->string('consumer', 100)->default('')->comment('调用方标识，应用 app_id 或自定义来源');
            $table->string('scene', 100)->default('')->comment('业务场景标识，调用方自定义，如 article.summary');
            $table->string('operation', 30)->default('chat')->comment('操作类型：chat/stream/json/tools/embed/rerank/image/decision');
            $table->unsignedBigInteger('provider_id')->default(0)->comment('供应商ID');
            $table->string('provider_name', 100)->default('')->comment('供应商名称快照，供应商删除后仍可读');
            $table->unsignedBigInteger('model_id')->default(0)->comment('模型ID');
            $table->string('model_key', 150)->default('')->comment('实际调用的模型标识');
            $table->unsignedInteger('prompt_tokens')->default(0)->comment('输入 token 数');
            $table->unsignedInteger('completion_tokens')->default(0)->comment('输出 token 数');
            $table->unsignedInteger('total_tokens')->default(0)->comment('总 token 数');
            $table->decimal('cost', 12, 6)->default(0)->comment('估算费用，按模型 pricing 计算');
            $table->unsignedInteger('duration_ms')->default(0)->comment('耗时毫秒');
            $table->unsignedSmallInteger('attempts')->default(1)->comment('实际尝试次数，含重试');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-失败 1-成功');
            $table->string('error_type', 50)->default('')->comment('错误类型：auth/rate_limit/timeout/network/upstream/invalid');
            $table->string('error_message', 1000)->default('')->comment('错误信息摘要');
            $table->unsignedSmallInteger('http_status')->default(0)->comment('上游 HTTP 状态码，0 表示未收到响应');
            $table->mediumText('request_payload')->nullable()->comment('请求内容，仅在开启「记录请求内容」时写入');
            $table->mediumText('response_payload')->nullable()->comment('响应内容，仅在开启「记录请求内容」时写入');
            $table->string('client_ip', 45)->default('')->comment('调用方 IP');
            $table->timestamp('create_time')->nullable()->comment('创建时间');

            $table->index('create_time', 'idx_aibase_log_time');
            $table->index(['consumer', 'create_time'], 'idx_aibase_log_consumer');
            $table->index(['model_id', 'create_time'], 'idx_aibase_log_model');
            $table->index(['operation', 'status'], 'idx_aibase_log_operation');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_logs` COMMENT 'AI基座调用日志表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_logs');
    }
};