<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 供应商多 KEY 池
 *
 * 单 KEY 场景继续用 providers.api_key（已有的加密字段），不迁移不动它；
 * 多 KEY 只是额外挂一组密钥，由 providers.multi_key 开关决定走哪条路径。
 *
 * 这样设计的原因：存量供应商一个都不需要改，升级后行为完全一致；
 * 只有明确打开开关的供应商才会去查这张表。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_provider_keys')) {
            Schema::create('app_cmspro_aibase_provider_keys', function (Blueprint $table) {
                $table->bigIncrements('id')->comment('主键ID');
                $table->unsignedBigInteger('provider_id')->comment('所属供应商ID');
                $table->text('api_key')->comment('密钥，Crypt 加密存储');
                $table->string('name', 100)->nullable()->comment('备注名，如「主Key」「备用Key」');
                $table->unsignedInteger('weight')->default(1)->comment('权重，参与轮询/随机/降级');
                $table->unsignedTinyInteger('status')->default(1)->comment('状态：1=启用 0=禁用');
                $table->unsignedInteger('fail_count')->default(0)->comment('累计失败次数');
                $table->dateTime('cold_until')->nullable()->comment('冷却截止时间，冷却期内不参与调度');
                $table->string('last_error', 255)->nullable()->comment('最近一次失败原因');
                $table->dateTime('last_used_at')->nullable()->comment('最后使用时间');
                $table->timestamp('create_time')->nullable()->comment('创建时间');
                $table->timestamp('update_time')->nullable()->comment('更新时间');

                $table->index('provider_id', 'idx_aibase_provider_keys_provider');
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `app_cmspro_aibase_provider_keys` COMMENT 'AI基座供应商多KEY表'");
            }
        }

        if (Schema::hasTable('app_cmspro_aibase_providers')) {
            Schema::table('app_cmspro_aibase_providers', function (Blueprint $table) {
                if (! Schema::hasColumn('app_cmspro_aibase_providers', 'multi_key')) {
                    $table->unsignedTinyInteger('multi_key')->default(0)->after('api_key')
                        ->comment('是否启用多KEY：1=用 provider_keys 池 0=用 api_key 单密钥');
                }

                if (! Schema::hasColumn('app_cmspro_aibase_providers', 'key_policy_id')) {
                    $table->unsignedBigInteger('key_policy_id')->default(0)->after('multi_key')
                        ->comment('多KEY调度策略ID，0=使用内置默认策略');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_provider_keys');

        if (Schema::hasTable('app_cmspro_aibase_providers')) {
            Schema::table('app_cmspro_aibase_providers', function (Blueprint $table) {
                if (Schema::hasColumn('app_cmspro_aibase_providers', 'multi_key')) {
                    $table->dropColumn('multi_key');
                }

                if (Schema::hasColumn('app_cmspro_aibase_providers', 'key_policy_id')) {
                    $table->dropColumn('key_policy_id');
                }
            });
        }
    }
};