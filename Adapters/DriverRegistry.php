<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Contracts\DriverInterface;
use App\Apps\CmsproAibase\Support\AiException;

/**
 * 驱动注册表
 *
 * 内置四类协议；其他应用可通过 register() 注入自定义驱动，
 * 用于接入自研网关或特殊协议（如内部统一代理）。
 */
class DriverRegistry
{
    /** @var array<string, class-string<DriverInterface>> */
    protected array $drivers = [];

    public function __construct()
    {
        $this->register(OpenAiDriver::class);
        $this->register(AnthropicDriver::class);
        $this->register(GeminiDriver::class);
        $this->register(OllamaDriver::class);
    }

    /**
     * 注册驱动
     *
     * @param class-string<DriverInterface> $driverClass
     */
    public function register(string $driverClass): void
    {
        $this->drivers[$driverClass::driverName()] = $driverClass;
    }

    /**
     * 解析驱动实例
     */
    public function make(string $name): DriverInterface
    {
        $class = $this->drivers[$name] ?? null;

        if ($class === null) {
            throw AiException::notConfigured("未知的供应商驱动「{$name}」，请在供应商配置中选择支持的驱动");
        }

        return app($class);
    }

    /**
     * 驱动是否已注册
     */
    public function has(string $name): bool
    {
        return isset($this->drivers[$name]);
    }

    /**
     * 全部驱动：name => 中文名，供后台下拉
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [];

        foreach ($this->drivers as $name => $class) {
            $options[$name] = $class::driverLabel();
        }

        return $options;
    }

    /**
     * 驱动名列表
     *
     * @return string[]
     */
    public function names(): array
    {
        return array_keys($this->drivers);
    }
}