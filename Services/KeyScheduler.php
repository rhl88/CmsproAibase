<?php

namespace App\Apps\CmsproAibase\Services;

use App\Apps\CmsproAibase\Models\Policy;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Models\ProviderKey;
use App\Apps\CmsproAibase\Support\AiException;
use Illuminate\Support\Collection;

/**
 * 多 KEY 调度器
 *
 * 职责：从供应商的密钥池里挑一把来用，并在调用失败后把结果记回密钥
 * （失败次数、冷却截止时间、最近错误），供下次调度避让。
 *
 * 为什么轮询用「最久未使用」而不是计数器：
 * PHP-FPM 每个 worker 是独立进程，进程内计数器无法共享；放缓存又要处理
 * 原子自增与过期漂移，出错时还会出现「计数器与真实用量脱节」。而
 * last_used_at 就在数据库里，天然被所有进程共享，按它排序取最早使用的
 * 那一条，效果与轮询一致且不会漂移。
 *
 * 冷却期内的密钥默认不再选中；但若全部密钥都在冷却，会退回「最早解冻」
 * 的那一把继续用，而不是直接让供应商不可用——上游偶发 429 时，
 * 硬失败 60 秒比复用一把正在冷却的密钥糟糕得多。
 */
class KeyScheduler
{
    /**
     * 取本次调用要用的密钥
     *
     * 返回 null 表示该供应商没有任何可用密钥（未配置或全部禁用）。
     */
    public function pick(Provider $provider): ?ProviderKey
    {
        $policy = $this->policyFor($provider);

        $available = ProviderKey::where('provider_id', $provider->id)
            ->where('status', 1)
            ->available()
            ->get();

        if ($available->isEmpty()) {
            // 没有「未冷却」的密钥：退回最早解冻的一把，宁可降级也不要整家不可用
            $fallback = ProviderKey::where('provider_id', $provider->id)
                ->where('status', 1)
                ->orderByRaw('cold_until IS NULL DESC')
                ->orderBy('cold_until')
                ->first();

            return $fallback;
        }

        return $this->selectByAlgorithm($available, $policy);
    }

    /**
     * 按策略算法从候选集中选一把
     *
     * @param Collection<int, ProviderKey> $candidates
     */
    protected function selectByAlgorithm(Collection $candidates, Policy $policy): ProviderKey
    {
        switch ($policy->algorithm) {
            case Policy::ALGO_RANDOM:
                return $this->weightedRandom($candidates);

            case Policy::ALGO_FALLBACK:
                // 权重最大者优先；同权重时用最久未使用的那把
                return $candidates
                    ->sort(function (ProviderKey $a, ProviderKey $b) {
                        if ($a->weight !== $b->weight) {
                            return $b->weight <=> $a->weight;
                        }

                        return $this->lastUsedRank($a) <=> $this->lastUsedRank($b);
                    })
                    ->first();

            case Policy::ALGO_ROUND_ROBIN:
            default:
                // 最久未使用优先：多条并列时按 id 稳定排序，避免同一秒内抖动
                return $candidates
                    ->sort(function (ProviderKey $a, ProviderKey $b) {
                        $rank = $this->lastUsedRank($a) <=> $this->lastUsedRank($b);

                        return $rank !== 0 ? $rank : $a->id <=> $b->id;
                    })
                    ->first();
        }
    }

    /**
     * 从未使用过的排最前，其余按时间升序
     */
    protected function lastUsedRank(ProviderKey $key): int
    {
        return $key->last_used_at === null ? 0 : $key->last_used_at->getTimestamp() + 1;
    }

    /**
     * 加权随机
     *
     * 权重为 0 视为 1：否则权重全为 0 时随机总区间为 0，会除零。
     *
     * @param Collection<int, ProviderKey> $candidates
     */
    protected function weightedRandom(Collection $candidates): ProviderKey
    {
        $total = 0;

        foreach ($candidates as $key) {
            $total += max(1, (int) $key->weight);
        }

        $hit = random_int(1, $total);
        $cursor = 0;

        foreach ($candidates as $key) {
            $cursor += max(1, (int) $key->weight);

            if ($hit <= $cursor) {
                return $key;
            }
        }

        return $candidates->first();
    }

    /**
     * 记录成功使用
     *
     * 失败次数在成功时清零：连续失败的判断才有意义，否则一次偶发错误
     * 会让这把密钥永远带着污点。
     */
    public function markUsed(ProviderKey $key): void
    {
        try {
            $key->forceFill([
                'last_used_at' => now(),
                'fail_count' => 0,
                'last_error' => null,
            ])->save();
        } catch (\Throwable $e) {
            // 统计信息写失败不能影响真实调用
        }
    }

    /**
     * 记录失败并进入冷却
     *
     * 只对「换密钥有意义」的错误做处理：鉴权失败与限流说明这把密钥本身
     * 不可用；超时、网络、5xx 可能是上游整体故障，换密钥解决不了问题，
     * 冷却它只会把整池拖垮，因此不计入失败次数。
     */
    public function markFailed(ProviderKey $key, AiException $e, Policy $policy): bool
    {
        $keyScoped = in_array($e->errorType, [AiException::TYPE_AUTH, AiException::TYPE_RATE_LIMIT], true);

        if (! $keyScoped) {
            return false;
        }

        try {
            $cooldown = max(0, (int) $policy->cooldown_seconds);

            $key->forceFill([
                'fail_count' => (int) $key->fail_count + 1,
                'last_error' => mb_substr($e->friendlyMessage() . '：' . $e->getMessage(), 0, 255),
                'cold_until' => $cooldown > 0 ? now()->addSeconds($cooldown) : null,
            ])->save();
        } catch (\Throwable $ex) {
            // 同上：记录失败不能掩盖真实错误
        }

        return true;
    }

    /**
     * 解析供应商所用策略（未指定或已删除时退回内置默认）
     */
    public function policyFor(Provider $provider): Policy
    {
        $policy = $provider->keyPolicy();

        if ($policy !== null) {
            return $policy;
        }

        return new Policy(Policy::defaults());
    }

    /**
     * 密钥池概况，供列表页与详情接口展示
     *
     * @return array{total:int, enabled:int, cooling:int, available:int}
     */
    public function summary(Provider $provider): array
    {
        $keys = ProviderKey::where('provider_id', $provider->id)->get();

        $enabled = $keys->where('status', 1);
        $cooling = $enabled->filter(fn (ProviderKey $k) => $k->isCooling());

        return [
            'total' => $keys->count(),
            'enabled' => $enabled->count(),
            'cooling' => $cooling->count(),
            'available' => $enabled->count() - $cooling->count(),
        ];
    }
}