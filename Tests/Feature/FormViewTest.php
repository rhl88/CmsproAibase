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
     * layui 默认 label 宽 80px（内容区仅 50px），4 个汉字约 56px 必然折行。
     * 必须显式加宽并声明 nowrap，只加 nowrap 会把文字挤成溢出。
     */
    public function test_供应商表单标签不换行(): void
    {
        $html = $this->renderProviderForm();

        $this->assertMatchesRegularExpression(
            '/\.layui-form-label\s*\{[^}]*white-space:\s*nowrap/',
            $html,
            '缺少 nowrap，标签会折行'
        );
        $this->assertMatchesRegularExpression(
            '/\.layui-form-label\s*\{[^}]*width:\s*100px/',
            $html,
            'label 宽度需放宽到 100px（默认 80px 放不下 4 个汉字）'
        );
        // input-block 左边距必须同步，否则输入框会压到 label 上
        $this->assertMatchesRegularExpression(
            '/\.layui-input-block\s*\{[^}]*margin-left:\s*130px/',
            $html,
            'input-block 左边距需与 label 宽度同步'
        );
    }

    public function test_模型表单标签不换行(): void
    {
        $html = $this->renderModelForm();

        $this->assertMatchesRegularExpression('/\.layui-form-label\s*\{[^}]*white-space:\s*nowrap/', $html);
        $this->assertMatchesRegularExpression('/\.layui-form-label\s*\{[^}]*width:\s*100px/', $html);
        $this->assertMatchesRegularExpression('/\.layui-input-block\s*\{[^}]*margin-left:\s*130px/', $html);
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
}