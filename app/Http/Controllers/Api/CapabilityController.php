<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiCapability;
use Illuminate\Http\JsonResponse;

class CapabilityController extends Controller
{
    /** 能力字典：供工作台渲染修图能力菜单 */
    public function index(): JsonResponse
    {
        $capabilities = AiCapability::where('status', 'active')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (AiCapability $c) => [
                'code' => $c->code,
                'name' => $c->name,
                'category' => $c->category,
                'icon' => $c->icon,
                'default_params' => $c->default_params,
                'param_schema' => $c->param_schema,
            ]);

        return response()->json(['data' => $capabilities]);
    }
}
