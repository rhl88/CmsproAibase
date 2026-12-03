<?php

namespace App\Apps\CmsproAibase;

use App\Apps\CmsproAibase\Services\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AI基座 · 安装/卸载/升级脚本
 *
 * 安装：执行迁移兜底（防 Windows 路径问题导致系统迁移未跑）
 * 卸载：回滚迁移兜底（防 migrate:rollback 未生效导致表残留）+ 清缓存
 * 升级：补跑增量迁移
 */
class Install
{
    public function install(): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();
        Cache::forget('cmspro_aibase_settings');
    }

    public function uninstall(): void
    {
        $this->rollbackMigrations();

        try {
            app(SettingService::class)->forget();
        } catch (\Throwable $e) {
            // 设置服务不可用时直接清缓存，不影响卸载
            Cache::forget('cmspro_aibase_settings');
        }

        Cache::flush();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();
        Cache::forget('cmspro_aibase_settings');
    }

    /**
     * 配置项三向同步（以 manifest 为唯一基准）
     *
     * 1. **新增**：manifest 有、数据库无 → 按 manifest 的初始值插入
     * 2. **保留**：两边都有 → 只更新标题/类型/提示，**不传 value**，
     *    确保用户改过的值不被覆盖
     * 3. **删除**：数据库有、manifest 无 → 移除残留项（如版本升级废弃的配置）
     *
     * 为什么必须这样写：框架安装时虽会按 manifest 播种配置，但升级场景
     * 不会重播；旧版本删掉的配置项会留在库里，SetterService 仍会读到它，
     * 表现为「改了代码但行为没变」。
     */
    protected function seedDefaultConfigs(): void
    {
        $manifestPath = __DIR__ . '/manifest.json';

        if (! is_file($manifestPath)) {
            return;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
            return;
        }

        $appId = (string) ($manifest['id'] ?? 'cmspro.aibase');
        $groupName = 'settings';
        // 组 code 含组名，但配置项 code 不含（与框架 AppInstallerService:2199 一致）：
        // 组 → app_cmspro_aibase_settings
        // 项 → app_cmspro_aibase_enabled
        $codePrefix = 'app_' . str_replace('.', '_', $appId) . '_';

        $items = [];

        foreach ((array) ($manifest['config_groups'] ?? []) as $group) {
            if (($group['name'] ?? '') === $groupName) {
                $items = (array) ($group['items'] ?? []);
                break;
            }
        }

        if ($items === []) {
            return;
        }

        try {
            $groupId = $this->ensureConfigGroup($groupName, (string) ($manifest['name'] ?? 'AI基座'), $appId);

            if ($groupId <= 0) {
                return;
            }

            $manifestCodes = [];
            $sort = 0;

            foreach ($items as $item) {
                $name = (string) ($item['name'] ?? '');

                if ($name === '') {
                    continue;
                }

                $sort++;
                $code = $codePrefix . $name;
                $manifestCodes[] = $code;

                $payload = [
                    'group_id' => $groupId,
                    // code 必须显式写入：config_items.code 无默认值，漏掉会让
                    // 「新增」分支在写库瞬间抛 1364，且被外层 catch 吞掉——
                    // 表现就是「manifest 加了新配置项，装完却查不到」。
                    'code' => $code,
                    'name' => (string) ($item['title'] ?? $name),
                    'type' => (string) ($item['type'] ?? 'text'),
                    'tips' => (string) ($item['tips'] ?? ''),
                    'sort' => $sort,
                    'status' => 1,
                ];

                // select 类型必须带 options
                if (isset($item['options'])) {
                    $payload['options'] = is_string($item['options'])
                        ? $item['options']
                        : json_encode($item['options'], JSON_UNESCAPED_UNICODE);
                }

                $existing = DB::table('config_items')->where('code', $code)->first();

                if ($existing === null) {
                    // 新增：带初始值
                    $payload['value'] = (string) ($item['value'] ?? '');
                    $payload['create_time'] = now();
                    $payload['update_time'] = now();
                    DB::table('config_items')->insert($payload);
                } else {
                    // 保留：不传 value，避免覆盖用户已保存的设置
                    $payload['update_time'] = now();
                    DB::table('config_items')->where('id', $existing->id)->update($payload);
                }
            }

            // 清理 manifest 中已不存在的配置项
            DB::table('config_items')
                ->where('code', 'like', $codePrefix . '%')
                ->when($manifestCodes !== [], fn ($q) => $q->whereNotIn('code', $manifestCodes))
                ->delete();
        } catch (\Throwable $e) {
            // 配置同步失败不应阻塞安装，但要留痕便于排查
            Log::warning('AI基座配置同步失败', [
                'app' => 'cmspro.aibase',
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 确保配置组存在，返回组 ID
     */
    protected function ensureConfigGroup(string $name, string $title, string $appId): int
    {
        $code = 'app_' . str_replace('.', '_', $appId) . '_' . $name;

        $existing = DB::table('config_groups')->where('code', $code)->first();

        if ($existing !== null) {
            return (int) $existing->id;
        }

        return (int) DB::table('config_groups')->insertGetId([
            'name' => $title,
            'code' => $code,
            'app_id' => $appId,
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);
    }

    /**
     * 迁移兜底：逐文件执行并登记 migrations 表
     *
     * 迁移文件均已实现幂等（hasTable / hasColumn 检查），重复执行安全。
     */
    protected function runMigrations(): void
    {
        $migrationFiles = glob(__DIR__ . '/Migrations/*.php');

        if ($migrationFiles === false) {
            return;
        }

        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            try {
                $migration = require $file;

                if (! method_exists($migration, 'up')) {
                    continue;
                }

                $migration->up();

                DB::table('migrations')->insert([
                    'migration' => $migrationName,
                    'batch' => (int) DB::table('migrations')->max('batch') + 1,
                ]);
            } catch (\Throwable $e) {
                Log::error('AI基座迁移执行失败', [
                    'app' => 'cmspro.aibase',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 回滚兜底：逆序直调 down()，并删除 migrations 记录
     *
     * 逆序保证先删后建的表；删除记录避免系统 rollbackMigrations 重复执行。
     */
    protected function rollbackMigrations(): void
    {
        $migrationFiles = glob(__DIR__ . '/Migrations/*.php');

        if ($migrationFiles === false) {
            return;
        }

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (! DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            try {
                $migration = require $file;

                if (method_exists($migration, 'down')) {
                    $migration->down();
                }

                DB::table('migrations')->where('migration', $migrationName)->delete();
            } catch (\Throwable $e) {
                Log::error('AI基座迁移回滚失败', [
                    'app' => 'cmspro.aibase',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}