<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessSingleTask;
use App\Models\AiCapability;
use App\Models\ApiClient;
use App\Models\Batch;
use App\Models\Image;
use App\Models\OpenAsset;
use App\Models\Task;
use App\Models\Tenant;
use App\Services\Batch\BatchService;
use App\Services\NoGenerator;
use App\Services\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * 开放平台：供现有平台通过 AK/SK 签名接入。
 * 任务一律异步入队，终态通过 task.succeeded / task.failed 等 Webhook 推送。
 */
class OpenApiController extends Controller
{
    public function __construct(
        private readonly BatchService $batches,
        private readonly QuotaService $quotas,
    ) {}

    /** 能力字典：与后台配置的能力字典保持一致（仅返回启用项） */
    public function capabilities(): JsonResponse
    {
        $data = AiCapability::where('status', 'active')
            ->orderBy('sort_order')
            ->get(['code', 'name', 'category', 'description', 'default_params', 'param_schema'])
            ->map(fn (AiCapability $c) => [
                'code' => $c->code,
                'name' => $c->name,
                'category' => $c->category,
                'description' => $c->description,
                'default_params' => $c->default_params,
                'param_schema' => $c->param_schema,
            ])->all();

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
            'capabilities.*' => ['string', Rule::exists('ai_capabilities', 'code')->where('status', 'active')],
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

    /**
     * 上传图片资产：JSON body（image_base64 或 image_url），避免 multipart 无法参与签名。
     * 返回 image_id，可在 createTask 中作为 image_id 引用。
     */
    public function uploadImage(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $data = $request->validate([
            'image_base64' => 'required_without:image_url|string|nullable',
            'image_url' => 'required_without:image_base64|string|nullable|max:500',
            'filename' => 'sometimes|string|max:200',
            'sha256' => 'sometimes|string|size:64',
        ]);

        $tenantId = (int) $client->tenant_id;
        $originalName = $data['filename'] ?? null;
        $mime = null;
        $size = null;

        if (! empty($data['image_url'])) {
            $path = $data['image_url'];
            $originalName ??= basename(parse_url($path, PHP_URL_PATH) ?: 'image');
            $hash = $data['sha256'] ?? hash('sha256', $path);
        } else {
            $raw = base64_decode((string) $data['image_base64'], true);
            if ($raw === false) {
                return response()->json(['message' => 'image_base64 不是合法的 Base64 编码'], 422);
            }
            $size = strlen($raw);
            if ($size > 50 * 1024 * 1024) {
                return response()->json(['message' => '图片超过 50MB 上限'], 422);
            }
            // 简单魔数校验，拒绝非图片内容
            $magic = substr($raw, 0, 8);
            $isImage = str_starts_with($magic, "\x89PNG\r\n\x1a\n")
                || str_starts_with($magic, "\xFF\xD8\xFF")
                || str_starts_with($magic, 'RIFF')
                || in_array(substr($raw, 0, 4), ['GIF8', 'II*\x00', 'MM\x00*', "\x00\x00\x01\x00"], true);
            if (! $isImage) {
                return response()->json(['message' => '文件内容不是受支持的图片格式'], 422);
            }
            $format = match (true) {
                str_starts_with($magic, "\x89PNG") => 'png',
                str_starts_with($magic, "\xFF\xD8\xFF") => 'jpg',
                str_starts_with($magic, 'RIFF') => 'webp',
                str_starts_with($magic, 'GIF8') => 'gif',
                in_array(substr($raw, 0, 4), ['II*\x00', 'MM\x00*'], true) => 'tif',
                substr($raw, 0, 4) === "\x00\x00\x01\x00" => 'bmp',
                default => 'png',
            };
            $mime = match ($format) {
                'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif',
                'tif' => 'image/tiff', 'bmp' => 'image/bmp', default => 'image/png',
            };
            $ext = $format;
            $hash = $data['sha256'] ?? hash('sha256', $raw);
            $originalName ??= 'image.'.$ext;
            $dir = 'uploads/open/'.$tenantId.'/'.date('Ymd');
            $path = $dir.'/'.$hash.'.'.$ext;
            if (! Storage::exists($path)) {
                Storage::put($path, $raw);
            }
        }

        $asset = OpenAsset::create([
            'tenant_id' => $tenantId,
            'api_client_id' => $client->id,
            'path' => $path,
            'original_name' => $originalName,
            'sha256' => $hash,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'status' => 'active',
        ]);

        return response()->json([
            'image_id' => $asset->id,
            'image_url' => $path,
            'public_url' => Storage::url($path),
            'sha256' => $hash,
            'size_bytes' => $size,
        ], 201);
    }

    /** 创建单张任务（异步入队，支持幂等键） */
    public function createTask(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $data = $request->validate([
            'capability' => ['required', 'string', Rule::exists('ai_capabilities', 'code')->where('status', 'active')],
            'image_url' => 'required_without:image_id|string|nullable|max:500',
            'image_id' => 'required_without:image_url|integer|nullable',
            'params' => 'sometimes|array',
            'scene' => 'sometimes|string|nullable|max:50',
            'idempotency_key' => 'sometimes|string|max:100',
        ]);

        $tenantId = (int) $client->tenant_id;
        $requestId = $request->header('X-AIGC-Idempotency-Key') ?: ($data['idempotency_key'] ?? null);
        if ($requestId) {
            $existing = Task::where('tenant_id', $tenantId)
                ->where('client_request_id', $requestId)->first();
            if ($existing) {
                return response()->json([
                    'task_no' => $existing->task_no,
                    'status' => $existing->status,
                    'idempotent' => true,
                ]);
            }
        }

        $imageUrl = $data['image_url'] ?? null;
        if (! empty($data['image_id'])) {
            $asset = OpenAsset::where('id', $data['image_id'])
                ->where('tenant_id', $tenantId)->where('status', 'active')->first();
            if (! $asset) {
                return response()->json(['message' => 'image_id 不存在或不属于当前租户'], 404);
            }
            $imageUrl = $asset->path;
        }

        if (! $imageUrl) {
            return response()->json(['message' => '缺少图片地址'], 422);
        }

        $task = Task::create([
            'task_no' => NoGenerator::taskNo(),
            'tenant_id' => $tenantId,
            'capability_code' => $data['capability'],
            'params' => $data['params'] ?? [],
            'status' => TaskStatus::Queued->value,
            'max_retries' => (int) config('ai.gateway.default_retry_times', 2),
            'idempotency_key' => NoGenerator::generate('IDEM'),
            'client_request_id' => $requestId,
            'queued_at' => now(),
        ]);

        $context = [
            'tenant_id' => $tenantId,
            'store_id' => null,
            'batch_id' => null,
            'image_id' => null,
            'scene' => $data['scene'] ?? null,
        ];

        ProcessSingleTask::dispatch(
            $task->id,
            $data['capability'],
            $imageUrl,
            $data['params'] ?? [],
            $context,
        );

        return response()->json([
            'task_no' => $task->task_no,
            'status' => TaskStatus::Queued->value,
            'capability' => $data['capability'],
            'idempotency_key' => $requestId,
        ], 201);
    }

    /** 取消尚未开始执行的任务 */
    public function cancelTask(Request $request, string $taskNo): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $task = Task::where('task_no', $taskNo)
            ->where('tenant_id', $client->tenant_id)->firstOrFail();

        if (! in_array($task->status, [TaskStatus::Created->value, TaskStatus::Queued->value], true)) {
            return response()->json(['message' => '仅排队中的任务可以取消，当前状态：'.$task->status], 422);
        }

        $task->update([
            'status' => TaskStatus::Cancelled->value,
            'finished_at' => now(),
        ]);

        return response()->json(['task_no' => $task->task_no, 'status' => $task->status]);
    }

    /** 额度查询 */
    public function quota(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        /** @var Tenant|null $tenant */
        $tenant = Tenant::find($client->tenant_id);

        return response()->json([
            'enabled' => (bool) config('ai.quota.enabled', true),
            'quota' => (int) ($tenant?->quota ?? 0),
            'used_quota' => (int) ($tenant?->used_quota ?? 0),
            'remaining' => $this->quotas->remaining((int) $client->tenant_id),
            'status' => $tenant?->status,
            'expired_at' => $tenant?->expired_at?->toISOString(),
            'warn_threshold' => (float) config('ai.quota.warn_threshold', 0.8),
        ]);
    }

    /** 结果下载：返回带签名、有效期的成品图下载链接 */
    public function downloadResult(Request $request, Image $image): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        abort_if((int) $image->tenant_id !== (int) $client->tenant_id, 404);

        if ($image->status !== 'succeeded' || empty($image->result_path)) {
            return response()->json(['message' => '成品图不存在'], 404);
        }

        $ttl = (int) config('ai.open.download_ttl_minutes', 30);
        $expires = now()->addMinutes($ttl)->getTimestamp();
        $signature = hash_hmac('sha256', "{$image->id}:{$expires}", (string) config('app.key'));
        $downloadUrl = url('/api/v1/customer/deliveries/'.$image->id.'/download').'?expires='.$expires.'&signature='.$signature;

        return response()->json([
            'image_id' => $image->id,
            'result_url' => $image->result_path,
            'download_url' => $downloadUrl,
            'expires_at' => date(DATE_ATOM, $expires),
        ]);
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
            'provider_id' => $task->ai_provider_id,
            'model_id' => $task->model_id,
            'cost' => (float) $task->cost,
            'duration_ms' => $task->duration_ms,
            'retry_count' => (int) $task->retry_count,
        ]);
    }
}
