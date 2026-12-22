<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Services\NoGenerator;

/**
 * 沙箱支付：不产生真实扣款，回调也由沙箱端点模拟。
 * 用于未开通商户号时跑通全链路；可指定 forChannel 保留原渠道标识。
 */
class SandboxGateway implements PaymentGateway
{
    private string $channel = 'sandbox';

    public function forChannel(string $channel): self
    {
        $clone = clone $this;
        $clone->channel = $channel;

        return $clone;
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function createPayment(Order $order, array $options = []): array
    {
        $paymentNo = NoGenerator::paymentNo();
        $tradeNo = 'SANDBOX_'.strtoupper(bin2hex(random_bytes(8)));

        return [
            'pay_params' => [
                'mode' => 'sandbox',
                'channel' => $this->channel,
                'qr_code' => "sandbox://pay/{$paymentNo}",
                'checkout_url' => url('/pay/sandbox/checkout?payment_no='.$paymentNo),
            ],
            'payment_no' => $paymentNo,
            'trade_no' => $tradeNo,
        ];
    }

    public function verifyCallback(array $payload, array $headers = []): array
    {
        // 沙箱回调无签名校验，但强制要求携带 sandbox 标记，防止误用。
        if (($payload['sandbox'] ?? false) !== true) {
            throw new \RuntimeException('沙箱回调缺少 sandbox 标记');
        }

        return [
            'payment_no' => $payload['payment_no'] ?? null,
            'trade_no' => $payload['trade_no'] ?? null,
            'amount' => $payload['amount'] ?? null,
            'success' => (bool) ($payload['success'] ?? false),
        ];
    }
}
