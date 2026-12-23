<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ServicePackage;
use App\Models\Template;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Storage::fake('local');
        config(['payment.sandbox' => true, 'payment.unit_price' => 5.00]);
    }

    private function admin(?int $tenantId = null): User
    {
        $user = User::factory()->create(['status' => 'active', 'tenant_id' => $tenantId]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function tenant(): Tenant
    {
        return Tenant::create(['name' => '素材测试', 'code' => 'MAT'.rand(1000, 9999), 'quota' => 100]);
    }

    public function test_template_upload_create_update_and_delete(): void
    {
        $admin = $this->admin();

        $dir = storage_path('app/tmp');
        @mkdir($dir, 0755, true);
        $tmp = $dir.'/material_'.uniqid().'.png';
        file_put_contents($tmp, "\x89PNG\r\n\x1a\n".str_repeat('A', 256));

        try {
            $upload = $this->actingAs($admin, 'sanctum')->post('/api/v1/materials/templates/upload', [
                'file' => new UploadedFile($tmp, 'bg.png', 'image/png', null, true),
                'type' => 'background',
            ]);
        } finally {
            @unlink($tmp);
        }
        $upload->assertCreated();
        $path = $upload->json('path');
        $this->assertStringStartsWith('materials/0/background/', $path);
        $this->assertTrue(Storage::disk('local')->exists($path));

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/materials/templates', [
                'type' => 'background', 'name' => '海景背景 01', 'file_path' => $path,
                'config' => ['scene' => 'seaside'], 'sort_order' => 5,
            ])->assertCreated()->json();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/materials/templates/{$created['id']}", ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/materials/templates/{$created['id']}")
            ->assertOk();
        $this->assertSoftDeleted('templates', ['id' => $created['id']]);
    }

    public function test_service_package_is_visible_to_customer_and_expands_into_batch(): void
    {
        $tenant = $this->tenant();
        $admin = $this->admin($tenant->id);
        $package = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/materials/packages', [
                'code' => 'WEDDING_PREMIUM', 'name' => '婚纱精修套餐',
                'scene' => 'wedding', 'capabilities' => ['cutout', 'skin_retouch', 'body_reshape'],
                'params' => ['strength' => 0.7], 'price' => 88.00,
            ])->assertCreated()->json();

        $customer = Customer::create(['tenant_id' => $tenant->id, 'name' => '素材客户', 'phone' => '13900139009', 'status' => 'active']);
        $token = $customer->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/customer/service-packages')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'WEDDING_PREMIUM');

        // 批次只传 service_package_id，能力组合与参数自动展开
        $batch = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/batches', ['name' => '组合批次', 'service_package_id' => $package['id']])
            ->assertCreated()->json();
        $this->assertSame(['cutout', 'skin_retouch', 'body_reshape'], $batch['capabilities']);
        $this->assertSame(['strength' => 0.7], $batch['params']);
        $this->assertSame('wedding', $batch['scene']);
        $this->assertSame($package['id'], (int) Batch::findOrFail($batch['id'])->service_package_id);

        // 下单时同样展开能力组合
        $order = $this->withToken($token)->postJson('/api/v1/customer/orders', [
            'quantity' => 2, 'service_package_id' => $package['id'],
        ])->assertCreated();
        $this->assertSame('176.00', $order->json('amount'));
        $snapshot = Order::findOrFail($order->json('id'))->snapshot;
        $this->assertSame(['cutout', 'skin_retouch', 'body_reshape'], $snapshot['capabilities']);
        $this->assertSame('WEDDING_PREMIUM', $snapshot['service_package_code']);
    }

    public function test_package_crud_and_tenant_owned_template_visibility(): void
    {
        $admin = $this->admin();
        $tenant = $this->tenant();
        $other = Tenant::create(['name' => '别家', 'code' => 'OTHER', 'quota' => 100]);

        $global = Template::create(['tenant_id' => null, 'type' => 'lut', 'name' => '公共滤镜', 'file_path' => 'materials/0/lut/a.cube']);
        $private = Template::create(['tenant_id' => $tenant->id, 'type' => 'lut', 'name' => '私有滤镜', 'file_path' => 'materials/x/lut/b.cube']);
        Template::create(['tenant_id' => $other->id, 'type' => 'lut', 'name' => '别家滤镜', 'file_path' => 'materials/y/lut/c.cube']);

        $customer = Customer::create(['tenant_id' => $tenant->id, 'name' => '客户', 'phone' => '13900139008', 'status' => 'active']);
        $token = $customer->createToken('test')->plainTextToken;
        $visible = $this->withToken($token)->getJson('/api/v1/customer/templates')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$global->id, $private->id], collect($visible)->pluck('id')->all());

        $package = ServicePackage::create([
            'tenant_id' => $tenant->id, 'code' => 'ID_PHOTO', 'name' => '证件照组合',
            'capabilities' => ['id_photo_layout'], 'status' => 'active',
        ]);
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/materials/packages/{$package->id}", ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status', 'inactive');
    }
}
