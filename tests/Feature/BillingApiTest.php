<?php

namespace Tests\Feature;

use App\Models\BillingPlan;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        config(['payment.sandbox' => true, 'payment.unit_price' => 5.00]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active', 'tenant_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function tenant(): Tenant
    {
        return Tenant::create(['name' => '计费测试', 'code' => 'BILL'.rand(1000, 9999), 'quota' => 100]);
    }

    private function customer(Tenant $tenant): Customer
    {
        return Customer::create([
            'tenant_id' => $tenant->id, 'name' => '计费客户',
            'phone' => '139'.rand(10000000, 99999999), 'status' => 'active',
        ]);
    }

    private function plan(Tenant $tenant, array $overrides = []): BillingPlan
    {
        return BillingPlan::create(array_merge([
            'tenant_id' => null,
            'code' => 'PLAN'.rand(10000, 99999),
            'name' => '婚纱精修套餐',
            'type' => 'package',
            'quota' => 500,
            'price' => 299.00,
            'validity_days' => 365,
            'capabilities' => ['cutout', 'skin_retouch'],
            'status' => 'active',
        ], $overrides));
    }

    public function test_plan_crud_and_customer_visible_plans(): void
    {
        $admin = $this->admin();

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/billing/plans', [
                'code' => 'WEDDING_500', 'name' => '婚纱精修 500 张',
                'quota' => 500, 'price' => 299.00, 'capabilities' => ['cutout'],
            ])->assertCreated()->json();

        $this->assertSame('500', (string) $created['quota']);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/billing/plans/{$created['id']}", ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status', 'inactive');

        // 停用的套餐不再对客户展示
        $customer = $this->customer($this->tenant());
        $token = $customer->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/customer/plans')->assertOk()->assertJsonPath('data', []);
    }

    public function test_plan_order_payment_activates_subscription_idempotently(): void
    {
        $tenant = $this->tenant();
        $plan = $this->plan($tenant);
        $customer = $this->customer($tenant);
        $token = $customer->createToken('test')->plainTextToken;
        $quotaBefore = (int) $tenant->quota;

        $order = $this->withToken($token)->postJson('/api/v1/customer/orders', [
            'quantity' => 1, 'plan_id' => $plan->id,
        ])->assertCreated();
        $this->assertSame('299.00', $order->json('amount'));

        $paymentNo = $this->withToken($token)
            ->postJson("/api/v1/customer/orders/{$order->json('id')}/pay", ['channel' => 'sandbox'])
            ->assertOk()->json('payment_no');

        $notify = ['payment_no' => $paymentNo, 'amount' => 299.00, 'success' => true];
        $first = $this->postJson('/api/v1/pay/sandbox/notify', $notify);
        $this->assertSame(200, $first->status(), json_encode($first->json()));
        $this->postJson('/api/v1/pay/sandbox/notify', $notify)->assertOk(); // 重复回调

        $this->assertSame(1, Subscription::where('order_id', $order->json('id'))->count());
        $this->assertSame($quotaBefore + 500, (int) $tenant->fresh()->quota);

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/billing/subscriptions')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_refund_flow_reclaims_quota_and_blocks_over_refund(): void
    {
        $admin = $this->admin();
        $tenant = $this->tenant();
        $plan = $this->plan($tenant);
        $order = Order::create([
            'order_no' => 'O'.rand(100000, 999999), 'tenant_id' => $tenant->id, 'store_id' => 0,
            'type' => 'package', 'quantity' => 1, 'amount' => 299.00, 'paid_amount' => 299.00,
            'status' => 'paid', 'snapshot' => ['plan_id' => $plan->id],
        ]);
        app(\App\Services\Billing\BillingService::class)->activateFromOrder($order);
        $this->assertSame(600, (int) $tenant->fresh()->quota);

        $refund = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/billing/refunds', ['order_id' => $order->id, 'amount' => 299.00, 'reason' => '客户取消'])
            ->assertCreated()->json();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/billing/refunds', ['order_id' => $order->id, 'amount' => 1.00])
            ->assertStatus(422); // 可退余额已为 0

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/billing/refunds/{$refund['id']}/approve", ['trade_no' => 'RF_TRADE_1'])
            ->assertOk()->assertJsonPath('data.status', 'succeeded');

        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame(100, (int) $tenant->fresh()->quota); // 未使用的 500 张已回收
        $this->assertSame('cancelled', Subscription::where('order_id', $order->id)->firstOrFail()->status);
        $this->assertSame(1, Refund::where('status', 'succeeded')->count());
    }

    public function test_invoice_issue_and_statement(): void
    {
        $admin = $this->admin();
        $tenant = $this->tenant();
        $order = Order::create([
            'order_no' => 'O'.rand(100000, 999999), 'tenant_id' => $tenant->id, 'store_id' => 0,
            'type' => 'package', 'quantity' => 1, 'amount' => 299.00, 'paid_amount' => 299.00,
            'status' => 'paid', 'paid_at' => now(),
        ]);
        \App\Models\Payment::create([
            'payment_no' => 'P'.rand(100000, 999999), 'order_id' => $order->id,
            'tenant_id' => $tenant->id, 'channel' => 'sandbox', 'amount' => 299.00,
            'status' => 'succeeded', 'paid_at' => now(),
        ]);

        $invoice = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/billing/invoices', [
                'order_id' => $order->id, 'amount' => 299.00,
                'title' => '光影摄影有限公司', 'tax_no' => '91110000XXXX', 'type' => 'company',
            ])->assertCreated()->json();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/billing/invoices/{$invoice['id']}/issue")
            ->assertOk()->assertJsonPath('data.status', 'issued');
        $this->assertNotNull(Invoice::findOrFail($invoice['id'])->invoice_no);

        $statement = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/billing/statement?tenant_id='.$tenant->id)
            ->assertOk()->json('data');
        $this->assertEquals(299.0, $statement['payments']['amount']);
        $this->assertEquals(299.0, $statement['net_income']);
    }

    public function test_offline_subscription_and_usage_sync_command(): void
    {
        $admin = $this->admin();
        $tenant = $this->tenant();
        $plan = $this->plan($tenant);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/billing/subscriptions', ['tenant_id' => $tenant->id, 'billing_plan_id' => $plan->id])
            ->assertCreated();
        $this->assertSame(600, (int) $tenant->fresh()->quota);

        $tenant->update(['used_quota' => 120]);
        $this->artisan('billing:sync-usage')->assertExitCode(0);
        $this->assertSame(120, (int) Subscription::firstOrFail()->quota_used);
    }
}
