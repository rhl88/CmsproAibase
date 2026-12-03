<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为模型增加「不支持参数」声明
 *
 * 官方规格的核心语义是：目录/管理员明确声明某参数不支持时，SDK 应省略
 * 该字段并返回稳定 warning，而不是把参数透传给上游换来 400。
 * 这里用 JSON 数组保存参数名列表，如 ["seed","logprobs"]。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_models')) {
            return;
        }

        Schema::table('app_cmspro_aibase_models', function (Blueprint $table) {
            if (! Schema::hasColumn('app_cmspro_aibase_models', 'unsupported_params')) {
                $table->json('unsupported_params')->nullable()->after('param_map')
                    ->comment('模型明确不支持的统一参数名列表，如 ["seed","logprobs"]');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_models')) {
            return;
        }

        Schema::table('app_cmspro_aibase_models', function (Blueprint $table) {
            if (Schema::hasColumn('app_cmspro_aibase_models', 'unsupported_params')) {
                $table->dropColumn('unsupported_params');
            }
        });
    }
};