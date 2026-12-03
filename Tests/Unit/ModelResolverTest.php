<?php

namespace App\Apps\CmsproAibase\Tests\Unit;

use App\Apps\CmsproAibase\Adapters\DriverRegistry;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Services\ModelResolver;
use App\Apps\CmsproAibase\Services\SettingService;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\ConfigItem;

/**
 * 模型解析器测试
 *
 * 解析器是整条调用链的路由中枢，一旦选错模型会直接导致业务失败，
 * 因此对四层优先级与失效兜底逐项验证。
 */
class ModelResolverTest extends AibaseTestCase
{
    protected function resolver(): ModelResolver
    {
        return app(ModelResolver::class);
    }

    /**
     * 写入配置项
     */
    protected function setConfig(string $name, string $value): void
    {
        ConfigItem::create([
            'group_id' => 0,
            'name' => $name,
            'code' => SettingService::CONFIG_PREFIX . $name,
            'value' => $value,
            'type' => 'number',
        ]);

        app(SettingService::class)->forget();
    }

    public function test_按模型ID精确解析(): void
    {
        $provider = $this->makeProvider();
        $modelA = $this->makeModel($provider, ['model_key' => 'model-a', 'sort' => 0]);
        $modelB = $this->makeModel($provider, ['model_key' => 'model-b', 'sort' => 5]);

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE, $modelB->id);

        $this->assertSame($modelB->id, $resolved->id);
    }

    public function test_按模型标识解析(): void
    {
        $provider = $this->makeProvider();
        $this->makeModel($provider, ['model_key' => 'model-a']);
        $target = $this->makeModel($provider, ['model_key' => 'deepseek-chat']);

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE, 0, 'deepseek-chat');

        $this->assertSame($target->id, $resolved->id);
    }

    public function test_同标识多供应商时按排序取首个可用(): void
    {
        $providerA = $this->makeProvider(['name' => 'A', 'sort' => 1]);
        $providerB = $this->makeProvider(['name' => 'B', 'sort' => 0]);

        $this->makeModel($providerA, ['model_key' => 'same-key', 'sort' => 0]);
        $preferred = $this->makeModel($providerB, ['model_key' => 'same-key', 'sort' => 0]);

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE, 0, 'same-key');

        $this->assertSame($preferred->id, $resolved->id, '应选中供应商排序更靠前的模型');
    }

    public function test_优先使用设置的默认模型(): void
    {
        $provider = $this->makeProvider();

        // sort 更小的会先被默认规则选中，这里验证默认模型设置能覆盖它
        $this->makeModel($provider, ['model_key' => 'first-by-sort', 'sort' => 0]);
        $default = $this->makeModel($provider, ['model_key' => 'my-default', 'sort' => 99]);

        $this->setConfig('default_language_model_id', (string) $default->id);
        $this->setConfig('enabled', '1');

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE);

        $this->assertSame($default->id, $resolved->id);
    }

    public function test_默认模型被停用时回退到其他可用模型(): void
    {
        $provider = $this->makeProvider();

        $disabled = $this->makeModel($provider, ['model_key' => 'disabled-default', 'status' => 0]);
        $fallback = $this->makeModel($provider, ['model_key' => 'usable', 'status' => 1]);

        $this->setConfig('default_language_model_id', (string) $disabled->id);
        $this->setConfig('enabled', '1');

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE);

        $this->assertSame($fallback->id, $resolved->id, '默认模型停用时应回退而非直接报错');
    }

    public function test_未设默认时取该类型首个可用模型(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeModel($provider, ['model_key' => 'a-first', 'sort' => 0]);
        $this->makeModel($provider, ['model_key' => 'b-second', 'sort' => 1]);

        $resolved = $this->resolver()->resolve(Model::TYPE_LANGUAGE);

        $this->assertSame($first->id, $resolved->id);
    }

    public function test_供应商停用时模型不可用(): void
    {
        $provider = $this->makeProvider(['status' => 0]);
        $this->makeModel($provider);

        $this->setConfig('enabled', '1');

        $this->expectException(AiException::class);

        $this->resolver()->resolve(Model::TYPE_LANGUAGE);
    }

    public function test_未配置任何模型时给出可操作提示(): void
    {
        $this->setConfig('enabled', '1');

        try {
            $this->resolver()->resolve(Model::TYPE_LANGUAGE);
            $this->fail('未配置模型时应抛出异常');
        } catch (AiException $e) {
            $this->assertSame(AiException::TYPE_NOT_CONFIGURED, $e->errorType);
            $this->assertStringContainsString('供应商', $e->getMessage());
        }
    }

    public function test_基座停用时提示去开启(): void
    {
        $provider = $this->makeProvider();
        $this->makeModel($provider);

        $this->setConfig('enabled', '0');

        try {
            $this->resolver()->resolve(Model::TYPE_LANGUAGE);
            $this->fail('基座停用时应抛出异常');
        } catch (AiException $e) {
            $this->assertStringContainsString('未启用', $e->getMessage());
        }
    }

    public function test_按类型解析不会串类型(): void
    {
        $provider = $this->makeProvider();

        $language = $this->makeModel($provider, ['model_key' => 'chat', 'type' => Model::TYPE_LANGUAGE]);
        $embedding = $this->makeModel($provider, ['model_key' => 'embed', 'type' => Model::TYPE_EMBEDDING, 'dimensions' => 1024]);

        $this->assertSame($language->id, $this->resolver()->resolve(Model::TYPE_LANGUAGE)->id);
        $this->assertSame($embedding->id, $this->resolver()->resolve(Model::TYPE_EMBEDDING)->id);
    }

    public function test_驱动按供应商协议解析(): void
    {
        $provider = $this->makeProvider(['driver' => 'anthropic']);
        $model = $this->makeModel($provider);

        $driver = $this->resolver()->driverFor($model);

        $this->assertSame('anthropic', $driver::driverName());
    }

    public function test_未注册的驱动给出明确错误(): void
    {
        $provider = $this->makeProvider(['driver' => 'not-exists']);
        $model = $this->makeModel($provider);

        $this->expectException(AiException::class);
        $this->expectExceptionMessageMatches('/未知的供应商驱动/');

        $this->resolver()->driverFor($model);
    }

    public function test_驱动注册表包含四类内置协议(): void
    {
        $options = app(DriverRegistry::class)->options();

        $this->assertArrayHasKey('openai', $options);
        $this->assertArrayHasKey('anthropic', $options);
        $this->assertArrayHasKey('gemini', $options);
        $this->assertArrayHasKey('ollama', $options);
    }
}