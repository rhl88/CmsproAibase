<?php

namespace App\Apps\CmsproAibase;

use App\Apps\CmsproAibase\Adapters\DriverRegistry;
use App\Apps\CmsproAibase\Console\PruneLogsCommand;
use App\Apps\CmsproAibase\Services\AiManager;
use App\Apps\CmsproAibase\Services\ConversationService;
use App\Apps\CmsproAibase\Services\DecisionService;
use App\Apps\CmsproAibase\Services\ModelResolver;
use App\Apps\CmsproAibase\Services\RagService;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Services\UsageLogger;
use App\Apps\CmsproAibase\Http\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

/**
 * AI基座 · 服务提供者
 *
 * 职责：
 * 1. 加载辅助函数（其他应用可直接 cmspro_ai() 调用）
 * 2. 合并兜底配置
 * 3. 以单例注册核心服务，保证同一请求内模型解析与设置读取只查一次库
 * 4. 注册后台页面与 API 路由、视图命名空间
 * 5. 注册日志清理定时任务
 *
 * 无前端（home）与用户端（user）终端：基座是纯能力层，只提供后台管理与编程接口。
 */
class ServiceProvider extends BaseServiceProvider
{
    private const APP_PATH = 'app/Apps/CmsproAibase';
    private const APP_ID = 'cmspro.aibase';
    private const CONFIG_KEY = 'apps.cmspro.aibase';
    private const VIEW_NAMESPACE = 'cmspro.aibase';

    /**
     * 注册阶段：只绑定，不查询数据库
     */
    public function register(): void
    {
        $helpers = base_path(self::APP_PATH . '/helpers.php');
        if (file_exists($helpers)) {
            require_once $helpers;
        }

        $this->mergeConfigFrom(base_path(self::APP_PATH . '/Config/aibase.php'), self::CONFIG_KEY);

        // 单例：设置只读一次库，模型解析结果在请求内复用
        $this->app->singleton(SettingService::class);
        $this->app->singleton(DriverRegistry::class);
        $this->app->singleton(ModelResolver::class);
        $this->app->singleton(UsageLogger::class);
        $this->app->singleton(AiManager::class);
        $this->app->singleton(RagService::class);
        $this->app->singleton(DecisionService::class);
        $this->app->singleton(ConversationService::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneLogsCommand::class,
            ]);
        }
    }

    /**
     * 启动阶段：此时数据库与路由容器就绪
     */
    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerSchedules();
    }

    /**
     * 注册路由
     *
     * 后台路由与后台 API 分开挂载：页面返回 HTML，API 返回 JSON。
     *
     * 权限分两层：
     * - 中间件：只负责管理员登录态（auth:admin）
     * - 控制器：业务权限码由各控制器的 hasPermission() 校验
     *   （基类见 Controllers/Admin/BaseController）
     *
     * 为什么不用 `can:` 路由中间件：框架未注册 Gate，`can:` 会对所有人
     * 返回 403；框架自带的 `permission` 中间件只解析 api/admin/ 前缀，
     * 应用路由走不到它的权限码推导逻辑。
     */
    protected function registerRoutes(): void
    {
        Route::prefix('admin/cmspro/aibase')
            ->middleware(['web', 'auth:admin'])
            ->name('cmspro.aibase.admin.')
            ->group(base_path(self::APP_PATH . '/Routes/admin.php'));

        // API 组额外挂强制 JSON 中间件：保证 validate() 失败返回 422 JSON，
        // 而不是 302 重定向到首页（前端 fetch 拿到 HTML 会解析失败）
        Route::prefix('admin/cmspro/aibase')
            ->middleware(['web', 'auth:admin', ForceJsonResponse::class])
            ->name('cmspro.aibase.api.')
            ->group(base_path(self::APP_PATH . '/Routes/admin_api.php'));

        // 对外 API：不挂 auth:admin，鉴权由控制器按全局 API 密钥自行校验
        // （客户端是外部工具，没有后台登录态）。与 CmsproAiproxy 的对外入口
        // 一致改用 api 中间件组——它不带 CSRF 与 session，客户端无需任何
        // 额外 header；是否可用由设置页「API 服务」开关控制。
        Route::middleware(['api'])
            ->name('cmspro.aibase.public.')
            ->group(base_path(self::APP_PATH . '/Routes/public_api.php'));
    }

    /**
     * 注册视图命名空间
     */
    protected function loadViews(): void
    {
        $this->loadViewsFrom(base_path(self::APP_PATH . '/Views'), self::VIEW_NAMESPACE);
    }

    /**
     * 定时清理过期调用日志
     *
     * 日志表增长最快且无业务价值需要长期保留，按设置天数定期清理。
     * withoutOverlapping 防止上一轮未完成时重入。
     */
    protected function registerSchedules(): void
    {
        $this->app->booted(function () {
            try {
                $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
            } catch (\Throwable $e) {
                return;
            }

            $schedule->call(function () {
                try {
                    $days = app(SettingService::class)->logRetentionDays();

                    if ($days <= 0) {
                        return;
                    }

                    $deleted = app(UsageLogger::class)->prune($days);

                    if ($deleted > 0) {
                        \Illuminate\Support\Facades\Log::info('AI基座日志清理', [
                            'deleted' => $deleted,
                            'retention_days' => $days,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('AI基座日志清理失败', ['error' => $e->getMessage()]);
                }
            })->name('aibase_prune_logs')->dailyAt('03:20')->withoutOverlapping(30);
        });
    }
}