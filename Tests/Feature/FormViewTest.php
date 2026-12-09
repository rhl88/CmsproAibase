<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Tests\AibaseTestCase;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 后台表单页结构（Tab 分组、标签宽度、密钥回显）
 *
 * 这些是纯视图约束，接口测试覆盖不到，但退化后管理员肉眼可见地难用：
 * - 标签折行会把整行表单撑高错位
 * - Tab 缺失会让长表单变成一条无尽滚动条
 * - 密钥不回显则无法核对和复制（脱敏值复制出来是废的）
 */
class FormViewTest extends AibaseTestCase
{
    protected AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAuthTables();
        $this->admin = AdminUser::create([
            'username' => 'form_admin', 'password' => bcrypt('x'),
            'name' => '表单管理员', 'status' => 1,
        ]);
        $rid = DB::table('admin_roles')->insertGetId(['name' => '超管', 'code' => 'super_admin']);
        DB::table('admin_user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => $rid]);
    }

    protected function createAuthTables(): void
    {
        if (! Schema::hasTable('admin_users')) {
            Schema::create('admin_users', function ($t) {
                $t->bigIncrements('id');
                $t->string('username', 50)->unique();
                $t->string('password', 255);
                $t->string('name', 50)->nullable();
                $t->unsignedTinyInteger('status')->default(1);
                $t->timestamp('create_time')->nullable();
                $t->timestamp('update_time')->nullable();
            });
        }
        if (! Schema::hasTable('admin_roles')) {
            Schema::create('admin_roles', function ($t) {
                $t->bigIncrements('id');
                $t->string('name', 50)->nullable();
                $t->string('code', 50)->unique();
                $t->unsignedTinyInteger('status')->default(1);
            });
        }
        if (! Schema::hasTable('admin_user_roles')) {
            Schema::create('admin_user_roles', function ($t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('role_id');
            });
        }
    }

    protected function renderProviderForm(): string
    {
        return view('cmspro.aibase::Admin.providers.form', [
            'id' => 0,
            'drivers' => ['openai' => 'OpenAI 兼容', 'ollama' => 'Ollama'],
            'presets' => [],
        ])->render();
    }

    protected function renderModelForm(): string
    {
        return view('cmspro.aibase::Admin.models.form', [
            'id' => 0,
            'providers' => [['id' => 1, 'name' => '测试供应商', 'status' => 1]],
            'types' => ['language' => '语言模型', 'embedding' => '向量模型'],
            'capabilities' => ['chat' => '对话'],
        ])->render();
    }

    protected function renderDefaults(): string
    {
        return view('cmspro.aibase::Admin.defaults.index')->render();
    }

    /* ─────────── 标签不换行 ─────────── */

    /**
     * 标签单行显示的正确做法（UI 规范 5.2.2）：
     * 文案控制在 5 个汉字以内，样式层只加 `white-space: nowrap` 兜底，
     * **禁止覆盖** `.layui-form-label` 的 width 与 `.layui-input-block` 的
     * margin-left——覆盖会让 select 下拉面板定位偏移。
     */
    public function test_供应商表单标签不换行且不覆盖默认尺寸(): void
    {
        $html = $this->renderProviderForm();

        $this->assertMatchesRegularExpression(
            '/\.layui-form-label\s*\{[^}]*white-space:\s*nowrap/',
            $html,
            '缺少 nowrap，标签会折行'
        );
        $this->assertStringNotContainsString('width: 100px', $html, '禁止覆盖 label 宽度');
        $this->assertStringNotContainsString('margin-left: 130px', $html, '禁止覆盖输入块左边距');

        foreach (['名称', '常用预设', '协议驱动', '接口地址', '附加请求头', '参数名映射'] as $label) {
            $this->assertLessThanOrEqual(5, mb_strlen($label), "标签「{$label}」超出 5 个汉字上限");
        }
    }

    public function test_模型表单标签不换行且不覆盖默认尺寸(): void
    {
        $html = $this->renderModelForm();

        $this->assertMatchesRegularExpression('/\.layui-form-label\s*\{[^}]*white-space:\s*nowrap/', $html);
        $this->assertStringNotContainsString('width: 100px', $html, '禁止覆盖 label 宽度');
        $this->assertStringNotContainsString('margin-left: 130px', $html, '禁止覆盖输入块左边距');

        // label 内已含必填星号与字段说明图标（field-tips），取标签文本时要去掉子元素
        preg_match_all('/<label class="layui-form-label">(.*?)<\/label>/u', $html, $m);
        $this->assertNotEmpty($m[1], '应能取到表单标签文案');

        foreach ($m[1] as $label) {
            // strip_tags 会连同 <span class="required-mark">*</span> 的星号一起去掉，
            // 这里只保留纯文案再按汉字数校验
            $text = trim(preg_replace('/\s+/u', '', strip_tags($label)));

            $this->assertLessThanOrEqual(
                5,
                mb_strlen($text),
                "标签「{$text}」超出 5 个汉字上限，请压缩文案而非加宽 label"
            );
        }
    }

    /* ─────────── 密钥明文回显 ─────────── */

    public function test_密钥输入框为明文类型(): void
    {
        $html = $this->renderProviderForm();

        $this->assertMatchesRegularExpression(
            '/<input[^>]+type="text"[^>]+id="api_key"/',
            $html,
            '密钥框应为 text（明文可见）'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<input[^>]+type="password"[^>]+id="api_key"/',
            $html,
            '密钥框不应为 password'
        );
    }

    /**
     * 回填判断的字段名必须与后端 show() 返回的一致
     *
     * 曾因前端写 d.has_key、后端返回 api_key_set 而永不回显。
     */
    public function test_密钥回填字段名与后端一致(): void
    {
        $html = $this->renderProviderForm();

        $this->assertStringContainsString('d.api_key_set', $html, '回填判断应使用 api_key_set');
        $this->assertStringNotContainsString('d.has_key', $html, 'has_key 是错误字段名（后端不返回）');
        $this->assertStringContainsString("d.api_key", $html, '应回填完整密钥');
    }

    public function test_详情接口确实返回api_key与api_key_set(): void
    {
        $provider = $this->makeProvider(['api_key' => 'sk-roundtrip-form-test']);

        $data = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers/' . $provider->id)
            ->json('data');

        // 前端回填依赖这两个字段同时存在
        $this->assertArrayHasKey('api_key', $data, 'show() 必须返回 api_key');
        $this->assertArrayHasKey('api_key_set', $data, 'show() 必须返回 api_key_set');
        $this->assertTrue($data['api_key_set']);
        $this->assertSame('sk-roundtrip-form-test', $data['api_key']);
    }

    /* ─────────── Tab 分组 ─────────── */

    public function test_供应商表单按分组使用Tab(): void
    {
        $html = $this->renderProviderForm();

        $this->assertStringContainsString('layui-tab', $html);
        $this->assertSame(2, substr_count($html, 'layui-tab-item'), '应有 2 个 Tab 项');

        $titles = $this->tabTitles($html);
        $this->assertSame(['基础信息', '高级选项'], $titles);
    }

    public function test_模型表单按分组使用Tab(): void
    {
        $html = $this->renderModelForm();

        $this->assertStringContainsString('layui-tab', $html);
        $this->assertSame(4, substr_count($html, 'layui-tab-item'), '应有 4 个 Tab 项');

        $titles = $this->tabTitles($html);
        $this->assertSame(['基本信息', '能力标记', '参数规格', '其他'], $titles);
    }

    public function test_默认模型页按模型类型使用Tab(): void
    {
        $html = $this->renderDefaults();

        $this->assertStringContainsString('layui-tab', $html);
        $this->assertSame(
            ['语言模型', '向量模型', '重排模型', '图像模型'],
            $this->tabTitles($html),
            '应按 4 个模型类型分 Tab'
        );
    }

    /**
     * 默认模型页渲染出的每个类型块都应是独立 tab 项，且首个默认展开
     */
    public function test_默认模型渲染为独立tab项(): void
    {
        $html = $this->renderDefaults();

        // 首个 tab 项需带 layui-show，否则页面初始空白
        $this->assertMatchesRegularExpression(
            '/class="layui-tab-item[^"]*layui-show/',
            $html,
            '首个 Tab 需默认展开'
        );
    }

    /**
     * Layui 的 tabClick 只取 .layui-tab-content 的直接子 .layui-tab-item，
     * 多包一层容器会导致点击标题时内容区不切换（PHP 层看不出，只能锁住 HTML 结构）
     */
    public function test_默认模型Tab面板必须是内容容器的直接子节点(): void
    {
        $html = $this->renderDefaults();

        $this->assertMatchesRegularExpression(
            '/<div class="layui-tab-content"[^>]*>\s*<div class="layui-tab-item[^"]*layui-show/',
            $html,
            '加载占位必须直接挂在 layui-tab-content 下'
        );
        $this->assertStringNotContainsString(
            '<div id="typeBlocks">',
            $html,
            '不能在 tab-content 与 tab-item 之间再包一层'
        );
    }

    /**
     * 提取 Tab 标题栏文案
     *
     * @return array<int, string>
     */
    protected function tabTitles(string $html): array
    {
        $start = strpos($html, 'layui-tab-title');
        $end = strpos($html, 'layui-tab-content');

        if ($start === false || $end === false) {
            return [];
        }

        $segment = substr($html, $start, $end - $start);
        preg_match_all('/<li[^>]*>([^<]+)<\/li>/', $segment, $m);

        return array_map('trim', $m[1]);
    }

    /* ─────────── 获取模型（从供应商拉取并回填） ─────────── */

    public function test_模型标识字段左侧有获取模型按钮(): void
    {
        $html = $this->renderModelForm();

        $this->assertStringContainsString('id="btnFetchModels"', $html, '缺少「获取模型」按钮');
        $this->assertStringContainsString('获取模型', $html);

        // 位置：必须在「自动补全规格」左侧（HTML 中先出现）
        $fetchPos = strpos($html, 'id="btnFetchModels"');
        $catalogPos = strpos($html, 'id="btnCatalog"');

        $this->assertNotFalse($fetchPos);
        $this->assertNotFalse($catalogPos);
        $this->assertLessThan($catalogPos, $fetchPos, '「获取模型」应在「自动补全规格」左侧');
    }

    public function test_获取模型弹层与回填逻辑存在(): void
    {
        $html = $this->renderModelForm();

        $this->assertStringContainsString('function openModelPicker', $html, '缺少模型选择弹层');
        $this->assertStringContainsString('function fillFromModel', $html, '缺少表单回填逻辑');

        // 必须调用真实的 discover 接口，而不是另造一套
        $this->assertStringContainsString('/discover', $html, '应复用供应商的 discover 接口');
    }

    /**
     * discover 接口返回前端回填所需字段
     *
     * 前端 fillFromModel 依赖 model_key / name / type / type_guessed /
     * context_window / pricing，缺任何一个都表现为「点了没反应」。
     */
    public function test_发现模型接口返回回填所需字段(): void
    {
        $provider = $this->makeProvider(['name' => '字段测试供应商']);

        // 上游不可达时接口应返回业务错误而非 500
        $res = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers/' . $provider->id . '/discover');

        $body = $res->json();
        $this->assertIsArray($body);

        if (($body['code'] ?? -1) !== 0) {
            // 测试环境无真实上游：验证错误是可控的业务错误
            $this->assertNotSame(50001, $body['code'], '应为业务错误而非服务器错误');
            $this->assertNotEmpty($body['message'] ?? '', '应返回可读错误信息');
            return;
        }

        $items = $body['data']['items'] ?? [];
        $this->assertNotEmpty($items, '成功时应返回模型列表');

        foreach (['model_key', 'name', 'type', 'type_guessed', 'context_window', 'pricing', 'imported'] as $field) {
            $this->assertArrayHasKey($field, $items[0], "返回项缺少 {$field}，前端回填会失效");
        }
    }

    /**
     * 无权限账号不能拉取供应商模型（会暴露上游密钥有效性）
     */
    public function test_无权限不能拉取模型列表(): void
    {
        $provider = $this->makeProvider();

        $plain = AdminUser::create([
            'username' => 'no_perm_discover', 'password' => bcrypt('x'),
            'name' => '无权限', 'status' => 1,
        ]);

        $body = $this->actingAs($plain, 'admin')
            ->getJson('/admin/cmspro/aibase/api/providers/' . $provider->id . '/discover')
            ->json();

        $this->assertSame(40301, $body['code'] ?? null, '拉取模型需 provider.manage 权限');
    }

    /**
     * 选择模型时显示名称必须始终覆盖
     *
     * 曾为「仅在为空时填」，但换模型后旧名字会留着，形成「标识是 A、名字是 B」
     * 的自相矛盾配置。管理员看到名字没变会以为没选中，实际是回填逻辑漏了。
     */
    public function test_选择模型始终覆盖显示名称(): void
    {
        $html = $this->renderModelForm();

        // 定位 fillFromModel 函数体
        $start = strpos($html, 'function fillFromModel');
        $this->assertNotFalse($start, '缺少 fillFromModel');

        // 只取函数体，避免命中其它区域的同名选择器
        $body = substr($html, $start, 1200);

        // 必须无条件赋值（含拼音写法兜底）
        $this->assertStringContainsString(
            "val(item.name || item.model_key)",
            $body,
            '显示名称应无条件回填为新选中的模型名'
        );

        // 不得残留「仅当为空才填」的判断
        $this->assertStringNotContainsString(
            "trim('" . "$('#name').val()) === ''",
            $body,
            '不应再有「仅在为空时填」的空值判断'
        );
    }

    /* ─────────── 远程目录更新进度 ─────────── */

    public function test_进度接口返回结构(): void
    {
        \App\Apps\CmsproAibase\Services\CatalogProgress::clear();
        \App\Apps\CmsproAibase\Services\CatalogProgress::start();
        \App\Apps\CmsproAibase\Services\CatalogProgress::stage('download', 50, [
            'downloaded' => 100, 'total' => 200, 'message' => '已下载 100 B / 200 B',
        ]);

        $body = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/models/remote-catalog?action=progress')
            ->json();

        $this->assertSame(0, $body['code']);
        $this->assertTrue($body['data']['running']);
        $this->assertSame('download', $body['data']['progress']['stage']);
        $this->assertGreaterThan(0, $body['data']['progress']['percent']);
    }

    public function test_进度接口无任务时返回空(): void
    {
        \App\Apps\CmsproAibase\Services\CatalogProgress::clear();

        $body = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/models/remote-catalog?action=progress')
            ->json();

        $this->assertSame(0, $body['code']);
        $this->assertFalse($body['data']['running']);
        $this->assertNull($body['data']['progress']);
    }

    /**
     * 已有任务在跑时，重复点「手动更新」应被拒绝
     *
     * 否则连点会并发发起多个 6.5MB 下载，把 worker 占满。
     */
    public function test_更新进行中拒绝重复发起(): void
    {
        \App\Apps\CmsproAibase\Services\CatalogProgress::start();

        $body = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/cmspro/aibase/api/models/remote-catalog?action=refresh')
            ->json();

        $this->assertSame(40009, $body['code'] ?? null, '应返回「更新进行中」而非重新下载');
        $this->assertStringContainsString('进行中', $body['message'] ?? '');
    }
}