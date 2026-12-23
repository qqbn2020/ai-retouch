<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessSingleTask;
use App\Models\Task;
use App\Services\NoGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 运营后台：实时任务监控、手动重试、任务重放与导出。 */
class AdminTaskController extends Controller
{
    /** 任务列表：状态/能力/供应商/批次/失败原因筛选 */
    public function index(Request $request): JsonResponse
    {
        $query = Task::query()
            ->with('provider:id,name,code')
            ->when($request->user()->tenant_id !== null,
                fn ($q) => $q->where('tenant_id', $request->user()->tenant_id))
            ->when($request->filled('tenant_id'), fn ($q) => $q->where('tenant_id', $request->integer('tenant_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('capability'), fn ($q) => $q->where('capability_code', $request->string('capability')))
            ->when($request->filled('provider_id'), fn ($q) => $q->where('ai_provider_id', $request->integer('provider_id')))
            ->when($request->filled('batch_id'), fn ($q) => $q->where('batch_id', $request->integer('batch_id')))
            ->when($request->filled('task_no'), fn ($q) => $q->where('task_no', 'like', '%'.$request->string('task_no').'%'))
            ->when($request->boolean('only_failed'), fn ($q) => $q->where('status', TaskStatus::Failed->value))
            ->orderByDesc('id');

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    /** 手动重试：在原任务记录上重新执行（保留审计轨迹） */
    public function retry(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTenant($task, $request);
        if (! in_array($task->status, [TaskStatus::Failed->value, TaskStatus::Cancelled->value], true)) {
            return response()->json(['message' => '仅失败或已取消的任务可重试'], 422);
        }

        $imageUrl = $this->resolveImageUrl($request, $task);
        if (! $imageUrl) {
            return response()->json(['message' => '缺少原图地址，请在请求中提供 image_url'], 422);
        }

        $task->update([
            'status' => TaskStatus::Queued->value,
            'error_message' => null,
            'response_summary' => null,
            'retry_count' => 0,
            'finished_at' => null,
            'queued_at' => now(),
        ]);

        $this->dispatchJob($task, $imageUrl, $task->params ?? [], $request);
        \App\Models\AuditLog::record('task', 'retry', null, ['status' => 'queued'], 'task', $task->id);

        return response()->json(['task_no' => $task->task_no, 'status' => TaskStatus::Queued->value]);
    }

    /** 任务重放：按原参数创建新任务，并记录 replayed_from */
    public function replay(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTenant($task, $request);
        $data = $request->validate([
            'image_url' => 'sometimes|string|max:500',
            'params' => 'sometimes|array',
        ]);

        $imageUrl = $this->resolveImageUrl($request, $task);
        if (! $imageUrl) {
            return response()->json(['message' => '缺少原图地址，请在请求中提供 image_url'], 422);
        }

        $new = Task::create([
            'task_no' => NoGenerator::taskNo(),
            'tenant_id' => $task->tenant_id,
            'batch_id' => $task->batch_id,
            'image_id' => $task->image_id,
            'capability_code' => $task->capability_code,
            'params' => $data['params'] ?? $task->params ?? [],
            'status' => TaskStatus::Queued->value,
            'max_retries' => $task->max_retries,
            'idempotency_key' => NoGenerator::generate('IDEM'),
            'replayed_from' => $task->task_no,
            'queued_at' => now(),
        ]);

        $this->dispatchJob($new, $imageUrl, $data['params'] ?? $task->params ?? [], $request);
        \App\Models\AuditLog::record('task', 'replay', null, ['replayed_from' => $task->task_no], 'task', $new->id);

        return response()->json([
            'task_no' => $new->task_no,
            'status' => $new->status,
            'replayed_from' => $task->task_no,
        ], 201);
    }

    /** 导出任务清单 CSV */
    public function export(Request $request): StreamedResponse
    {
        $query = Task::query()
            ->with('provider:id,name')
            ->when($request->user()->tenant_id !== null,
                fn ($q) => $q->where('tenant_id', $request->user()->tenant_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('capability'), fn ($q) => $q->where('capability_code', $request->string('capability')))
            ->orderByDesc('id')->limit(5000);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel UTF-8 BOM
            fputcsv($out, ['任务号', '能力', '状态', '供应商', '模型', '成本', '耗时(ms)', '重试次数', '失败原因', '创建时间', '完成时间']);
            foreach ($query->cursor() as $task) {
                fputcsv($out, [
                    $task->task_no, $task->capability_code, $task->status,
                    $task->provider?->name, $task->model_id, $task->cost,
                    $task->duration_ms, $task->retry_count,
                    $task->error_message ? mb_strcut($task->error_message, 0, 200) : '',
                    $task->created_at?->toDateTimeString(), $task->finished_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'tasks_'.date('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function dispatchJob(Task $task, string $imageUrl, array $params, Request $request): void
    {
        ProcessSingleTask::dispatch($task->id, $task->capability_code, $imageUrl, $params, [
            'tenant_id' => (int) $task->tenant_id,
            'store_id' => $request->user()->store_id,
            'batch_id' => $task->batch_id,
            'image_id' => $task->image_id,
            'scene' => null,
        ]);
    }

    private function resolveImageUrl(Request $request, Task $task): ?string
    {
        if ($request->filled('image_url')) {
            return (string) $request->string('image_url');
        }

        // 优先取关联图片的原图，其次取降级摘要中的原图，最后取关联批次的首图
        if ($task->image_id && ($image = $task->image) && $image->original_path) {
            return $image->original_path;
        }
        if (! empty($task->response_summary['result_url'])) {
            return $task->response_summary['result_url'];
        }

        return $task->batch?->images()->first()?->original_path;
    }

    private function authorizeTenant(Task $task, Request $request): void
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId !== null && (int) $task->tenant_id !== (int) $tenantId, 404);
    }
}
