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
        Cache::forget('cmspro_aibase_settings');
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