<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为供应商增加参数映射与默认参数
 *
 * 模型级参数映射只能解决「某个模型字段特殊」的情况；但同一网关下的
 * 所有模型往往需要统一改名（如网关把 max_tokens 统一叫 max_new_tokens），
 * 逐模型配一遍既繁琐又容易遗漏，因此在供应商维度也提供映射能力。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_providers')) {
            return;
        }

        Schema::table('app_cmspro_aibase_providers', function (Blueprint $table) {
            if (! Schema::hasColumn('app_cmspro_aibase_providers', 'param_map')) {
                $table->json('param_map')->nullable()->after('options')
                    ->comment('供应商级参数名映射，如 {"max_tokens":"max_new_tokens"}');
            }

            if (! Schema::hasColumn('app_cmspro_aibase_providers', 'default_params')) {
                $table->json('default_params')->nullable()->after('param_map')
                    ->comment('供应商级默认参数，所有模型共用，可被模型级覆盖');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_providers')) {
            return;
        }

        Schema::table('app_cmspro_aibase_providers', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('app_cmspro_aibase_providers', 'param_map')) {
                $columns[] = 'param_map';
            }
            if (Schema::hasColumn('app_cmspro_aibase_providers', 'default_params')) {
                $columns[] = 'default_params';
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};