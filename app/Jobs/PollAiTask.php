<?php

namespace App\Jobs;

use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\Task;
use App\Services\Ai\AdapterFactory;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiProviderConcurrency;
use App\Services\Ai\CircuitBreaker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * 长耗时异步供应商任务轮询：submit 返回 processing 后由网关派发，
 * 每 delay_seconds 重投一次，直到 succeeded / failed / 达到最大轮询次数。
 */
class PollAiTask implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout;

    public function __construct(
        public readonly int $taskId,
        public readonly int $providerId,
        public readonly string $providerTaskId,
        public readonly string $capabilityCode,
        public readonly string $imageUrl,
        public readonly array $params,
        public readonly array $context,
        public readonly int $pollCount = 1,
    ) {
        $this->timeout = (int) config('ai.batch.job_timeout', 300);
        $this->onQueue('retouch');
    }

    public function handle(
        AiGateway $gateway,
        AdapterFactory $adapters,
        AiProviderConcurrency $concurrency,
        CircuitBreaker $breaker,
    ): void {
        $task = Task::find($this->taskId);
        $provider = AiProvider::find($this->providerId);
        if (! $task || ! $provider) {
            return;
        }

        $breakerKey = 'provider:'.$provider->id;
        $tenantId = (int) ($this->context['tenant_id'] ?? $task->tenant_id);
        $mapping = AiProviderCapability::where('ai_provider_id', $provider->id)
            ->where('capability_code', $this->capabilityCode)
            ->where('model_id', $task->model_id)
            ->first();

        if (! $mapping) {
            $concurrency->release($provider);
            $gateway->degrade($task, '模型映射不存在', $tenantId);

            return;
        }

        try {
            $result = $adapters->make($provider)->query($this->providerTaskId);
            $breaker->recordSuccess($breakerKey);

            if (($result['status'] ?? '') === 'processing') {
                if ($this->pollCount >= (int) config('ai.poll.max_attempts', 60)) {
                    throw new RuntimeException('异步修图任务轮询超时');
                }

                self::dispatch(
                    $this->taskId,
                    $this->providerId,
                    $this->providerTaskId,
                    $this->capabilityCode,
                    $this->imageUrl,
                    $this->params,
                    $this->context,
                    $this->pollCount + 1,
                )->delay(now()->addSeconds((int) config('ai.poll.delay_seconds', 5)));

                return;
            }

            if (($result['status'] ?? '') !== 'succeeded') {
                throw new RuntimeException($result['error'] ?? '供应商任务执行失败');
            }

            $concurrency->release($provider);
            $startedAt = $task->created_at
                ? (float) $task->created_at->getPreciseTimestamp(6) / 1000000
                : microtime(true);
            $gateway->finalizeSuccess($task, $result, $this->context, $mapping, $startedAt);
        } catch (Throwable $e) {
            $breaker->recordFailure($breakerKey, (int) $provider->circuit_breaker_threshold);
            $concurrency->release($provider);
            $gateway->degrade($task, $e->getMessage(), $tenantId);
        }
    }
}
