<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Install;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 安装时配置项播种
 *
 * 锁住一个真实踩过的坑：config_items.code 没有默认值，$payload 漏写 code 时
 * 「新增」分支会在写库瞬间抛 1364，被外层 catch 静默吞掉——表现是
 * 「manifest 里加了新配置项，安装完却查不到」，而且不报任何错。
 */
class ConfigSeedTest extends AibaseTestCase
{
    protected function invokeSeed(): void
    {
        $install = new Install();
        $method = new \ReflectionMethod($install, 'seedDefaultConfigs');
        $method->setAccessible(true);
        $method->invoke($install);
    }

    protected function manifestItemNames(): array
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/manifest.json'), true);

        $names = [];
        foreach ((array) ($manifest['config_groups'] ?? []) as $group) {
            if (($group['name'] ?? '') !== 'settings') {
                continue;
            }

            foreach ((array) ($group['items'] ?? []) as $item) {
                if (! empty($item['name'])) {
                    $names[] = (string) $item['name'];
                }
            }
        }

        return $names;
    }

    public function test_manifest声明的配置项全部能播种到数据库(): void
    {
        // 先造出配置组，否则方法会提前 return（模拟真实安装后的状态）
        DB::table('config_groups')->insert([
            'name' => 'AI基座',
            'code' => 'app_cmspro_aibase_settings',
            'app_id' => 'cmspro.aibase',
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        DB::table('config_items')->where('code', 'like', 'app_cmspro_aibase_%')->delete();

        $this->invokeSeed();

        $names = $this->manifestItemNames();
        $this->assertNotEmpty($names, 'manifest 应声明配置项');

        $stored = DB::table('config_items')
            ->where('code', 'like', 'app_cmspro_aibase_%')
            ->pluck('code')
            ->all();

        foreach ($names as $name) {
            $this->assertContains(
                'app_cmspro_aibase_' . $name,
                $stored,
                "配置项 {$name} 未播种成功（检查 seedDefaultConfigs 的 payload 是否含 code）"
            );
        }
    }

    public function test_重复播种不覆盖已保存的值(): void
    {
        DB::table('config_groups')->insert([
            'name' => 'AI基座',
            'code' => 'app_cmspro_aibase_settings',
            'app_id' => 'cmspro.aibase',
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        DB::table('config_items')->where('code', 'like', 'app_cmspro_aibase_%')->delete();

        $this->invokeSeed();

        // 管理员改过的值，升级重播时必须保留
        DB::table('config_items')
            ->where('code', 'app_cmspro_aibase_api_key')
            ->update(['value' => 'admin-custom-value']);

        $this->invokeSeed();

        $this->assertSame(
            'admin-custom-value',
            DB::table('config_items')->where('code', 'app_cmspro_aibase_api_key')->value('value'),
            '重复播种不应覆盖用户已保存的值'
        );
    }

    public function test_api服务相关配置项存在且类型正确(): void
    {
        DB::table('config_groups')->insert([
            'name' => 'AI基座',
            'code' => 'app_cmspro_aibase_settings',
            'app_id' => 'cmspro.aibase',
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        DB::table('config_items')->where('code', 'like', 'app_cmspro_aibase_%')->delete();

        $this->invokeSeed();

        $enabled = DB::table('config_items')->where('code', 'app_cmspro_aibase_api_enabled')->first();
        $key = DB::table('config_items')->where('code', 'app_cmspro_aibase_api_key')->first();

        $this->assertNotNull($enabled, 'API 服务开关应被播种');
        $this->assertSame('switch', $enabled->type);
        $this->assertSame('0', (string) $enabled->value, 'API 服务默认应关闭');

        $this->assertNotNull($key, 'API 密钥应被播种');
        $this->assertSame('text', $key->type);
        $this->assertSame('', (string) $key->value);
    }
}