<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * 组织与权限：总部/租户/门店/账号三级结构，RBAC 权限矩阵。
 * 平台级账号（user.tenant_id = null）可跨租户管理；租户级账号只能操作本租户数据。
 */
class OrganizationController extends Controller
{
    // ---------------- 租户 ----------------

    public function tenants(Request $request): JsonResponse
    {
        $query = Tenant::query()->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function storeTenant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:50|unique:tenants,code',
            'contact_name' => 'sometimes|string|max:50|nullable',
            'contact_phone' => 'sometimes|string|max:30|nullable',
            'contact_email' => 'sometimes|email|max:100|nullable',
            'quota' => 'sometimes|integer|min:0',
            'expired_at' => 'sometimes|date|nullable',
            'settings' => 'sometimes|array|nullable',
        ]);

        $tenant = Tenant::create($data);
        AuditLog::record('tenant', 'create', after: $tenant->toArray(), targetType: Tenant::class, targetId: $tenant->id);

        return response()->json($tenant, 201);
    }

    public function updateTenant(Request $request, Tenant $tenant): JsonResponse
    {
        $this->assertTenant($tenant->id, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'contact_name' => 'sometimes|string|max:50|nullable',
            'contact_phone' => 'sometimes|string|max:30|nullable',
            'contact_email' => 'sometimes|email|max:100|nullable',
            'status' => 'sometimes|in:active,suspended',
            'quota' => 'sometimes|integer|min:0',
            'expired_at' => 'sometimes|date|nullable',
            'settings' => 'sometimes|array|nullable',
        ]);

        $before = $tenant->toArray();
        $tenant->update($data);
        AuditLog::record('tenant', 'update', before: $before, after: $tenant->toArray(), targetType: Tenant::class, targetId: $tenant->id);

        return response()->json(['data' => $tenant->refresh(), 'message' => '租户已更新']);
    }

    // ---------------- 门店 ----------------

    public function stores(Request $request): JsonResponse
    {
        $query = Store::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('keyword'), fn ($q) => $q->where('name', 'like', '%'.$request->string('keyword').'%'))
            ->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function showStore(Request $request, Store $store): JsonResponse
    {
        $this->assertTenant($store->tenant_id, $request);

        return response()->json($store->load(['tenant', 'batches' => fn ($q) => $q->latest()->limit(5)]));
    }

    public function storeStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => 'sometimes|integer|exists:tenants,id',
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:50',
            'province' => 'sometimes|string|max:50|nullable',
            'city' => 'sometimes|string|max:50|nullable',
            'address' => 'sometimes|string|max:200|nullable',
            'phone' => 'sometimes|string|max:30|nullable',
            'manager_id' => 'sometimes|integer|nullable|exists:users,id',
            'settings' => 'sometimes|array|nullable',
        ]);

        $tenantId = $this->resolveTenantId($request, $data['tenant_id'] ?? null);
        if ($tenantId === null) {
            return response()->json(['message' => '未指定租户'], 422);
        }
        $this->assertTenant($tenantId, $request);

        if (Store::where('tenant_id', $tenantId)->where('code', $data['code'])->exists()) {
            return response()->json(['message' => '门店编码已存在'], 422);
        }

        $store = Store::create(array_merge($data, ['tenant_id' => $tenantId]));
        AuditLog::record('store', 'create', after: $store->toArray(), targetType: Store::class, targetId: $store->id);

        return response()->json($store, 201);
    }

    public function updateStore(Request $request, Store $store): JsonResponse
    {
        $this->assertTenant($store->tenant_id, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'status' => 'sometimes|in:active,suspended',
            'province' => 'sometimes|string|max:50|nullable',
            'city' => 'sometimes|string|max:50|nullable',
            'address' => 'sometimes|string|max:200|nullable',
            'phone' => 'sometimes|string|max:30|nullable',
            'manager_id' => 'sometimes|integer|nullable|exists:users,id',
            'settings' => 'sometimes|array|nullable',
        ]);

        $before = $store->toArray();
        $store->update($data);
        AuditLog::record('store', 'update', before: $before, after: $store->toArray(), targetType: Store::class, targetId: $store->id);

        return response()->json(['data' => $store->refresh(), 'message' => '门店已更新']);
    }

    public function toggleStore(Request $request, Store $store): JsonResponse
    {
        $this->assertTenant($store->tenant_id, $request);
        $store->update(['status' => $store->status === 'active' ? 'suspended' : 'active']);
        AuditLog::record('store', 'toggle', after: ['status' => $store->status], targetType: Store::class, targetId: $store->id);

        return response()->json(['data' => $store, 'message' => '门店状态已切换']);
    }

    // ---------------- 账号 ----------------

    public function users(Request $request): JsonResponse
    {
        $query = User::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->integer('store_id')))
            ->when($request->filled('keyword'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->string('keyword').'%')
                ->orWhere('phone', 'like', '%'.$request->string('keyword').'%')))
            ->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function storeUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'sometimes|string|max:30|nullable|unique:users,phone',
            'password' => 'required|string|min:8',
            'tenant_id' => 'sometimes|integer|nullable|exists:tenants,id',
            'store_id' => 'sometimes|integer|nullable|exists:stores,id',
            'roles' => 'sometimes|array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        $tenantId = $this->resolveTenantId($request, $data['tenant_id'] ?? null);
        $this->assertTenant($tenantId, $request);

        $user = User::create([
            'tenant_id' => $tenantId,
            'store_id' => $data['store_id'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'status' => 'active',
        ]);
        $user->syncRoles($data['roles'] ?? ['retoucher']);
        AuditLog::record('user', 'create', after: $user->toArray(), targetType: User::class, targetId: $user->id);

        return response()->json($user->load('roles'), 201);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $this->assertTenant($user->tenant_id, $request);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'phone' => 'sometimes|string|max:30|nullable',
            'store_id' => 'sometimes|integer|nullable|exists:stores,id',
            'status' => 'sometimes|in:active,suspended',
        ]);

        $before = $user->toArray();
        $user->update($data);
        AuditLog::record('user', 'update', before: $before, after: $user->toArray(), targetType: User::class, targetId: $user->id);

        return response()->json(['data' => $user->refresh(), 'message' => '账号已更新']);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->assertTenant($user->tenant_id, $request);
        $data = $request->validate(['password' => 'required|string|min:8']);

        $user->update(['password' => Hash::make($data['password'])]);
        // 重置密码后使已有 token 失效
        $user->tokens()->delete();
        AuditLog::record('user', 'reset_password', targetType: User::class, targetId: $user->id);

        return response()->json(['message' => '密码已重置，原登录令牌已失效']);
    }

    public function syncUserRoles(Request $request, User $user): JsonResponse
    {
        $this->assertTenant($user->tenant_id, $request);
        $data = $request->validate([
            'roles' => 'required|array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        $user->syncRoles($data['roles']);
        AuditLog::record('user', 'sync_roles', after: ['roles' => $data['roles']], targetType: User::class, targetId: $user->id);

        return response()->json(['data' => $user->load('roles'), 'message' => '角色已更新']);
    }

    // ---------------- 角色与权限矩阵 ----------------

    public function roles(): JsonResponse
    {
        return response()->json(['data' => Role::with('permissions')->orderBy('id')->get()]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json(['data' => Permission::orderBy('name')->get(['id', 'name', 'guard_name'])]);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate([
            'permissions' => 'required|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $before = $role->permissions->pluck('name')->all();
        $role->syncPermissions($data['permissions']);
        AuditLog::record('role', 'sync_permissions', before: ['permissions' => $before],
            after: ['permissions' => $data['permissions']], targetType: Role::class, targetId: $role->id);

        return response()->json(['data' => $role->load('permissions'), 'message' => '权限矩阵已更新']);
    }

    // ---------------- 租户隔离辅助 ----------------

    private function scopeTenant($query, Request $request): void
    {
        if ($request->user()?->tenant_id !== null) {
            $query->where('tenant_id', $request->user()->tenant_id);
        }
    }

    private function assertTenant(?int $tenantId, Request $request): void
    {
        $operatorTenant = $request->user()?->tenant_id;
        if ($operatorTenant !== null && (int) $tenantId !== (int) $operatorTenant) {
            abort(404);
        }
    }

    private function resolveTenantId(Request $request, ?int $explicit): ?int
    {
        if ($explicit !== null) {
            return $explicit;
        }

        return $request->user()?->tenant_id;
    }
}
