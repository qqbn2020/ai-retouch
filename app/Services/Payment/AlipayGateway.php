<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 支付宝当面付适配器（alipay.trade.precreate，RSA2 签名）。
 * 生产接入步骤：配置 ALIPAY_APP_ID / ALIPAY_PRIVATE_KEY / ALIPAY_PUBLIC_KEY 与回调地址。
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

        $params = [
            'app_id' => $config['app_id'],
            'method' => 'alipay.trade.precreate',
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'notify_url' => url($config['notify_url']),
            'biz_content' => json_encode($bizContent, JSON_UNESCAPED_UNICODE),
        ];
        if (! empty($config['return_url'])) {
            $params['return_url'] = $config['return_url'];
        }
        $params['sign'] = SignatureVerifier::signAlipay($params, (string) $config['private_key']);

        $response = Http::asForm()->timeout(15)->post($config['gateway_url'], $params);
        if (! $response->successful()) {
            throw new RuntimeException('支付宝下单请求失败：HTTP '.$response->status());
        }

        $result = $response->json('alipay_trade_precreate_response');
        if (($result['code'] ?? '') !== '10000') {
            throw new RuntimeException('支付宝下单失败：'.($result['msg'] ?? $response->body()));
        }

        return [
            'pay_params' => [
                'mode' => 'alipay_precreate',
                'app_id' => $config['app_id'],
                'out_trade_no' => $paymentNo,
                'qr_code' => $result['qr_code'] ?? null,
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
