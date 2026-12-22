<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;

/**
 * 基于 Cache 的熔断器：连续失败达到阈值后打开，TTL 到期后半开恢复。
 * 生产多实例部署时应将 CACHE_STORE 设为 redis 以共享状态。
 */
class CircuitBreaker
{
    public function __construct(private readonly int $ttl = 60) {}

    public function isOpen(string $key): bool
    {
        $state = Cache::get($this->key($key));

        return is_array($state) && ($state['opened'] ?? false) === true
            && now()->getTimestamp() < ($state['open_until'] ?? 0);
    }

    public function recordSuccess(string $key): void
    {
        Cache::forget($this->key($key));
    }

    public function recordFailure(string $key, int $threshold): void
    {
        $state = Cache::get($this->key($key), ['failures' => 0, 'opened' => false]);
        $state['failures'] = ($state['failures'] ?? 0) + 1;

        if ($state['failures'] >= $threshold) {
            $state['opened'] = true;
            $state['open_until'] = now()->getTimestamp() + $this->ttl;
        }

        Cache::put($this->key($key), $state, now()->addSeconds($this->ttl + 10));
    }

    public function reset(string $key): void
    {
        Cache::forget($this->key($key));
    }

    private function key(string $key): string
    {
        return 'ai:cb:'.$key;
    }
}
