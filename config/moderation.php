<?php

return [
    /*
     | 内容审核总开关。关闭时 ContentModerationService::check() 直接返回 pass，
     | 不写审核记录、不产生任何外部调用。
     */
    'enabled' => (bool) env('CONTENT_MODERATION_ENABLED', true),

    /*
     | 默认审核模式：local（本地规则）/ third_party（可配置第三方审核 API）/ both（先本地后第三方）。
     | 租户级 moderation_configs.mode 可覆盖。
     */
    'mode' => env('CONTENT_MODERATION_MODE', 'local'),

    /*
     | 第三方审核 API 不可用或超时时的兜底决策：pass / review / reject。
     | 生产建议 review（转人工），联调可用 pass。
     */
    'failure_action' => env('CONTENT_MODERATION_FAILURE_ACTION', 'review'),

    // 第三方审核调用超时（秒）
    'timeout' => (int) env('CONTENT_MODERATION_TIMEOUT', 10),

    /*
     | 本地规则默认值（可被租户级 moderation_configs.rules 覆盖）。
     | blocked_keywords: 命中即 reject，匹配对象为文件名/路径/备注。
     | review_keywords: 命中即 review（转人工复核）。
     */
    'rules' => [
        'blocked_keywords' => array_values(array_filter(explode(',', (string) env('MODERATION_BLOCKED_KEYWORDS', '')))),
        'review_keywords' => array_values(array_filter(explode(',', (string) env('MODERATION_REVIEW_KEYWORDS', '')))),
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/bmp'],
        'max_size_mb' => 50,
    ],
];
