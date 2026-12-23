<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 租户额度控制与预算预警。
 * quota = 0 表示未分配套餐，视为不限额。
 */
class QuotaService
{
    public function __construct(private readonly WebhookDispatcher $webhooks) {}

    public function check(int $tenantId): bool
    {
        if (! config('ai.quota.enabled', true) || $tenantId <= 0) {
            return true; // 平台级/无租户调用不受租户额度限制
        }

        $tenant = Tenant::find($tenantId);
        if (! $tenant || $tenant->status !== 'active') {
            return false;
        }
        if ($tenant->expired_at && $tenant->expired_at->isPast()) {
            return false;
        }
        if ($tenant->quota <= 0) {
            return true;
        }

        return $tenant->used_quota < $tenant->quota;
    }

    /** 原子扣减额度，超额时抛异常 */
    public function consume(int $tenantId, int $count = 1): void
    {
        if (! config('ai.quota.enabled', true) || $count <= 0 || $tenantId <= 0) {
            return;
        }

        $tenant = Tenant::find($tenantId);
        if (! $tenant || $tenant->quota <= 0) {
            return; // 不限额
        }

        $affected = DB::table('tenants')
            ->where('id', $tenantId)
            ->whereRaw('used_quota + ? <= quota', [$count])
            ->increment('used_quota', $count);

        if ($affected === 0) {
            throw new RuntimeException('租户修图额度已用尽');
        }

        $this->warnIfLow($tenant->fresh());
    }

    public function remaining(int $tenantId): ?int
    {
        $tenant = Tenant::find($tenantId);
        if (! $tenant || $tenant->quota <= 0) {
            return null;
        }

        return max(0, (int) $tenant->quota - (int) $tenant->used_quota);
    }

    private function warnIfLow(?Tenant $tenant): void
    {
        if (! $tenant || $tenant->quota <= 0) {
            return;
        }

        $threshold = (float) config('ai.quota.warn_threshold', 0.8);
        $remaining = max(0, (int) $tenant->quota - (int) $tenant->used_quota);
        $ratio = $remaining / $tenant->quota;

        if ($ratio > $threshold) {
            return;
        }

        $flag = 'ai:quota:warned:'.$tenant->id;
        if (Cache::has($flag)) {
            return;
        }
        Cache::put($flag, true, now()->addDay());

        $payload = [
            'tenant_id' => $tenant->id,
            'quota' => (int) $tenant->quota,
            'used_quota' => (int) $tenant->used_quota,
            'remaining' => $remaining,
        ];

        Notification::create([
            'tenant_id' => $tenant->id,
            'channel' => 'internal',
            'type' => 'quota_low',
            'title' => '修图额度即将用尽',
            'content' => "剩余 {$remaining} / {$tenant->quota} 张，请及时充值。",
            'payload' => $payload,
        ]);

        $this->webhooks->dispatch('quota.low', $payload, $tenant->id);
    }
}
