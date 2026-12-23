<?php

namespace App\Services\Billing;

use App\Models\AuditLog;
use App\Models\BillingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 计费服务：套餐订阅、额度发放、退款、发票与对账单。
 * 支付回调成功后由 PaymentService 调用 activateFromOrder()，保证「付款即开通」。
 */
class BillingService
{
    /** 支付成功回调入口：按订单快照中的 plan_id 幂等激活订阅并发放额度。 */
    public function activateFromOrder(Order $order): ?Subscription
    {
        $planId = $order->snapshot['plan_id'] ?? null;
        if (! $planId) {
            return null;
        }

        $plan = BillingPlan::find($planId);
        if (! $plan) {
            return null;
        }

        return DB::transaction(function () use ($order, $plan) {
            $existing = Subscription::where('order_id', $order->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing; // 回调重复到达时幂等
            }

            $subscription = Subscription::create([
                'tenant_id' => $order->tenant_id,
                'billing_plan_id' => $plan->id,
                'order_id' => $order->id,
                'status' => 'active',
                'quota_total' => $plan->quota,
                'quota_used' => 0,
                'amount' => (float) $order->paid_amount,
                'started_at' => now(),
                'expired_at' => now()->addDays(max(1, (int) $plan->validity_days)),
                'snapshot' => [
                    'plan_code' => $plan->code,
                    'plan_name' => $plan->name,
                    'quota' => $plan->quota,
                    'capabilities' => $plan->capabilities,
                    'price' => $plan->price,
                ],
            ]);

            if ($plan->quota > 0) {
                Tenant::whereKey($order->tenant_id)->increment('quota', $plan->quota);
            }
            AuditLog::record('subscription', 'activate', after: $subscription->toArray(),
                targetType: Subscription::class, targetId: $subscription->id);

            return $subscription;
        });
    }

    /** 线下/开放平台直接开通套餐（不走在线支付）。 */
    public function purchasePlan(Tenant $tenant, BillingPlan $plan, ?Order $order = null): Subscription
    {
        return DB::transaction(function () use ($tenant, $plan, $order) {
            $subscription = Subscription::create([
                'tenant_id' => $tenant->id,
                'billing_plan_id' => $plan->id,
                'order_id' => $order?->id,
                'status' => 'active',
                'quota_total' => $plan->quota,
                'quota_used' => 0,
                'amount' => (float) ($order?->paid_amount ?: $plan->price),
                'started_at' => now(),
                'expired_at' => now()->addDays(max(1, (int) $plan->validity_days)),
                'snapshot' => ['plan_code' => $plan->code, 'quota' => $plan->quota],
            ]);

            $tenant->increment('quota', $plan->quota);
            AuditLog::record('subscription', 'purchase', after: $subscription->toArray(),
                targetType: Subscription::class, targetId: $subscription->id);

            return $subscription;
        });
    }

    /** 申请退款：累计退款（含待审）不得超过实付金额。 */
    public function requestRefund(Order $order, float $amount, ?string $reason = null): Refund
    {
        $paid = (float) $order->paid_amount;
        $already = (float) Refund::where('order_id', $order->id)
            ->whereIn('status', ['pending', 'approved', 'succeeded'])->sum('amount');

        if ($amount <= 0 || $amount > $paid - $already + 0.001) {
            throw new RuntimeException('退款金额超出可退余额');
        }

        $payment = Payment::where('order_id', $order->id)->where('status', 'succeeded')->latest()->first();

        $refund = Refund::create([
            'refund_no' => NoGenerator::generate('RF'),
            'tenant_id' => $order->tenant_id,
            'order_id' => $order->id,
            'payment_id' => $payment?->id,
            'amount' => round($amount, 2),
            'reason' => $reason,
            'status' => 'pending',
            'channel' => $order->payment_method,
        ]);

        AuditLog::record('refund', 'request', after: $refund->toArray(), targetType: Refund::class, targetId: $refund->id);

        return $refund;
    }

    /** 审批通过：入账、回收未使用额度、必要时把订单置为已退款。 */
    public function approveRefund(Refund $refund, ?int $operatorId = null, ?string $tradeNo = null): Refund
    {
        return DB::transaction(function () use ($refund, $operatorId, $tradeNo) {
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new RuntimeException('退款单已处理');
            }

            $locked->update([
                'status' => 'succeeded',
                'handled_by' => $operatorId,
                'handled_at' => now(),
                'trade_no' => $tradeNo,
            ]);

            if ($locked->payment_id) {
                Payment::whereKey($locked->payment_id)->update(['status' => 'refunded']);
            }

            $order = Order::findOrFail($locked->order_id);
            $totalRefunded = (float) Refund::where('order_id', $order->id)->where('status', 'succeeded')->sum('amount');
            if ($totalRefunded >= (float) $order->paid_amount - 0.001) {
                $order->update(['status' => 'refunded']);
                $this->reclaimQuota($order);
            }

            AuditLog::record('refund', 'approve', after: $locked->toArray(), targetType: Refund::class, targetId: $locked->id);

            return $locked->refresh();
        });
    }

    public function rejectRefund(Refund $refund, ?int $operatorId = null): Refund
    {
        $refund->update(['status' => 'rejected', 'handled_by' => $operatorId, 'handled_at' => now()]);
        AuditLog::record('refund', 'reject', after: $refund->toArray(), targetType: Refund::class, targetId: $refund->id);

        return $refund;
    }

    /** 退款回收订阅发放但尚未消耗的额度，保证 tenant.quota 不低于已用量。 */
    private function reclaimQuota(Order $order): void
    {
        $subscription = Subscription::where('order_id', $order->id)->where('status', 'active')->first();
        if (! $subscription) {
            return;
        }

        $tenant = Tenant::find($order->tenant_id);
        if ($tenant) {
            $unused = max(0, (int) $subscription->quota_total - (int) $subscription->quota_used);
            $reclaim = min(max(0, (int) $tenant->quota - (int) $tenant->used_quota), $unused);
            if ($reclaim > 0) {
                $tenant->decrement('quota', $reclaim);
            }
        }
        $subscription->update(['status' => 'cancelled']);
    }

    /** 开具发票：生成票号并标记已开具。 */
    public function issueInvoice(Invoice $invoice, ?string $filePath = null): Invoice
    {
        if ($invoice->status === 'issued') {
            return $invoice;
        }

        $invoice->update([
            'invoice_no' => $invoice->invoice_no ?: NoGenerator::generate('INV'),
            'status' => 'issued',
            'issued_at' => now(),
            'file_path' => $filePath ?: $invoice->file_path,
        ]);
        AuditLog::record('invoice', 'issue', after: $invoice->toArray(), targetType: Invoice::class, targetId: $invoice->id);

        return $invoice->refresh();
    }

    /** 把租户已用额度分摊到有效订阅，供定时任务调用。 */
    public function syncSubscriptionUsage(?int $tenantId = null): int
    {
        $tenants = Tenant::when($tenantId, fn ($q) => $q->whereKey($tenantId))->get();
        $updated = 0;

        foreach ($tenants as $tenant) {
            $remaining = (int) $tenant->used_quota;
            $subscriptions = Subscription::where('tenant_id', $tenant->id)
                ->where('status', 'active')->orderBy('id')->get();

            foreach ($subscriptions as $subscription) {
                $used = min($remaining, (int) $subscription->quota_total);
                if ((int) $subscription->quota_used !== $used) {
                    $subscription->update(['quota_used' => $used]);
                    $updated++;
                }
                $remaining = max(0, $remaining - $used);
            }
        }

        return $updated;
    }

    /** 对账单：按时间窗口汇总订单、支付、退款与发票。 */
    public function statement(?int $tenantId, $from, $to): array
    {
        $orders = Order::query()->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereBetween('created_at', [$from, $to]);
        $payments = Payment::query()->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('status', 'succeeded')->whereBetween('paid_at', [$from, $to]);
        $refunds = Refund::query()->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('status', 'succeeded')->whereBetween('created_at', [$from, $to]);
        $invoices = Invoice::query()->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('status', 'issued')->whereBetween('issued_at', [$from, $to]);

        return [
            'period' => ['from' => (string) $from, 'to' => (string) $to],
            'tenant_id' => $tenantId,
            'orders' => ['count' => (clone $orders)->count(), 'amount' => (float) (clone $orders)->sum('amount')],
            'payments' => ['count' => (clone $payments)->count(), 'amount' => (float) (clone $payments)->sum('amount')],
            'refunds' => ['count' => (clone $refunds)->count(), 'amount' => (float) (clone $refunds)->sum('amount')],
            'invoices' => ['count' => (clone $invoices)->count(), 'amount' => (float) (clone $invoices)->sum('amount')],
            'net_income' => round((float) (clone $payments)->sum('amount') - (float) (clone $refunds)->sum('amount'), 2),
        ];
    }
}
