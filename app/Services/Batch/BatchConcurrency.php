<?php

namespace App\Services\Batch;

use Illuminate\Support\Facades\Cache;

/**
 * 每批次并发闸门：限制同一批次同时处理的图片数。
 * 基于 Cache 计数器实现，生产环境请把 CACHE_STORE 设为 redis 以跨进程共享。
 */
class BatchConcurrency
{
    public function __construct(private readonly int $limit = 0) {}

    private function limit(): int
    {
        return $this->limit > 0 ? $this->limit : max(1, (int) config('ai.batch.concurrency_per_batch', 4));
    }

    private function key(int $batchId): string
    {
        return "batch:concurrency:{$batchId}";
    }

    /** 尝试占用一个槽位，成功返回 true，超限返回 false。 */
    public function acquire(int $batchId): bool
    {
        $key = $this->key($batchId);
        $current = (int) Cache::get($key, 0);

        if ($current >= $this->limit()) {
            return false;
        }

        Cache::increment($key);

        return true;
    }

    /** 释放一个槽位。 */
    public function release(int $batchId): void
    {
        $key = $this->key($batchId);
        $current = (int) Cache::get($key, 0);

        if ($current > 0) {
            Cache::decrement($key);
        }
    }

    public function current(int $batchId): int
    {
        return (int) Cache::get($this->key($batchId), 0);
    }

    public function clear(int $batchId): void
    {
        Cache::forget($this->key($batchId));
    }
}
