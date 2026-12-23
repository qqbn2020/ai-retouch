<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // 微信小程序授权登录与订阅消息
    'wechat_mini' => [
        'app_id' => env('WECHAT_MINI_APP_ID', ''),
        'secret' => env('WECHAT_MINI_SECRET', ''),
        'subscribe_template_id' => env('WECHAT_SUBSCRIBE_TEMPLATE_ID', ''),
        'delivery_link_ttl_minutes' => (int) env('DELIVERY_LINK_TTL_MINUTES', 1440),
    ],

];
