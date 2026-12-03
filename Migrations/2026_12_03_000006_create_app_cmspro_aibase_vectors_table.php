<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_vectors')) {
            return;
        }

        Schema::create('app_cmspro_aibase_vectors', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('collection', 100)->default('default')->comment('向量集合名，调用方按业务划分');
            $table->string('consumer', 100)->default('')->comment('所属应用标识');
            $table->string('biz_type', 50)->default('')->comment('业务对象类型，调用方自定义');
            $table->unsignedBigInteger('biz_id')->default(0)->comment('业务对象ID，调用方自定义');
            $table->string('document_key', 200)->default('')->comment('文档内片段唯一键，用于幂等覆盖');
            $table->string('title', 255)->default('')->comment('片段标题');
            $table->mediumText('content')->comment('片段原文');
            $table->unsignedBigInteger('model_id')->default(0)->comment('生成向量的模型ID');
            $table->unsignedSmallInteger('dimensions')->default(0)->comment('向量维度');
            $table->longText('embedding')->comment('向量数据，JSON 编码的浮点数组');
            $table->json('metadata')->nullable()->comment('片段元数据，检索时随结果返回并可用于过滤');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index(['collection', 'consumer'], 'idx_aibase_vec_collection');
            $table->index(['biz_type', 'biz_id'], 'idx_aibase_vec_biz');
            $table->unique(['collection', 'document_key'], 'uniq_aibase_vec_doc');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aibase_vectors` COMMENT 'AI基座向量片段表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_vectors');
    }
};