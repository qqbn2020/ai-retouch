<?php

namespace App\Services\Ai;

use App\Enums\TaskStatus;
use App\Jobs\PollAiTask;
use App\Models\AiProvider;
use App\Models\Task;
use App\Models\UsageLog;
use App\Services\NoGenerator;
use App\Services\QuotaService;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * AI 网关：业务层唯一调用入口。
 * 负责 额度 → 路由 → 熔断 → 限流 → 并发 → 重试 → 主备 → 异步轮询 → 降级 → 记账 → 状态落库。
 */
class AiGateway
{
    public function __construct(
        private readonly RoutingService $routing,
        private readonly AdapterFactory $adapters,
        private readonly CircuitBreaker $breaker,
        private readonly AiProviderConcurrency $concurrency,
        private readonly QuotaService $quotas,
        private readonly WebhookDispatcher $webhooks,
    ) {}

    /**
     * 执行一个修图任务。
     *
     * @param  array{tenant_id:int, store_id:?int, batch_id:?int, image_id:?int, scene:?string}  $context
     * @param  array  $params  调用参数（强度、风格等）
     */
    public function execute(
        string $capabilityCode,
        string $imageUrl,
        array $params,
        array $context,
    ): Task {
        $tenantId = (int) $context['tenant_id'];

        $task = Task::create([
            'task_no' => NoGenerator::taskNo(),
            'tenant_id' => $tenantId,
            'batch_id' => $context['batch_id'] ?? null,
            'image_id' => $context['image_id'] ?? null,
            'capability_code' => $capabilityCode,
            'params' => $params,
            'status' => TaskStatus::Created->value,
            'max_retries' => (int) config('ai.gateway.default_retry_times', 2),
            'idempotency_key' => NoGenerator::generate('IDEM'),
        ]);

        return $this->executeTask($task, $capabilityCode, $imageUrl, $params, $context);
    }

    /**
     * 在已有任务记录上执行（开放平台异步 Job、后台重试/重放复用）。
     * 与 execute() 共用全部治理逻辑，区别仅在于不新建 Task。
     */
    public function executeTask(
        Task $task,
        string $capabilityCode,
        string $imageUrl,
        array $params,
        array $context,
    ): Task {
        $tenantId = (int) ($context['tenant_id'] ?? $task->tenant_id);

        $task->update(['status' => TaskStatus::Queued->value, 'queued_at' => now()]);

        if (! $this->quotas->check($tenantId)) {
            return $this->degrade($task, '租户额度已用尽或已停用', $tenantId, $imageUrl);
        }

        $candidates = $this->routing->candidates(
            $capabilityCode,
            $tenantId,
            $context['store_id'] ?? null,
            $context['scene'] ?? null,
        );

        if (empty($candidates)) {
            return $this->degrade($task, '无可用供应商', $tenantId, $imageUrl);
        }

        $startedAt = microtime(true);
        $lastError = '';

        foreach ($candidates as $candidate) {
            /** @var AiProvider $provider */
            $provider = $candidate['provider'];
            $mapping = $candidate['mapping'];
            $breakerKey = 'provider:'.$provider->id;

            if ($this->breaker->isOpen($breakerKey)) {
                $lastError = "供应商 {$provider->name} 熔断中";
                continue;
            }

            if (! $this->acquireRateLimit($provider)) {
                $lastError = "供应商 {$provider->name} 触发限流";
                continue;
            }

            $task->update([
                'status' => TaskStatus::Dispatching->value,
                'ai_provider_id' => $provider->id,
                'model_id' => $mapping->model_id,
            ]);

            $result = $this->attemptWithRetry(
                $task, $provider, $mapping, $capabilityCode, $imageUrl, $params, $breakerKey, $context, $lastError,
            );

            if ($result !== null) {
                // 供应商返回 processing：已派发 PollAiTask，任务保持处理中
                if (($result['status'] ?? '') === 'processing' && ! empty($result['poll_job_dispatched'])) {
                    $task->update(['status' => TaskStatus::Processing->value]);

                    return $task->refresh();
                }

                $this->finalizeSuccess($task, $result, $context, $mapping, $startedAt);

                return $task->refresh();
            }
        }

        return $this->degrade($task, $lastError ?: '所有候选供应商均失败', $tenantId, $imageUrl);
    }

    /** 对单个候选执行重试，成功返回结果数组，失败返回 null。 */
    private function attemptWithRetry(
        Task $task,
        AiProvider $provider,
        $mapping,
        string $capabilityCode,
        string $imageUrl,
        array $params,
        string $breakerKey,
        array $context,
        string &$lastError,
    ): ?array {
        if (! $this->concurrency->acquire($provider)) {
            $lastError = "供应商 {$provider->name} 并发已满";

            return null;
        }

        $maxAttempts = 1 + (int) ($provider->retry_times ?? config('ai.gateway.default_retry_times', 2));
        $mergedParams = array_merge($mapping->params ?? [], $params);
        $slotReleased = false;

        try {
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    $task->update([
                        'status' => $attempt > 1 ? TaskStatus::Retrying->value : TaskStatus::Processing->value,
                        'retry_count' => $attempt - 1,
                    ]);

                    $adapter = $this->adapters->make($provider);
                    $submitted = $adapter->submit(
                        $capabilityCode,
                        $imageUrl,
                        $mergedParams,
                        $task->idempotency_key,
                    );

                    $result = $adapter->query($submitted['task_id']);

                    $this->breaker->recordSuccess($breakerKey);

                    // 异步任务：交给 PollAiTask 延迟轮询，槽位在轮询终态释放
                    if (($result['status'] ?? '') === 'processing') {
                        PollAiTask::dispatch(
                            $task->id,
                            $provider->id,
                            $submitted['task_id'],
                            $capabilityCode,
                            $imageUrl,
                            $mergedParams,
                            $context,
                        );
                        $slotReleased = true;

                        return ['status' => 'processing', 'poll_job_dispatched' => true];
                    }

                    $this->concurrency->release($provider);
                    $slotReleased = true;

                    return $result;
                } catch (Throwable $e) {
                    $lastError = $e->getMessage();
                    $this->breaker->recordFailure($breakerKey, (int) $provider->circuit_breaker_threshold);

                    if ($attempt < $maxAttempts) {
                        usleep((int) config('ai.gateway.retry_backoff_ms', 500) * 1000 * $attempt);
                    }
                }
            }

            $task->update(['status' => TaskStatus::Failed->value, 'error_message' => $lastError]);

            return null;
        } finally {
            if (! $slotReleased) {
                $this->concurrency->release($provider);
            }
        }
    }

    /** 成功落库（同步与异步轮询共用） */
    public function finalizeSuccess(Task $task, array $result, array $context, $mapping, float $startedAt): void
    {
        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
        $tenantId = (int) ($context['tenant_id'] ?? $task->tenant_id);

        $task->update([
            'status' => TaskStatus::Succeeded->value,
            'duration_ms' => $durationMs,
            'cost' => $mapping->unit_price,
            'response_summary' => ['result_url' => $result['result_url'] ?? null],
            'error_message' => null,
            'started_at' => $task->created_at,
            'finished_at' => now(),
        ]);

        if (! empty($context['image_id'])) {
            \App\Models\Image::where('id', $context['image_id'])->update([
                'result_path' => $result['result_url'] ?? null,
                'status' => 'succeeded',
            ]);
        }

        $this->recordUsage($task, $tenantId, $context, $mapping, $durationMs, true);
        $this->quotas->consume($tenantId);
        $this->webhooks->dispatch('task.succeeded', $this->taskWebhookPayload($task, $context), $tenantId);
    }

    private function acquireRateLimit(AiProvider $provider): bool
    {
        $limit = max(1, (int) $provider->rate_limit_per_minute);

        return RateLimiter::attempt('ai:rate:'.$provider->id, $limit, fn () => true, 60);
    }

    private function recordUsage(Task $task, int $tenantId, array $context, $mapping, int $durationMs, bool $success): void
    {
        UsageLog::create([
            'tenant_id' => $tenantId,
            'store_id' => $context['store_id'] ?? null,
            'task_id' => $task->id,
            'capability_code' => $task->capability_code,
            'ai_provider_id' => $task->ai_provider_id,
            'model_id' => $mapping->model_id,
            'cost' => $mapping->unit_price,
            'charge' => 0,
            'duration_ms' => $durationMs,
            'success' => $success,
            'stat_date' => today(),
        ]);
    }

    public function degrade(Task $task, string $reason, int $tenantId, ?string $imageUrl = null): Task
    {
        $action = $this->routing->fallbackAction($task->capability_code, $tenantId);

        $summary = ['fallback_action' => $action];
        // 降级为「返回原图」：把原图地址写入结果摘要，供交付侧兜底取用
        if ($action === 'original' && $imageUrl) {
            $summary['result_url'] = $imageUrl;
        }
        // 降级为「人工处理」：把关联图片标记为待复核
        if ($action === 'manual' && $task->image_id) {
            \App\Models\Image::where('id', $task->image_id)->update(['review_status' => 'pending']);
        }

        $task->update([
            'status' => TaskStatus::Failed->value,
            'error_message' => $reason,
            'response_summary' => $summary,
            'finished_at' => now(),
        ]);

        $fresh = $task->refresh();
        $this->webhooks->dispatch('task.failed', $this->taskWebhookPayload($fresh, [], $reason), $tenantId);

        return $fresh;
    }

    /** Webhook 事件载荷（不含密钥、完整请求体等敏感字段）。 */
    private function taskWebhookPayload(Task $task, array $context = [], ?string $error = null): array
    {
        return [
            'task_no' => $task->task_no,
            'capability_code' => $task->capability_code,
            'status' => $task->status,
            'batch_no' => $context['batch_no'] ?? $task->batch?->batch_no,
            'image_id' => $task->image_id,
            'provider_id' => $task->ai_provider_id,
            'model_id' => $task->model_id,
            'result_url' => $task->response_summary['result_url'] ?? null,
            'fallback_action' => $task->response_summary['fallback_action'] ?? null,
            'cost' => (float) $task->cost,
            'duration_ms' => $task->duration_ms,
            'retry_count' => (int) $task->retry_count,
            'error' => $error ?? $task->error_message,
            'finished_at' => $task->finished_at?->toISOString(),
        ];
    }
}
