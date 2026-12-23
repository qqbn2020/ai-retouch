<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Services\NoGenerator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 微信支付 V3 Native 适配器（商户私钥 RSA-SHA256 签名 + 回调验签解密）。
 * 生产接入步骤：配置 WECHAT_PAY_MCH_ID / APP_ID / API_V3_KEY /
 * WECHAT_PAY_MERCHANT_PRIVATE_KEY / WECHAT_PAY_PLATFORM_PUBLIC_KEY / WECHAT_PAY_SERIAL_NO。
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

        // 小程序传 openid 走 JSAPI，其余走 Native 扫码
        $openid = $options['openid'] ?? null;
        $jsapi = is_string($openid) && $openid !== '';
        $path = $jsapi ? '/v3/pay/transactions/jsapi' : '/v3/pay/transactions/native';

        $payload = [
            'appid' => $config['app_id'],
            'mchid' => $config['mch_id'],
            'description' => 'AI修图订单 '.$order->order_no,
            'out_trade_no' => $paymentNo,
            'notify_url' => url($config['notify_url']),
            'amount' => ['total' => (int) round($order->amount * 100), 'currency' => 'CNY'],
        ];
        if ($jsapi) {
            $payload['payer'] = ['openid' => $openid];
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response = Http::withHeaders($this->buildAuthHeaders('POST', $path, $body))
            ->withBody($body, 'application/json')
            ->post('https://api.mch.weixin.qq.com'.$path);

        if (! $response->successful()) {
            throw new RuntimeException('微信支付下单失败：'.$response->body());
        }

        if ($jsapi) {
            $timestamp = (string) time();
            $nonce = bin2hex(random_bytes(8));
            $package = 'prepay_id='.$response->json('prepay_id');
            $paySign = SignatureVerifier::signWechatJsapi(
                (string) $config['app_id'],
                $timestamp,
                $nonce,
                $package,
                (string) config('payment.channels.wechat.merchant_private_key', ''),
            );

            return [
                'pay_params' => [
                    'mode' => 'wechat_jsapi',
                    'appId' => $config['app_id'],
                    'timeStamp' => $timestamp,
                    'nonceStr' => $nonce,
                    'package' => $package,
                    'signType' => 'RSA',
                    'paySign' => $paySign,
                ],
                'payment_no' => $paymentNo,
                'trade_no' => null,
            ];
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

    /** 构造微信支付 v3 Authorization 头（商户私钥 RSA-SHA256 签名） */
    private function buildAuthHeaders(string $method, string $urlPath, string $body = ''): array
    {
        $mchId = config('payment.channels.wechat.mch_id');
        $serial = config('payment.channels.wechat.serial_no', '');
        $privateKey = (string) config('payment.channels.wechat.merchant_private_key', '');
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(8));

        $signature = SignatureVerifier::signWechatV3($method, $urlPath, $timestamp, $nonce, $body, $privateKey);

        return [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'ai-retouch/1.0',
            'Authorization' => "WECHATPAY2-SHA256-RSA2048 mchid=\"{$mchId}\",nonce_str=\"{$nonce}\",signature=\"{$signature}\",timestamp=\"{$timestamp}\",serial_no=\"{$serial}\"",
        ];
    }
}
