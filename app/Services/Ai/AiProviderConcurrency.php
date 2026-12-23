<?php

namespace App\Services\Ai;

use App\Models\AiProvider;
use Illuminate\Support\Facades\Cache;

/**
 * 供应商级并发闸门：限制同一供应商同时进行的调用数。
 * 生产多实例部署需将 CACHE_STORE 设为 redis 以共享计数。
 */
class AiProviderConcurrency
{
    public function acquire(AiProvider $provider): bool
    {
        $limit = (int) $provider->concurrency_limit;
        if ($limit <= 0) {
            return true;
        }

        $key = $this->key($provider);
        $current = (int) Cache::get($key, 0);
        if ($current >= $limit) {
            return false;
        }

        Cache::add($key, 0, now()->addMinutes(30));
        Cache::increment($key);
        // 刷新 TTL 并防止计数超出上限
        Cache::put($key, min($limit, (int) Cache::get($key, 0)), now()->addMinutes(30));

        return true;
    }

    public function release(AiProvider $provider): void
    {
        $key = $this->key($provider);
        if ((int) Cache::get($key, 0) <= 0) {
            return;
        }

        $value = (int) Cache::decrement($key);
        if ($value <= 0) {
            Cache::forget($key);
        }
    }

    public function active(AiProvider $provider): int
    {
        return (int) Cache::get($this->key($provider), 0);
    }

    private function key(AiProvider $provider): string
    {
        return 'ai:concurrency:'.$provider->id;
    }
}
