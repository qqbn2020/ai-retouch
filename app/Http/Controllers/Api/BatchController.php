<?php

namespace App\Http\Controllers\Api;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Batch\BatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class BatchController extends Controller
{
    public function __construct(private readonly BatchService $batches) {}

    /** 批次列表 */
    public function index(Request $request): JsonResponse
    {
        $q = Batch::query()
            ->when($request->user()->tenant_id !== null, fn ($qr) => $qr->where('tenant_id', $request->user()->tenant_id))
            ->when($request->status, fn ($qr, $s) => $qr->where('status', $s))
            ->when($request->scene, fn ($qr, $s) => $qr->where('scene', $s))
            ->withCount('images')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json($q);
    }

    /** 创建批次 */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'store_id' => 'sometimes|integer',
            'order_id' => 'sometimes|integer|nullable',
            'customer_id' => 'sometimes|integer|nullable',
            'preset_id' => 'sometimes|integer|nullable',
            'service_package_id' => 'sometimes|integer|nullable|exists:service_packages,id',
            'scene' => 'sometimes|string|nullable',
            'capabilities' => 'sometimes|array',
            'capabilities.*' => 'string',
            'params' => 'sometimes|array',
            'notes' => 'sometimes|string|nullable',
        ]);

        $batch = $this->batches->createBatch($data, $request->user());

        return response()->json($batch->load('preset'), 201);
    }

    /** 批次详情：含图片、任务、进度 */
    public function show(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);

        return response()->json($batch->load([
            'preset',
            'images' => fn ($q) => $q->orderBy('sort_order'),
            'tasks' => fn ($q) => $q->orderByDesc('id')->limit(500),
        ]));
    }

    /** 编辑批次（备注、复核状态等） */
    public function update(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'notes' => 'sometimes|string|nullable',
            'review_status' => 'sometimes|in:pending,approved,rejected',
            'status' => 'sometimes|in:created,processing,completed,failed,cancelled',
        ]);

        $batch->update($data);

        return response()->json($batch->refresh());
    }

    /** 删除批次（软删） */
    public function destroy(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $batch->delete();

        return response()->json(null, 204);
    }

    /** 批量录入图片并去重 */
    public function addImages(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $data = $request->validate([
            'images' => 'required|array|min:1',
            'images.*.original_path' => 'required|string',
            'images.*.original_name' => 'sometimes|string',
            'images.*.sha256' => 'sometimes|string|size:64',
            'images.*.mime_type' => 'sometimes|string|nullable',
            'images.*.width' => 'sometimes|integer|nullable',
            'images.*.height' => 'sometimes|integer|nullable',
            'images.*.size_bytes' => 'sometimes|integer|nullable',
        ]);

        $result = $this->batches->addImages($batch, $data['images']);

        return response()->json([
            'added' => $result['added'],
            'duplicates' => $result['duplicates'],
            'total_images' => $batch->fresh()->total_images,
        ], 201);
    }

    /** 本地文件上传（逐个落盘后走去重录入） */
    public function upload(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $request->validate(['files' => 'required|array|min:1', 'files.*' => 'file|max:51200']);

        $items = [];
        foreach ($request->file('files') as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            $dir = 'uploads/'.$batch->tenant_id.'/'.$batch->id;
            $path = $dir.'/'.$hash.'.'.$file->getClientOriginalExtension();
            if (! Storage::exists($path)) {
                Storage::putFileAs($dir, $file, $hash.'.'.$file->getClientOriginalExtension());
            }
            $items[] = [
                'original_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'sha256' => $hash,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ];
        }

        $result = $this->batches->addImages($batch, $items);

        return response()->json([
            'added' => $result['added'],
            'duplicates' => $result['duplicates'],
            'total_images' => $batch->fresh()->total_images,
        ], 201);
    }

    /** 启动批次：拆解任务入队 */
    public function start(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);

        if ($batch->status === BatchStatus::Cancelled->value) {
            return response()->json(['message' => '已取消的批次不能重新启动'], 422);
        }

        $dispatched = $this->batches->dispatch($batch);

        return response()->json([
            'dispatched' => $dispatched,
            'status' => $batch->fresh()->status,
        ]);
    }

    /** 进度查询 */
    public function progress(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $b = $this->batches->refreshProgress($batch);

        return response()->json([
            'batch_no' => $b->batch_no,
            'status' => $b->status,
            'total_images' => (int) $b->total_images,
            'success_images' => (int) $b->success_images,
            'failed_images' => (int) $b->failed_images,
            'total_tasks' => (int) $b->total_tasks,
            'success_tasks' => (int) $b->success_tasks,
            'failed_tasks' => (int) $b->failed_tasks,
            'percent' => $b->total_images > 0
                ? round((($b->success_images + $b->failed_images) / $b->total_images) * 100, 1)
                : 0,
        ]);
    }

    /** 结果列表（成功图片 + 结果路径） */
    public function results(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);

        $images = $batch->images()
            ->where('status', 'succeeded')
            ->orderBy('sort_order')
            ->get(['id', 'original_name', 'original_path', 'result_path', 'review_status', 'finished_at']);

        return response()->json(['data' => $images]);
    }

    /** 打包下载成功结果 */
    public function download(Request $request, Batch $batch): BinaryFileResponse|JsonResponse
    {
        $this->authorizeTenant($batch, $request);

        $images = $batch->images()->where('status', 'succeeded')
            ->whereNotNull('result_path')->orderBy('sort_order')->get();

        if ($images->isEmpty()) {
            return response()->json(['message' => '暂无可下载的结果图'], 404);
        }

        $zipPath = storage_path('app/tmp/'.$batch->batch_no.'.zip');
        @mkdir(dirname($zipPath), 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return response()->json(['message' => '无法创建压缩包'], 500);
        }

        $added = 0;
        foreach ($images as $image) {
            $content = $this->readResult($image->result_path);
            if ($content !== null) {
                $zip->addFromString($this->safeName($image, $added), $content);
                $added++;
            }
        }
        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            return response()->json(['message' => '结果文件均不可读取，无法打包'], 500);
        }

        return response()->download($zipPath, $batch->name.'_结果.zip')->deleteFileAfterSend(true);
    }

    /** 失败重试 */
    public function retryFailed(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $count = $this->batches->retryFailed($batch);

        return response()->json(['retried' => $count]);
    }

    /** 暂停批次：队列中该批次的待执行 Job 会延迟重投 */
    public function pause(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $batch->update(['paused_at' => now()]);
        \App\Models\AuditLog::record('batch', 'pause', null, ['paused_at' => (string) $batch->paused_at], 'batch', $batch->id);

        return response()->json(['status' => $batch->status, 'paused_at' => $batch->paused_at]);
    }

    /** 恢复批次 */
    public function resume(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $batch->update(['paused_at' => null]);
        \App\Models\AuditLog::record('batch', 'resume', null, ['paused_at' => null], 'batch', $batch->id);

        return response()->json(['status' => $batch->status, 'paused_at' => null]);
    }

    /** 调整优先级（数值越小越优先），高优先级批次进入 retouch_high 队列 */
    public function priority(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $data = $request->validate(['priority' => 'required|integer|min:1|max:255']);
        $before = ['priority' => (int) $batch->priority];
        $batch->update($data);
        \App\Models\AuditLog::record('batch', 'priority', $before, $data, 'batch', $batch->id);

        return response()->json(['priority' => (int) $batch->priority, 'queue' => $batch->priority <= 20 ? 'retouch_high' : 'retouch']);
    }

    /** 分配批次给修图师（审核流入口） */
    public function assign(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $data = $request->validate([
            'assigned_to' => 'required|exists:users,id',
            'note' => 'sometimes|string|nullable|max:500',
        ]);

        $assignee = \App\Models\User::findOrFail($data['assigned_to']);
        abort_if($request->user()->tenant_id !== null
            && (int) $assignee->tenant_id !== (int) $request->user()->tenant_id, 404);

        $before = ['assigned_to' => $batch->assigned_to ? (int) $batch->assigned_to : null];
        $batch->update([
            'assigned_to' => $assignee->id,
            'notes' => $data['note'] ?? $batch->notes,
        ]);

        \App\Models\AuditLog::record('batch', 'assign', $before, ['assigned_to' => $assignee->id], 'batch', $batch->id);

        return response()->json([
            'assigned_to' => $assignee->id,
            'assigned_name' => $assignee->name,
            'notes' => $batch->notes,
        ]);
    }

    /** 人工复核：通过/驳回 */
    public function review(Request $request, Batch $batch): JsonResponse
    {
        $this->authorizeTenant($batch, $request);
        $data = $request->validate(['review_status' => 'required|in:approved,rejected', 'notes' => 'sometimes|string|nullable']);
        $batch->update($data);

        return response()->json($batch->refresh());
    }

    /** 读取结果：本地路径、Storage 路径或 URL */
    private function readResult(string $path): ?string
    {
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $ctx = stream_context_create(['http' => ['timeout' => 5]]);
            $data = @file_get_contents($path, false, $ctx);
            return $data === false ? null : $data;
        }
        if (is_file($path)) {
            return @file_get_contents($path) ?: null;
        }
        if (Storage::exists($path)) {
            return Storage::get($path);
        }
        return null;
    }

    private function safeName($image, int $index): string
    {
        $base = pathinfo($image->original_name ?? 'image', PATHINFO_FILENAME);
        return sprintf('%03d_%s_%d.png', $index + 1, preg_replace('/[^\w\x{4e00}-\x{9fa5}]/u', '_', $base), $image->id);
    }

    private function authorizeTenant(Batch $batch, Request $request): void
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId !== null && (int) $batch->tenant_id !== (int) $tenantId, 404);
    }
}
