<?php

namespace App\Contracts;

use App\Models\Order;

/**
 * 支付渠道适配器契约。微信、支付宝、沙箱各自实现。
 */
interface PaymentGateway
{
    /** 渠道标识：wechat / alipay / sandbox */
    public function channel(): string;

    /**
     * 发起支付，返回前端拉起支付所需参数。
     *
     * @return array{ pay_params: array, payment_no: string, trade_no: ?string }
     */
    public function createPayment(Order $order, array $options = []): array;

    /** 校验回调签名，成功返回规范化通知数据，失败抛异常。 */
    public function verifyCallback(array $payload, array $headers = []): array;
}
