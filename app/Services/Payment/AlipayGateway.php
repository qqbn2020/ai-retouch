<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Services\NoGenerator;
use RuntimeException;

/**
 * 支付宝电脑网站/当面付适配器骨架。
 * 生产接入步骤：
 *  1. 配置 ALIPAY_APP_ID / 应用私钥 / 支付宝公钥
 *  2. 在 buildBizContent 中补充 return_url 与业务参数
 *  3. 使用 SDK 或 Http 调用 alipay.trade.precreate
 * 沙箱模式下不会走本适配器。
 */
class AlipayGateway implements PaymentGateway
{
    public function channel(): string
    {
        return 'alipay';
    }

    public function createPayment(Order $order, array $options = []): array
    {
        $config = config('payment.channels.alipay');
        if (empty($config['app_id']) || empty($config['private_key'])) {
            throw new RuntimeException('支付宝商户参数未配置');
        }

        $paymentNo = NoGenerator::paymentNo();
        $bizContent = [
            'out_trade_no' => $paymentNo,
            'total_amount' => number_format((float) $order->amount, 2, '.', ''),
            'subject' => 'AI修图订单 '.$order->order_no,
        ];

        // 生产环境：构造公共参数 + 应用私钥 RSA2 签名，POST 到支付宝网关
        // $params = $this->buildParams('alipay.trade.precreate', $bizContent);
        // $response = Http::asForm()->post('https://openapi.alipay.com/gateway.do', $params);

        return [
            'pay_params' => [
                'mode' => 'alipay_precreate',
                'app_id' => $config['app_id'],
                'out_trade_no' => $paymentNo,
                'qr_code' => "https://openapi.alipay.com/gateway.do?out_trade_no={$paymentNo}",
                '_biz_content' => $bizContent,
            ],
            'payment_no' => $paymentNo,
            'trade_no' => null,
        ];
    }

    public function verifyCallback(array $payload, array $headers = []): array
    {
        $publicKey = config('payment.channels.alipay.public_key', '');

        if (! SignatureVerifier::verifyAlipay($payload, $publicKey)) {
            throw new RuntimeException('支付宝回调验签失败');
        }

        return [
            'payment_no' => $payload['out_trade_no'] ?? null,
            'trade_no' => $payload['trade_no'] ?? null,
            'amount' => isset($payload['total_amount']) ? (float) $payload['total_amount'] : null,
            'success' => in_array($payload['trade_status'] ?? '', ['TRADE_SUCCESS', 'TRADE_FINISHED'], true),
        ];
    }
}
