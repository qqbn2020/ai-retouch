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

    /*
     | AI 生成合成内容标识（显式水印 + 隐式元数据）。
     | skip_hosts 用于联调环境跳过不可达的模拟结果地址。
     */
    'label' => [
        'enabled' => (bool) env('AI_LABEL_ENABLED', true),
        'font_path' => env('AI_LABEL_FONT_PATH'),
        'skip_hosts' => array_filter(explode(',', (string) env('AI_LABEL_SKIP_HOSTS', 'mock.local'))),
    ],

    /*
     | 租户额度与预算预警。quota=0 表示未分配套餐（不限额）。
     */
    'quota' => [
        'enabled' => (bool) env('AI_QUOTA_ENABLED', true),
        'warn_threshold' => (float) env('AI_QUOTA_WARN_THRESHOLD', 0.8),
    ],

    /*
     | 长耗时异步任务轮询（供应商返回 processing 时由 PollAiTask 延迟重投）。
     */
    'poll' => [
        'max_attempts' => (int) env('AI_POLL_MAX_ATTEMPTS', 60),
        'delay_seconds' => (int) env('AI_POLL_DELAY_SECONDS', 5),
    ],

    /*
     | 开放平台附加参数。
     */
    'open' => [
        'download_ttl_minutes' => (int) env('AI_OPEN_DOWNLOAD_TTL', 30),
    ],

    /*
     | 批量流水线参数。
     | concurrent_per_batch: 单个批次同时处理的图片数上限（由队列 Job 内的闸门控制）。
     | dedup_scope: 图片去重范围，batch=批内去重，tenant=租户内全局去重。
     */
    'batch' => [
        'concurrency_per_batch' => (int) env('AI_BATCH_CONCURRENCY', 4),
        'dedup_scope' => env('AI_DEDUP_SCOPE', 'batch'),
        'job_retry_times' => (int) env('AI_JOB_RETRY', 2),
        'job_timeout' => (int) env('AI_JOB_TIMEOUT', 300),
    ],
];
