<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\ModelCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * CMSPRO 官方模型对接（TokenPlan / AI 网关）
 *
 * 基座自己不需要预置任何官方模型：在「模型管理」页填上网址与站点令牌，
 * 就会把官网「模型策略」里启用的模型同步成本地供应商 + 模型行，
 * 之后基座的所有调用方（对外 OpenAI 兼容接口、AI 开发助手）都能直接用。
 *
 * 两个地址容易混淆，这里固定死：
 * - 对话通道：{官网}/open/llm/tokenplan/v1（官网 Go 通道，OpenAI 兼容）
 * - 管理接口：{官网}/api/tokenplan/{me|models}（官网 PHP 直出，Bearer 站点令牌）
 *
 * 计费口径：令牌是「站点令牌」，用量与额度由官网结算，本地不重复计价，
 * 因此同步过来的模型**不写 pricing**，只写上下文等模型自身属性。
 */
class OfficialGateway
{
    /** 官网默认地址（与 AI 开发助手同一口径，跨版本发布不变） */
    public const DEFAULT_BASE = 'https://v5.cmspro.cn';

    /** 官网 OpenAI 兼容对话通道 */
    public const CHAT_PATH = '/open/llm/tokenplan/v1';

    /** 官网令牌自检（含套餐与用量） */
    public const ME_PATH = '/api/tokenplan/me';

    /** 官网模型清单（与「模型策略」页同源） */
    public const MODELS_PATH = '/api/tokenplan/models';

    /** 本地供应商固定名称 */
    public const PROVIDER_NAME = 'CMSPRO官方';

    /** provider.options.source 取值，用于识别「这条供应商是官方对接建的」 */
    public const SOURCE = 'tokenplan';

    /**
     * 当前对接状态（供页面弹层预填）
     *
     * 除本地供应商信息外，还带回「官网登录态 + 套餐 + 模型清单」：
     * 页面据此判断是先弹登录授权，还是直接展示套餐与模型。
     */
    public function status(): array
    {
        $provider = $this->provider();

        $modelCount = 0;
        $enabledCount = 0;

        if ($provider !== null) {
            $modelCount = Model::where('provider_id', $provider->id)
                ->where('type', Model::TYPE_LANGUAGE)
                ->count();
            $enabledCount = Model::where('provider_id', $provider->id)
                ->where('type', Model::TYPE_LANGUAGE)
                ->where('status', 1)
                ->count();
        }

        $options = $provider->options ?? [];
        $token = $provider?->api_key ?? '';
        $snapshot = $this->snapshot();

        return [
            'connected' => $provider !== null,
            'base' => (string) ($options['official_base'] ?? $snapshot['base']),
            'chat_base' => (string) ($provider->base_url ?? ($snapshot['base'] . self::CHAT_PATH)),
            'site_id' => (string) ($options['site_id'] ?? $snapshot['site_id']),
            'provider_id' => $provider?->id,
            'provider_status' => $provider?->status,
            'token_tail' => $token !== '' ? substr($token, -4) : $snapshot['token_tail'],
            'models' => $modelCount,
            'enabled_models' => $enabledCount,
            'synced_at' => (string) ($options['synced_at'] ?? ''),
            'prefill' => $this->prefill(),
            // 官网登录态（独立授权拿到的站点令牌）
            'logged_in' => $snapshot['logged_in'],
            'official_base' => $snapshot['base'],
            'account' => $snapshot['account'],
            'subscription' => $snapshot['subscription'],
            'remote_models' => $snapshot['models'],
            'remote_error' => $snapshot['error'],
        ];
    }

    /**
     * 官网侧快照：登录态、官方账号、套餐、模型清单
     *
     * 已登录才请求远端；失败只回错误文案，不抛异常（页面照常可用）。
     * 结果按「官网地址 + 令牌尾号」缓存 60 秒，避免同一弹层重复拉取。
     *
     * @return array{logged_in:bool,base:string,site_id:string,token_tail:string,account:array,subscription:array,models:array,error:string}
     */
    public function snapshot(): array
    {
        $auth = app(OfficialAuth::class);
        $token = $auth->token();
        $base = $auth->baseUrl();

        $empty = [
            'logged_in' => false,
            'base' => $base,
            'site_id' => (string) ($auth->account()?->client_id ?? ''),
            'token_tail' => '',
            'account' => [],
            'subscription' => [],
            'models' => [],
            'error' => '',
        ];

        if ($token === '') {
            return $empty;
        }

        // 单一缓存键 + 令牌尾号校验：令牌变了直接重算，断开连接后调用 forgetSnapshot() 清空
        $cacheKey = 'cmspro_aibase_official_snapshot';
        $tail = substr($token, -8);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && ($cached['_tail'] ?? '') === $tail && ($cached['base'] ?? '') === $base) {
            unset($cached['_tail']);

            return $cached;
        }

        $fresh = Cache::remember($cacheKey, 60, function () use ($auth, $base, $token, $tail) {
            $me = $auth->me();

            if (! $me['success']) {
                return [
                    'logged_in' => false,
                    'base' => $base,
                    'site_id' => (string) ($auth->account()?->client_id ?? ''),
                    'token_tail' => substr($token, -4),
                    'account' => [],
                    'subscription' => [],
                    'models' => [],
                    'error' => (string) ($me['message'] ?? '官网登录状态校验失败'),
                    '_tail' => $tail,
                ];
            }

            $data = $me['data'];
            $remote = $this->models($base, $token);

            return [
                'logged_in' => true,
                'base' => $base,
                'site_id' => (string) ($data['client_id'] ?? ($auth->account()?->client_id ?? '')),
                'token_tail' => substr($token, -4),
                'account' => [
                    'nickname' => (string) ($data['official_nickname'] ?? ''),
                    'uid' => (string) ($data['official_uid'] ?? ''),
                    'bound' => (bool) ($data['bound'] ?? false),
                ],
                'subscription' => (array) ($data['subscription'] ?? []),
                'models' => $this->briefModels($remote ?? []),
                'error' => $remote === null ? '官网模型清单拉取失败，请稍后重试' : '',
                '_tail' => $tail,
            ];
        });

        if (is_array($fresh)) {
            unset($fresh['_tail']);
        }

        return is_array($fresh) ? $fresh : $empty;
    }

    /**
     * 模型清单精简（页面弹层展示用）
     *
     * @param  array<int,array<string,mixed>>  $models
     * @return array<int,array{id:string,owned_by:string,multiplier:float|null,is_free:bool,available:bool,remark:string}>
     */
    public function briefModels(array $models): array
    {
        $brief = [];

        foreach ($models as $item) {
            $key = trim((string) ($item['id'] ?? ''));

            if ($key === '') {
                continue;
            }

            $isFree = (bool) ($item['x_is_free'] ?? false);
            $multiplier = isset($item['x_multiplier']) ? (float) $item['x_multiplier'] : null;

            $brief[] = [
                'id' => $key,
                'owned_by' => (string) ($item['owned_by'] ?? ''),
                'multiplier' => $multiplier,
                'is_free' => $isFree,
                'available' => array_key_exists('x_available', $item) ? (bool) $item['x_available'] : true,
                'remark' => $this->remark($item),
            ];
        }

        return $brief;
    }

    /**
     * 清掉官网快照缓存（登录/断开/同步后调用，保证下次读到最新状态）
     */
    public function forgetSnapshot(): void
    {
        Cache::forget('cmspro_aibase_official_snapshot');
    }

    /**
     * 从本机已装的「AI 开发助手」里预填官网地址与站点标识
     *
     * 同一站点通常先在 Aidev 里完成过官方绑定，令牌已经存在；
     * 这里只回尾号供页面显示，真正的令牌由 resolveToken() 在服务端取用，
     * 不把明文令牌下发到浏览器。
     */
    public function prefill(): array
    {
        $token = $this->aidevToken();
        $siteId = '';
        $nickname = '';
        $base = '';

        $table = 'app_cmspro_aidev_tokenplan_accounts';

        if (Schema::hasTable($table)) {
            $row = DB::table($table)->orderByDesc('id')->first();

            if ($row !== null) {
                $siteId = (string) ($row->client_id ?? '');
                $nickname = (string) ($row->official_nickname ?? '');
                $base = $this->normalizeBase((string) ($row->base_url ?? ''));
            }
        }

        return [
            'base' => $base !== '' ? $base : self::DEFAULT_BASE,
            'site_id' => $siteId,
            'nickname' => $nickname,
            'token_tail' => $token !== '' ? substr($token, -4) : '',
            'token_ready' => $token !== '',
        ];
    }

    /**
     * 已对接的本地供应商（按 options.source 识别）
     */
    public function provider(): ?Provider
    {
        $providers = Provider::orderBy('id')->get();

        foreach ($providers as $provider) {
            if ((string) (($provider->options ?? [])['source'] ?? '') === self::SOURCE) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * 校验令牌（官网 /api/tokenplan/me）
     *
     * @return array{ok:bool,message:string,base?:string,data?:array}
     */
    public function probe(string $base, string $token): array
    {
        $base = $this->normalizeBase($base);

        if (trim($token) === '') {
            return [
                'ok' => false,
                'message' => '请填写站点令牌：可在「AI 开发助手 → 订阅与额度」页复制，或先在 AI 开发助手完成官方登录',
            ];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(12)
                ->acceptJson()
                ->get($base . self::ME_PATH);
        } catch (\Throwable $e) {
            Log::warning('AI基座对接官方：令牌自检请求失败', ['base' => $base, 'error' => $e->getMessage()]);

            return ['ok' => false, 'message' => '连接官网失败：' . $e->getMessage()];
        }

        $json = $response->json();

        if (! is_array($json)) {
            return ['ok' => false, 'message' => '官网返回内容无法解析（HTTP ' . $response->status() . '）'];
        }

        if ((int) ($json['code'] ?? -1) !== 0) {
            $message = (string) ($json['message'] ?? '');
            $message = $message !== '' ? $message : ('官网拒绝了该令牌（HTTP ' . $response->status() . '）');

            return ['ok' => false, 'message' => $message];
        }

        $data = $json['data'] ?? null;

        if (! is_array($data) || (string) ($data['client_id'] ?? '') === '') {
            return ['ok' => false, 'message' => '官网未返回站点身份，请确认地址指向 CMSPRO 官网'];
        }

        return ['ok' => true, 'message' => '令牌有效', 'base' => $base, 'data' => $data];
    }

    /**
     * 拉取官方模型清单
     *
     * 结构与 OpenAI /v1/models 一致（object=list + data 列表），外面还可以包一层
     * 框架 ApiResponse（{code:0,data:{object:list,data:[...]}}），两种都要认。
     *
     * @return array<int,array<string,mixed>>|null  null 表示请求失败
     */
    public function models(string $base, string $token): ?array
    {
        try {
            $response = Http::withToken($token)
                ->timeout(15)
                ->acceptJson()
                ->get($this->normalizeBase($base) . self::MODELS_PATH);
        } catch (\Throwable $e) {
            Log::warning('AI基座对接官方：拉取模型清单失败', ['error' => $e->getMessage()]);

            return null;
        }

        $json = $response->json();

        if (! is_array($json)) {
            return null;
        }

        $payload = $json['data'] ?? null;

        if (is_array($payload) && isset($payload['data']) && is_array($payload['data'])) {
            return array_values($payload['data']);
        }

        if (is_array($payload) && array_is_list($payload)) {
            return array_values($payload);
        }

        return null;
    }

    /**
     * 验证并同步：建/更新官方供应商 + 同步模型行
     *
     * @return array{ok:bool,message:string,data?:array}
     */
    public function sync(string $base, string $token, string $siteId = ''): array
    {
        $provider = $this->provider();

        // 地址/令牌留空时按「沿用上次」处理：改完官网侧策略只想重新同步，不必重填
        $token = $this->resolveToken($token, $provider);
        $base = $this->normalizeBase($base !== ''
            ? $base
            : (string) (($provider->options ?? [])['official_base'] ?? app(OfficialAuth::class)->baseUrl()));

        $probe = $this->probe($base, $token);

        if (! $probe['ok']) {
            return ['ok' => false, 'message' => $probe['message']];
        }

        $identity = $probe['data'] ?? [];
        $base = $probe['base'] ?? $base;
        $siteId = trim($siteId) !== '' ? trim($siteId) : (string) ($identity['client_id'] ?? '');

        $remoteModels = $this->models($base, $token);

        if ($remoteModels === null) {
            return ['ok' => false, 'message' => '拉取官网模型清单失败：请确认官网可访问，且已部署最新版本 TokenPlan'];
        }

        if ($remoteModels === []) {
            return [
                'ok' => false,
                'message' => '官网未返回任何模型：请确认官网已安装 AI 基座，并在「模型策略」中启用模型',
            ];
        }

        $provider = $this->saveProvider($provider, $base, $token, $siteId);
        $stats = $this->syncModels($provider, $remoteModels);
        $this->forgetSnapshot();

        $plan = $identity['subscription']['plan_name'] ?? '';

        return [
            'ok' => true,
            'message' => sprintf(
                '已对接 CMSPRO 官方：新增 %d 个、更新 %d 个、停用 %d 个官方模型',
                $stats['added'],
                $stats['updated'],
                $stats['disabled']
            ),
            'data' => [
                'provider_id' => $provider->id,
                'base' => $base,
                'site_id' => $siteId,
                'account' => [
                    'client_id' => (string) ($identity['client_id'] ?? ''),
                    'nickname' => (string) ($identity['official_nickname'] ?? ''),
                    'bound' => (bool) ($identity['bound'] ?? false),
                    'plan_name' => (string) $plan,
                    'remaining_tokens' => $identity['subscription']['remaining_tokens'] ?? null,
                ],
                'stats' => $stats,
                'total' => count($remoteModels),
            ],
        ];
    }

    /**
     * 令牌解析顺序：页面填写 → 本应用已登录的站点令牌 → 本机 AI 开发助手已存 → 上次对接留存
     *
     * 本应用自己的登录授权排在 Aidev 之前：两条通道都指向同一官网，
     * 但基座内授权拿到的是自己的站点身份，官网侧的套餐与站点绑定以它为准。
     */
    public function resolveToken(string $token, ?Provider $provider = null): string
    {
        $token = trim($token);

        if ($token !== '') {
            return $token;
        }

        $fromAuth = app(OfficialAuth::class)->token();

        if ($fromAuth !== '') {
            return $fromAuth;
        }

        $fromAidev = $this->aidevToken();

        if ($fromAidev !== '') {
            return $fromAidev;
        }

        return (string) ($provider?->api_key ?? '');
    }

    /**
     * 读取 AI 开发助手保存的站点令牌（解密失败按未配置处理）
     */
    protected function aidevToken(): string
    {
        $table = 'app_cmspro_aidev_tokenplan_accounts';

        if (! Schema::hasTable($table)) {
            return '';
        }

        $row = DB::table($table)->where('status', 1)->orderByDesc('id')->first();

        if ($row === null || empty($row->access_token)) {
            return '';
        }

        try {
            return (string) Crypt::decryptString($row->access_token);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 写入/更新官方供应商
     */
    protected function saveProvider(?Provider $provider, string $base, string $token, string $siteId): Provider
    {
        $options = $provider->options ?? [];
        $options['source'] = self::SOURCE;
        $options['official_base'] = $base;
        $options['site_id'] = $siteId;
        $options['synced_at'] = date('Y-m-d H:i:s');

        $provider = $provider ?? new Provider();
        $provider->fill([
            'name' => self::PROVIDER_NAME,
            'driver' => 'openai',
            'base_url' => $base . self::CHAT_PATH,
            // 官方清单走 /api/tokenplan/models，与对话通道不同路径，
            // 这里置空避免「自动发现」按 OpenAI /models 去拉一个不存在的接口
            'models_endpoint' => '',
            'options' => $options,
            'status' => 1,
            'remark' => '由 CMSPRO 官方 TokenPlan 提供：令牌为本站点令牌，额度与计费在官网结算',
        ]);

        if ($token !== '') {
            $provider->api_key = $token;
        }

        if ((int) $provider->sort === 0) {
            $provider->sort = 100;
        }

        $provider->save();

        return $provider;
    }

    /**
     * 同步模型行
     *
     * 只处理语言模型（官方清单当前只出对话模型）。清单里消失的模型置停用而非删除，
     * 避免抹掉管理员手工调整过的能力标记。
     *
     * @return array{added:int,updated:int,disabled:int}
     */
    protected function syncModels(Provider $provider, array $remoteModels): array
    {
        $existing = Model::where('provider_id', $provider->id)
            ->where('type', Model::TYPE_LANGUAGE)
            ->get()
            ->keyBy(static fn (Model $m) => (string) $m->model_key);

        $stats = ['added' => 0, 'updated' => 0, 'disabled' => 0];
        $seen = [];

        foreach ($remoteModels as $item) {
            $key = trim((string) ($item['id'] ?? ''));

            if ($key === '') {
                continue;
            }

            $seen[$key] = true;

            // x_available=false 表示官网侧对应基础模型缺失，先落停用，避免线上调用必失败
            $available = array_key_exists('x_available', $item) ? (bool) $item['x_available'] : true;
            $remark = $this->remark($item);
            $specs = ModelCatalog::guessSpecs($key);

            $row = $existing->get($key);

            if ($row === null) {
                Model::create([
                    'provider_id' => $provider->id,
                    'model_key' => $key,
                    'name' => $key,
                    'type' => Model::TYPE_LANGUAGE,
                    'capability' => 'chat',
                    // 官方清单不声明能力，按保守默认：流式与 JSON 开，工具与视觉关
                    'abilities' => ['stream' => true, 'tools' => false, 'json' => true, 'vision' => false],
                    'context_window' => (int) ($specs['context_window'] ?? 0),
                    'max_output' => (int) ($specs['max_output'] ?? 0),
                    'status' => $available ? 1 : 0,
                    'sort' => 0,
                    'remark' => $remark,
                ]);
                $stats['added']++;

                continue;
            }

            $row->name = $key;
            $row->remark = $remark;

            if (! $available) {
                $row->status = 0;
            }

            $row->save();
            $stats['updated']++;
        }

        foreach ($existing as $key => $row) {
            if (! isset($seen[(string) $key]) && (int) $row->status === 1) {
                $row->status = 0;
                $row->save();
                $stats['disabled']++;
            }
        }

        return $stats;
    }

    /**
     * 备注：写官方倍率/免费标记，便于管理员在本地列表里核对官网口径
     */
    protected function remark(array $item): string
    {
        $parts = ['CMSPRO 官方模型'];

        if (! empty($item['x_is_free'])) {
            $parts[] = '免费';
        } elseif (isset($item['x_multiplier'])) {
            $parts[] = '×' . rtrim(rtrim(number_format((float) $item['x_multiplier'], 4, '.', ''), '0'), '.');
        }

        if (array_key_exists('x_available', $item) && ! (bool) $item['x_available']) {
            $parts[] = '官网未就绪';
        }

        return implode(' · ', $parts);
    }

    /**
     * 统一官网根地址
     *
     * 允许管理员粘贴「/api/tokenplan/me」「/open/llm/tokenplan/v1」这类完整地址，
     * 一律截回站点根，避免把路径再拼一遍变成双段地址。
     */
    public function normalizeBase(string $base): string
    {
        $base = trim($base);

        if ($base === '') {
            return self::DEFAULT_BASE;
        }

        foreach (['/api/tokenplan', '/open/llm'] as $mark) {
            $pos = strpos($base, $mark);

            if ($pos !== false) {
                $base = substr($base, 0, $pos);
            }
        }

        $base = rtrim($base, '/');

        return $base !== '' ? $base : self::DEFAULT_BASE;
    }
}
