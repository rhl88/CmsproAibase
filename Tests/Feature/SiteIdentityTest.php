<?php

namespace App\Apps\CmsproAibase\Tests\Feature;

use App\Apps\CmsproAibase\Models\OfficialAccount;
use App\Apps\CmsproAibase\Services\OfficialAuth;
use App\Apps\CmsproAibase\Support\SiteIdentity;
use App\Apps\CmsproAibase\Tests\AibaseTestCase;

/**
 * 站点身份共享
 *
 * 一台站点同时装 AI 基座与 AI 开发助手时，两者必须用同一个 site_id：
 * 官网按 site_id 建站点挂订阅，各自生成会让同一账号被算成多个站点、重复扣费。
 */
class SiteIdentityTest extends AibaseTestCase
{
    protected function identity(): SiteIdentity
    {
        return app(SiteIdentity::class);
    }

    protected function path(): string
    {
        return $this->identity()->path();
    }

    public function test_首次使用生成共享身份并落盘(): void
    {
        $data = $this->identity()->get();

        $this->assertMatchesRegularExpression(SiteIdentity::ID_PATTERN, $data['site_id']);
        $this->assertStringStartsWith(SiteIdentity::PREFIX, $data['site_id'], '不再带应用前缀');
        $this->assertSame(64, strlen($data['site_secret']));
        $this->assertFileExists($this->path());

        // 再次读取必须稳定，不能每次重新生成
        $again = $this->identity()->get();
        $this->assertSame($data['site_id'], $again['site_id']);
    }

    public function test_已有其它应用生成的身份会被直接复用(): void
    {
        // 模拟 AI 开发助手先初始化写下的身份
        $existing = ['site_id' => 'site_abcdef0123456789', 'site_secret' => str_repeat('c', 64)];
        @mkdir(dirname($this->path()), 0755, true);
        file_put_contents($this->path(), json_encode($existing));

        $data = $this->identity()->get();

        $this->assertSame('site_abcdef0123456789', $data['site_id'], '应复用已有身份而不是新生成');
        $this->assertSame(str_repeat('c', 64), $data['site_secret']);
    }

    public function test_损坏的身份文件会被重建(): void
    {
        file_put_contents($this->path(), 'not-json');

        $data = $this->identity()->get();

        $this->assertMatchesRegularExpression(SiteIdentity::ID_PATTERN, $data['site_id']);
        $this->assertStringStartsWith(SiteIdentity::PREFIX, $data['site_id']);
    }

    public function test_旧应用前缀身份迁移为共享身份并清空登录态(): void
    {
        $account = new OfficialAccount();
        $account->base_url = OfficialAccount::DEFAULT_BASE;
        $account->client_id = 'aibase_0123456789abcdef';
        $account->setClientSecret(str_repeat('d', 64));
        $account->setAccessToken('old-site-token');
        $account->status = OfficialAccount::STATUS_CONNECTED;
        $account->official_uid = '1001';
        $account->official_nickname = '张三';
        $account->save();

        app(OfficialAuth::class)->ensureIdentity();

        $account->refresh();

        $this->assertStringStartsWith(SiteIdentity::PREFIX, (string) $account->client_id, '旧身份应被替换');
        $this->assertSame('', $account->getAccessToken(), '旧令牌对新身份无效，必须清空');
        $this->assertSame(OfficialAccount::STATUS_DISCONNECTED, (int) $account->status);
        $this->assertSame('', (string) $account->official_uid);
    }

    public function test_身份已一致时不重复清空登录态(): void
    {
        $data = $this->identity()->get();

        $account = new OfficialAccount();
        $account->base_url = OfficialAccount::DEFAULT_BASE;
        $account->client_id = $data['site_id'];
        $account->setClientSecret($data['site_secret']);
        $account->setAccessToken('valid-site-token');
        $account->status = OfficialAccount::STATUS_CONNECTED;
        $account->save();

        app(OfficialAuth::class)->ensureIdentity();

        $account->refresh();

        $this->assertSame('valid-site-token', $account->getAccessToken(), '身份一致时不得把用户踢下线');
        $this->assertSame(OfficialAccount::STATUS_CONNECTED, (int) $account->status);
    }
}
