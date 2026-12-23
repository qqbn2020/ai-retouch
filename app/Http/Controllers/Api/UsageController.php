<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\UsageLog;
use App\Services\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** 工作台用量查询：本店额度、消耗明细与成本统计。 */
class UsageController extends Controller
{
    public function __construct(private readonly QuotaService $quotas) {}

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user->tenant_id ?? 0);
        $storeId = $user->store_id ? (int) $user->store_id : null;
        $days = min(365, max(1, $request->integer('days', 30)));
        $from = today()->subDays($days - 1)->toDateString();

        $base = UsageLog::where('tenant_id', $tenantId)
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->where('stat_date', '>=', $from);

        /** @var Tenant|null $tenant */
        $tenant = Tenant::find($tenantId);

        $totals = (clone $base)->selectRaw(
            'count(*) as calls, sum(case when success = 1 then 1 else 0 end) as success_calls, '
            .'sum(cost) as cost, sum(charge) as charge, avg(duration_ms) as avg_duration_ms'
        )->first();

        $byCapability = (clone $base)
            ->select('capability_code', DB::raw('count(*) as calls'), DB::raw('sum(cost) as cost'))
            ->groupBy('capability_code')->orderByDesc('calls')->get();

        $byDay = (clone $base)
            ->select('stat_date', DB::raw('count(*) as calls'), DB::raw('sum(cost) as cost'))
            ->groupBy('stat_date')->orderBy('stat_date')->get();

        $byStore = UsageLog::where('tenant_id', $tenantId)
            ->where('stat_date', '>=', $from)
            ->select('store_id', DB::raw('count(*) as calls'), DB::raw('sum(cost) as cost'))
            ->groupBy('store_id')->orderByDesc('calls')->get();

        $recent = (clone $base)->orderByDesc('id')->limit(20)
            ->get(['id', 'capability_code', 'cost', 'charge', 'success', 'duration_ms', 'stat_date', 'created_at']);

        return response()->json([
            'quota' => [
                'enabled' => (bool) config('ai.quota.enabled', true),
                'total' => (int) ($tenant?->quota ?? 0),
                'used' => (int) ($tenant?->used_quota ?? 0),
                'remaining' => $this->quotas->remaining($tenantId),
                'status' => $tenant?->status,
            ],
            'period' => ['days' => $days, 'from' => $from, 'to' => today()->toDateString()],
            'totals' => [
                'calls' => (int) ($totals->calls ?? 0),
                'success_calls' => (int) ($totals->success_calls ?? 0),
                'cost' => round((float) ($totals->cost ?? 0), 4),
                'charge' => round((float) ($totals->charge ?? 0), 2),
                'avg_duration_ms' => (int) round((float) ($totals->avg_duration_ms ?? 0)),
            ],
            'by_capability' => $byCapability,
            'by_day' => $byDay,
            'by_store' => $byStore,
            'recent' => $recent,
        ]);
    }
}
