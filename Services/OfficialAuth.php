<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\OfficialAccount;
use App\Apps\CmsproAibase\Support\SiteIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CMSPRO 官方站点身份与授权（OAuth 客户端）
 *
 * 基座取官方模型要「站点令牌」，令牌只能通过官网统一登录授权获得：
 * 1. register   → 向官网自助登记本站点（site_id + site_secret，幂等）
 * 2. handoff    → 换一次性授权地址（浏览器只拿这个地址，不接触站点密钥）
 * 3. SSO 登录   → 官网统一登录页 → 回跳本站 callback（带一次性 ticket）
 * 4. token      → 服务端用 ticket 换长期站点令牌
 *
 * 全程不改 CmsproSso，只是它的公开 API 客户端；站点密钥与令牌都只存本表（加密列）。
 */
class OfficialAuth
{
    /** OAuth state 有效期（秒） */
    public const STATE_TTL = 600;

    /** 官网默认地址 */
    public const DEFAULT_BASE = OfficialAccount::DEFAULT_BASE;

    public function account(): ?OfficialAccount
    {
        try {
            return OfficialAccount::current();
        } catch (\Throwable $e) {
            // 表还没建（老版本升级中）时按未配置处理，不阻断模型页
            return null;
        }
    }

    /**
     * 官网地址（未填则用官方默认）
     */
    public function baseUrl(): string
    {
        $stored = rtrim(trim((string) ($this->account()?->base_url ?? '')), '/');

        return $stored !== '' ? $stored : self::DEFAULT_BASE;
    }

    /**
     * Go 网关地址（对话数据面）
     */
    public function modelsBase(): string
    {
        $explicit = trim((string) ($this->account()?->gateway_base_url ?? ''));

        return $explicit !== '' ? rtrim($explicit, '/') : $this->baseUrl() . OfficialGateway::CHAT_PATH;
    }

    /**
     * 本站点根地址（官网登记与回跳用）
     */
    public function siteUrl(): string
    {
        $url = url('/');
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return rtrim($url, '/');
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * 站点名称（官网后台识别客户用）
     */
    public function siteName(): string
    {
        $name = trim((string) config('app.name', ''));

        if ($name !== '' && ! in_array(strtolower($name), ['laravel', 'cmspro'], true)) {
            return $name;
        }

        return (string) parse_url($this->siteUrl(), PHP_URL_HOST);
    }

    /**
     * 当前令牌（已连接且未过期才返回）
     */
    public function token(): string
    {
        $account = $this->account();

        return $account !== null && $account->tokenUsable() ? $account->getAccessToken() : '';
    }

    /**
     * 是否已登录（拿到可用站点令牌）
     */
    public function connected(): bool
    {
        return $this->token() !== '';
    }

    /**
     * 确保本站点身份存在（安装后即生成，管理员无需填写）
     */
    public function ensureIdentity(): bool
    {
        $account = $this->account();

        if ($account === null) {
            // 首次使用时表里还没有记录：直接创建一条，地址留空回退默认官网
            $account = new OfficialAccount();
            $account->base_url = self::DEFAULT_BASE;
            $account->save();
        }

        if (trim((string) $account->base_url) === '') {
            $account->base_url = self::DEFAULT_BASE;
            $account->save();
        }

        // 站点身份与同站点其它 AI 应用共用：一台机器只有一个 site_id，
        // 官网站点表只会有一条记录，避免同一账号被算成多个站点重复扣费
        $identity = app(SiteIdentity::class)->get();
        $changed = false;

        if ((string) $account->client_id !== $identity['site_id']) {
            $account->client_id = $identity['site_id'];
            $changed = true;
        }

        if ($account->getClientSecret() !== $identity['site_secret']) {
            $account->setClientSecret($identity['site_secret']);
            $changed = true;
        }

        if (! $changed && $account->exists && trim((string) $account->client_id) !== '') {
            return true;
        }

        // 身份换了（或首次生成）：旧站点令牌对新身份无效，清掉让用户重新绑定一次
        if ($account->getAccessToken() !== '') {
            $account->setAccessToken('');
        }
        $account->status = OfficialAccount::STATUS_DISCONNECTED;
        $account->official_uid = '';
        $account->official_nickname = '';
        $account->expires_at = null;
        $account->save();

        return true;
    }

    /**
     * 向官网自助登记本站（幂等）
     *
     * @return array{success:bool,message:string}
     */
    public function register(): array
    {
        if (! $this->ensureIdentity()) {
            return ['success' => false, 'message' => '尚未生成站点身份'];
        }

        $account = $this->account();

        try {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl() . '/api/tokenplan/site/register', [
                'site_id' => (string) $account->client_id,
                'site_url' => $this->siteUrl(),
                'site_name' => $this->siteName(),
                'site_secret' => $account->getClientSecret(),
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网：' . $e->getMessage()];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('登记接口返回 HTTP ' . $response->status())),
            ];
        }

        return ['success' => true, 'message' => 'ok'];
    }

    /**
     * 本站回跳路径（官网授权完成后跳回这里换令牌）
     *
     * 官网侧只接受 /admin/cmspro/ 下的相对路径，其他值一律回落到 AI 开发助手的默认路径。
     */
    public function returnPath(): string
    {
        return '/admin/cmspro/aibase/official/callback';
    }

    /**
     * 本站完整回调地址（本次登录浏览器可访问的同源 URL）
     *
     * 官网授权完成后直接 302 回它，不再依赖官网登记的 site_url，
     * 内网 IP / localhost / 反代改 Host 场景也能回到当前浏览器所在的地址。
     */
    public function callbackUrl(): string
    {
        return url($this->returnPath());
    }

    /**
     * 取一次性授权地址（服务端完成登记与 handoff）
     *
     * @return array{success:bool,message:string,url:string}
     */
    public function authorizeUrl(string $sid = ''): array
    {
        $register = $this->register();

        if (! $register['success']) {
            return ['success' => false, 'message' => $register['message'], 'url' => ''];
        }

        $account = $this->account();
        $state = bin2hex(random_bytes(16));

        Cache::put($this->stateKey($state), ['sid' => $sid], self::STATE_TTL);

        try {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl() . '/api/tokenplan/site/handoff', [
                'site_id' => (string) $account->client_id,
                'site_secret' => $account->getClientSecret(),
                'state' => $state,
                'return_path' => $this->returnPath(),
                // 本次登录的完整回调地址（浏览器此刻访问本站所用的 host）
                'callback_url' => $this->callbackUrl(),
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网授权入口：' . $e->getMessage(), 'url' => ''];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('授权入口返回 HTTP ' . $response->status())),
                'url' => '',
            ];
        }

        return ['success' => true, 'message' => 'ok', 'url' => (string) ($json['data']['authorize_url'] ?? '')];
    }

    /**
     * 消费 state（一次性），回带发起页面的会话号
     *
     * @return array{sid:string}|null
     */
    public function consumeState(string $state): ?array
    {
        if ($state === '') {
            return null;
        }

        $payload = Cache::pull($this->stateKey($state));

        return is_array($payload) ? $payload : ($payload === null ? null : ['sid' => '']);
    }

    /**
     * 用一次性 ticket 换站点令牌
     *
     * @return array{success:bool,message:string,token:string,expires_in:int}
     */
    public function exchange(string $ticket): array
    {
        $account = $this->account();

        if ($account === null) {
            return ['success' => false, 'message' => '尚未生成站点身份', 'token' => '', 'expires_in' => 0];
        }

        try {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl() . '/api/tokenplan/site/token', [
                'site_id' => (string) $account->client_id,
                'site_secret' => $account->getClientSecret(),
                'ticket' => $ticket,
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '无法连接官网授权接口：' . $e->getMessage(), 'token' => '', 'expires_in' => 0];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('授权接口返回 HTTP ' . $response->status())),
                'token' => '',
                'expires_in' => 0,
            ];
        }

        return [
            'success' => true,
            'message' => 'ok',
            'token' => (string) ($json['data']['access_token'] ?? ''),
            'expires_in' => (int) ($json['data']['expires_in'] ?? 0),
        ];
    }

    /**
     * 落库令牌并回填官方账号信息
     *
     * @param  array{token:string,expires_in:int}  $result
     */
    public function storeToken(array $result): void
    {
        $account = $this->account();

        if ($account === null) {
            return;
        }

        $account->setAccessToken((string) $result['token']);
        $account->expires_at = (int) $result['expires_in'] > 0
            ? date('Y-m-d H:i:s', time() + (int) $result['expires_in'])
            : null;
        $account->status = OfficialAccount::STATUS_CONNECTED;
        $account->last_check_at = date('Y-m-d H:i:s');
        $account->save();

        $me = $this->me();

        if ($me['success']) {
            $account->official_uid = (string) ($me['data']['official_uid'] ?? '');
            $account->official_nickname = (string) ($me['data']['official_nickname'] ?? '');
            $account->save();
        }
    }

    /**
     * 官网自检（同时触发官网侧按令牌完成站点绑定）
     *
     * @return array{success:bool,message:string,data:array}
     */
    public function me(): array
    {
        $token = $this->token();

        if ($token === '') {
            return ['success' => false, 'message' => '尚未登录 CMSPRO 官方账号', 'data' => []];
        }

        try {
            $response = Http::withToken($token)->timeout(10)->acceptJson()->get($this->baseUrl() . OfficialGateway::ME_PATH);
        } catch (\Throwable $e) {
            Log::warning('AI基座官方自检失败', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => '无法连接官网：' . $e->getMessage(), 'data' => []];
        }

        $json = $response->json();

        if (! is_array($json) || (int) ($json['code'] ?? -1) !== 0) {
            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? ('官方接口返回 HTTP ' . $response->status())),
                'data' => [],
            ];
        }

        return ['success' => true, 'message' => 'ok', 'data' => (array) ($json['data'] ?? [])];
    }

    /**
     * 断开连接（清令牌，保留站点身份便于重连）
     */
    public function disconnect(): void
    {
        $account = $this->account();

        if ($account === null) {
            return;
        }

        $account->setAccessToken('');
        $account->status = OfficialAccount::STATUS_DISCONNECTED;
        $account->official_uid = '';
        $account->official_nickname = '';
        $account->save();
    }

    protected function stateKey(string $state): string
    {
        return 'cmspro_aibase_official_state:' . $state;
    }
}
