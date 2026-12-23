<?php

namespace App\Services;

use App\Models\AiProvider;
use App\Models\Batch;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Task;
use App\Models\UsageLog;
use Illuminate\Support\Facades\Cache;

/**
 * 运营监控：指标看板快照、阈值告警与告警落库。
 */
class MonitoringService
{
    public function __construct(private readonly WebhookDispatcher $webhooks) {}

    public function snapshot(?int $tenantId = null, int $hours = 24): array
    {
        $since = now()->subHours($hours);
        $scope = fn ($q) => $q->when($tenantId, fn ($q2) => $q2->where('tenant_id', $tenantId))
            ->where('created_at', '>=', $since);

        $tasks = $scope(Task::query())->get(['status', 'duration_ms', 'cost', 'error_message']);
        $total = $tasks->count();
        $succeeded = $tasks->where('status', 'succeeded')->count();
        $failed = $tasks->where('status', 'failed')->count();
        $aiCost = (float) $scope(UsageLog::query())->sum('cost');
        $revenue = (float) $scope(Order::query())->where('status', 'paid')->sum('amount');
        $batches = $scope(Batch::query())->get(['status']);

        $providers = AiProvider::where('status', 'active')->get([
            'id', 'name', 'code', 'health_status', 'last_health_check_at',
        ])->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'code' => $p->code,
            'health_status' => $p->health_status ?? 'unknown',
            'last_health_check_at' => $p->last_health_check_at?->toISOString(),
        ])->all();

        return [
            'window_hours' => $hours,
            'generated_at' => now()->toISOString(),
            'tasks' => [
                'total' => $total,
                'succeeded' => $succeeded,
                'failed' => $failed,
                'processing' => $tasks->where('status', 'processing')->count(),
                'success_rate' => $total > 0 ? round($succeeded / $total, 4) : 1.0,
                'avg_duration_ms' => $total > 0
                    ? (int) round($tasks->avg('duration_ms') ?: 0)
                    : 0,
                'ai_cost' => round($aiCost, 4),
                'revenue' => round($revenue, 2),
            ],
            'batches' => [
                'total' => $batches->count(),
                'completed' => $batches->where('status', 'completed')->count(),
                'failed' => $batches->where('status', 'failed')->count(),
            ],
            'providers' => $providers,
            'unhealthy_providers' => count(array_filter(
                $providers,
                fn ($p) => $p['health_status'] === 'unhealthy',
            )),
        ];
    }

    /** 检查阈值并发出告警（同一租户同一类型 1 小时内只告警一次） */
    public function checkAlerts(?int $tenantId = null): array
    {
        $window = (int) config('monitor.window_hours', 1);
        $snapshot = $this->snapshot($tenantId, $window);
        $triggered = [];

        $total = $snapshot['tasks']['total'];
        $failed = $snapshot['tasks']['failed'];
        $minSample = (int) config('monitor.min_sample', 5);
        $minRate = (float) config('monitor.success_rate_min', 0.90);
        $maxFailed = (int) config('monitor.failure_count_max', 20);

        if ($total >= $minSample && $snapshot['tasks']['success_rate'] < $minRate) {
            $rate = round($snapshot['tasks']['success_rate'] * 100, 1);
            if ($this->shouldAlert('low_success_rate', $tenantId)) {
                $this->alert(
                    'monitor_alert',
                    'AI 修图成功率低于阈值',
                    "近 {$window} 小时成功率 {$rate}%，低于阈值 ".($minRate * 100).'%，失败 '.$failed.' 单。',
                    $tenantId,
                    ['metric' => 'success_rate', 'value' => $snapshot['tasks']['success_rate']],
                );
                $triggered[] = 'low_success_rate';
            }
        }

        if ($failed > $maxFailed && $this->shouldAlert('high_failure_count', $tenantId)) {
            $this->alert(
                'monitor_alert',
                'AI 修图失败量超阈值',
                "近 {$window} 小时失败 {$failed} 单，超过阈值 {$maxFailed} 单。",
                $tenantId,
                ['metric' => 'failed_count', 'value' => $failed],
            );
            $triggered[] = 'high_failure_count';
        }

        if ($snapshot['unhealthy_providers'] > 0 && $this->shouldAlert('unhealthy_provider', $tenantId)) {
            $this->alert(
                'monitor_alert',
                '存在异常 AI 供应商',
                '当前有 '.$snapshot['unhealthy_providers'].' 家供应商健康状态异常，请注意主备切换与限流。',
                $tenantId,
                ['metric' => 'unhealthy_providers', 'value' => $snapshot['unhealthy_providers']],
            );
            $triggered[] = 'unhealthy_provider';
        }

        return $triggered;
    }

    public function alert(
        string $type,
        string $title,
        string $content,
        ?int $tenantId = null,
        array $payload = [],
    ): Notification {
        $tenantId = $tenantId ?: 0;

        $notification = Notification::create([
            'tenant_id' => $tenantId,
            'channel' => 'internal',
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'payload' => $payload,
        ]);

        if ($tenantId > 0) {
            $this->webhooks->dispatch('monitor.alert', [
                'type' => $type,
                'title' => $title,
                'content' => $content,
                'payload' => $payload,
            ], $tenantId);
        }

        return $notification;
    }

    private function shouldAlert(string $key, ?int $tenantId): bool
    {
        $flag = 'ai:alert:'.$key.':'.($tenantId ?: 'global');
        if (Cache::has($flag)) {
            return false;
        }
        Cache::put($flag, true, now()->addHour());

        return true;
    }
}
