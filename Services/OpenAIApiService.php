<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Support\AiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * 对外 OpenAI 兼容服务
 *
 * 提供两条通道共用的能力：
 * - PHP 通道：本站 /api/aibase/v1/* 直接由 PHP 转发（Laravel Http 客户端）
 * - Go 通道：本地服务应用的 Go 透传处理器先向 /internal/dispatch 询问上游
 *   地址与凭证，由 Go 转发（goroutine 不占 php-cgi worker）
 *
 * 两条通道共用同一套「客户端模型名 → 真实模型 + 上游地址 + 凭证」的解析，
 * 避免两边行为漂移（尤其模型别名与密钥选择）。
 */
class OpenAIApiService
{
    public function __construct(
        protected SettingService $settings,
        protected KeyScheduler $scheduler,
    ) {
    }

    /**
     * 对外 API 是否开启
     */
    public function enabled(): bool
    {
        return $this->settings->bool('api_enabled', false);
    }

    /**
     * 校验客户端凭证
     *
     * 未配置密钥时直接放行（仅适合内网调试，设置页有醒目提示）。
     * 用 hash_equals 比较，避免计时攻击。
     */
    public function authenticate(?string $authorization): bool
    {
        $expected = $this->settings->apiKey();

        if ($expected === '') {
            return true;
        }

        $token = (string) $authorization;

        if (str_starts_with($token, 'Bearer ')) {
            $token = substr($token, 7);
        }

        $token = trim($token);

        return $token !== '' && hash_equals($expected, $token);
    }

    /**
     * 按客户端模型名解析模型
     *
     * 支持三种写法，优先级从高到低：
     * 1. 纯数字 = 模型 ID（内部应用联调时最直接）
     * 2. 完整标识 `provider/model_key`（同一模型在多供应商下重名时用它区分）
     * 3. 模型标识 `model_key`（取第一个启用的）
     *
     * 只在启用的模型 + 启用的供应商里找，避免把已停用配置暴露给外部客户端。
     */
    public function resolveModel(string $name): ?Model
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        $base = Model::with('provider')
            ->where('status', 1)
            ->whereHas('provider', fn ($q) => $q->where('status', 1));

        if (ctype_digit($name)) {
            $byId = (clone $base)->where('id', (int) $name)->first();

            if ($byId !== null) {
                return $byId;
            }
        }

        if (str_contains($name, '/')) {
            [$providerName, $modelKey] = explode('/', $name, 2);

            $byFull = (clone $base)
                ->where('model_key', $modelKey)
                ->whereHas('provider', fn ($q) => $q->where('name', $providerName))
                ->first();

            if ($byFull !== null) {
                return $byFull;
            }
        }

        return (clone $base)->where('model_key', $name)->orderBy('sort')->orderBy('id')->first();
    }

    /**
     * 对外模型列表（OpenAI /v1/models 格式）
     *
     * 只列语言模型：这份列表的语义是「可对话的模型」，把向量/重排模型混进去
     * 会让客户端选中后必然调用失败。
     */
    public function listModels(): array
    {
        $models = Model::with('provider')
            ->where('status', 1)
            ->where('type', Model::TYPE_LANGUAGE)
            ->whereHas('provider', fn ($q) => $q->where('status', 1))
            ->orderBy('sort')->orderBy('id')
            ->get();

        $data = [];

        foreach ($models as $model) {
            $data[] = [
                'id' => $model->model_key,
                'object' => 'model',
                'created' => $model->create_time?->getTimestamp() ?? time(),
                'owned_by' => $model->provider?->name ?? 'cmspro',
            ];

            // 同供应商下同名模型用 provider/model_key 再列一次，
            // 让客户端在重名场景下也能精确指定
            if ($model->provider !== null) {
                $data[] = [
                    'id' => $model->provider->name . '/' . $model->model_key,
                    'object' => 'model',
                    'created' => $model->create_time?->getTimestamp() ?? time(),
                    'owned_by' => $model->provider->name,
                ];
            }
        }

        return $data;
    }

    /**
     * 解析上游调用信息（PHP 与 Go 两条通道共用）
     *
     * @return array{url:string, headers:array, model:Model}
     */
    public function upstreamTarget(Model $model, bool $stream): array
    {
        $provider = $model->provider;

        if ($provider === null) {
            throw AiException::notConfigured('该模型未绑定供应商，请先在后台修复配置');
        }

        $key = $this->effectiveKey($provider);

        $headers = array_merge(
            ['Content-Type' => 'application/json'],
            $this->authHeaders($provider->driver, $key),
            $provider->headers ?? []
        );

        if ($stream) {
            // 流式必须显式声明，部分网关不声明就返回整体 JSON 而非 SSE
            $headers['Accept'] = 'text/event-stream';
        }

        return [
            'url' => $this->chatUrl($provider->base_url),
            'headers' => array_filter($headers, static fn ($v) => $v !== null && $v !== ''),
            'model' => $model,
        ];
    }

    /**
     * 兼容层要求的重试/流控策略（毫秒）
     *
     * 语义与 CmsproKylinidproxy / CmsproAiproxy 的 Go 通道保持一致，
     * Go 侧按字段名读取，缺字段时用自身兜底值。
     */
    public function retryPolicy(): array
    {
        $requestTimeout = $this->settings->requestTimeout();

        return [
            'max_retries' => $this->settings->maxRetries(),
            // 等响应头：大上下文 prefill 需要更久，直接用请求超时作为预算
            'header_timeout_ms' => $requestTimeout * 1000,
            'first_byte_timeout_ms' => min($requestTimeout, 60) * 1000,
            'read_timeout_ms' => $requestTimeout * 1000,
            'heartbeat_interval_ms' => 10 * 1000,
            'first_byte_heartbeat_ms' => 3 * 1000,
            'long_task_threshold_ms' => 60 * 1000,
        ];
    }

    /**
     * 发起流式请求并逐块回调
     *
     * 走 Laravel Http 的 stream 选项而不是裸 cURL：
     * - 与其他调用路径共用同一 HTTP 栈，超时/代理/测试打桩行为一致
     * - 裸 cURL 无法被 Http::fake 拦截，这条流式路径将完全测不到
     *
     * 回调收到的每个块是上游原始字节，由调用方决定怎么写给客户端
     * （本应用原样透传，不做协议转换）。
     *
     * @param callable(string):void $onChunk
     */
    public function streamRequest(array $target, array $payload, int $timeout, callable $onChunk): void
    {
        try {
            $response = Http::withHeaders($target['headers'])
                ->timeout($timeout)
                // 关闭 Guzzle 缓冲：否则要等整个响应收完才开始回调，SSE 就没有实时性
                ->withOptions(['stream' => true])
                ->withBody(json_encode($payload, JSON_UNESCAPED_UNICODE), 'application/json')
                ->post($target['url']);
        } catch (ConnectionException $e) {
            throw new AiException('无法连接上游：' . $e->getMessage(), AiException::TYPE_NETWORK);
        }

        if ($response->status() >= 400) {
            $body = $response->body();
            $decoded = json_decode($body, true);

            throw new AiException(
                is_array($decoded)
                    ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                    : $body,
                $response->status() >= 500 ? AiException::TYPE_UPSTREAM : AiException::TYPE_INVALID,
                $response->status(),
                $body
            );
        }

        $stream = $response->toPsrResponse()->getBody();

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);

            if ($chunk === '') {
                // 空读但未结束：让出 CPU，避免忙等
                usleep(1000);
                continue;
            }

            $onChunk($chunk);
        }
    }

    /**
     * 发起一次非流式请求
     *
     * @return array{status:int, body:array|string, headers:array}
     */
    public function request(array $target, array $payload, int $timeout): array
    {
        try {
            $response = Http::withHeaders($target['headers'])
                ->timeout($timeout)
                ->withBody(json_encode($payload, JSON_UNESCAPED_UNICODE), 'application/json')
                ->post($target['url']);
        } catch (ConnectionException $e) {
            throw new AiException('无法连接上游：' . $e->getMessage(), AiException::TYPE_NETWORK);
        }

        $body = $response->body();
        $decoded = json_decode($body, true);

        return [
            'status' => $response->status(),
            'body' => is_array($decoded) ? $decoded : $body,
        ];
    }

    /**
     * 上游对话地址
     *
     * base_url 通常已带 /v1，直接拼 /chat/completions；同时兼容用户把完整
     * 路径写进 base_url 的情况（避免出现 /v1/v1）。
     */
    public function chatUrl(string $baseUrl): string
    {
        $base = rtrim(trim($baseUrl), '/');

        if (str_ends_with($base, '/chat/completions')) {
            return $base;
        }

        $url = $base . '/chat/completions';

        return preg_replace('#/v1/v1/#', '/v1/', $url) ?? $url;
    }

    /**
     * 本次实际使用的密钥
     *
     * 多 KEY 模式下取调度器选中的那把，并记录使用；单 KEY 用供应商自身密钥。
     */
    protected function effectiveKey(\App\Apps\CmsproAibase\Models\Provider $provider): string
    {
        if (! $provider->multiKeyEnabled()) {
            return (string) $provider->api_key;
        }

        $key = $this->scheduler->pick($provider);

        if ($key === null) {
            throw AiException::notConfigured(
                '供应商「' . $provider->name . '」已开启多 KEY，但密钥池中没有可用密钥'
            );
        }

        $this->scheduler->markUsed($key);

        return $key->api_key;
    }

    /**
     * 各驱动的鉴权头
     *
     * 与 Adapters 下的驱动保持一致：Anthropic 用 x-api-key，Gemini 用
     * x-goog-api-key，其余走 Bearer。
     */
    protected function authHeaders(string $driver, string $key): array
    {
        if ($key === '') {
            return [];
        }

        return match ($driver) {
            'anthropic' => ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'],
            'gemini' => ['x-goog-api-key' => $key],
            default => ['Authorization' => 'Bearer ' . $key],
        };
    }
}