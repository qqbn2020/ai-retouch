<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Image;
use App\Services\Ai\AiGateway;
use App\Services\Batch\BatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImageController extends Controller
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly BatchService $batches,
    ) {}

    /** 图片详情：含任务链，用于原图/结果对比 */
    public function show(Request $request, Image $image): JsonResponse
    {
        $this->authorizeTenant($image, $request);

        return response()->json($image->load([
            'tasks' => fn ($q) => $q->orderBy('id'),
        ]));
    }

    /** 单图微调：对单能力直接调用网关，覆盖参数 */
    public function retouch(Request $request, Image $image): JsonResponse
    {
        $this->authorizeTenant($image, $request);
        $data = $request->validate([
            'capability' => 'required|string',
            'params' => 'sometimes|array',
        ]);

        $batch = $image->batch;
        $params = array_merge($batch->params ?? [], $data['params'] ?? []);

        $task = $this->gateway->execute($data['capability'], $image->original_path, $params, [
            'tenant_id' => $image->tenant_id,
            'store_id' => $batch->store_id,
            'batch_id' => $batch->id,
            'image_id' => $image->id,
            'scene' => $batch->scene,
        ]);

        if ($task->status === TaskStatus::Succeeded->value) {
            $image->update([
                'status' => 'succeeded',
                'result_path' => $task->response_summary['result_url'] ?? $image->result_path,
                'finished_at' => now(),
            ]);
        }

        $this->batches->refreshProgress($batch);

        return response()->json([
            'task_no' => $task->task_no,
            'status' => $task->status,
            'result_url' => $task->response_summary['result_url'] ?? null,
            'error' => $task->error_message,
        ], $task->status === TaskStatus::Succeeded->value ? 200 : 502);
    }

    /** 单图重试 */
    public function retry(Request $request, Image $image): JsonResponse
    {
        $this->authorizeTenant($image, $request);
        $this->batches->retryImage($image);

        return response()->json(['message' => '已重新入队', 'status' => 'pending']);
    }

    /** 单图复核 */
    public function review(Request $request, Image $image): JsonResponse
    {
        $this->authorizeTenant($image, $request);
        $data = $request->validate([
            'review_status' => 'required|in:pending,approved,rejected',
            'review_note' => 'sometimes|string|nullable',
        ]);
        $image->update($data);

        return response()->json($image->refresh());
    }

    /** 团队协作备注 */
    public function note(Request $request, Image $image): JsonResponse
    {
        $this->authorizeTenant($image, $request);
        $data = $request->validate(['note' => 'required|string|nullable']);
        $image->update(['note' => $data['note']]);

        return response()->json(['note' => $image->note]);
    }

    private function authorizeTenant(Image $image, Request $request): void
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId !== null && (int) $image->tenant_id !== (int) $tenantId, 404);
    }
}
