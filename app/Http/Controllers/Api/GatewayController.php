<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\Ai\AiGateway;
use App\Services\Compliance\AiContentLabeler;
use App\Services\Compliance\ContentModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GatewayController extends Controller
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly AiContentLabeler $labeler,
        private readonly ContentModerationService $moderation,
    ) {}

    /** 提交单个修图任务（M3 批量上传会在其上封装批次） */
    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'capability' => 'required|string',
            'image_url' => 'required|string',
            'params' => 'sometimes|array',
            'scene' => 'sometimes|string|nullable',
            'batch_id' => 'sometimes|integer|nullable',
            'image_id' => 'sometimes|integer|nullable',
        ]);

        $user = $request->user();

        $decision = $this->moderation->check($data['image_url'], [
            'tenant_id' => $user->tenant_id,
            'image_id' => $data['image_id'] ?? null,
            'batch_id' => $data['batch_id'] ?? null,
            'source' => 'workbench',
            'scene' => $data['scene'] ?? null,
        ]);
        if ($decision['decision'] === 'reject') {
            return response()->json([
                'message' => '图片未通过内容审核',
                'labels' => $decision['labels'],
                'audit_id' => $decision['audit_id'],
            ], 422);
        }

        $task = $this->gateway->execute($data['capability'], $data['image_url'], $data['params'] ?? [], [
            'tenant_id' => $user->tenant_id ?? 0,
            'store_id' => $user->store_id,
            'batch_id' => $data['batch_id'] ?? null,
            'image_id' => $data['image_id'] ?? null,
            'scene' => $data['scene'] ?? null,
        ]);

        $resultUrl = $task->response_summary['result_url'] ?? null;
        if ($task->status === TaskStatus::Succeeded->value && is_string($resultUrl)) {
            $resultUrl = $this->labeler->label($resultUrl, (int) $user->tenant_id, [
                'content_id' => 'task-'.$task->id,
                'task_no' => $task->task_no,
                'provider_code' => $task->ai_provider_id ? 'provider-'.$task->ai_provider_id : null,
            ]);
            $task->update(['response_summary' => array_merge($task->response_summary ?? [], ['result_url' => $resultUrl])]);
        }

        return response()->json([
            'task_no' => $task->task_no,
            'status' => $task->status,
            'provider_id' => $task->ai_provider_id,
            'model_id' => $task->model_id,
            'result_url' => $resultUrl,
            'error' => $task->error_message,
            'cost' => $task->cost,
            'duration_ms' => $task->duration_ms,
        ], $task->status === TaskStatus::Succeeded->value ? 200 : 502);
    }

    /** 查询任务状态 */
    public function show(Request $request, string $taskNo): JsonResponse
    {
        $task = Task::where('task_no', $taskNo)
            ->when($request->user()->tenant_id !== null, fn ($q) => $q->where('tenant_id', $request->user()->tenant_id))
            ->firstOrFail();

        return response()->json([
            'task_no' => $task->task_no,
            'capability' => $task->capability_code,
            'status' => $task->status,
            'result_url' => $task->response_summary['result_url'] ?? null,
            'error' => $task->error_message,
            'retry_count' => $task->retry_count,
            'cost' => $task->cost,
            'duration_ms' => $task->duration_ms,
        ]);
    }
}
