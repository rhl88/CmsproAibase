<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 多 KEY 调度策略表
 *
 * 一个供应商配多个密钥时，需要定义「怎么在这些 KEY 之间挑」以及「某个 KEY
 * 报错时要不要换下一个」。这些规则是跨供应商复用的，做成独立策略记录，
 * 供应商只引用策略 ID，改一处即可影响所有引用方。
 *
 * 与 openaiproxy 的策略表不同，这里不承载计费模式与 RPD/RPM/TPM 限流：
 * 基座是给业务应用调用的能力层，没有客户端配额的概念，只在密钥维度
 * 做调度与冷却。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cmspro_aibase_policies')) {
            Schema::create('app_cmspro_aibase_policies', function (Blueprint $table) {
                $table->bigIncrements('id')->comment('主键ID');
                $table->string('name', 100)->comment('策略名称');
                $table->string('algorithm', 20)->default('round_robin')
                    ->comment('调度算法：round_robin=加权轮询，random=加权随机，fallback=优先级故障转移');
                $table->unsignedTinyInteger('switch_on_fail')->default(1)
                    ->comment('出错时是否自动切换下一个 KEY：1=是 0=否');
                $table->unsignedInteger('cooldown_seconds')->default(60)
                    ->comment('KEY 出错后的冷却秒数，冷却期内不再被选中，0=不冷却');
                $table->unsignedTinyInteger('status')->default(1)->comment('状态：1=启用 0=禁用');
                $table->unsignedInteger('sort')->default(0)->comment('排序值，越小越靠前');
                $table->string('remark', 255)->nullable()->comment('备注说明');
                $table->timestamp('create_time')->nullable()->comment('创建时间');
                $table->timestamp('update_time')->nullable()->comment('更新时间');
            });

            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `app_cmspro_aibase_policies` COMMENT 'AI基座多KEY调度策略表'");
            }
        }

        $this->seedBuiltinPolicies();
    }

    /**
     * 预置三条常用策略（幂等：按 name 判重，重复执行不产生脏数据）
     *
     * 管理员打开策略管理就能直接选，不必先自己造一条；
     * 已存在同名记录时跳过，避免覆盖管理员改过的参数。
     */
    protected function seedBuiltinPolicies(): void
    {
        $policies = [
            [
                'name' => '轮询均衡',
                'algorithm' => 'round_robin',
                'switch_on_fail' => 1,
                'cooldown_seconds' => 60,
                'sort' => 1,
                'remark' => '按权重轮流使用各 KEY，用量平均分摊到每个密钥',
            ],
            [
                'name' => '加权随机',
                'algorithm' => 'random',
                'switch_on_fail' => 1,
                'cooldown_seconds' => 120,
                'sort' => 2,
                'remark' => '按权重随机命中，权重越大选中概率越高，适合密钥额度差异大的场景',
            ],
            [
                'name' => '优先级故障转移',
                'algorithm' => 'fallback',
                'switch_on_fail' => 1,
                'cooldown_seconds' => 300,
                'sort' => 3,
                'remark' => '权重最大者优先，出错后按权重依次降级，适合主备密钥',
            ],
        ];

        $now = now()->format('Y-m-d H:i:s');

        foreach ($policies as $policy) {
            if (DB::table('app_cmspro_aibase_policies')->where('name', $policy['name'])->exists()) {
                continue;
            }

            DB::table('app_cmspro_aibase_policies')->insert(array_merge($policy, [
                'status' => 1,
                'create_time' => $now,
                'update_time' => $now,
            ]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aibase_policies');
    }
};