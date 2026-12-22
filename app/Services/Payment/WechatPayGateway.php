<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 微信支付 V3 适配器骨架。
 * 生产接入步骤：
 *  1. 配置 WECHAT_PAY_MCH_ID / APP_ID / API_V3_KEY / 商户私钥与平台证书公钥
 *  2. 实现 buildAuthHeaders 的私钥签名（当前预留）
 *  3. 配置回调地址与平台证书 serial_no
 * 沙箱模式下不会走本适配器。
 */
class WechatPayGateway implements PaymentGateway
{
    public function channel(): string
    {
        return 'wechat';
    }

    public function createPayment(Order $order, array $options = []): array
    {
        $config = config('payment.channels.wechat');
        if (empty($config['mch_id']) || empty($config['api_v3_key'])) {
            throw new RuntimeException('微信支付商户参数未配置');
        }

        $paymentNo = NoGenerator::paymentNo();

        // Native 下单：真实环境调用微信支付 v3 /v3/pay/transactions/native
        $response = Http::withHeaders($this->buildAuthHeaders('POST', "/v3/pay/transactions/native"))
            ->post('https://api.mch.weixin.qq.com/v3/pay/transactions/native', [
                'appid' => $config['app_id'],
                'mchid' => $config['mch_id'],
                'description' => 'AI修图订单 '.$order->order_no,
                'out_trade_no' => $paymentNo,
                'notify_url' => url($config['notify_url']),
                'amount' => ['total' => (int) round($order->amount * 100), 'currency' => 'CNY'],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('微信支付下单失败：'.$response->body());
        }

        return [
            'pay_params' => [
                'mode' => 'wechat_native',
                'code_url' => $response->json('code_url'),
            ],
            'payment_no' => $paymentNo,
            'trade_no' => null,
        ];
    }

    public function verifyCallback(array $payload, array $headers = []): array
    {
        $timestamp = $headers['Wechatpay-Timestamp'][0] ?? '';
        $nonce = $headers['Wechatpay-Nonce'][0] ?? '';
        $signature = $headers['Wechatpay-Signature'][0] ?? '';
        $serial = $headers['Wechatpay-Serial'][0] ?? '';
        $body = $payload['_raw_body'] ?? json_encode($payload, JSON_UNESCAPED_UNICODE);
        $platformPublicKey = config('payment.channels.wechat.platform_public_key', '');

        if (! SignatureVerifier::verifyWechatV3($timestamp, $nonce, $body, $signature, $serial, $platformPublicKey)) {
            throw new RuntimeException('微信支付回调验签失败');
        }

        $resource = SignatureVerifier::decryptWechatResource(
            $payload['resource'] ?? [],
            config('payment.channels.wechat.api_v3_key', ''),
        );

        if ($resource === null) {
            throw new RuntimeException('微信支付回调资源解密失败');
        }

        return [
            'payment_no' => $resource['out_trade_no'] ?? null,
            'trade_no' => $resource['transaction_id'] ?? null,
            'amount' => isset($resource['amount']['total']) ? $resource['amount']['total'] / 100 : null,
            'success' => ($resource['trade_state'] ?? '') === 'SUCCESS',
        ];
    }

    /** 构造微信支付 v3 Authorization 头（生产需补充商户私钥 RSA-SHA256 签名） */
    private function buildAuthHeaders(string $method, string $urlPath): array
    {
        $mchId = config('payment.channels.wechat.mch_id');
        $serial = config('payment.channels.wechat.serial_no', '');
        $timestamp = time();
        $nonce = bin2hex(random_bytes(8));
        $message = "{$method}\n{$urlPath}\n{$timestamp}\n{$nonce}\n\n";

        // 生产环境：openssl_sign($message, $sign, $merchantPrivateKey, OPENSSL_ALGO_SHA256)
        $signature = '';

        return [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'ai-retouch/1.0',
            'Authorization' => "WECHATPAY2-SHA256-RSA2048 mchid=\"{$mchId}\",nonce_str=\"{$nonce}\",signature=\"{$signature}\",timestamp=\"{$timestamp}\",serial_no=\"{$serial}\"",
        ];
    }
}
