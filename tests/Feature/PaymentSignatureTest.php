<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Tenant;
use App\Services\Payment\AlipayGateway;
use App\Services\Payment\SignatureVerifier;
use App\Services\Payment\WechatPayGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentSignatureTest extends TestCase
{
    use RefreshDatabase;

    /** 仅用于单元测试的公开测试密钥，绝不可用于生产 */
    private const TEST_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQC/2X2rFclVES5B
vqGZDESDxzmrRiNvRbFOmS58Uq41vGHXGQ6H6mojtbMQFD/udVH+wY22JqR86vP0
c5SgfUsIYpcw0s7E94J7xEAxKkoIPZW43nD/DwcrciyzmC5Bxds1OB2U/itAVlXS
Ephg8U3bK12fDrllkmn0XxXIZAi+Ewk2THFq9GsgfYKvQdSl6tQ9EHjnomEVgW95
gUp3XNm5MIyyd6sOqVkFDWXXgAAEG/Q4zwNxplEyZ0jITQcCZe648H+iWdEt3ht5
8deuQAdEqdqipnTOy3UgRBfHBZcYe6IPvEdbd1f2zOe+Szcil28L2huV/uXBz+x9
bhwszESTAgMBAAECggEACMmzofSbhlQFJGnRCSuwr8CeeaP614v/tTP7FyLKbBe2
+51gNwWb2wrlquTikM+688p17VQT0M0KY7YvprJWj4nEly3w3sDfrz+sGRRw07PO
eetmjahokarnNUrRQ54GjoeFg1+pJ4dM4xSK+lXTVSjFXxXTlD2CsPjyDH3YkKxG
P+kTwfNNfSs5RWLR7WlP9MouMjYVgya3Sr2h4U96D4MaRMr8agkfnrT3qOjJlIni
xT06eXwJdy/750j7Q7rnH+Kt5G4IXhm8lFZ3nLvyqJIQ5qoRfF8Z73CapvKto6yA
oxqQjbU4699AYvzot4yNv9CtXRyaTEizsNEOJGJXoQKBgQDf2lLGNKEoknRs4hrL
78NGxPP5TjH2lFYY8LcqfoG5Lkopct6pUgQyDxoonAliUWHD7/7BfXOtrMx1hM4i
Fu87mDtiFT1/lC2KLGLGqNYccRqmeh8pH1myB5HZwjZf0KSjDLCcLQOb8Y6rvr62
YjcQZHgaUu4lyNyq/VQBOoOKWwKBgQDbZpthncKtyty0MW4K6LP4vQDI51uh1DWI
jXx4aJ98ujboSeT4cJ4wWwm4jXYQBq9VByaU89AmD6EK7R7TdnM3PTTg6QuJXBx4
Oa95zwt7lOeYYZTBq6Rj4btxvApZBSQ66Nk211GR+JuBOOopY6hnJmiOU8hQskGK
tWvjkIQUKQKBgQDbe/NhB8VkRIUHJYLkpsevIfmdXgA7JyJr/cl6TuPer/ZjQY/0
MMiQVKJvYt8ImYbkWPJOwTSk+yLVr0t1vUsAAbln6C+OYbltGywWYQDejj91L5RR
+700g5uMCZLKy4ZBoHWiC7jYNDaRSssvhIk892WTWfDK93D17sFpGvhStQKBgAso
c7yKLm1yRLkxTlxlq0l6K0EMax+W0EYqk+r3vyyzt7kmkOuFprXk22C0aQ21mVMk
svSeVbap0tHgb1Hn00I67aaGk5yfv57pqB/0xKu7Te/0/oC+/vRJdaP6ITiXx1jr
oKhmWPKohxgSUe5a8CSW0nhykFxyRF0Ojvca0WzJAoGBAMJLZLIGTUibfIuIiyzN
xSArVPemxJtq/OgFwbpjMUF3yr7quJWrLXQSjj5JsSMUDYDEuI290T1Q1vRAIhDJ
Bd4PrAOxSM2J0VjGYEm954qEnZDgnjvjgqnE44KxYzZjcwD9vbaf2YBuvEfymAsk
L+z69b1QIYRIE5eBzhNdHKw3
-----END PRIVATE KEY-----
PEM;

    private const TEST_PUBLIC_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAv9l9qxXJVREuQb6hmQxE
g8c5q0Yjb0WxTpkufFKuNbxh1xkOh+pqI7WzEBQ/7nVR/sGNtiakfOrz9HOUoH1L
CGKXMNLOxPeCe8RAMSpKCD2VuN5w/w8HK3Iss5guQcXbNTgdlP4rQFZV0hKYYPFN
2ytdnw65ZZJp9F8VyGQIvhMJNkxxavRrIH2Cr0HUperUPRB456JhFYFveYFKd1zZ
uTCMsnerDqlZBQ1l14AABBv0OM8DcaZRMmdIyE0HAmXuuPB/olnRLd4befHXrkAH
RKnaoqZ0zst1IEQXxwWXGHuiD7xHW3dX9sznvks3IpdvC9oblf7lwc/sfW4cLMxE
kwIDAQAB
-----END PUBLIC KEY-----
PEM;

    protected function setUp(): void
    {
        parent::setUp();
        // php artisan test 在已引导的 Laravel 进程内运行，Windows 缺 openssl.cnf 时
        // 无法在运行时重新初始化 OpenSSL；此时由 vendor/bin/phpunit 独立进程执行本测试。
        $key = openssl_pkey_get_private(self::TEST_PRIVATE_KEY);
        $signOk = $key !== false && @openssl_sign('probe', $sig, $key, OPENSSL_ALGO_SHA256) === true;
        if (! $signOk) {
            $this->markTestSkipped('当前进程 OpenSSL 熵源不可用，请使用 vendor/bin/phpunit 独立进程运行支付签名测试');
        }
    }

    private function order(): Order
    {
        $tenant = Tenant::create(['name' => '支付测试', 'code' => 'PAY'.rand(1000, 9999), 'quota' => 100]);

        return Order::create([
            'order_no' => 'ORD'.rand(100000, 999999),
            'tenant_id' => $tenant->id,
            'store_id' => 0,
            'type' => 'per_use',
            'quantity' => 2,
            'amount' => 10.00,
            'status' => 'pending',
        ]);
    }

    public function test_wechat_v3_signature_roundtrip_and_create_payment(): void
    {
        // 请求签名：HTTP方法\nURL路径\n时间戳\n随机串\n请求体\n
        $body = '{"out_trade_no":"P1"}';
        $reqSig = SignatureVerifier::signWechatV3('POST', '/v3/pay/transactions/native', '1700000000', 'abc', $body, self::TEST_PRIVATE_KEY);
        $key = openssl_pkey_get_private(self::TEST_PRIVATE_KEY);
        openssl_sign("POST\n/v3/pay/transactions/native\n1700000000\nabc\n{$body}\n", $expected, $key, OPENSSL_ALGO_SHA256);
        $this->assertSame(base64_encode($expected), $reqSig);

        // 回调验签：时间戳\n随机串\n报文主体\n
        openssl_sign("1700000000\nabc\n{$body}\n", $cbRaw, $key, OPENSSL_ALGO_SHA256);
        $cbSig = base64_encode($cbRaw);
        $this->assertTrue(SignatureVerifier::verifyWechatV3('1700000000', 'abc', $body, $cbSig, 'serial', self::TEST_PUBLIC_KEY));
        $this->assertFalse(SignatureVerifier::verifyWechatV3('1700000001', 'abc', $body, $cbSig, 'serial', self::TEST_PUBLIC_KEY));

        config([
            'payment.channels.wechat.mch_id' => '1900000001',
            'payment.channels.wechat.app_id' => 'wx123',
            'payment.channels.wechat.api_v3_key' => str_repeat('k', 32),
            'payment.channels.wechat.serial_no' => 'SERIAL1',
            'payment.channels.wechat.merchant_private_key' => self::TEST_PRIVATE_KEY,
        ]);

        Http::fake([
            'api.mch.weixin.qq.com/v3/pay/transactions/native' => Http::response(['code_url' => 'weixin://wxpay/bizpayurl?pr=ABC'], 200),
        ]);

        $result = (new WechatPayGateway())->createPayment($this->order());

        $this->assertSame('weixin://wxpay/bizpayurl?pr=ABC', $result['pay_params']['code_url']);
        Http::assertSent(function ($request) {
            return str_contains($request->header('Authorization')[0], 'signature="')
                && ! str_contains($request->header('Authorization')[0], 'signature=""');
        });
    }

    public function test_wechat_jsapi_pay_returns_signed_pay_params(): void
    {
        config([
            'payment.channels.wechat.mch_id' => '1900000001',
            'payment.channels.wechat.app_id' => 'wx123',
            'payment.channels.wechat.api_v3_key' => str_repeat('k', 32),
            'payment.channels.wechat.serial_no' => 'SERIAL1',
            'payment.channels.wechat.merchant_private_key' => self::TEST_PRIVATE_KEY,
        ]);

        Http::fake([
            'api.mch.weixin.qq.com/v3/pay/transactions/jsapi' => Http::response(['prepay_id' => 'wx_prepay_001'], 200),
        ]);

        $result = (new WechatPayGateway())->createPayment($this->order(), ['openid' => 'oABC123']);
        $params = $result['pay_params'];

        $this->assertSame('wechat_jsapi', $params['mode']);
        $this->assertSame('prepay_id=wx_prepay_001', $params['package']);
        $this->assertSame('RSA', $params['signType']);
        $this->assertNotEmpty($params['paySign']);

        // 小程序调起支付签名串：appId\ntimeStamp\nnonceStr\npackage\n
        $message = "{$params['appId']}\n{$params['timeStamp']}\n{$params['nonceStr']}\n{$params['package']}\n";
        $this->assertSame(1, openssl_verify(
            $message,
            base64_decode($params['paySign']),
            self::TEST_PUBLIC_KEY,
            OPENSSL_ALGO_SHA256,
        ));

        Http::assertSent(fn ($request) => ($request['payer']['openid'] ?? null) === 'oABC123');
    }

    public function test_alipay_rsa2_signature_roundtrip_and_create_payment(): void
    {
        $params = ['app_id' => '2021000001', 'out_trade_no' => 'P1', 'total_amount' => '10.00'];
        $sign = SignatureVerifier::signAlipay($params, self::TEST_PRIVATE_KEY);
        $this->assertTrue(SignatureVerifier::verifyAlipay($params + ['sign' => $sign, 'sign_type' => 'RSA2'], self::TEST_PUBLIC_KEY));
        $this->assertFalse(SignatureVerifier::verifyAlipay(['app_id' => 'tampered'] + $params + ['sign' => $sign], self::TEST_PUBLIC_KEY));

        config([
            'payment.channels.alipay.app_id' => '2021000001',
            'payment.channels.alipay.private_key' => self::TEST_PRIVATE_KEY,
            'payment.channels.alipay.public_key' => self::TEST_PUBLIC_KEY,
        ]);

        Http::fake([
            'openapi.alipay.com/gateway.do' => Http::response([
                'alipay_trade_precreate_response' => ['code' => '10000', 'qr_code' => 'https://qr.alipay.com/bax001'],
            ], 200),
        ]);

        $result = (new AlipayGateway())->createPayment($this->order());

        $this->assertSame('https://qr.alipay.com/bax001', $result['pay_params']['qr_code']);
        Http::assertSent(function ($request) {
            return $request['method'] === 'alipay.trade.precreate'
                && ! empty($request['sign'])
                && SignatureVerifier::verifyAlipay($request->data(), self::TEST_PUBLIC_KEY);
        });
    }
}
