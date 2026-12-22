<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use InvalidArgumentException;

class PaymentGatewayFactory
{
    public function __construct(
        private readonly SandboxGateway $sandbox,
        private readonly WechatPayGateway $wechat,
        private readonly AlipayGateway $alipay,
    ) {}

    public function make(string $channel): PaymentGateway
    {
        // 全局沙箱开关：非沙箱渠道也被强制走沙箱，便于未开通商户时联调。
        if (config('payment.sandbox', true)) {
            return $this->sandbox->forChannel($channel);
        }

        return match ($channel) {
            'wechat' => $this->wechat,
            'alipay' => $this->alipay,
            'sandbox' => $this->sandbox,
            default => throw new InvalidArgumentException("不支持的支付渠道：{$channel}"),
        };
    }
}
