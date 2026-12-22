<?php

namespace App\Http\Controllers\Api;

use App\Enums\CapabilityCode;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\Batch;
use App\Models\Task;
use App\Services\Batch\BatchService;
use App\Services\WebhookDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 开放平台：供现有平台通过 AK/SK 签名接入。
 * 第三方创建批次后，进度与结果通过 Webhook 回调推送（订阅 batch.completed 等事件）。
 */
class OpenApiController extends Controller
{
    public function __construct(
        private readonly BatchService $batches,
        private readonly WebhookDispatcher $webhooks,
    ) {}

    /** 能力字典 */
    public function capabilities(): JsonResponse
    {
        $data = [];
        foreach (CapabilityCode::cases() as $case) {
            $data[] = ['code' => $case->value, 'name' => $case->label(), 'category' => $case->category()];
        }

        return response()->json(['data' => $data]);
    }

    /** 创建批次并可选立即录入图片、启动 */
    public function createBatch(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'scene' => 'sometimes|string|nullable',
            'capabilities' => 'required|array|min:1',
            'capabilities.*' => [Rule::enum(CapabilityCode::class)],
            'params' => 'sometimes|array',
            'images' => 'sometimes|array',
            'images.*.original_path' => 'required_with:images|string',
            'images.*.original_name' => 'sometimes|string',
            'images.*.sha256' => 'sometimes|string|size:64',
            'auto_start' => 'sometimes|boolean',
        ]);

        // 用客户端所属租户的虚拟操作人创建批次
        $operator = new \App\Models\User([
            'id' => 0,
            'tenant_id' => $client->tenant_id,
            'store_id' => 0,
        ]);

        $batch = $this->batches->createBatch($data, $operator);

        if (! empty($data['images'])) {
            $this->batches->addImages($batch, $data['images']);
        }

        if (! empty($data['auto_start'])) {
            $this->batches->dispatch($batch);
        }

        return response()->json([
            'batch_no' => $batch->batch_no,
            'batch_id' => $batch->id,
            'status' => $batch->status,
        ], 201);
    }

    /** 查询批次进度 */
    public function batch(Request $request, string $batchNo): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $batch = Batch::where('batch_no', $batchNo)
            ->where('tenant_id', $client->tenant_id)
            ->firstOrFail();

        $this->batches->refreshProgress($batch);
        $b = $batch->fresh();

        return response()->json([
            'batch_no' => $b->batch_no,
            'status' => $b->status,
            'total_images' => (int) $b->total_images,
            'success_images' => (int) $b->success_images,
            'failed_images' => (int) $b->failed_images,
            'total_tasks' => (int) $b->total_tasks,
            'success_tasks' => (int) $b->success_tasks,
            'failed_tasks' => (int) $b->failed_tasks,
        ]);
    }

    /** 查询批次结果 */
    public function results(Request $request, string $batchNo): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $batch = Batch::where('batch_no', $batchNo)
            ->where('tenant_id', $client->tenant_id)
            ->firstOrFail();

        return response()->json([
            'data' => $batch->images()
                ->where('status', 'succeeded')
                ->get(['id', 'original_name', 'result_path', 'finished_at']),
        ]);
    }

    /** 查询单任务状态 */
    public function task(Request $request, string $taskNo): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $task = Task::where('task_no', $taskNo)
            ->where('tenant_id', $client->tenant_id)
            ->firstOrFail();

        return response()->json([
            'task_no' => $task->task_no,
            'capability' => $task->capability_code,
            'status' => $task->status,
            'result_url' => $task->response_summary['result_url'] ?? null,
            'error' => $task->error_message,
        ]);
    }
}
