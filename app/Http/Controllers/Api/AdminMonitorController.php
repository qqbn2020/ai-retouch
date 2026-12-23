<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Services\MonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminMonitorController extends Controller
{
    public function __construct(private readonly MonitoringService $monitor) {}

    /** 运营看板：任务量、成功率、耗时、AI 成本、收入、供应商健康度 */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->hasRole('super_admin')
            ? $request->integer('tenant_id') ?: null
            : $user->tenant_id;

        $hours = min(720, max(1, $request->integer('hours', 24)));

        return response()->json($this->monitor->snapshot($tenantId, $hours));
    }

    /** 告警记录 */
    public function alerts(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->hasRole('super_admin') ? null : $user->tenant_id;

        return response()->json(
            Notification::query()
                ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('type', 'monitor_alert')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 20)),
        );
    }

    /** 手动触发阈值检查 */
    public function checkAlerts(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user->hasRole('super_admin')
            ? $request->integer('tenant_id') ?: null
            : $user->tenant_id;

        return response()->json([
            'triggered' => $this->monitor->checkAlerts($tenantId),
        ]);
    }
}
