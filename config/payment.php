<?php

return [
    /*
     | 支付渠道配置。真实商户参数通过 .env 注入；沙箱模式无需真实密钥。
     | 生产环境请务必切换 sandbox=false 并配置商户号与密钥。
     */
    'default' => env('PAYMENT_DEFAULT_CHANNEL', 'sandbox'),

    'sandbox' => (bool) env('PAYMENT_SANDBOX', true),

    'unit_price' => (float) env('PAYMENT_UNIT_PRICE', 5.00),

    'channels' => [
        'wechat' => [
            'name' => '微信支付',
            'mch_id' => env('WECHAT_PAY_MCH_ID', ''),
            'app_id' => env('WECHAT_PAY_APP_ID', ''),
            'api_v3_key' => env('WECHAT_PAY_API_V3_KEY', ''),
            'serial_no' => env('WECHAT_PAY_SERIAL_NO', ''),
            'platform_public_key' => env('WECHAT_PAY_PLATFORM_PUBLIC_KEY', ''),
            'merchant_private_key' => env('WECHAT_PAY_MERCHANT_PRIVATE_KEY', ''),
            'notify_url' => env('WECHAT_PAY_NOTIFY_URL', '/api/v1/pay/wechat/notify'),
        ],
        'alipay' => [
            'name' => '支付宝',
            'app_id' => env('ALIPAY_APP_ID', ''),
            'private_key' => env('ALIPAY_PRIVATE_KEY', ''),
            'public_key' => env('ALIPAY_PUBLIC_KEY', ''),
            'gateway_url' => env('ALIPAY_GATEWAY_URL', 'https://openapi.alipay.com/gateway.do'),
            'return_url' => env('ALIPAY_RETURN_URL', ''),
            'notify_url' => env('ALIPAY_NOTIFY_URL', '/api/v1/pay/alipay/notify'),
        ],
        'sandbox' => [
            'name' => '沙箱支付',
            'auto_succeed' => (bool) env('PAYMENT_SANDBOX_AUTO_SUCCEED', true),
        ],
    ],
];
