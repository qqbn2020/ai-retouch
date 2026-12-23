<?php

namespace App\Jobs;

use App\Enums\TaskStatus;
use App\Models\Image;
use App\Services\Ai\AiGateway;
use App\Services\Batch\BatchConcurrency;
use App\Services\Batch\BatchService;
use App\Services\Compliance\AiContentLabeler;
use App\Services\Compliance\ContentModerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * 单图修图流水线：按 capabilities 顺序链式调用 AI 网关，
 * 上一能力的结果 URL 作为下一能力的输入，实现「服务组合」。
 *
 * 使用 ShouldQueue + uniqueFor 语义由调用方去重（同一 image 同时只派发一条）。
 */
class ProcessImagePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;
    public int $timeout;

    public function __construct(
        public readonly int $imageId,
        public readonly int $batchId,
        public readonly array $capabilities,
        public readonly array $params = [],
    ) {
        $this->tries = max(1, (int) config('ai.batch.job_retry_times', 2));
        $this->timeout = (int) config('ai.batch.job_timeout', 300);
        $this->onQueue('retouch');
    }

    public function handle(
        AiGateway $gateway,
        BatchService $batches,
        BatchConcurrency $concurrency,
        ?ContentModerationService $moderation = null,
        ?AiContentLabeler $labeler = null,
    ): void {
        $labeler ??= app(AiContentLabeler::class);
        $moderation ??= app(ContentModerationService::class);

        // 暂停中的批次：延迟重投，不占用并发槽位，恢复后自动继续
        if (\App\Models\Batch::whereKey($this->batchId)->value('paused_at')) {
            $this->release(10);
            return;
        }

        // 并发闸门：超限则延迟重投，避免打爆下游供应商。
        if (! $concurrency->acquire($this->batchId)) {
            $this->release(10);
            return;
        }

        $image = Image::find($this->imageId);
        if (! $image) {
            $concurrency->release($this->batchId);
            return;
        }

        try {
            $batch = $image->batch;
            $image->update(['status' => 'processing']);

            // 原图内容审核前置：命中拦截规则直接失败，疑似内容转人工复核但不阻断生产
            $decision = $moderation->check($image->original_path, [
                'tenant_id' => $image->tenant_id,
                'image_id' => $image->id,
                'batch_id' => $batch->id,
                'source' => 'workbench',
                'scene' => $batch->scene,
                'mime_type' => $image->mime_type,
                'size_bytes' => $image->size_bytes,
            ]);

            if ($decision['decision'] === 'reject') {
                throw new \RuntimeException('内容审核未通过：'.implode(',', $decision['labels']));
            }
            if ($decision['decision'] === 'review') {
                $image->update(['review_status' => 'pending']);
            }

            $inputUrl = $image->original_path;
            $lastResult = null;
            $task = null;

            foreach ($this->capabilities as $capability) {
                $task = $gateway->execute($capability, $inputUrl, $this->params, [
                    'tenant_id' => $image->tenant_id,
                    'store_id' => $batch->store_id,
                    'batch_id' => $batch->id,
                    'image_id' => $image->id,
                    'scene' => $batch->scene,
                ]);

                if ($task->status !== TaskStatus::Succeeded->value) {
                    throw new \RuntimeException(
                        "能力 {$capability} 执行失败：".($task->error_message ?? '未知错误')
                    );
                }

                $lastResult = $task->response_summary['result_url'] ?? $inputUrl;
                $inputUrl = $lastResult;
            }

            // 合规标识只在最终结果上打一次（不污染链式能力中间结果）
            $labeledPath = $labeler->label($lastResult, $image->tenant_id, [
                'content_id' => 'image-'.$image->id,
                'provider_code' => $task?->ai_provider_id ? 'provider-'.$task->ai_provider_id : null,
                'task_no' => $task?->task_no,
            ]);

            $image->update([
                'status' => 'succeeded',
                'result_path' => $labeledPath,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $image->update([
                'status' => 'failed',
                'error_message' => mb_strcut($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);
        } finally {
            $concurrency->release($this->batchId);
            $batches->refreshProgress($image->batch);
        }
    }
}
