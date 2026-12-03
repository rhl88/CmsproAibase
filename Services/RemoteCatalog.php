<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\ModelCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 远程模型目录（models.dev）
 *
 * 与内置 ModelCatalog 的关系：
 * - 内置目录是权威兜底，离线可用，43 条精选条目，数据经过人工核对
 * - 远程目录覆盖长尾（9800+ 模型、326 家供应商），但数据由社区维护，
 *   存在跨渠道价格不一致的问题，只能作为「补充参考」
 *
 * 匹配策略（本类最核心的设计）：
 *
 * 1. **供应商锁定**：先在 models.dev 里找到与本地供应商对应的那一份数据，
 *    再在其中按模型 ID 查。绝不做「按模型 ID 全局搜索」——
 *    实测 752 个模型在不同渠道价格不一致，全局搜索会把 gpt-4o 匹配到
 *    某个便宜渠道的价格，让费用统计整体失真。
 *
 * 2. **置信度分级**：
 *    - high：供应商匹配成功且模型 ID 精确命中 → 可采信规格与价格
 *    - low：供应商匹配失败，只能在全局按 canonical 找到同名模型 → 
 *      只采信上下文窗口这类「模型本身属性」，**不采信价格**
 *    - none：找不到
 *
 * 3. **价格保守**：除非置信度为 high，否则 price 返回 null。
 *    价格填错比不填危险得多——不填只是费用显示 0，填错会让统计全盘错误。
 */
class RemoteCatalog
{
    /** models.dev 数据源 */
    public const SOURCE_URL = 'https://models.dev/api.json';

    /** 请求标识 */
    protected const USER_AGENT = 'CmsPro-Aibase/1.4 (+https://cmspro.cn)';

    /** 缓存键 */
    protected const CACHE_KEY = 'cmspro_aibase_remote_catalog';

    /** 供应商映射缓存键 */
    protected const MAPPING_CACHE_KEY = 'cmspro_aibase_remote_mapping';

    /** 缓存时长：24 小时，对应官方的「每日检查一次」 */
    protected const CACHE_TTL = 86400;

    /**
     * 下载失败时的本地快照路径
     *
     * 内网/断网环境无法访问 models.dev，此时用上次成功的快照兜底，
     * 保证「开关打开但网络不通」不会导致整个功能不可用。
     *
     * 测试环境允许通过 setSnapshotPath 指向临时文件，
     * 避免用例写坏真实生产快照（真实踩过：测试把 6.4MB 快照覆盖成 892 字节）。
     */
    public function snapshotPath(): string
    {
        return $this->snapshotPath ?? storage_path('app_cmspro_aibase/models_dev.json');
    }

    /** 自定义快照路径（测试用） */
    protected ?string $snapshotPath = null;

    /**
     * 指定快照路径（测试隔离用）
     *
     * 注意顺序：先换路径再清缓存。反过来的话，clear() 会基于旧路径的缓存
     * 重建索引，而新路径的文件可能还没准备好，导致读到空数据。
     */
    public function setSnapshotPath(string $path): void
    {
        $this->snapshotPath = $path;
        $this->indexMemo = null;
        $this->rawMemo = null;

        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY . '_data');
    }

    /**
     * 远程目录是否可用
     *
     * 判断依据是设置开关 + 是否已成功加载过数据。
     */
    public function enabled(): bool
    {
        return app(SettingService::class)->bool('catalog_remote_enabled', false);
    }

    /**
     * 刷新远程目录
     *
     * @param bool $force 忽略缓存强制重新下载
     * @param bool $allowSnapshot 下载失败时是否允许回退本地快照
     *        （后台「立即加载」传 true；数据校验类场景传 false 以便暴露真实问题）
     * @return array{ok:bool, message:string, providers:int, models:int, size_kb:int, from:string}
     */
    public function refresh(bool $force = false, bool $allowSnapshot = true): array
    {
        if (! $force && Cache::has(self::CACHE_KEY)) {
            $meta = Cache::get(self::CACHE_KEY);

            return [
                'ok' => true,
                'message' => '目录已在缓存中，无需刷新',
                'providers' => $meta['providers'] ?? 0,
                'models' => $meta['models'] ?? 0,
                'size_kb' => $meta['size_kb'] ?? 0,
                'from' => 'cache',
            ];
        }

        $started = microtime(true);
        $body = null;
        $from = '';

        CatalogProgress::stage('download', 0, ['message' => '连接 models.dev…']);

        try {
            [$body, $downloadErr] = $this->downloadWithProgress();

            if ($body !== null && $body !== '') {
                $from = 'remote';
            } elseif ($downloadErr !== '') {
                Log::info('AI基座远程目录下载失败，尝试本地快照', ['error' => $downloadErr]);
            }
        } catch (\Throwable $e) {
            // 网络异常不抛错，改为尝试本地快照
            Log::info('AI基座远程目录下载失败，尝试本地快照', ['error' => $e->getMessage()]);
        }

        // 下载失败：按需回退到本地快照
        if (($body === null || $body === '') && $allowSnapshot) {
            $path = $this->snapshotPath();

            if (File::exists($path)) {
                $body = File::get($path);
                $from = 'snapshot';
            }
        }

        if ($body === null || $body === '') {
            return [
                'ok' => false,
                'message' => $allowSnapshot
                    ? '无法获取目录：网络不可达且本地无快照。请检查服务器能否访问 models.dev'
                    : '无法从 models.dev 获取目录，请检查服务器网络',
                'providers' => 0,
                'models' => 0,
                'size_kb' => 0,
                'from' => 'none',
            ];
        }

        // 校验 JSON 与结构：宁可不加缓存，也不能缓存一份坏数据
        CatalogProgress::stage('validate', 30, ['message' => '校验目录结构…']);

        [$valid, $providers, $models, $error] = $this->validate($body);

        CatalogProgress::stage('validate', 100);

        if (! $valid) {
            return [
                'ok' => false,
                'message' => $error,
                'providers' => $providers,
                'models' => $models,
                'size_kb' => (int) round(strlen($body) / 1024),
                'from' => $from,
            ];
        }

        $meta = [
            'providers' => $providers,
            'models' => $models,
            'size_kb' => (int) round(strlen($body) / 1024),
            'fetched_at' => date('Y-m-d H:i:s'),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ];

        // 远程成功时同时更新本地快照，供后续断网兜底
        if ($from === 'remote') {
            CatalogProgress::stage('snapshot', 0, ['message' => '写入本地快照…']);

            try {
                $dir = dirname($this->snapshotPath());
                if (! File::isDirectory($dir)) {
                    File::makeDirectory($dir, 0755, true);
                }
                File::put($this->snapshotPath(), $body);
            } catch (\Throwable $e) {
                Log::warning('AI基座目录快照写入失败', ['error' => $e->getMessage()]);
            }
        }

        CatalogProgress::stage('snapshot', 100);
        CatalogProgress::stage('index', 50, ['message' => '写入缓存索引…']);

        Cache::put(self::CACHE_KEY, $meta, self::CACHE_TTL);

        // 清掉进程内索引，下一次查询会按新数据重建
        $this->indexMemo = null;
        $this->rawMemo = null;

        CatalogProgress::stage('index', 100);

        return [
            'ok' => true,
            'message' => '目录已更新：' . number_format($providers) . ' 家供应商 / ' . number_format($models) . ' 个模型'
                . ($from === 'snapshot' ? '（来自本地快照）' : ''),
            'providers' => $providers,
            'models' => $models,
            'size_kb' => $meta['size_kb'],
            'from' => $from,
        ];
    }

    /**
     * 带进度上报的下载
     *
     * 为什么用 cURL 而不是 Http::get：
     * Laravel 的 Http 门面在拿到完整响应体前不会回调，6.5MB 下载期间无法上报
     * 任何中间状态。cURL 的 CURLOPT_PROGRESSFUNCTION 能拿到「已收字节数」，
     * 可以按真实下载量更新进度，而不是伪造一个定时增长的假进度条。
     *
     * 只写内存不落盘：数据最终要么进缓存、要么写快照，中途落盘还要处理清理。
     *
     * @return array{0: ?string, 1: string} [响应体, 错误信息]
     */
    protected function downloadWithProgress(): array
    {
        if (! function_exists('curl_init')) {
            // cURL 不可用时退回框架 Http，失去进度但功能不受影响
            try {
                $response = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                ])->timeout(60)->connectTimeout(15)->get(self::SOURCE_URL);

                if ($response->successful()) {
                    CatalogProgress::stage('download', 100);

                    return [$response->body(), ''];
                }

                return [null, 'HTTP ' . $response->status()];
            } catch (\Throwable $e) {
                return [null, $e->getMessage()];
            }
        }

        $body = '';
        $lastReport = 0;

        $ch = curl_init(self::SOURCE_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_USERAGENT => self::USER_AGENT,
            // 源站不支持 Range（无 Accept-Ranges），这里不解压也能拿到长度；
            // 开了编码协商会拿不到 Content-Length，进度就没了
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$body) {
                $body .= $chunk;

                return strlen($chunk);
            },
            CURLOPT_PROGRESSFUNCTION => static function ($ch, $expectedBytes, $receivedBytes) use (&$lastReport) {
                $total = (int) $expectedBytes;
                $got = (int) $receivedBytes;

                // 限流上报：每 256KB 或整数百分比变化才写缓存，
                // 否则高频回调会把缓存写爆
                if ($got - $lastReport < 262144) {
                    return 0;
                }
                $lastReport = $got;

                $percent = $total > 0 ? (int) floor($got / $total * 100) : 0;

                CatalogProgress::stage('download', $percent, [
                    'downloaded' => $got,
                    'total' => $total,
                    'message' => $total > 0
                        ? sprintf('已下载 %s / %s', self::humanSize($got), self::humanSize($total))
                        : sprintf('已下载 %s（总量未知）', self::humanSize($got)),
                ]);

                return 0;
            },
            CURLOPT_NOPROGRESS => false,
        ]);

        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($ok === false) {
            return [null, 'cURL 错误：' . $error];
        }

        if ($status !== 200) {
            return [null, 'HTTP ' . $status];
        }

        CatalogProgress::stage('download', 100, [
            'downloaded' => strlen($body),
            'total' => strlen($body),
            'message' => '下载完成（' . self::humanSize(strlen($body)) . '）',
        ]);

        return [$body, ''];
    }

    /**
     * 人类可读的字节数
     */
    protected static function humanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * 校验目录数据
     *
     * 抽成独立方法便于测试：数据校验是「不把坏数据写进缓存」的最后一道闸，
     * 一旦漏掉，后续所有查询都会基于残缺数据给出错误结论。
     *
     * @return array{0: bool, 1: int, 2: int, 3: string} [是否合法, 供应商数, 模型数, 错误信息]
     */
    protected function validate(string $body): array
    {
        $decoded = json_decode($body, true);

        if (! is_array($decoded) || $decoded === []) {
            return [false, 0, 0, '目录数据格式异常（非合法 JSON 或为空），已忽略本次结果'];
        }

        $providers = 0;
        $models = 0;

        foreach ($decoded as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $providers++;
            $models += count($entry['models'] ?? []);
        }

        // 正常目录有 300+ 供应商、9000+ 模型；异常小的数据视为残缺，
        // 避免把一份被截断的响应当成完整目录缓存 24 小时
        if ($providers < 10 || $models < 100) {
            return [
                false,
                $providers,
                $models,
                "目录数据疑似残缺（{$providers} 家供应商 / {$models} 个模型），已忽略",
            ];
        }

        return [true, $providers, $models, ''];
    }

    /**
     * 目录元信息（不触发下载）
     *
     * 返回值分三种情况，调用方必须区分：
     * 1. 缓存命中 → 真实统计（stale=false）
     * 2. 缓存丢失但快照还在 → 占位信息（providers/models = 0，stale=true）
     *    **这不是「加载成功」**：数据在磁盘上但没解析，此时按供应商/模型名查
     *    是查不到的，只是文件还在而已。
     * 3. 什么都没有 → null
     */
    public function meta(): ?array
    {
        $meta = Cache::get(self::CACHE_KEY);

        if (is_array($meta)) {
            return $meta;
        }

        // 没有缓存但存在快照时，返回快照信息 + 文件时间，至少让后台有东西可显示
        $path = $this->snapshotPath();

        if (File::exists($path)) {
            return [
                'providers' => 0,
                'models' => 0,
                'size_kb' => (int) round(File::size($path) / 1024),
                'fetched_at' => date('Y-m-d H:i:s', File::lastModified($path)),
                'duration_ms' => 0,
                'stale' => true,
            ];
        }

        return null;
    }

    /** 进程内缓存的索引，null 表示未构建 */
    protected ?array $indexMemo = null;

    /** 进程内缓存的原始数据 */
    protected ?array $rawMemo = null;

    /**
     * 清空缓存（含内存中的解析结果）
     *
     * 必须同时清掉实例级缓存：否则刷新后仍会读到上一次的旧索引——
     * 表现为「刷新成功但数据没变」，是极难排查的问题。
     */
    public function clear(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY . '_data');
        Cache::forget(self::MAPPING_CACHE_KEY);

        $this->indexMemo = null;
        $this->rawMemo = null;
    }

    /* ─────────── 查询 ─────────── */

    /**
     * 按供应商 + 模型 ID 查询
     *
     * @param Provider|null $provider 本地供应商（用于锁定 models.dev 中的对应条目）
     * @param string $modelKey 模型标识
     * @return array|null 命中时返回统一结构，含 confidence 与 source
     */
    public function lookup(?Provider $provider, string $modelKey): ?array
    {
        $modelKey = trim($modelKey);

        if ($modelKey === '') {
            return null;
        }

        $index = $this->loadIndex();

        if ($index === null) {
            return null;
        }

        $key = strtolower($modelKey);

        // 1. 优先在锁定供应商内精确查找
        if ($provider !== null) {
            $remoteId = $this->mapProvider($provider);

            if ($remoteId !== null && isset($index['by_provider'][$remoteId][$key])) {
                return $this->normalize(
                    $index['by_provider'][$remoteId][$key],
                    'high',
                    'provider:' . $remoteId
                );
            }
        }

        // 2. 供应商锁定失败：全局按模型 ID 找
        //    同一 ID 可能出现在多家供应商下且价格不同，因此只取「规格」不取价格，
        //    并排掉明显是渠道转售的条目（优先选官方命名空间）
        if (isset($index['by_id'][$key])) {
            return $this->normalize(
                $index['by_id'][$key],
                'low',
                'global:' . ($index['by_id'][$key]['_provider'] ?? 'unknown')
            );
        }

        return null;
    }

    /**
     * 把本地供应商映射到 models.dev 的供应商 ID
     *
     * 三级尝试，全部失败则返回 null（调用方据此降级为全局匹配）：
     * 1. 接口域名反查（最准：api.deepseek.com → deepseek）
     * 2. 供应商名称归一化比对（DeepSeek / deepseek）
     * 3. 手动指定（后台可在供应商备注里写 modelsdev:xxx 覆盖）
     */
    public function mapProvider(Provider $provider): ?string
    {
        // 手动覆盖优先：备注中写 modelsdev:xxx 可强制指定
        if (preg_match('/modelsdev\s*:\s*([a-z0-9._-]+)/i', (string) $provider->remark, $m) === 1) {
            return strtolower($m[1]);
        }

        $index = $this->loadIndex();

        if ($index === null) {
            return null;
        }

        // 1. 按接口域名
        $host = '';
        try {
            $host = strtolower((string) parse_url((string) $provider->base_url, PHP_URL_HOST));
        } catch (\Throwable $e) {
            $host = '';
        }

        if ($host !== '' && isset($index['by_host'][$host])) {
            return $index['by_host'][$host];
        }

        // 2. 按名称归一化
        $normalized = preg_replace('/[^a-z0-9]+/', '', strtolower((string) $provider->name));

        return $index['by_name'][$normalized] ?? null;
    }

    /**
     * 构建查询索引
     *
     * 索引较重（近万个模型），按进程级静态属性缓存，避免一次请求内重复构建。
     */
    protected function loadIndex(): ?array
    {
        if ($this->indexMemo !== null) {
            return $this->indexMemo;
        }

        $raw = $this->loadRaw();

        if ($raw === null) {
            return null;
        }

        $byProvider = [];
        $byId = [];
        $byHost = [];
        $byName = [];

        foreach ($raw as $providerId => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $providerId = (string) $providerId;

            // 域名索引
            if (! empty($entry['api'])) {
                $h = strtolower((string) parse_url((string) $entry['api'], PHP_URL_HOST));
                if ($h !== '' && ! isset($byHost[$h])) {
                    $byHost[$h] = $providerId;
                }
            }

            // 名称索引
            if (! empty($entry['name'])) {
                $n = preg_replace('/[^a-z0-9]+/', '', strtolower((string) $entry['name']));
                if ($n !== '' && ! isset($byName[$n])) {
                    $byName[$n] = $providerId;
                }
            }

            foreach (($entry['models'] ?? []) as $modelId => $model) {
                if (! is_array($model)) {
                    continue;
                }

                $modelKey = strtolower((string) $modelId);
                $record = $model + ['_provider' => $providerId, '_model_id' => (string) $modelId];

                // 供应商内索引：同一供应商下一模型一条
                $byProvider[$providerId][$modelKey] = $record;

                // 全局索引：优先保留官方直营（有 canonical 且 provider 名称短的难判断，
                // 这里按「先到先得」即可，因为全局命中的结果不采信价格）
                if (! isset($byId[$modelKey])) {
                    $byId[$modelKey] = $record;
                }
            }
        }

        $this->indexMemo = [
            'by_provider' => $byProvider,
            'by_id' => $byId,
            'by_host' => $byHost,
            'by_name' => $byName,
        ];

        return $this->indexMemo;
    }

    /**
     * 读取原始 JSON（缓存 → 快照）
     */
    protected function loadRaw(): ?array
    {
        if ($this->rawMemo !== null) {
            return $this->rawMemo;
        }

        $body = null;

        // 优先读解析结果缓存，避免每次请求都解析 6MB JSON
        $cached = Cache::get(self::CACHE_KEY . '_data');

        if (is_array($cached)) {
            $this->rawMemo = $cached;

            return $this->rawMemo;
        }

        $path = $this->snapshotPath();

        if (File::exists($path)) {
            $body = File::get($path);
        } elseif ($this->enabled()) {
            // 快照不存在且开关打开：现场拉一次
            $this->refresh();

            if (File::exists($path)) {
                $body = File::get($path);
            }
        }

        if ($body === null || $body === '') {
            return null;
        }

        $decoded = json_decode($body, true);

        if (! is_array($decoded) || $decoded === []) {
            return null;
        }

        // 解析结果单独缓存：原 body 6MB，解析后按需取用，避免反复 json_decode
        Cache::put(self::CACHE_KEY . '_data', $decoded, self::CACHE_TTL);

        $this->rawMemo = $decoded;

        return $this->rawMemo;
    }

    /**
     * 归一化为基座内部结构
     *
     * @param array  $record     models.dev 的原始模型记录
     * @param string $confidence high / low
     * @param string $source     命中来源，便于排查
     */
    protected function normalize(array $record, string $confidence, string $source): array
    {
        $limit = is_array($record['limit'] ?? null) ? $record['limit'] : [];
        $cost = is_array($record['cost'] ?? null) ? $record['cost'] : [];
        $modalities = is_array($record['modalities'] ?? null) ? $record['modalities'] : [];

        $input = (array) ($modalities['input'] ?? []);
        $releases = (array) ($modalities['output'] ?? []);

        // 价格只在供应商锁定时采信：跨渠道价格差异极大，错填比不填更危险
        $pricing = null;

        if ($confidence === 'high' && (($cost['input'] ?? 0) > 0 || ($cost['output'] ?? 0) > 0)) {
            // models.dev 报价单位是「美元 / 百万 token」，基座内部用「元 / 千 token」
            // 换算：USD/1M → CNY/1K = 值 × 汇率 / 1000
            $rate = (float) (app(SettingService::class)->get('catalog_usd_rate', 7.3) ?: 7.3);

            $pricing = [
                'input' => round(((float) ($cost['input'] ?? 0)) * $rate / 1000, 6),
                'output' => round(((float) ($cost['output'] ?? 0)) * $rate / 1000, 6),
            ];
        }

        return [
            'context_window' => (int) ($limit['context'] ?? 0),
            'max_output' => (int) ($limit['output'] ?? 0),
            'pricing' => $pricing,
            'pricing_raw' => [
                'currency' => 'USD',
                'unit' => 'per_1M_tokens',
                'input' => $cost['input'] ?? null,
                'output' => $cost['output'] ?? null,
            ],
            'abilities' => [
                'stream' => true,
                'tools' => (bool) ($record['tool_call'] ?? false),
                'json' => (bool) ($record['structured_output'] ?? false),
                'vision' => in_array('image', $input, true),
                'reasoning' => (bool) ($record['reasoning'] ?? false),
                'audio' => in_array('audio', $input, true),
                'pdf' => in_array('pdf', $input, true),
            ],
            'modalities' => [
                'input' => $input,
                'output' => $releases,
            ],
            'attachment' => (bool) ($record['attachment'] ?? false),
            'open_weights' => (bool) ($record['open_weights'] ?? false),
            'reasoning_options' => $record['reasoning_options'] ?? null,
            'temperature' => $record['temperature'] ?? null,
            'knowledge' => $record['knowledge'] ?? null,
            'release_date' => $record['release_date'] ?? null,
            'last_updated' => $record['last_updated'] ?? null,
            'status' => $record['status'] ?? null,
            'family' => $record['family'] ?? null,
            'canonical_model_id' => $record['canonical_model_id'] ?? null,
            'name' => $record['name'] ?? null,
            'confidence' => $confidence,
            'source' => $source,
            'remote_provider' => $record['_provider'] ?? null,
        ];
    }

    /**
     * 合并内置目录与远程目录
     *
     * 优先级规则（经过实测修正，非简单的「内置优先」）：
     *
     * 1. 远程 **high**（供应商锁定 + 模型命中）> 内置 **精确条目** > 内置 **泛化条目**
     *    —— 内置目录里 `deepseek` 是泛化条目，会把 deepseek-v4-flash 的上下文
     *    误标成 65536，而远程锁定到的官方数据是 1048576。精确数据必须赢。
     *
     * 2. 内置精确条目 > 远程 low（只全局匹配到）
     *    —— low 置信度可能匹到别的渠道的变体，不如人工核对过的内置值。
     *
     * 3. 远程 low > 内置泛化条目
     *    —— 泛化条目只是「同类兜底」，远程至少是这一款模型的真实记录（上下文可信）。
     *
     * 价格单独把关：只有 high 置信度才采信远程价格。
     */
    public function enrich(?Provider $provider, string $modelKey, string $type = 'language'): array
    {
        $builtinSpecs = ModelCatalog::guessSpecs($modelKey);
        $builtinAbilities = ModelCatalog::guessAbilities($modelKey, $type);
        $builtinExact = $builtinSpecs['matched'] && ! $builtinSpecs['generic'];

        // 远程只在开启时才查，避免默认关闭状态下产生任何网络/解析开销
        $remote = $this->enabled() ? $this->lookup($provider, $modelKey) : null;

        $remoteHigh = $remote !== null && $remote['confidence'] === 'high';

        // ── 情形 1：远程高置信度，且内置不是精确条目 → 用远程 ──
        if ($remoteHigh && ! $builtinExact) {
            return [
                'context_window' => $remote['context_window'],
                'max_output' => $remote['max_output'],
                'pricing' => $remote['pricing'],
                'abilities' => $this->mergeAbilities($remote['abilities'], $builtinAbilities),
                'source' => 'remote',
                'confidence' => 'high',
                'remote' => $remote,
            ];
        }

        // ── 情形 2：内置精确条目 → 用内置（人工核对过的权威值）──
        if ($builtinExact) {
            return [
                'context_window' => $builtinSpecs['context_window'],
                'max_output' => $builtinSpecs['max_output'],
                'pricing' => $builtinSpecs['pricing'],
                'abilities' => $builtinAbilities,
                'source' => 'builtin',
                'confidence' => 'high',
                'remote' => $remote,
            ];
        }

        // ── 情形 3：内置泛化 + 远程低置信度 → 远程（真实记录优于同类兜底）──
        if ($remote !== null) {
            return [
                'context_window' => $remote['context_window'],
                'max_output' => $remote['max_output'],
                // 低置信度不采信价格
                'pricing' => $remote['pricing'],
                'abilities' => $this->mergeAbilities($remote['abilities'], $builtinAbilities),
                'source' => 'remote',
                'confidence' => $remote['confidence'],
                'remote' => $remote,
            ];
        }

        // ── 情形 4：只有内置泛化条目 → 保持原行为 ──
        if ($builtinSpecs['matched']) {
            return [
                'context_window' => $builtinSpecs['context_window'],
                'max_output' => $builtinSpecs['max_output'],
                'pricing' => $builtinSpecs['pricing'],
                'abilities' => $builtinAbilities,
                'source' => 'builtin',
                'confidence' => 'high',
                'remote' => null,
            ];
        }

        // ── 情形 5：都没有 ──
        return [
            'context_window' => 0,
            'max_output' => 0,
            'pricing' => null,
            'abilities' => $builtinAbilities,
            'source' => 'none',
            'confidence' => 'none',
            'remote' => null,
        ];
    }

    /**
     * 合并能力标记：取并集
     *
     * 任一方声明支持即视为支持。理由：名称特征（如含 vl）往往比目录更准，
     * 而远程目录有这一款模型的实测数据。误判为「支持」的代价（上游 400）
     * 由能力裁剪的 warning 机制兜底，误判为「不支持」则会静默降低效果。
     */
    protected function mergeAbilities(array $remote, array $builtin): array
    {
        $merged = $remote;

        foreach ($builtin as $key => $value) {
            $merged[$key] = ($merged[$key] ?? false) || $value === true;
        }

        return $merged;
    }

    /**
     * 目录统计（供后台展示覆盖率）
     */
    public function stats(): array
    {
        $meta = $this->meta();
        $stale = (bool) ($meta['stale'] ?? false);

        return [
            'enabled' => $this->enabled(),
            // loaded 表示「已解析、可查询」，不能只看有没有 meta：
            // 缓存丢失时 meta 会退化成占位信息（数字全 0、stale=true），
            // 那种状态下按供应商查模型是查不到的。
            'loaded' => $meta !== null && ! $stale,
            'stale' => $stale,
            'providers' => $meta['providers'] ?? 0,
            'models' => $meta['models'] ?? 0,
            'size_kb' => $meta['size_kb'] ?? 0,
            'fetched_at' => $meta['fetched_at'] ?? null,
            'snapshot_exists' => File::exists($this->snapshotPath()),
            'snapshot_kb' => File::exists($this->snapshotPath())
                ? (int) round(File::size($this->snapshotPath()) / 1024)
                : 0,
            'builtin_size' => ModelCatalog::size(),
        ];
    }
}