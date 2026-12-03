<?php

namespace App\Apps\CmsproAibase\Adapters;

use App\Apps\CmsproAibase\Contracts\DriverInterface;
use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Services\KeyScheduler;
use App\Apps\CmsproAibase\Support\AiException;
use App\Apps\CmsproAibase\Support\AiResult;
use App\Apps\CmsproAibase\Support\ParameterSupport;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * 驱动基类：统一 HTTP 收发、重试、错误映射与 SSE 解析
 *
 * 子类只做「协议字段翻译」，不重复实现网络细节。这样新增一个供应商时
 * 改动量局限在 payload/解析两处，重试与错误分类行为对所有供应商一致。
 */
abstract class AbstractDriver implements DriverInterface
{
    /** 单个响应体最大读取字节数（非流式），防止异常大响应吃满内存 */
    protected const MAX_BODY_BYTES = 32 * 1024 * 1024;

    /** 本次调用累积的 warning（能力降级、参数被省略等） */
    protected array $warnings = [];

    /**
     * 多 KEY 模式下本次调用选中的密钥
     *
     * 鉴权头统一从 apiKeyFor() 取，而不是直接读 provider->api_key，
     * 子类（Anthropic/Gemini）也就自动获得多 KEY 能力，不必各自改一遍。
     */
    protected ?ProviderKey $activeKey = null;

    /**
     * 当前生效的密钥值
     *
     * 多 KEY 模式取调度器选中的那条；单 KEY 模式仍取供应商自身字段。
     */
    protected function apiKeyFor(Provider $provider): string
    {
        if ($this->activeKey !== null) {
            return $this->activeKey->api_key;
        }

        return (string) $provider->api_key;
    }

    /**
     * 是否需要在请求头带 Authorization: Bearer
     */
    protected function usesBearerAuth(): bool
    {
        return true;
    }

    /**
     * 鉴权请求头，子类可覆写为 x-api-key 等
     */
    protected function authHeaders(Provider $provider): array
    {
        $key = $this->apiKeyFor($provider);

        if ($key === '') {
            return [];
        }

        return $this->usesBearerAuth() ? ['Authorization' => 'Bearer ' . $key] : [];
    }

    /**
     * 组装请求头
     *
     * 顺序：默认头 → 鉴权头 → 供应商自定义头。自定义头放最后，中转站
     * 需要覆盖默认鉴权方式时以供应商配置为准。
     */
    protected function headers(Provider $provider, array $extra = []): array
    {
        $headers = array_merge(
            [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            $this->authHeaders($provider),
            $provider->headers ?? [],
            $extra
        );

        // 过滤空值，避免发出空 Authorization 头被上游判为无效凭据
        return array_filter($headers, static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * 拼接完整 URL
     */
    protected function url(Provider $provider, string $path): string
    {
        $base = rtrim((string) $provider->base_url, '/');
        $path = ltrim($path, '/');

        if ($path === '') {
            return $base;
        }

        // 部分中转站把版本号写在 base_url 里（如 https://x.com/v1），
        // 此时子类给出的路径以 / 开头表达「绝对路径」，直接拼接会出现 /v1/v1。
        // 这里统一去重重复的版本段。
        $full = $base . '/' . $path;

        return preg_replace('#/v1/v1/#', '/v1/', $full) ?? $full;
    }

    /**
     * 发起非流式 JSON 请求（带重试）
     *
     * @return array 解码后的响应体
     */
    protected function requestJson(Provider $provider, string $method, string $path, array $payload = []): array
    {
        $response = $this->sendWithRetry($provider, $method, $path, $payload);
        $body = $this->readBody($response);

        $decoded = json_decode($body, true);
        if (! is_array($decoded)) {
            // 有些网关会把错误包成 SSE 格式返回（HTTP 200 + `data: {...}`），
            // 直接截断原文会把原始 `data:` 前缀与转义字符带给用户，
            // 这里先尝试按 SSE 解出内部错误体，再走统一的错误提取。
            $message = $this->extractErrorMessage($this->unwrapSseError($body), $response->getStatusCode());

            throw new AiException(
                '上游返回非 JSON 内容：' . $message,
                AiException::TYPE_UPSTREAM,
                $response->getStatusCode(),
                $body
            );
        }

        return $decoded;
    }

    /**
     * 从 SSE 形态的错误响应中取出内部 JSON 体
     *
     * 网关在接口不存在时可能返回 200 + `data: {"error":{...}}`，
     * 真正的失败原因藏在 data 负载里。解不出来就原样返回，
     * 交给 extractErrorMessage 按纯文本处理。
     */
    protected function unwrapSseError(string $body): string
    {
        $body = trim($body);

        if (! str_starts_with($body, 'data:')) {
            return $body;
        }

        $payload = trim(substr($body, 5));

        return json_decode($payload, true) === null ? $body : $payload;
    }

    /**
     * 发起请求并在失败时按可重试性重试
     *
     * 多 KEY 模式下按策略在密钥池里轮换，因此这里做两层循环：
     * 外层换密钥（策略允许时），内层对同一把密钥做退避重试。
     * 单 KEY 模式外层只跑一轮，行为与改动前完全一致。
     */
    protected function sendWithRetry(
        Provider $provider,
        string $method,
        string $path,
        array $payload = [],
        bool $stream = false,
    ): ResponseInterface {
        $scheduler = $this->scheduler();
        $multiKey = $provider->multiKeyEnabled();

        // 单 KEY 路径不查策略表：那里没有任何密钥可调度，策略与它无关
        $policy = $multiKey ? $scheduler->policyFor($provider) : null;

        // 多 KEY：先挑一把；单 KEY：清空残留，避免实例复用串用上一家的密钥
        $this->activeKey = $multiKey ? $scheduler->pick($provider) : null;

        if ($multiKey && $this->activeKey === null) {
            throw AiException::notConfigured('供应商已开启多 KEY，但密钥池中没有启用中的密钥，请先在「KEY 管理」中添加');
        }

        // 换密钥次数上限：最多把池子过一遍，避免故障时无限换
        $maxKeySwitch = $multiKey && $policy->switch_on_fail === 1
            ? max(1, ProviderKey::where('provider_id', $provider->id)->where('status', 1)->count())
            : 1;

        $lastException = null;

        for ($keyRound = 0; $keyRound < $maxKeySwitch; $keyRound++) {
            $maxRetries = $this->maxRetries();
            $attempt = 0;

            while ($attempt <= $maxRetries) {
                $attempt++;

                try {
                    $response = $this->sendOnce($provider, $method, $path, $payload, $stream);

                    if ($this->activeKey !== null) {
                        $scheduler->markUsed($this->activeKey);
                    }

                    return $response;
                } catch (AiException $e) {
                    $lastException = $e;

                    // 记失败：只有密钥级错误（鉴权/限流）才冷却该密钥，
                    // 网络与 5xx 换密钥无意义，继续在同一把上退避重试
                    $keyBroken = $this->activeKey !== null && $policy !== null
                        && $scheduler->markFailed($this->activeKey, $e, $policy);

                    if (! $e->retryable() || $attempt > $maxRetries) {
                        // 换密钥优先于重试：换一把可能直接成功，
                        // 而退避重试对「这把密钥本身失效」毫无帮助
                        if ($keyBroken && $keyRound + 1 < $maxKeySwitch) {
                            break;
                        }

                        throw $e;
                    }

                    // 指数退避：200ms、400ms、800ms，避免连续打上游
                    usleep((int) (200000 * (2 ** ($attempt - 1))));
                }
            }

            if ($keyRound + 1 >= $maxKeySwitch) {
                break;
            }

            $next = $scheduler->pick($provider);

            // 挑不出新密钥，或挑回同一把：没有继续换的意义
            if ($next === null || ($this->activeKey !== null && $next->id === $this->activeKey->id)) {
                break;
            }

            $this->activeKey = $next;
        }

        throw $lastException ?? new AiException('请求失败');
    }

    /**
     * 调度器实例
     *
     * 用容器解析而非依赖注入：驱动由 DriverRegistry 通过 app() 构造，
     * 构造签名保持无参，新增依赖不影响已有自定义驱动的实例化。
     */
    protected function scheduler(): KeyScheduler
    {
        return app(KeyScheduler::class);
    }

    /**
     * 单次请求
     */
    protected function sendOnce(
        Provider $provider,
        string $method,
        string $path,
        array $payload = [],
        bool $stream = false,
    ): ResponseInterface {
        $client = $this->makeClient($provider);

        $options = [
            'headers' => $this->headers($provider, $stream ? ['Accept' => 'text/event-stream'] : []),
            'http_errors' => false,
            'connect_timeout' => max(1, (int) $provider->connect_timeout),
            'timeout' => max(1, (int) $provider->request_timeout),
        ];

        if ($payload !== []) {
            $options['json'] = $payload;
        }

        if ($stream) {
            // 流式必须关闭 Guzzle 的缓冲，否则要等整个响应收完才开始回调
            $options['stream'] = true;
        }

        try {
            $response = $client->request($method, $this->url($provider, $path), $options);
        } catch (ConnectException $e) {
            $message = $e->getMessage();

            // Guzzle 的连接超时与 DNS/拒绝连接都是 ConnectException，按文案区分
            $type = stripos($message, 'timed out') !== false || stripos($message, 'timeout') !== false
                ? AiException::TYPE_TIMEOUT
                : AiException::TYPE_NETWORK;

            throw new AiException($message, $type, 0, null, $e);
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode() ?? 0;
            $body = $e->getResponse() ? (string) $e->getResponse()->getBody() : null;

            throw new AiException($e->getMessage(), $this->classifyStatus($status), $status, $body, $e);
        } catch (TransferException $e) {
            throw new AiException($e->getMessage(), AiException::TYPE_NETWORK, 0, null, $e);
        }

        $status = $response->getStatusCode();

        if ($status >= 400) {
            $body = $this->readBody($response);

            throw new AiException(
                $this->extractErrorMessage($body, $status),
                $this->classifyStatus($status),
                $status,
                $body
            );
        }

        return $response;
    }

    /**
     * 构造 Guzzle 客户端
     *
     * 独立方法便于测试时替换为 MockHandler。
     */
    protected function makeClient(Provider $provider): Client
    {
        return new Client();
    }

    /**
     * 状态码 → 错误类型
     */
    protected function classifyStatus(int $status): string
    {
        return match (true) {
            $status === 0 => AiException::TYPE_NETWORK,
            $status === 401, $status === 403 => AiException::TYPE_AUTH,
            $status === 429 => AiException::TYPE_RATE_LIMIT,
            $status >= 400 && $status < 500 => AiException::TYPE_INVALID,
            $status >= 500 => AiException::TYPE_UPSTREAM,
            default => AiException::TYPE_UPSTREAM,
        };
    }

    /**
     * 从上游错误体里提取可读信息
     *
     * 各家格式不同：OpenAI 用 error.message，Anthropic 用 error.message，
     * Gemini 用 error.message，兜底截取原文。
     */
    protected function extractErrorMessage(string $body, int $status): string
    {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $message = $decoded['error']['message']
                ?? $decoded['error']['msg']
                ?? $decoded['message']
                ?? $decoded['msg']
                ?? null;

            if (is_string($message) && $message !== '') {
                return $message;
            }
        }

        $plain = trim(strip_tags($body));

        return $plain === '' ? '上游返回 HTTP ' . $status : mb_substr($plain, 0, 300);
    }

    /**
     * 读取完整响应体（限制最大字节数）
     */
    protected function readBody(ResponseInterface $response): string
    {
        $stream = $response->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = $stream->read(self::MAX_BODY_BYTES);

        return $body === '' ? (string) $stream : $body;
    }

    /**
     * 逐行读取 SSE 流
     *
     * 返回的生成器产出每个 data 负载的原始字符串（已去除 `data: ` 前缀），
     * [DONE] 与空行不产出。子类再按协议解析为增量。
     */
    protected function readSse(ResponseInterface $response): \Generator
    {
        $body = $response->getBody();
        $buffer = '';

        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                // 空读但未结束：让出 CPU，避免忙等
                usleep(1000);
                continue;
            }

            $buffer .= $chunk;

            // 以换行切分，最后一段可能不完整，留到下一轮
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 1);
                $line = rtrim($line, "\r");

                if ($line === '' || str_starts_with($line, ':')) {
                    continue;
                }

                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $data = trim(substr($line, 5));

                if ($data === '' || $data === '[DONE]') {
                    continue;
                }

                yield $data;
            }
        }

        // 处理末尾无换行的残余行
        $tail = trim($buffer);
        if ($tail !== '' && str_starts_with($tail, 'data:')) {
            $data = trim(substr($tail, 5));
            if ($data !== '' && $data !== '[DONE]') {
                yield $data;
            }
        }
    }

    /**
     * 全局重试次数（取基座设置，未装配配置服务时退回 2）
     */
    protected function maxRetries(): int
    {
        try {
            return app(\App\Apps\CmsproAibase\Services\SettingService::class)->maxRetries();
        } catch (\Throwable $e) {
            return 2;
        }
    }

    /**
     * 统一取归一化文本内容
     *
     * 上游 content 可能是字符串，也可能是多模态片段数组。
     */
    protected function normalizeTextContent(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return '';
        }

        $text = '';
        foreach ($content as $part) {
            if (is_array($part)) {
                // OpenAI 风格 {type:text,text:..} / Anthropic 风格 {type:text,text:..}
                $text .= (string) ($part['text'] ?? $part['content'] ?? '');
            } elseif (is_string($part)) {
                $text .= $part;
            }
        }

        return $text;
    }

    /**
     * 归一化消息：确保 content 结构符合各协议预期
     *
     * 基座内部统一用 OpenAI 的消息形状（role/content/tool_calls/tool_call_id），
     * 非 OpenAI 协议的驱动负责在此之上做转换。
     */
    protected function cleanMessages(array $messages): array
    {
        $result = [];

        foreach ($messages as $message) {
            if (! isset($message['role'])) {
                continue;
            }

            $item = ['role' => (string) $message['role']];

            if (array_key_exists('content', $message)) {
                $item['content'] = $message['content'];
            }

            foreach (['tool_calls', 'tool_call_id', 'name'] as $key) {
                if (! empty($message[$key])) {
                    $item[$key] = $message[$key];
                }
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * 把供应商默认参数、模型默认参数与调用参数合并，并按映射表改名
     *
     * 三层优先级（后者覆盖前者）：
     *   供应商 default_params → 模型 params → 调用方 options
     *
     * 映射表同样两层叠加：
     *   供应商 param_map → 模型 param_map
     * 模型级映射优先，便于「同网关下某个模型字段特殊」的个案覆盖。
     *
     * 返回形如 ['temperature'=>0.7, 'max_tokens'=>1024] 的已映射参数，
     * 供子类直接并入 payload。
     */
    protected function mapParams(Model $model, array $options, ?Provider $provider = null): array
    {
        $provider ??= $model->provider;

        $defaults = array_merge(
            $provider->default_params ?? [],
            $model->params ?? []
        );

        $params = array_merge($defaults, $options);

        // 模型可声明「本模型不支持某些统一参数」，此时省略而非透传，
        // 并把被省略的项收集为 warning，让调用方知道某些设置未生效
        $unsupported = (array) ($model->unsupported_params ?? []);
        [$params, $warnings] = ParameterSupport::filter($params, $unsupported, [
            'model' => $model->model_key,
            'provider' => $provider->name,
        ]);

        if ($warnings !== []) {
            $this->warnings = array_merge($this->warnings, $warnings);
        }

        $map = array_merge(
            $provider->param_map ?? [],
            $model->param_map ?? []
        );

        // 这些是基座内部键，不直接透传给上游
        unset(
            $params['model_id'],
            $params['consumer'],
            $params['scene'],
            $params['provider_id'],
            $params['model'],
            $params['schema_name'],
            $params['strict'],
            $params['unsupported_params'],
            // 临时模型对象（未落库测试）仅内部使用，绝不透传
            $params['_model']
        );

        $mapped = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $target = $map[$key] ?? $key;
            $mapped[$target] = $value;
        }

        return $mapped;
    }

    /**
     * 取出本次调用累积的 warning
     *
     * 驱动内部无法直接返回 warning（返回类型是 AiResult），
     * 因此在实例上累积，由 AiManager 在调用后读取并并入结果。
     */
    public function pullWarnings(): array
    {
        $warnings = $this->warnings;
        $this->warnings = [];

        return $warnings;
    }

    /**
     * 追加 warning（子类在能力降级等场景调用）
     */
    protected function addWarning(string $code, string $message, array $extra = []): void
    {
        $this->warnings[] = array_merge([
            'code' => $code,
            'message' => $message,
        ], $extra);
    }

    /**
     * 空流响应保护：上游可能返回 200 但 body 为空
     */
    protected function ensureStreamReadable(ResponseInterface $response): StreamInterface
    {
        $body = $response->getBody();

        if (! $body->isReadable()) {
            throw new AiException('上游响应不可读', AiException::TYPE_UPSTREAM, $response->getStatusCode());
        }

        return $body;
    }

    /**
     * 反查异步视频任务（默认不支持）
     *
     * 仅 OpenAI 兼容驱动实现了 /videos 任务查询；其余驱动未提供异步视频
     * 任务，统一给出明确提示。
     */
    public function queryVideo(Provider $provider, Model $model, string $taskId): AiResult
    {
        throw new AiException(
            '该驱动不支持视频任务反查，仅 OpenAI 兼容供应商提供异步视频任务查询接口',
            AiException::TYPE_INVALID
        );
    }
}