<?php

namespace App\Services\Batch;

use App\Enums\BatchStatus;
use App\Events\BatchProgressUpdated;
use App\Jobs\ProcessImagePipeline;
use App\Models\Batch;
use App\Models\Image;
use App\Models\Preset;
use App\Models\Task;
use App\Models\User;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\DB;

/**
 * 批次服务：批量录入去重、任务拆解入队、进度统计、失败重试。
 */
class BatchService
{
    public function __construct(private readonly BatchConcurrency $concurrency) {}

    /** 创建批次；若指定 preset，则继承其 capabilities 与 params。 */
    public function createBatch(array $data, User $operator): Batch
    {
        $preset = ! empty($data['preset_id'])
            ? Preset::whereKey($data['preset_id'])->first()
            : null;
        $package = ! empty($data['service_package_id'])
            ? \App\Models\ServicePackage::whereKey($data['service_package_id'])->first()
            : null;

        // 优先级：显式传参 > 服务组合 > 参数预设
        $capabilities = $data['capabilities'] ?? $package?->capabilities ?? $preset?->capabilities ?? [];
        $params = $data['params'] ?? $package?->params ?? $preset?->params ?? [];
        $scene = $data['scene'] ?? $package?->scene ?? $preset?->scene ?? null;

        return Batch::create([
            'batch_no' => NoGenerator::batchNo(),
            'tenant_id' => $operator->tenant_id,
            'store_id' => $data['store_id'] ?? $operator->store_id ?? 0,
            'order_id' => $data['order_id'] ?? null,
            'customer_id' => $data['customer_id'] ?? null,
            'preset_id' => $preset?->id,
            'service_package_id' => $package?->id,
            'name' => $data['name'],
            'scene' => $scene,
            'capabilities' => array_values($capabilities),
            'params' => $params,
            'notes' => $data['notes'] ?? null,
            'status' => BatchStatus::Created->value,
            'operator_id' => $operator->id,
        ]);
    }

    /**
     * 批量录入图片并按 sha256 去重。
     *
     * @param  array<int,array>  $items  每项含 original_path/original_name，可选 sha256 及尺寸信息
     * @return array{added:int,duplicates:int,images:\Illuminate\Support\Collection}
     */
    public function addImages(Batch $batch, array $items): array
    {
        $scope = config('ai.batch.dedup_scope', 'batch');
        $existing = $this->existingHashes($batch, $scope);
        $added = 0;
        $duplicates = 0;
        $created = collect();

        $sortOrder = (int) $batch->images()->max('sort_order');

        DB::transaction(function () use ($batch, $items, $scope, &$existing, &$added, &$duplicates, $created, &$sortOrder) {
            foreach ($items as $item) {
                $hash = $item['sha256'] ?? hash('sha256', $item['original_path']);

                if (isset($existing[$hash])) {
                    $duplicates++;
                    continue;
                }

                $image = Image::create([
                    'tenant_id' => $batch->tenant_id,
                    'batch_id' => $batch->id,
                    'sort_order' => ++$sortOrder,
                    'original_path' => $item['original_path'],
                    'original_name' => $item['original_name'] ?? basename($item['original_path']),
                    'sha256' => $hash,
                    'mime_type' => $item['mime_type'] ?? null,
                    'width' => $item['width'] ?? null,
                    'height' => $item['height'] ?? null,
                    'size_bytes' => $item['size_bytes'] ?? null,
                    'status' => 'pending',
                    'metadata' => $item['metadata'] ?? null,
                ]);

                $existing[$hash] = $image->id;
                $added++;
                $created->push($image);
            }

            $batch->increment('total_images', $added);
        });

        $this->refreshProgress($batch);

        return ['added' => $added, 'duplicates' => $duplicates, 'images' => $created];
    }

    /** 已有哈希集合：批内去重或租户内全局去重。 */
    private function existingHashes(Batch $batch, string $scope): array
    {
        $query = Image::query()->select('id', 'sha256')->whereNotNull('sha256');

        if ($scope === 'tenant') {
            $query->where('tenant_id', $batch->tenant_id);
        } else {
            $query->where('batch_id', $batch->id);
        }

        return $query->pluck('id', 'sha256')->all();
    }

    /**
     * 拆解入队：为每张待处理图片派发一条流水线 Job。
     * 一张图一个 Job，Job 内链式执行本批次的所有能力。
     */
    public function dispatch(Batch $batch): int
    {
        if (empty($batch->capabilities)) {
            return 0;
        }

        if ($batch->paused_at) {
            return 0; // 暂停中的批次不派发新 Job
        }

        $images = $batch->images()->whereIn('status', ['pending', 'failed'])->get();
        $count = 0;
        $queue = ((int) ($batch->priority ?? 100)) <= 20 ? 'retouch_high' : 'retouch';

        foreach ($images as $image) {
            $image->update(['status' => 'pending', 'error_message' => null]);
            ProcessImagePipeline::dispatch(
                $image->id,
                $batch->id,
                $batch->capabilities,
                $batch->params ?? [],
            )->onQueue($queue);
            $count++;
        }

        if ($count > 0) {
            $batch->update([
                'status' => BatchStatus::Processing->value,
                'started_at' => $batch->started_at ?? now(),
            ]);
            $this->refreshProgress($batch);
        }

        return $count;
    }

    /** 重试批次内所有失败图片，返回重新入队数量。 */
    public function retryFailed(Batch $batch): int
    {
        $failedIds = $batch->images()->where('status', 'failed')->pluck('id');
        $count = 0;

        foreach ($failedIds as $imageId) {
            $this->retryImage(Image::findOrFail($imageId));
            $count++;
        }

        return $count;
    }

    /** 重试单张图片。 */
    public function retryImage(Image $image): void
    {
        $batch = $image->batch;
        $image->update(['status' => 'pending', 'error_message' => null]);
        ProcessImagePipeline::dispatch(
            $image->id,
            $batch->id,
            $batch->capabilities,
            $batch->params ?? [],
        )->onQueue(((int) ($batch->priority ?? 100)) <= 20 ? 'retouch_high' : 'retouch');
        $batch->update(['status' => BatchStatus::Processing->value]);
    }

    /** 重算批次进度统计与状态（写回数据库列，保证 API/下载读取一致）。 */
    public function refreshProgress(Batch $batch): Batch
    {
        $total = (int) $batch->images()->count();
        $success = (int) $batch->images()->where('status', 'succeeded')->count();
        $failed = (int) $batch->images()->where('status', 'failed')->count();
        $totalTasks = (int) $batch->tasks()->count();
        $successTasks = (int) $batch->tasks()->where('status', 'succeeded')->count();
        $failedTasks = (int) $batch->tasks()->where('status', 'failed')->count();

        $done = $success + $failed;

        $status = match (true) {
            $total === 0 => BatchStatus::Created->value,
            $done === 0 && $batch->started_at === null => BatchStatus::Created->value,
            $done < $total => BatchStatus::Processing->value,
            $failed === $total => BatchStatus::Failed->value,
            default => BatchStatus::Completed->value,
        };

        $updates = [
            'total_images' => $total,
            'success_images' => $success,
            'failed_images' => $failed,
            'total_tasks' => $totalTasks,
            'success_tasks' => $successTasks,
            'failed_tasks' => $failedTasks,
            'status' => $status,
        ];
        if ($done >= $total && $total > 0 && ! $batch->finished_at) {
            $updates['finished_at'] = now();
        }

        $justCompleted = $status === BatchStatus::Completed->value
            && $batch->status !== BatchStatus::Completed->value;

        $batch->update($updates);
        $fresh = $batch->refresh();
        event(new BatchProgressUpdated($fresh, 'progress'));

        // 批次完成推送 Webhook（含成功/部分失败）
        if ($justCompleted) {
            app(\App\Services\WebhookDispatcher::class)->dispatch('batch.completed', [
                'batch_no' => $fresh->batch_no,
                'status' => $fresh->status,
                'total_images' => (int) $fresh->total_images,
                'success_images' => (int) $fresh->success_images,
                'failed_images' => (int) $fresh->failed_images,
            ], $fresh->tenant_id);
        }

        return $batch;
    }
}
