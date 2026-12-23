<?php

namespace App\Jobs;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\Ai\AiGateway;
use App\Services\Compliance\AiContentLabeler;
use App\Services\Compliance\ContentModerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * 开放平台 / 后台重试重放共用的单任务异步执行器。
 * 外部 AI 调用一律在队列中执行，HTTP 请求只负责落库与返回受理结果。
 */
class ProcessSingleTask implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;
    public int $timeout;

    public function __construct(
        public readonly int $taskId,
        public readonly string $capabilityCode,
        public readonly string $imageUrl,
        public readonly array $params = [],
        public readonly array $context = [],
    ) {
        $this->tries = 1; // 网关内部已有重试与主备切换，队列层不重复重试
        $this->timeout = (int) config('ai.batch.job_timeout', 300);
        $this->onQueue('retouch');
    }

    public function handle(
        AiGateway $gateway,
        ContentModerationService $moderation,
        AiContentLabeler $labeler,
    ): void {
        $task = Task::find($this->taskId);
        if (! $task || $task->status !== TaskStatus::Queued->value) {
            return; // 已取消或已执行，幂等退出
        }

        $tenantId = (int) ($this->context['tenant_id'] ?? $task->tenant_id);

        try {
            $decision = $moderation->check($this->imageUrl, [
                'tenant_id' => $tenantId,
                'source' => 'open_api',
                'scene' => $this->context['scene'] ?? null,
            ]);
            if ($decision['decision'] === 'reject') {
                $gateway->degrade($task, '内容审核未通过：'.implode(',', $decision['labels']), $tenantId);

                return;
            }

            $gateway->executeTask($task, $this->capabilityCode, $this->imageUrl, $this->params, $this->context);
            $fresh = $task->fresh();

            if ($fresh?->status === TaskStatus::Succeeded->value) {
                $resultUrl = $fresh->response_summary['result_url'] ?? null;
                if (is_string($resultUrl)) {
                    $labeled = $labeler->label($resultUrl, $tenantId, [
                        'content_id' => 'task-'.$task->id,
                        'task_no' => $task->task_no,
                        'provider_code' => $fresh->ai_provider_id ? 'provider-'.$fresh->ai_provider_id : null,
                    ]);
                    $fresh->update([
                        'response_summary' => array_merge($fresh->response_summary ?? [], ['result_url' => $labeled]),
                    ]);
                }
            }
        } catch (Throwable $e) {
            $gateway->degrade($task, mb_strcut($e->getMessage(), 0, 500), $tenantId);
        }
    }
}
