<?php

namespace App\Http\Controllers\Api;

use App\Enums\CapabilityCode;
use App\Http\Controllers\Controller;
use App\Models\AiCapability;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use App\Models\Preset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AI 能力字典、模型映射、路由策略、参数模板的配置接口。
 */
class AiConfigController extends Controller
{
    // ---------- 能力字典 ----------

    public function capabilities(): JsonResponse
    {
        return response()->json([
            'data' => AiCapability::orderBy('sort_order')->get()->map(fn (AiCapability $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'category' => $c->category,
                'description' => $c->description,
                'default_params' => $c->default_params,
                'param_schema' => $c->param_schema,
                'status' => $c->status,
            ]),
        ]);
    }

    public function updateCapability(Request $request, AiCapability $capability): JsonResponse
    {
        $data = $request->validate([
            'default_params' => 'sometimes|array',
            'param_schema' => 'sometimes|array',
            'status' => 'sometimes|in:active,inactive',
            'sort_order' => 'sometimes|integer',
        ]);

        $capability->update($data);

        return response()->json(['data' => $capability, 'message' => '能力配置已更新']);
    }

    // ---------- 模型映射 ----------

    public function mappings(Request $request): JsonResponse
    {
        $query = AiProviderCapability::with('provider')->orderBy('ai_provider_id');

        if ($request->filled('capability')) {
            $query->where('capability_code', $request->string('capability'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeMapping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ai_provider_id' => 'required|exists:ai_providers,id',
            'capability_code' => 'required|string|exists:ai_capabilities,code',
            'model_id' => 'required|string|max:100',
            'model_name' => 'sometimes|string|max:100|nullable',
            'params' => 'sometimes|array',
            'unit_price' => 'sometimes|numeric|min:0',
            'currency' => 'sometimes|string|size:3',
            'max_image_size' => 'sometimes|integer|min:1|nullable',
            'supported_formats' => 'sometimes|array',
            'quality_score' => 'sometimes|integer|min:1|max:10|nullable',
            'status' => 'sometimes|in:active,inactive',
        ]);

        $mapping = AiProviderCapability::create($data);

        return response()->json(['data' => $mapping, 'message' => '模型映射已创建'], 201);
    }

    public function deleteMapping(AiProviderCapability $mapping): JsonResponse
    {
        $mapping->delete();

        return response()->json(['message' => '模型映射已删除']);
    }

    // ---------- 路由策略 ----------

    public function routingRules(Request $request): JsonResponse
    {
        $query = AiRoutingRule::orderBy('sort_order');

        if ($request->filled('capability')) {
            $query->where('capability_code', $request->string('capability'));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeRoutingRule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => 'sometimes|integer|nullable',
            'store_id' => 'sometimes|integer|nullable',
            'capability_code' => 'required|string|exists:ai_capabilities,code',
            'scene' => 'sometimes|string|max:50|nullable',
            'strategy' => 'sometimes|in:priority,weighted,round_robin',
            'rules' => 'required|array|min:1',
            'rules.*.provider_id' => 'required|exists:ai_providers,id',
            'rules.*.model_id' => 'required|string',
            'rules.*.weight' => 'sometimes|integer|min:1',
            'rules.*.priority' => 'sometimes|integer|min:0',
            'fallback_action' => 'sometimes|in:original,manual,fail',
            'enabled' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer',
        ]);

        $rule = AiRoutingRule::create($data);

        return response()->json(['data' => $rule, 'message' => '路由策略已创建'], 201);
    }

    public function updateRoutingRule(Request $request, AiRoutingRule $rule): JsonResponse
    {
        $data = $request->validate([
            'strategy' => 'sometimes|in:priority,weighted,round_robin',
            'rules' => 'sometimes|array|min:1',
            'rules.*.provider_id' => 'required_with:rules|exists:ai_providers,id',
            'rules.*.model_id' => 'required_with:rules|string',
            'rules.*.weight' => 'sometimes|integer|min:1',
            'rules.*.priority' => 'sometimes|integer|min:0',
            'fallback_action' => 'sometimes|in:original,manual,fail',
            'enabled' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer',
        ]);

        $rule->update($data);

        return response()->json(['data' => $rule->refresh(), 'message' => '路由策略已更新']);
    }

    public function deleteRoutingRule(AiRoutingRule $rule): JsonResponse
    {
        $rule->delete();

        return response()->json(['message' => '路由策略已删除']);
    }

    // ---------- 参数模板 ----------

    public function presets(): JsonResponse
    {
        return response()->json(['data' => Preset::orderBy('sort_order')->get()]);
    }

    public function storePreset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'scene' => 'sometimes|string|max:50|nullable',
            'capabilities' => 'required|array|min:1',
            'capabilities.*' => 'required|string|exists:ai_capabilities,code',
            'params' => 'sometimes|array',
            'description' => 'sometimes|string|max:500|nullable',
            'status' => 'sometimes|in:active,inactive',
        ]);

        $preset = Preset::create($data);

        return response()->json(['data' => $preset, 'message' => '参数模板已创建'], 201);
    }
}
