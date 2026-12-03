<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Tests\AibaseTestCase;

/**
 * 视图渲染诊断（临时）
 *
 * 逐页渲染全部 Blade，确认新增标签页、参数项、自动刷新等 UI 改动
 * 没有引入语法错误。Blade 的 @verbatim 与内联 JS 出错时，
 * 单测不会覆盖到，只能实际渲染才发现。
 */
class ViewSmokeTest extends AibaseTestCase
{
    public function test_全部后台视图可渲染(): void
    {
        // 部分视图依赖控制器传入的变量，这里按控制器实际入参补齐，
        // 否则报的是「变量未定义」而非视图本身的问题
        $views = [
            'Admin.dashboard.index' => [],
            'Admin.providers.index' => ['drivers' => ['openai' => 'OpenAI 兼容']],
            'Admin.providers.form' => [
                'id' => 0,
                'drivers' => ['openai' => 'OpenAI 兼容'],
                'presets' => [['name' => 'OpenAI', 'driver' => 'openai', 'base_url' => 'https://api.openai.com/v1']],
            ],
            'Admin.models.index' => [
                'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
                'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
            ],
            'Admin.models.form' => [
                'id' => 0,
                'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
                'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
                'providers' => [],
            ],
            'Admin.defaults.index' => ['types' => \App\Apps\CmsproAibase\Models\Model::TYPES],
            'Admin.workbench.index' => [],
            'Admin.workbench.decision' => [],
            'Admin.usage.index' => [],
            'Admin.logs.index' => ['operations' => ['chat' => '对话']],
            'Admin.settings.index' => [],
        ];

        $failed = [];

        foreach ($views as $view => $data) {
            try {
                $html = view('cmspro.aibase::' . $view, $data)->render();

                if (trim($html) === '') {
                    $failed[] = $view . '（渲染为空）';
                }
            } catch (\Throwable $e) {
                $failed[] = $view . '：' . $e->getMessage();
            }
        }

        $this->assertSame([], $failed, '视图渲染失败：' . implode("\n", $failed));
    }

    /**
     * 新增的 UI 元素必须真实出现在渲染结果里
     *
     * 光「能渲染」不够，还要确认新功能没被误删或写错位置。
     */
    public function test_新增界面元素存在(): void
    {
        $workbench = view('cmspro.aibase::Admin.workbench.index')->render();

        $this->assertStringContainsString('data-tab="stream"', $workbench, '工作台应有流式标签页');
        $this->assertStringContainsString('btnStreamStop', $workbench, '流式测试应支持手动停止');
        $this->assertStringContainsString('warning-stream', $workbench, '工作台应展示 warning');

        $usage = view('cmspro.aibase::Admin.usage.index')->render();
        $this->assertStringContainsString('autoRefresh', $usage, '用量统计应有自动刷新');

        $modelForm = view('cmspro.aibase::Admin.models.form', [
            'id' => 0,
            'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
            'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
            'providers' => [],
        ])->render();
        $this->assertStringContainsString('unsupported_params', $modelForm, '模型表单应有不支持参数配置');

        $providerForm = view('cmspro.aibase::Admin.providers.form', [
            'id' => 0,
            'drivers' => ['openai' => 'OpenAI 兼容'],
            'presets' => [],
        ])->render();
        $this->assertStringContainsString('paramMapBox', $providerForm, '供应商表单应有参数映射');
        $this->assertStringContainsString('defaultParamsBox', $providerForm, '供应商表单应有默认参数');
    }
}