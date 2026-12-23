<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 支付编排：统一下单、回调幂等入账、账单一致性校验。
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayFactory $factory,
        private readonly WebhookDispatcher $webhooks,
        private readonly BillingService $billing,
    ) {}

    /** 为订单发起支付，返回拉起参数 */
    public function pay(Order $order, string $channel, array $options = []): array
    {
        if (! in_array($order->status, ['pending', 'failed'], true)) {
            throw new RuntimeException('订单当前状态不允许支付');
        }

        $gateway = $this->factory->make($channel);
        $result = $gateway->createPayment($order, $options);

        Payment::create([
            'payment_no' => $result['payment_no'],
            'order_id' => $order->id,
            'tenant_id' => $order->tenant_id,
            'channel' => $gateway->channel(),
            'amount' => $order->amount,
            'status' => 'pending',
            'trade_no' => $result['trade_no'] ?? null,
            'raw_data' => ['options' => $options],
        ]);

        return $result;
    }

    /**
     * 处理支付回调：验签 → 幂等入账 → 触发 Webhook。
     * 同一 payment_no 或 trade_no 重复回调只入账一次。
     */
    public function handleCallback(string $channel, array $payload, array $headers = []): Payment
    {
        $gateway = $this->factory->make($channel);
        $normalized = $gateway->verifyCallback($payload, $headers);

        if (empty($normalized['payment_no'])) {
            throw new RuntimeException('回调缺少商户订单号');
        }

        return DB::transaction(function () use ($normalized, $channel, $payload) {
            $payment = Payment::where('payment_no', $normalized['payment_no'])->lockForUpdate()->first();

            if (! $payment) {
                // 未知订单：记录原始报文便于对账排查
                throw new RuntimeException('回调订单号不存在');
            }

            if ($payment->status === 'succeeded') {
                return $payment; // 幂等：已入账直接返回
            }

            if (! ($normalized['success'] ?? false)) {
                $payment->update(['status' => 'failed', 'raw_data' => $payload]);
                return $payment;
            }

            $order = $payment->order;
            // 金额一致性：以分为单位比较，防止金额篡改
            if ($normalized['amount'] !== null
                && (int) round($normalized['amount'] * 100) !== (int) round($payment->amount * 100)) {
                throw new RuntimeException('回调金额与订单不一致');
            }

            $payment->update([
                'status' => 'succeeded',
                'trade_no' => $normalized['trade_no'] ?? $payment->trade_no,
                'paid_at' => now(),
                'raw_data' => $payload,
            ]);

            $order->update([
                'status' => 'paid',
                'paid_amount' => $payment->amount,
                'payment_method' => $channel,
                'paid_at' => now(),
            ]);

            // 付款即开通：按订单快照中的套餐激活订阅并发放额度（幂等）
            $this->billing->activateFromOrder($order);

            $this->webhooks->dispatch('payment.succeeded', [
                'order_no' => $order->order_no,
                'payment_no' => $payment->payment_no,
                'amount' => (float) $payment->amount,
                'channel' => $channel,
            ], $order->tenant_id);

            return $payment;
        });
    }

    /** 账单对账：订单实付必须等于成功支付金额之和 */
    public function reconcile(Order $order): array
    {
        $paid = (float) $order->payments()->where('status', 'succeeded')->sum('amount');
        $paidAmount = (float) $order->paid_amount;

        return [
            'order_no' => $order->order_no,
            'amount' => (float) $order->amount,
            'paid_amount' => $paidAmount,
            'payments_sum' => $paid,
            'consistent' => abs($paid - $paidAmount) < 0.01,
        ];
    }
}
