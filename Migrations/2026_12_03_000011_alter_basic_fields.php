<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 补齐基础字段（幂等）
 *
 * 1. logs 补 update_time：日志虽然是追加型，但「处理中 → 成功/失败」的补收
 *    会二次更新同一行，没有 update_time 就看不出最后一次变更时间。
 * 2. conversations / vectors 补 status：与其他业务表保持一致的基础字段，
 *    便于后续做软停用（当前默认 1=正常，不影响既有读写）。
 *
 * 全部用 hasColumn 前置判断，重复执行安全（安装/升级共用 runMigrations）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_logs')
            && ! Schema::hasColumn('app_cmspro_aibase_logs', 'update_time')) {
            Schema::table('app_cmspro_aibase_logs', function (Blueprint $table) {
                $table->timestamp('update_time')->nullable()->comment('更新时间，补收或修正日志时刷新');
            });
        }

        if (Schema::hasTable('app_cmspro_aibase_conversations')
            && ! Schema::hasColumn('app_cmspro_aibase_conversations', 'status')) {
            Schema::table('app_cmspro_aibase_conversations', function (Blueprint $table) {
                $table->unsignedTinyInteger('status')->default(1)->comment('状态：1-正常 0-停用');
            });
        }

        if (Schema::hasTable('app_cmspro_aibase_vectors')
            && ! Schema::hasColumn('app_cmspro_aibase_vectors', 'status')) {
            Schema::table('app_cmspro_aibase_vectors', function (Blueprint $table) {
                $table->unsignedTinyInteger('status')->default(1)->comment('状态：1-正常 0-停用');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_cmspro_aibase_logs')
            && Schema::hasColumn('app_cmspro_aibase_logs', 'update_time')) {
            Schema::table('app_cmspro_aibase_logs', function (Blueprint $table) {
                $table->dropColumn('update_time');
            });
        }

        if (Schema::hasTable('app_cmspro_aibase_conversations')
            && Schema::hasColumn('app_cmspro_aibase_conversations', 'status')) {
            Schema::table('app_cmspro_aibase_conversations', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }

        if (Schema::hasTable('app_cmspro_aibase_vectors')
            && Schema::hasColumn('app_cmspro_aibase_vectors', 'status')) {
            Schema::table('app_cmspro_aibase_vectors', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
