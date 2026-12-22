<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderAdapter;
use Illuminate\Support\Facades\Cache;

/**
 * Mock 供应商适配器：无需真实第三方 API 即可跑通全链路。
 * 支持通过凭证注入模拟行为：
 *   - fail_rate: 0-100 失败百分比
 *   - always_fail: true 恒定失败
 *   - delay_ms: 模拟延迟
 */
class MockAdapter implements AiProviderAdapter
{
    private array $credentials = [];

    public function withCredentials(array $credentials): self
    {
        $this->credentials = $credentials;

        return $this;
    }

    public function submit(string $capability, string $imageUrl, array $params, string $idempotencyKey): array
    {
        $this->simulateDelay();

        if ($this->shouldFail()) {
            throw new \RuntimeException('Mock 供应商模拟调用失败');
        }

        $taskId = 'mock_'.substr(hash('sha256', $idempotencyKey), 0, 24);

        Cache::put("mock:task:{$taskId}", [
            'capability' => $capability,
            'params' => $params,
            'created_at' => now()->toISOString(),
        ], now()->addHour());

        return [
            'task_id' => $taskId,
            'status' => 'processing',
            'raw' => ['mock' => true, 'capability' => $capability],
        ];
    }

    public function query(string $providerTaskId): array
    {
        $this->simulateDelay();

        if ($this->shouldFail()) {
            throw new \RuntimeException('Mock 供应商模拟查询失败');
        }

        return [
            'status' => 'succeeded',
            'result_url' => 'https://mock.local/results/'.$providerTaskId.'.png',
            'error' => null,
            'raw' => ['mock' => true, 'task_id' => $providerTaskId],
        ];
    }

    public function healthCheck(): bool
    {
        if ($this->shouldFail()) {
            throw new \RuntimeException('Mock 供应商模拟健康检查失败');
        }

        return true;
    }

    private function shouldFail(): bool
    {
        if (($this->credentials['always_fail'] ?? false) === true) {
            return true;
        }

        $failRate = (int) ($this->credentials['fail_rate'] ?? 0);

        return $failRate > 0 && random_int(1, 100) <= $failRate;
    }

    private function simulateDelay(): void
    {
        $delay = (int) ($this->credentials['delay_ms'] ?? 0);
        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }
}
