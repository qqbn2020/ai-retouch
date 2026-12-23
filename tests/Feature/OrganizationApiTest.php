<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function platformAdmin(): User
    {
        $user = User::factory()->create(['status' => 'active', 'tenant_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function tenantAdmin(Tenant $tenant): User
    {
        $user = User::factory()->create(['status' => 'active', 'tenant_id' => $tenant->id]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_platform_admin_creates_tenant_store_and_account(): void
    {
        $admin = $this->platformAdmin();

        $tenant = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/org/tenants', [
                'name' => '光影摄影集团', 'code' => 'GY2026', 'quota' => 5000,
            ])->assertCreated()->json();

        $store = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/org/stores', [
                'tenant_id' => $tenant['id'], 'name' => '北京旗舰店', 'code' => 'BJ01',
                'city' => '北京', 'phone' => '010-88888888',
            ])->assertCreated()->json();
        $this->assertSame($tenant['id'], $store['tenant_id']);

        $account = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/org/users', [
                'name' => '王修图师', 'email' => 'wang@example.com',
                'password' => 'secret12345', 'tenant_id' => $tenant['id'],
                'store_id' => $store['id'], 'roles' => ['retoucher'],
            ])->assertCreated()->json();

        $this->assertArrayNotHasKey('password', $account);
        $this->assertTrue(Hash::check('secret12345', User::findOrFail($account['id'])->password));
        $this->assertSame(['retoucher'], collect($account['roles'])->pluck('name')->all());
        $this->assertGreaterThanOrEqual(3, AuditLog::count());
    }

    public function test_tenant_scoped_admin_cannot_see_other_tenants(): void
    {
        $mine = Tenant::create(['name' => 'A', 'code' => 'TENA', 'quota' => 100]);
        $other = Tenant::create(['name' => 'B', 'code' => 'TENB', 'quota' => 100]);
        $myStore = Store::create(['tenant_id' => $mine->id, 'name' => 'A 店', 'code' => 'A01']);
        $otherStore = Store::create(['tenant_id' => $other->id, 'name' => 'B 店', 'code' => 'B01']);
        $admin = $this->tenantAdmin($mine);

        $stores = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/org/stores')->assertOk()->json('data');
        $this->assertSame([$myStore->id], collect($stores)->pluck('id')->all());

        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/org/stores/{$otherStore->id}")->assertNotFound();
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/org/stores', ['tenant_id' => $other->id, 'name' => '越权店', 'code' => 'X'])
            ->assertNotFound();
    }

    public function test_reset_password_revokes_existing_tokens(): void
    {
        $admin = $this->platformAdmin();
        $target = User::factory()->create(['status' => 'active']);
        $token = $target->createToken('old')->plainTextToken;
        $this->assertCount(1, $target->tokens);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/org/users/{$target->id}/reset-password", ['password' => 'newpassword123'])
            ->assertOk();

        $this->assertCount(0, $target->fresh()->tokens);
        $this->assertTrue(Hash::check('newpassword123', $target->fresh()->password));
    }

    public function test_role_permission_matrix_can_be_updated(): void
    {
        $admin = $this->platformAdmin();
        $role = Role::where('name', 'retoucher')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/org/roles/{$role->id}", ['permissions' => ['batch.view', 'task.view']])
            ->assertOk()->assertJsonPath('message', '权限矩阵已更新');

        $this->assertSame(['batch.view', 'task.view'], $role->fresh()->permissions->pluck('name')->sort()->values()->all());
    }

    public function test_unauthorized_user_is_blocked(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('customer');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/org/stores')->assertForbidden();
    }
}
