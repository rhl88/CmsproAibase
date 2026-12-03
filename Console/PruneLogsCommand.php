<?php

namespace App\Apps\CmsproAibase\Console;

use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Services\UsageLogger;
use Illuminate\Console\Command;

/**
 * 清理过期 AI 调用日志
 *
 * 定时任务已自动调度（每日 03:20），命令也支持手动执行与按天覆盖：
 *   php artisan cmspro:aibase-prune-logs
 *   php artisan cmspro:aibase-prune-logs --days=7
 */
class PruneLogsCommand extends Command
{
    protected $signature = 'cmspro:aibase-prune-logs {--days=0 : 保留天数，0 表示读取基座设置}';

    protected $description = '清理 AI 基座过期的调用日志';

    public function handle(SettingService $settings, UsageLogger $logger): int
    {
        $days = (int) $this->option('days');

        if ($days <= 0) {
            $days = $settings->logRetentionDays();
        }

        if ($days <= 0) {
            $this->info('日志保留天数为 0（永久保留），无需清理。');

            return self::SUCCESS;
        }

        $deleted = $logger->prune($days);

        $this->info("已清理 {$deleted} 条超过 {$days} 天的调用日志。");

        return self::SUCCESS;
    }
}