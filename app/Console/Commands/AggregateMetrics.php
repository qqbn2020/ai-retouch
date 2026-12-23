<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\MonitoringService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AggregateMetrics extends Command
{
    protected $signature = 'monitor:aggregate';
    protected $description = '汇总运营指标、执行阈值告警并缓存全局看板快照';

    public function handle(MonitoringService $monitor): int
    {
        $global = $monitor->snapshot(null, 24);
        Cache::put('monitor:dashboard:global', $global, now()->addMinutes(10));

        $alerts = $monitor->checkAlerts(null);
        foreach (Tenant::where('status', 'active')->pluck('id') as $tenantId) {
            $monitor->checkAlerts($tenantId);
        }

        $this->info('指标汇总完成，触发全局告警 '.count($alerts).' 项');

        return self::SUCCESS;
    }
}
