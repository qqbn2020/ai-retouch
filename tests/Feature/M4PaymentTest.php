<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class M4PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'payment.sandbox' => true,
            'payment.unit_price' => 5.00,
        ]);
    }

    private function tenant(): Tenant
    {
        return Tenant::firstOrCreate(['code' => 'PAYTEST'], ['name' => '支付测试影楼', 'quota' => 10000]);
    }

    private function customer(Tenant $tenant): Customer
    {
        return Customer::create([
            'tenant_id' => $tenant->id,
            'name' => '测试客户',
            'phone' => '13800138000',
            'status' => 'active',
        ]);
    }

    public function test_customer_login_with_sandbox_code_and_token_isolated(): void
    {
        $tenant = $this->tenant();

        $this->postJson('/api/v1/customer/auth/send-code', [
            'phone' => '13800138000', 'tenant_id' => $tenant->id,
        ])->assertOk()->assertJsonPath('sandbox_code', '123456');

        $login = $this->postJson('/api/v1/customer/auth/login', [
            'phone' => '13800138000', 'code' => '123456', 'tenant_id' => $tenant->id,
        ]);
        $login->assertOk()->assertJsonPath('customer.phone', '13800138000');
        $token = $login->json('token');
        $this->assertNotEmpty($token);

        // 客户 token 能访问客户接口
        $this->withToken($token)->getJson('/api/v1/customer/auth/me')->assertOk();
        // 客户 token 不能访问员工接口
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_order_pay_and_sandbox_callback_marks_order_paid(): void
    {
        $tenant = $this->tenant();
        $customer = $this->customer($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $orderResp = $this->withToken($token)->postJson('/api/v1/customer/orders', [
            'quantity' => 3,
        ]);
        $orderResp->assertCreated()->assertJsonPath('amount', '15.00');
        $orderId = $orderResp->json('id');

        $payResp = $this->withToken($token)->postJson("/api/v1/customer/orders/{$orderId}/pay", [
            'channel' => 'sandbox',
        ]);
        $payResp->assertOk();
        $paymentNo = $payResp->json('payment_no');
        $this->assertNotEmpty($paymentNo);

        // 沙箱回调：支付成功
        $this->postJson('/api/v1/pay/sandbox/notify', [
            'payment_no' => $paymentNo,
            'trade_no' => 'TRADE_001',
            'amount' => 15.00,
            'success' => true,
        ])->assertOk()->assertJsonPath('status', 'succeeded');

        $order = Order::findOrFail($orderId);
        $this->assertSame('paid', $order->status);
        $this->assertEquals(15.00, $order->paid_amount);

        // 账单一致性
        $reconcile = app(PaymentService::class)->reconcile($order);
        $this->assertTrue($reconcile['consistent']);
    }

    public function test_payment_callback_is_idempotent(): void
    {
        $tenant = $this->tenant();
        $customer = $this->customer($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $order = Order::create([
            'order_no' => 'OTEST001', 'tenant_id' => $tenant->id, 'store_id' => 0,
            'customer_id' => $customer->id, 'type' => 'per_use', 'quantity' => 1,
            'amount' => 5.00, 'status' => 'pending',
        ]);
        $this->withToken($token)->postJson("/api/v1/customer/orders/{$order->id}/pay", ['channel' => 'sandbox']);
        $paymentNo = $order->payments()->first()->payment_no;

        $payload = ['payment_no' => $paymentNo, 'amount' => 5.00, 'success' => true];

        // 重复回调 3 次
        $this->postJson('/api/v1/pay/sandbox/notify', $payload)->assertOk();
        $this->postJson('/api/v1/pay/sandbox/notify', $payload)->assertOk();
        $this->postJson('/api/v1/pay/sandbox/notify', $payload)->assertOk();

        // 只有一条成功支付，订单只入账一次
        $this->assertSame(1, $order->payments()->where('status', 'succeeded')->count());
        $this->assertEquals(5.00, $order->fresh()->paid_amount);
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_payment_amount_mismatch_is_rejected(): void
    {
        $tenant = $this->tenant();
        $customer = $this->customer($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $orderResp = $this->withToken($token)->postJson('/api/v1/customer/orders', ['quantity' => 2]);
        $orderId = $orderResp->json('id');
        $this->withToken($token)->postJson("/api/v1/customer/orders/{$orderId}/pay", ['channel' => 'sandbox']);
        $paymentNo = Order::find($orderId)->payments()->first()->payment_no;

        $this->postJson('/api/v1/pay/sandbox/notify', [
            'payment_no' => $paymentNo, 'amount' => 0.01, 'success' => true,
        ])->assertStatus(400)->assertJsonPath('message', '回调金额与订单不一致');

        $this->assertSame('pending', Order::find($orderId)->status);
    }
}
