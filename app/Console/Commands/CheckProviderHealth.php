<?php

namespace App\Console\Commands;

use App\Models\AiProvider;
use App\Services\Ai\AdapterFactory;
use App\Services\MonitoringService;
use Illuminate\Console\Command;
use Throwable;

class CheckProviderHealth extends Command
{
    protected $signature = 'ai:health-check';
    protected $description = '定时探活所有启用的 AI 供应商并更新健康状态';

    public function handle(AdapterFactory $adapters, MonitoringService $monitor): int
    {
        $unhealthy = 0;
        foreach (AiProvider::where('status', 'active')->get() as $provider) {
            try {
                $ok = $adapters->make($provider)->healthCheck();
                $provider->update([
                    'health_status' => $ok ? 'healthy' : 'unhealthy',
                    'last_health_check_at' => now(),
                ]);
                if (! $ok) {
                    $unhealthy++;
                }
            } catch (Throwable $e) {
                $unhealthy++;
                $provider->update([
                    'health_status' => 'unhealthy',
                    'last_health_check_at' => now(),
                ]);
                $this->warn("供应商 [{$provider->code}] 探活失败：".$e->getMessage());
            }
        }

        if ($unhealthy > 0) {
            $monitor->alert(
                'monitor_alert',
                'AI 供应商探活异常',
                "定时探活发现 {$unhealthy} 家供应商不可用，请检查配置与连通性。",
                null,
                ['unhealthy' => $unhealthy],
            );
        }

        $this->info("探活完成，异常供应商 {$unhealthy} 家");

        return self::SUCCESS;
    }
}
