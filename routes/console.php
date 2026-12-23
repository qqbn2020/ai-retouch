<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 每 5 分钟补投失败的 Webhook
Schedule::command('webhook:retry-failed')->everyFiveMinutes()->withoutOverlapping(5);

// 每 15 分钟探活启用的 AI 供应商
Schedule::command('ai:health-check')->everyFifteenMinutes()->withoutOverlapping(10);

// 每小时汇总运营指标并执行阈值告警
Schedule::command('monitor:aggregate')->hourly()->withoutOverlapping(30);

// 每小时同步订阅用量（套餐额度口径）
Schedule::command('billing:sync-usage')->hourly()->withoutOverlapping(10);
