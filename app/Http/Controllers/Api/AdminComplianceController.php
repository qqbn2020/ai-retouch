<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LabelConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminComplianceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => LabelConfig::orderByDesc('id')->get()]);
    }

    public function update(Request $request, LabelConfig $labelConfig): JsonResponse
    {
        $data = $request->validate([
            'explicit_enabled' => 'sometimes|boolean',
            'explicit_text' => 'sometimes|string|max:100',
            'explicit_position' => 'sometimes|in:bottom_right,bottom_left,top_right,top_left',
            'explicit_font_size' => 'sometimes|integer|min:12|max:48',
            'explicit_color' => 'sometimes|string|max:20',
            'implicit_enabled' => 'sometimes|boolean',
            'implicit_fields' => 'sometimes|array',
            'provider_code' => 'sometimes|string|max:100|nullable',
        ]);

        $before = $labelConfig->toArray();
        $labelConfig->update($data);
        AuditLog::record('label_config', 'update', before: $before, after: $labelConfig->toArray(),
            targetType: LabelConfig::class, targetId: $labelConfig->id);

        return response()->json(['data' => $labelConfig->refresh(), 'message' => '标识配置已更新']);
    }
}
