<?php

return [
    // 近 window_hours 小时成功率低于此值触发告警
    'success_rate_min' => (float) env('MONITOR_SUCCESS_RATE_MIN', 0.90),
    // 近 window_hours 小时失败任务数超过此值触发告警
    'failure_count_max' => (int) env('MONITOR_FAILURE_COUNT_MAX', 20),
    // 告警统计窗口（小时）
    'window_hours' => (int) env('MONITOR_WINDOW_HOURS', 1),
    // 触发告警所需的最小任务量，避免低样本误报
    'min_sample' => (int) env('MONITOR_MIN_SAMPLE', 5),
];
