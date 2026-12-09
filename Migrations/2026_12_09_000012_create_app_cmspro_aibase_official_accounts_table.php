<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CMSPRO 官方账号连接（AI 基座侧的站点身份与站点令牌）
 *
 * 基座要直接从官网取模型，就必须像客户端一样持有「站点令牌」。
 * 这张表单行存一套站点身份（site_id + site_secret）与授权后拿到的令牌，
 * 密钥与令牌均 Crypt 加密落库；status=1 的那条即当前连接。
 *
 * 与 CmsproAidev 的同名表刻意分开：两个应用可独立安装/卸载，
 * 一边卸载不能把另一边的官方连接一起带走。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_official_accounts')) {
            Schema::create('app_cmspro_aibase_official_accounts', function (Blueprint $table) {
                $table->bigIncrements('id')->comment('主键ID');
                $table->string('base_url', 500)->nullable()->comment('CMSPRO 官网地址');
                $table->string('gateway_base_url', 500)->nullable()->comment('Go 网关地址，留空由官网地址推导');
                $table->string('client_id', 100)->nullable()->comment('本站点身份（site_id）');
                $table->text('client_secret')->nullable()->comment('站点密钥，Crypt 加密存储');
                $table->text('access_token')->nullable()->comment('站点令牌，Crypt 加密存储');
                $table->string('token_type', 50)->nullable()->comment('令牌类型，通常为 Bearer');
                $table->dateTime('expires_at')->nullable()->comment('令牌过期时间，空=长期有效');
                $table->string('official_uid', 100)->nullable()->comment('绑定后的官方账号 UID');
                $table->string('official_nickname', 100)->nullable()->comment('绑定后的官方账号昵称');
                $table->unsignedTinyInteger('status')->default(0)->comment('连接状态：1=已连接 0=未连接');
                $table->dateTime('last_check_at')->nullable()->comment('最近一次官网自检时间');
                $table->timestamp('create_time')->nullable()->comment('创建时间');
                $table->timestamp('update_time')->nullable()->comment('更新时间');

                $table->index('status', 'idx_aibase_official_accounts_status');
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `app_cmspro_aibase_official_accounts` COMMENT 'AI基座官方账号连接表'");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_official_accounts');
    }
};
