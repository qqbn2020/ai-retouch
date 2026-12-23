<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BillingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Billing\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 计费后台：套餐、订阅、退款、发票与对账单。
 */
class BillingController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    /** 客户可见套餐（供下单页选择） */
    public function availablePlans(Request $request): JsonResponse
    {
        $tenantId = $request->user()?->tenant_id;

        return response()->json(['data' => BillingPlan::visibleTo($tenantId)->get()]);
    }

    public function plans(Request $request): JsonResponse
    {
        $query = BillingPlan::query()->orderBy('sort_order');
        $this->scopeTenant($query, $request);

        return response()->json(['data' => $query->get()]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:100',
            'type' => 'sometimes|in:package,recharge,per_use',
            'quota' => 'sometimes|integer|min:0',
            'price' => 'required|numeric|min:0',
            'currency' => 'sometimes|string|size:3',
            'validity_days' => 'sometimes|integer|min:1|max:3650',
            'capabilities' => 'sometimes|array|nullable',
            'capabilities.*' => 'string|max:50',
            'description' => 'sometimes|string|max:500|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
            'tenant_id' => 'sometimes|integer|nullable|exists:tenants,id',
        ]);

        $tenantId = $data['tenant_id'] ?? $request->user()?->tenant_id;
        if ($request->user()?->tenant_id !== null) {
            $tenantId = $request->user()->tenant_id; // 租户级账号只能建本租户套餐
        }
        unset($data['tenant_id']);

        if (BillingPlan::where('tenant_id', $tenantId)->where('code', $data['code'])->exists()) {
            return response()->json(['message' => '套餐编码已存在'], 422);
        }

        $plan = BillingPlan::create(array_merge($data, ['tenant_id' => $tenantId]));
        AuditLog::record('billing_plan', 'create', after: $plan->toArray(), targetType: BillingPlan::class, targetId: $plan->id);

        return response()->json($plan, 201);
    }

    public function updatePlan(Request $request, BillingPlan $billingPlan): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'quota' => 'sometimes|integer|min:0',
            'price' => 'sometimes|numeric|min:0',
            'validity_days' => 'sometimes|integer|min:1|max:3650',
            'capabilities' => 'sometimes|array|nullable',
            'description' => 'sometimes|string|max:500|nullable',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
        ]);

        $before = $billingPlan->toArray();
        $billingPlan->update($data);
        AuditLog::record('billing_plan', 'update', before: $before, after: $billingPlan->toArray(),
            targetType: BillingPlan::class, targetId: $billingPlan->id);

        return response()->json(['data' => $billingPlan->refresh(), 'message' => '套餐已更新']);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $query = Subscription::with('plan')->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    /** 线下开通套餐（不经过在线支付） */
    public function openSubscription(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => 'sometimes|integer|exists:tenants,id',
            'billing_plan_id' => 'required|integer|exists:billing_plans,id',
        ]);

        $tenantId = $request->user()?->tenant_id ?? $data['tenant_id'] ?? null;
        if ($tenantId === null) {
            return response()->json(['message' => '未指定租户'], 422);
        }
        if ($request->user()?->tenant_id !== null && (int) $tenantId !== (int) $request->user()->tenant_id) {
            abort(404);
        }

        $plan = BillingPlan::findOrFail($data['billing_plan_id']);
        $subscription = $this->billing->purchasePlan(Tenant::findOrFail($tenantId), $plan);

        return response()->json($subscription, 201);
    }

    public function refunds(Request $request): JsonResponse
    {
        $query = Refund::query()->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function storeRefund(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => 'required|integer|exists:orders,id',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'sometimes|string|max:500|nullable',
        ]);

        $order = Order::findOrFail($data['order_id']);
        $this->assertTenant($order->tenant_id, $request);

        try {
            $refund = $this->billing->requestRefund($order, (float) $data['amount'], $data['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($refund, 201);
    }

    public function approveRefund(Request $request, Refund $refund): JsonResponse
    {
        $this->assertTenant($refund->tenant_id, $request);
        $data = $request->validate(['trade_no' => 'sometimes|string|max:100|nullable']);

        try {
            $result = $this->billing->approveRefund($refund, $request->user()?->id, $data['trade_no'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $result, 'message' => '退款已入账']);
    }

    public function rejectRefund(Request $request, Refund $refund): JsonResponse
    {
        $this->assertTenant($refund->tenant_id, $request);

        return response()->json(['data' => $this->billing->rejectRefund($refund, $request->user()?->id), 'message' => '退款已驳回']);
    }

    public function invoices(Request $request): JsonResponse
    {
        $query = Invoice::query()->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('id');
        $this->scopeTenant($query, $request);

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => 'sometimes|integer|nullable|exists:orders,id',
            'amount' => 'required|numeric|min:0.01',
            'title' => 'required|string|max:200',
            'tax_no' => 'sometimes|string|max:50|nullable',
            'type' => 'sometimes|in:personal,company,vat',
            'email' => 'sometimes|email|max:150|nullable',
            'address' => 'sometimes|string|max:300|nullable',
            'remark' => 'sometimes|string|max:500|nullable',
        ]);

        $tenantId = $request->user()?->tenant_id;
        if ($tenantId === null && ! empty($data['order_id'])) {
            $tenantId = Order::find($data['order_id'])?->tenant_id;
        }
        if ($tenantId === null) {
            return response()->json(['message' => '未指定租户'], 422);
        }

        $invoice = Invoice::create(array_merge($data, ['tenant_id' => $tenantId, 'status' => 'pending']));
        AuditLog::record('invoice', 'create', after: $invoice->toArray(), targetType: Invoice::class, targetId: $invoice->id);

        return response()->json($invoice, 201);
    }

    public function issueInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        $this->assertTenant($invoice->tenant_id, $request);
        $data = $request->validate(['file_path' => 'sometimes|string|max:500|nullable']);

        return response()->json(['data' => $this->billing->issueInvoice($invoice, $data['file_path'] ?? null), 'message' => '发票已开具']);
    }

    public function statement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => 'sometimes|date',
            'to' => 'sometimes|date',
            'tenant_id' => 'sometimes|integer|nullable',
        ]);

        $tenantId = $request->user()?->tenant_id ?? ($data['tenant_id'] ?? null);
        $from = ($data['from'] ?? null) ? \Carbon\Carbon::parse($data['from'])->startOfDay() : now()->subMonth()->startOfDay();
        $to = ($data['to'] ?? null) ? \Carbon\Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();

        return response()->json(['data' => $this->billing->statement($tenantId, $from, $to)]);
    }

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
}
