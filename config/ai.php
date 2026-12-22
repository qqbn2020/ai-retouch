<?php

return [
    /*
     | 调用治理默认参数。供应商表可覆盖其中大部分。
     */
    'gateway' => [
        'default_timeout' => (int) env('AI_DEFAULT_TIMEOUT', 30),
        'default_retry_times' => (int) env('AI_DEFAULT_RETRY', 2),
        'circuit_breaker_ttl' => (int) env('AI_CIRCUIT_TTL', 60),
        'retry_backoff_ms' => (int) env('AI_RETRY_BACKOFF_MS', 500),
    ],

    /*
     | 适配器注册表：key 为供应商 code，value 为实现 AiProviderAdapter 的类名。
     | M2 只内置 mock；接入真实供应商时在此登记，或在服务容器绑定 ai.adapter.{code}。
     */
    'adapters' => [
        'mock' => \App\Services\Ai\MockAdapter::class,
    ],
];
