<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\Image;
use App\Models\LabelConfig;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class M5CustomerDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'payment.sandbox' => true,
            'payment.unit_price' => 5.00,
            'filesystems.default' => 'local',
        ]);
        Storage::fake('local');
    }

    private function tenant(): Tenant
    {
        return Tenant::create(['name' => '交付测试', 'code' => 'DEL'.rand(1000, 9999), 'quota' => 100]);
    }

    private function customer(Tenant $tenant, string $phone = '13900139000'): Customer
    {
        return Customer::create([
            'tenant_id' => $tenant->id,
            'name' => '测试客户',
            'phone' => $phone,
            'status' => 'active',
        ]);
    }

    private function token(Customer $customer): string
    {
        return $customer->createToken('test')->plainTextToken;
    }

    private function order(Customer $customer): Order
    {
        return Order::create([
            'order_no' => 'ORD'.rand(100000, 999999),
            'tenant_id' => $customer->tenant_id,
            'store_id' => 0,
            'customer_id' => $customer->id,
            'type' => 'per_use',
            'quantity' => 2,
            'amount' => 10.00,
            'status' => 'paid',
        ]);
    }

    private function batch(Order $order): Batch
    {
        return Batch::create([
            'batch_no' => 'BAT'.rand(100000, 999999),
            'tenant_id' => $order->tenant_id,
            'store_id' => 0,
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'name' => '交付批次',
            'capabilities' => ['cutout'],
            'status' => 'completed',
        ]);
    }

    private function image(Batch $batch, string $resultPath): Image
    {
        return Image::create([
            'tenant_id' => $batch->tenant_id,
            'batch_id' => $batch->id,
            'original_path' => 'customer-uploads/origin.jpg',
            'original_name' => '婚纱照01.jpg',
            'result_path' => $resultPath,
            'status' => 'succeeded',
        ]);
    }

    public function test_customer_can_upload_original_photo(): void
    {
        $token = $this->token($this->customer($this->tenant()));

        // 用项目内临时文件构造上传对象，避免依赖系统 tmpfile()（部分 Windows 沙箱不可用）
        $dir = storage_path('app/tmp');
        @mkdir($dir, 0755, true);
        $tmp = $dir.'/upload_test_'.uniqid().'.jpg';
        file_put_contents($tmp, "\xFF\xD8\xFF\xE0".str_repeat('A', 1024));

        try {
            $resp = $this->withToken($token)->post('/api/v1/customer/uploads', [
                'file' => new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true),
            ]);
        } finally {
            @unlink($tmp);
        }

        $resp->assertCreated()->assertJsonStructure(['path', 'url']);
        $path = $resp->json('path');
        $this->assertStringStartsWith('customer-uploads/', $path);
        $this->assertTrue(Storage::disk('local')->exists($path));
    }

    public function test_order_carries_service_capabilities_and_uploaded_images(): void
    {
        $token = $this->token($this->customer($this->tenant()));

        $resp = $this->withToken($token)->postJson('/api/v1/customer/orders', [
            'quantity' => 3,
            'service' => 'wedding_premium',
            'capabilities' => ['cutout', 'skin_retouch'],
            'images' => ['customer-uploads/1/a.jpg', 'customer-uploads/1/b.jpg'],
        ]);

        $resp->assertCreated()->assertJsonPath('amount', '15.00');
        $snapshot = Order::findOrFail($resp->json('id'))->snapshot;
        $this->assertSame('wedding_premium', $snapshot['service']);
        $this->assertSame(['cutout', 'skin_retouch'], $snapshot['capabilities']);
        $this->assertCount(2, $snapshot['images']);
    }

    public function test_wechat_login_binds_openid_via_code2session(): void
    {
        $tenant = $this->tenant();
        config([
            'services.wechat_mini.app_id' => 'wx_test_appid',
            'services.wechat_mini.secret' => 'wx_test_secret',
        ]);
        Http::fake([
            'api.weixin.qq.com/sns/jscode2session*' => Http::response([
                'openid' => 'oOPENID001', 'unionid' => 'oUNIONID001',
            ], 200),
        ]);

        $this->postJson('/api/v1/customer/auth/send-code', [
            'phone' => '13900139000', 'tenant_id' => $tenant->id,
        ])->assertOk();

        $resp = $this->postJson('/api/v1/customer/auth/wechat', [
            'code' => 'wx_code_001',
            'phone' => '13900139000',
            'sms_code' => '123456',
            'tenant_id' => $tenant->id,
            'nickname' => '微信用户',
        ]);

        $resp->assertOk()->assertJsonPath('customer.openid', 'oOPENID001');
        $this->assertSame('oOPENID001', Customer::where('tenant_id', $tenant->id)
            ->where('phone', '13900139000')->firstOrFail()->openid);
        $this->assertNotEmpty($resp->json('token'));
    }

    public function test_wechat_login_rejects_missing_app_config(): void
    {
        $tenant = $this->tenant();
        config([
            'services.wechat_mini.app_id' => '',
            'services.wechat_mini.secret' => '',
        ]);

        $this->postJson('/api/v1/customer/auth/send-code', [
            'phone' => '13900139000', 'tenant_id' => $tenant->id,
        ])->assertOk();

        $this->postJson('/api/v1/customer/auth/wechat', [
            'code' => 'wx_code_001', 'phone' => '13900139000',
            'sms_code' => '123456', 'tenant_id' => $tenant->id,
        ])->assertStatus(422);
    }

    public function test_signed_download_links_enforce_signature_and_expiry(): void
    {
        $customer = $this->customer($this->tenant());
        $token = $this->token($customer);
        $batch = $this->batch($this->order($customer));
        Storage::disk('local')->put('results/final.png', 'PNG-BINARY-CONTENT');
        $image = $this->image($batch, 'results/final.png');

        $resp = $this->withToken($token)
            ->getJson("/api/v1/customer/batches/{$batch->id}/downloads")
            ->assertOk()
            ->assertJsonStructure(['expires_at', 'items' => [['id', 'name', 'download_url']]]);

        $this->assertCount(1, $resp->json('items'));
        $url = $resp->json('items.0.download_url');

        // 有效签名可下载
        $this->get($url)->assertOk();

        // 篡改签名拒绝
        $this->get($url.'x')->assertForbidden();
        // 过期链接拒绝（签名按同一算法构造，仅时间戳过期）
        $expired = now()->subHour()->getTimestamp();
        $sig = hash_hmac('sha256', "{$image->id}:{$expired}", (string) config('app.key'));
        $this->get("/api/v1/customer/deliveries/{$image->id}/download?expires={$expired}&signature={$sig}")
            ->assertForbidden();
    }

    public function test_downloads_are_scoped_to_own_batch(): void
    {
        $tenant = $this->tenant();
        $owner = $this->customer($tenant, '13900139001');
        $other = $this->customer($tenant, '13900139002');
        $batch = $this->batch($this->order($owner));

        $this->withToken($this->token($other))
            ->getJson("/api/v1/customer/batches/{$batch->id}/downloads")
            ->assertNotFound();
    }

    public function test_admin_can_update_label_config_with_audit_log(): void
    {
        $this->seed(\DatabaseSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $config = LabelConfig::firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/label-configs')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'explicit_text', 'implicit_enabled']]]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/label-configs/{$config->id}", [
                'explicit_text' => 'AI生成合成内容',
                'implicit_enabled' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.explicit_text', 'AI生成合成内容');

        $this->assertSame('AI生成合成内容', $config->fresh()->explicit_text);
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'target_type' => LabelConfig::class]);
    }
}
