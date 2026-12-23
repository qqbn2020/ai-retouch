<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ServicePackage;
use App\Models\Template;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * 素材与模板：背景图库、LUT 滤镜、特效模板、证件照版式、服务组合套餐。
 */
class MaterialController extends Controller
{
    private const TYPES = ['background', 'lut', 'effect', 'id_photo_layout'];

    // ---------------- 客户可见 ----------------

    public function customerTemplates(Request $request): JsonResponse
    {
        $query = Template::visibleTo($request->user()?->tenant_id)
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')));

        return response()->json(['data' => $query->get()]);
    }

    public function customerPackages(Request $request): JsonResponse
    {
        $query = ServicePackage::visibleTo($request->user()?->tenant_id)
            ->when($request->filled('scene'), fn ($q) => $q->where('scene', $request->string('scene')));

        return response()->json(['data' => $query->get()]);
    }

    // ---------------- 素材模板管理 ----------------

    public function templates(Request $request): JsonResponse
    {
        $query = Template::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('sort_order');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    /** 上传素材文件，返回存储路径供创建记录时使用 */
    public function uploadTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => 'required|file|max:51200',
            'type' => 'required|in:'.implode(',', self::TYPES),
        ]);

        $file = $data['file'];
        $tenantId = $request->user()?->tenant_id ?? 0;
        $name = hash_file('sha256', $file->getRealPath()).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs("materials/{$tenantId}/{$data['type']}", $name);

        return response()->json(['path' => $path, 'url' => Storage::url($path)], 201);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:'.implode(',', self::TYPES),
            'name' => 'required|string|max:100',
            'file_path' => 'required|string|max:500',
            'preview_path' => 'sometimes|string|max:500|nullable',
            'config' => 'sometimes|array|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
            'tenant_id' => 'sometimes|integer|nullable|exists:tenants,id',
        ]);

        $data['tenant_id'] = $this->resolveTenant($request, $data['tenant_id'] ?? null);
        $template = Template::create($data);
        AuditLog::record('material_template', 'create', after: $template->toArray(),
            targetType: Template::class, targetId: $template->id);

        return response()->json($template, 201);
    }

    public function updateTemplate(Request $request, Template $template): JsonResponse
    {
        $this->assertTenant($template->tenant_id, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'file_path' => 'sometimes|string|max:500',
            'preview_path' => 'sometimes|string|max:500|nullable',
            'config' => 'sometimes|array|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
        ]);

        $before = $template->toArray();
        $template->update($data);
        AuditLog::record('material_template', 'update', before: $before, after: $template->toArray(),
            targetType: Template::class, targetId: $template->id);

        return response()->json(['data' => $template->refresh(), 'message' => '素材已更新']);
    }

    public function destroyTemplate(Request $request, Template $template): JsonResponse
    {
        $this->assertTenant($template->tenant_id, $request);
        $template->delete();
        AuditLog::record('material_template', 'delete', targetType: Template::class, targetId: $template->id);

        return response()->json(['message' => '素材已删除']);
    }

    // ---------------- 服务组合套餐 ----------------

    public function packages(Request $request): JsonResponse
    {
        $query = ServicePackage::query()->orderBy('sort_order');
        $this->scopeTenant($query, $request);

        return response()->json(['data' => $query->get()]);
    }

    public function storePackage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'scene' => 'sometimes|string|max:50|nullable',
            'capabilities' => 'required|array|min:1',
            'capabilities.*' => 'string|max:50',
            'params' => 'sometimes|array|nullable',
            'template_ids' => 'sometimes|array|nullable',
            'template_ids.*' => 'integer|exists:templates,id',
            'price' => 'sometimes|numeric|min:0',
            'cover_path' => 'sometimes|string|max:500|nullable',
            'description' => 'sometimes|string|max:500|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
            'tenant_id' => 'sometimes|integer|nullable|exists:tenants,id',
        ]);

        $data['tenant_id'] = $this->resolveTenant($request, $data['tenant_id'] ?? null);
        if (ServicePackage::where('tenant_id', $data['tenant_id'])->where('code', $data['code'])->exists()) {
            return response()->json(['message' => '组合编码已存在'], 422);
        }

        $package = ServicePackage::create($data);
        AuditLog::record('service_package', 'create', after: $package->toArray(),
            targetType: ServicePackage::class, targetId: $package->id);

        return response()->json($package, 201);
    }

    public function updatePackage(Request $request, ServicePackage $servicePackage): JsonResponse
    {
        $this->assertTenant($servicePackage->tenant_id, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'scene' => 'sometimes|string|max:50|nullable',
            'capabilities' => 'sometimes|array|min:1',
            'capabilities.*' => 'string|max:50',
            'params' => 'sometimes|array|nullable',
            'template_ids' => 'sometimes|array|nullable',
            'price' => 'sometimes|numeric|min:0',
            'cover_path' => 'sometimes|string|max:500|nullable',
            'description' => 'sometimes|string|max:500|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
        ]);

        $before = $servicePackage->toArray();
        $servicePackage->update($data);
        AuditLog::record('service_package', 'update', before: $before, after: $servicePackage->toArray(),
            targetType: ServicePackage::class, targetId: $servicePackage->id);

        return response()->json(['data' => $servicePackage->refresh(), 'message' => '服务组合已更新']);
    }

    private function scopeTenant($query, Request $request): void
    {
        if ($request->user()?->tenant_id !== null) {
            $query->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $request->user()->tenant_id));
        }
    }

    private function assertTenant(?int $tenantId, Request $request): void
    {
        $operatorTenant = $request->user()?->tenant_id;
        if ($operatorTenant !== null && $tenantId !== null && (int) $tenantId !== (int) $operatorTenant) {
            abort(404);
        }
    }

    private function resolveTenant(Request $request, ?int $explicit): ?int
    {
        return $request->user()?->tenant_id ?? $explicit;
    }
}
