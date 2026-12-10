<?php

namespace App\Apps\CmsproAibase\Tests;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AI基座测试基类
 *
 * 系统核心表由 install.sql 创建、不在默认迁移路径，SQLite 内存库需手动补建。
 * 应用表直接跑本应用 Migrations，保证测试与真实迁移一致
 * （避免测试手工建表与迁移漂移，字段不一致时测不出真实问题）。
 */
abstract class AibaseTestCase extends TestCase
{
    /** 用例级站点身份文件（隔离本机真实共享身份） */
    protected ?string $siteIdentityFile = null;

    protected function setUp(): void
    {
        parent::setUp();

        // 站点身份落在 storage 共享文件，测试改指临时路径，避免污染真实站点身份
        $this->siteIdentityFile = tempnam(sys_get_temp_dir(), 'cmspro_aibase_site_') ?: null;
        if ($this->siteIdentityFile !== null) {
            putenv('CMSPRO_SITE_IDENTITY_PATH=' . $this->siteIdentityFile);
        }

        $this->createSystemTables();
        $this->runAppMigrations();
        $this->resetState();

        // 应用开关表在测试库中不存在，手动注册 Provider 以加载路由与服务
        $this->app->register(ServiceProvider::class);

        // 设置服务与模型解析器是单例，每个用例重置换入
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\SettingService::class);
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\ModelResolver::class);
        $this->app->forgetInstance(\App\Apps\CmsproAibase\Services\AiManager::class);
    }

    protected function tearDown(): void
    {
        putenv('CMSPRO_SITE_IDENTITY_PATH');

        if ($this->siteIdentityFile !== null && is_file($this->siteIdentityFile)) {
            @unlink($this->siteIdentityFile);
        }

        parent::tearDown();
    }

    /**
     * 清空上一条用例遗留的数据
     *
     * SQLite 内存库与 Cache::array 在同一测试进程内共享，不做清理会让
     * 「上一个用例把基座停用」这类状态渗到下一个用例，产生假失败。
     */
    protected function resetState(): void
    {
        foreach ([
            'app_cmspro_aibase_providers',
            'app_cmspro_aibase_models',
            'app_cmspro_aibase_logs',
            'app_cmspro_aibase_conversations',
            'app_cmspro_aibase_messages',
            'app_cmspro_aibase_vectors',
            'app_cmspro_aibase_official_accounts',
        ] as $table) {
            if (Schema::hasTable($table)) {
                \Illuminate\Support\Facades\DB::table($table)->delete();
            }
        }

        if (Schema::hasTable('config_items')) {
            \Illuminate\Support\Facades\DB::table('config_items')
                ->where('code', 'like', \App\Apps\CmsproAibase\Services\SettingService::CONFIG_PREFIX . '%')
                ->delete();
        }

        \Illuminate\Support\Facades\Cache::flush();

        // 静态缓存必须手动重置：forget() 只清实例级缓存
        $reflection = new \ReflectionClass(\App\Apps\CmsproAibase\Services\SettingService::class);
        $property = $reflection->getProperty('memo');
        $property->setAccessible(true);
        $property->setValue(null, null);
    }

    /**
     * 补建系统表最小结构（配置、应用开关）
     */
    protected function createSystemTables(): void
    {
        if (! Schema::hasTable('config_groups')) {
            Schema::create('config_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100)->nullable();
                $table->string('code', 100)->nullable();
                $table->string('app_id', 50)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('config_items')) {
            Schema::create('config_items', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->default(0);
                $table->string('name', 150)->nullable();
                $table->string('code', 150)->nullable();
                $table->text('value')->nullable();
                $table->string('type', 50)->nullable();
                $table->text('options')->nullable();
                $table->string('tips', 255)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (! Schema::hasTable('apps')) {
            Schema::create('apps', function ($table) {
                $table->bigIncrements('id');
                $table->string('app_id', 50)->nullable();
                $table->string('name', 100)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
            });
        }

        if (! Schema::hasTable('migrations')) {
            Schema::create('migrations', function ($table) {
                $table->bigIncrements('id');
                $table->string('migration', 255);
                $table->integer('batch');
            });
        }
    }

    /**
     * 执行本应用的迁移
     */
    protected function runAppMigrations(): void
    {
        $files = glob(__DIR__ . '/../Migrations/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            $migration = require $file;

            if (method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    /**
     * 创建测试用供应商
     */
    protected function makeProvider(array $attributes = []): Provider
    {
        return Provider::create(array_merge([
            'name' => '测试供应商',
            'driver' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'api_key' => 'sk-test-key-1234567890',
            'status' => 1,
            'sort' => 0,
        ], $attributes));
    }

    /**
     * 创建测试用模型
     */
    protected function makeModel(Provider $provider, array $attributes = []): Model
    {
        return Model::create(array_merge([
            'provider_id' => $provider->id,
            'model_key' => 'test-model',
            'name' => '测试模型',
            'type' => Model::TYPE_LANGUAGE,
            'capability' => 'chat',
            'abilities' => ['stream' => true, 'tools' => true, 'json' => true],
            'status' => 1,
        ], $attributes));
    }
}