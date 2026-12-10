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
            'Admin.provider-keys.index' => [
                'provider' => \App\Apps\CmsproAibase\Models\Provider::create([
                    'name' => '视图测试供应商',
                    'driver' => 'openai',
                    'base_url' => 'https://api.example.com/v1',
                ]),
                'policy' => new \App\Apps\CmsproAibase\Models\Policy(\App\Apps\CmsproAibase\Models\Policy::defaults()),
            ],
            'Admin.provider-keys.form' => [
                'id' => 0,
                'provider' => \App\Apps\CmsproAibase\Models\Provider::create([
                    'name' => '视图测试供应商2',
                    'driver' => 'openai',
                    'base_url' => 'https://api.example.com/v1',
                ]),
                'key' => null,
            ],
            'Admin.policies.index' => [],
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

        // 图像测试的图片区与文字区必须分开：
        // 混用会让「出图成功后 hide() 把自己藏掉」，表现为只看到耗时、看不到图
        $this->assertStringContainsString('id="result-image"', $workbench, '图像面板应有独立的图片容器');
        $this->assertStringContainsString('id="result-image-text"', $workbench, '图像面板应有独立的文字/错误容器');
        $this->assertStringContainsString(
            "\$('#result-image').html(imgs).show();",
            $workbench,
            '出图后必须显式 show 图片容器（此前只 hide 不 show，图片永远不出现）'
        );

        $usage = view('cmspro.aibase::Admin.usage.index')->render();
        $this->assertStringContainsString('autoRefresh', $usage, '用量统计应有自动刷新');

        // 官方弹层：已登录行右侧要有「订阅与额度」入口，装了 AI 开发助手时内嵌它那一页
        $models = view('cmspro.aibase::Admin.models.index', [
            'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
            'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
            'aidevTokenplanUrl' => 'http://localhost/admin/cmspro/aidev/tokenplan',
        ])->render();
        $this->assertStringContainsString('id="ofQuota"', $models, '官方账号行应有订阅与额度按钮');
        $this->assertStringContainsString('订阅与额度', $models);
        $this->assertStringContainsString('（UID:', $models, '官方账号按「昵称（UID:x）」展示');
        $this->assertStringContainsString('AIDEV_TOKENPLAN_URL', $models);
        $this->assertStringContainsString('/admin/cmspro/aidev/tokenplan', $models, '应传入 AI 开发助手的订阅与额度页');
        $this->assertStringContainsString('api/tokenplan/pricing', $models, '未装助手时应回退官网价目页');

        $modelForm = view('cmspro.aibase::Admin.models.form', [
            'id' => 0,
            'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
            'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
            'providers' => [],
        ])->render();
        $this->assertStringContainsString('unsupported_params', $modelForm, '模型表单应有不支持参数配置');

        // 模型列表的行内测试：按钮 + 四种类型各自的弹层与接口
        $modelList = view('cmspro.aibase::Admin.models.index', [
            'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
            'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
        ])->render();

        $this->assertStringContainsString('lay-event="test"', $modelList, '模型列表应有测试按钮');
        $this->assertStringContainsString('function openTest', $modelList, '应有统一的测试入口');

        // 批量删除：工具栏按钮 + 复选框列 + 批量接口
        $this->assertStringContainsString('lay-event="batchDel"', $modelList, '工具栏应有批量删除按钮');
        $this->assertStringContainsString('批量删除', $modelList);
        $this->assertStringContainsString("{ type: 'checkbox'", $modelList, '列表应有复选框列供勾选');
        $this->assertStringContainsString("'/batch-delete'", $modelList, '批量删除应调用批量接口');
        $this->assertStringContainsString('function batchDelete', $modelList, '应有批量删除逻辑');

        // 官方模型获取入口：按钮文案与接口
        $this->assertStringContainsString('从CMSPRO获取模型', $modelList, '工具栏应有官方模型获取按钮');
        $this->assertStringContainsString('lay-event="official"', $modelList);
        $this->assertStringContainsString("'/admin/cmspro/aibase/api/official'", $modelList);
        $this->assertStringContainsString("OFFICIAL_API + '/status'", $modelList);
        $this->assertStringContainsString("OFFICIAL_API + '/sync'", $modelList);
        $this->assertStringContainsString("OFFICIAL_API + '/connect-url'", $modelList, '未登录时应先取官方授权地址');
        $this->assertStringContainsString("OFFICIAL_API + '/disconnect'", $modelList);
        $this->assertStringContainsString('cmspro_aibase_official_login', $modelList, '登录结果应通过 postMessage 回传');
        $this->assertStringNotContainsString('对接 CMSPRO 官方</button>', $modelList, '旧按钮文案已替换');

        // 四种类型必须各自分派到对应面板：共用一个面板会让字段互相干扰
        $this->assertStringContainsString('function openChatTest', $modelList, '语言模型应有对话面板');
        $this->assertStringContainsString('function openEmbedTest', $modelList, '向量模型应有向量面板');
        $this->assertStringContainsString('function openRerankTest', $modelList, '重排模型应有重排面板');
        $this->assertStringContainsString('function openImageTest', $modelList, '图像模型应有出图面板');

        // 对话用完整路径、其余用 API + '/test-xxx' 拼接，统一断言 /test-xxx 片段
        foreach (['test-chat', 'test-embed', 'test-rerank', 'test-image'] as $endpoint) {
            $this->assertStringContainsString(
                '/' . $endpoint,
                $modelList,
                "弹层应对接 {$endpoint} 接口"
            );
        }

        $this->assertStringContainsString('marked.min.js', $modelList, '对话回复需支持 Markdown 渲染');

        $providerForm = view('cmspro.aibase::Admin.providers.form', [
            'id' => 0,
            'drivers' => ['openai' => 'OpenAI 兼容'],
            'presets' => [],
        ])->render();
        $this->assertStringContainsString('paramMapBox', $providerForm, '供应商表单应有参数映射');
        $this->assertStringContainsString('defaultParamsBox', $providerForm, '供应商表单应有默认参数');
    }

    /**
     * 设置页结构（U53/U57）
     *
     * 设置项须按功能 Tab 归类，保存按钮须固定在页面底部。
     * 这两点是验收硬性项，加断言防止后续改动倒退。
     */
    public function test_设置页按Tab分组且保存按钮固定底部(): void
    {
        $html = view('cmspro.aibase::Admin.settings.index')->render();

        // U53：Tab 分组结构
        $this->assertStringContainsString('layui-tab', $html, '设置页应使用 layui-tab 分组');
        $this->assertStringContainsString('layui-tab-title', $html);
        $this->assertSame(
            5,
            substr_count($html, 'class="layui-tab-item'),
            '应有 5 个 Tab 内容区（基础/API 服务/网络/日志/模型目录）'
        );

        // U57：底栏 fixed（用字符串断言，避免正则转义问题）
        $this->assertStringContainsString('position: fixed', $html, '保存按钮栏应固定在页面底部');
        $this->assertStringContainsString('.bottom-bar', $html);
        $this->assertStringContainsString('bottom: 0', $html, '底栏应贴底');
        $this->assertStringContainsString('padding-bottom: 70px', $html, '内容区应留出底栏空间');
        $this->assertStringContainsString('保存将同时应用四个分页的全部设置', $html, '统一保存栏须提示保存范围');
    }

    /**
     * 设置页内联脚本必须语法完整
     *
     * Blade 渲染单测只看 HTML，括号多一个 } 也不会报错，但浏览器里整个脚本
     * 都不执行——表现就是「开关点了、保存没反应」。这里做轻量括号配对校验，
     * 锁住这类低级但致命的改动。
     */
    public function test_设置页内联脚本括号配对(): void
    {
        $html = view('cmspro.aibase::Admin.settings.index')->render();
        preg_match_all('/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/', $html, $matches);

        $this->assertNotEmpty($matches[1], '设置页应包含内联脚本');

        foreach ($matches[1] as $js) {
            $js = preg_replace('~/\*[\s\S]*?\*/~', '', $js) ?? $js;
            $js = preg_replace('~//[^\r\n]*~', '', $js) ?? $js;
            $js = preg_replace('~`(?:\\\\.|[^`\\\\])*`|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'~', '""', $js) ?? $js;

            $pairs = [')' => '(', ']' => '[', '}' => '{'];
            $stack = [];

            foreach (str_split($js) as $ch) {
                if ($ch === '(' || $ch === '[' || $ch === '{') {
                    $stack[] = $ch;
                    continue;
                }

                if (isset($pairs[$ch])) {
                    $this->assertNotEmpty($stack, "脚本中出现多余的 {$ch}");
                    $this->assertSame($pairs[$ch], array_pop($stack), "脚本括号不匹配：{$ch}");
                }
            }

            $this->assertSame([], $stack, '脚本括号未闭合');
        }
    }

    /**
     * 模板里的注释不能泄漏到页面上
     *
     * Blade 注释 {{-- --}} 放在 @verbatim 块内不会被解析，会原样输出——
     * 而 @verbatim 恰恰是 Layui 模板（{{ d.xxx }} 语法）唯一能用的包裹方式，
     * 于是「在模板旁写一句注释」就必然踩坑。这里扫全部视图，禁止这种写法。
     */
    public function test_verbatim块内不使用blade注释(): void
    {
        // 注意：PHP 的 glob() 不支持 ** 递归，写成 glob('**/*.blade.php')
        // 会返回空数组，让断言永远通过（假测试）。这里用迭代器遍历
        $root = dirname(__DIR__, 2) . '/Views';
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        $this->assertGreaterThan(10, count($files), '应扫描到全部视图文件，否则本用例形同虚设');

        $violations = [];

        foreach ($files as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $inVerbatim = false;

            foreach ($lines as $no => $line) {
                if (str_contains($line, '@verbatim')) {
                    $inVerbatim = true;
                    continue;
                }

                if (str_contains($line, '@endverbatim')) {
                    $inVerbatim = false;
                    continue;
                }

                if ($inVerbatim && str_contains($line, '{{--')) {
                    $violations[] = basename($file) . ':' . ($no + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "@verbatim 块内的 {{-- --}} 会原样输出到页面，请改用 <!-- -->：\n" . implode("\n", $violations)
        );
    }

    /**
     * 权限脚本注入（U22/I22）
     *
     * 各页面都要注入权限上下文，否则按钮级隐藏无从判断。
     */
    public function test_各页面均注入权限脚本(): void
    {
        $views = [
            'Admin.dashboard.index' => [],
            'Admin.providers.index' => ['drivers' => ['openai' => 'OpenAI 兼容']],
            'Admin.models.index' => [
                'types' => \App\Apps\CmsproAibase\Models\Model::TYPES,
                'capabilities' => \App\Apps\CmsproAibase\Models\Model::CAPABILITIES,
            ],
            'Admin.settings.index' => [],
            'Admin.usage.index' => [],
            'Admin.logs.index' => ['operations' => []],
        ];

        foreach ($views as $view => $data) {
            $html = view('cmspro.aibase::' . $view, $data)->render();

            $this->assertStringContainsString(
                'hasPermission',
                $html,
                "{$view} 未注入权限脚本"
            );
        }
    }
}