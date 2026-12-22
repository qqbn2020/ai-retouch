<?php

namespace App\Services\Ai;

use App\Enums\RouteStrategy;
use App\Models\AiProvider;
use App\Models\AiProviderCapability;
use App\Models\AiRoutingRule;
use Illuminate\Support\Facades\Cache;

/**
 * 路由决策：按 能力 → 租户 → 门店 → 场景 匹配最具体的规则，
 * 并解析出候选供应商模型列表（主备顺序），供网关逐个尝试。
 */
class RoutingService
{
    /**
     * @return array<int, array{provider: AiProvider, mapping: AiProviderCapability, weight: int, priority: int}>
     */
    public function candidates(
        string $capabilityCode,
        ?int $tenantId = null,
        ?int $storeId = null,
        ?string $scene = null,
    ): array {
        $rules = AiRoutingRule::applicable($capabilityCode, $tenantId, $storeId, $scene)->get();

        if ($rules->isNotEmpty()) {
            $rule = $rules->first(); // 已按 specificity 排序，取最具体的一条
            $candidates = $this->fromRule($rule);
            if (! empty($candidates)) {
                return $this->sort($candidates, RouteStrategy::tryFrom($rule->strategy) ?? RouteStrategy::Priority);
            }
        }

        // 无显式规则：取所有启用供应商中该能力的可用模型，按优先级排序
        return $this->fromActiveProviders($capabilityCode);
    }

    public function fallbackAction(string $capabilityCode, ?int $tenantId = null): string
    {
        $rule = AiRoutingRule::applicable($capabilityCode, $tenantId, null, null)->first();

        return $rule?->fallback_action ?? 'original';
    }

    private function fromRule(AiRoutingRule $rule): array
    {
        $candidates = [];

        foreach ($rule->rules ?? [] as $item) {
            $providerId = (int) ($item['provider_id'] ?? 0);
            $modelId = (string) ($item['model_id'] ?? '');

            $provider = AiProvider::where('status', 'active')->find($providerId);
            if (! $provider) {
                continue;
            }

            $mapping = AiProviderCapability::where('ai_provider_id', $providerId)
                ->where('capability_code', $rule->capability_code)
                ->where('model_id', $modelId)
                ->where('status', 'active')
                ->first();

            if (! $mapping) {
                continue;
            }

            $candidates[] = [
                'provider' => $provider,
                'mapping' => $mapping,
                'weight' => (int) ($item['weight'] ?? 100),
                'priority' => (int) ($item['priority'] ?? 100),
            ];
        }

        return $candidates;
    }

    private function fromActiveProviders(string $capabilityCode): array
    {
        return AiProviderCapability::query()
            ->join('ai_providers', 'ai_providers.id', '=', 'ai_provider_capabilities.ai_provider_id')
            ->where('ai_provider_capabilities.capability_code', $capabilityCode)
            ->where('ai_provider_capabilities.status', 'active')
            ->where('ai_providers.status', 'active')
            ->whereNull('ai_providers.deleted_at')
            ->orderBy('ai_providers.priority')
            ->orderBy('ai_provider_capabilities.quality_score', 'desc')
            ->get(['ai_provider_capabilities.*'])
            ->map(fn (AiProviderCapability $m) => [
                'provider' => $m->provider,
                'mapping' => $m,
                'weight' => 100,
                'priority' => (int) $m->provider->priority,
            ])
            ->all();
    }

    private function sort(array $candidates, RouteStrategy $strategy): array
    {
        if ($strategy === RouteStrategy::Weighted) {
            usort($candidates, fn ($a, $b) => $b['weight'] <=> $a['weight']);
        } elseif ($strategy === RouteStrategy::RoundRobin) {
            $key = 'ai:rr:'.md5(json_encode($candidates));
            $index = Cache::increment($key);
            if ($index === 1 || $index === false) {
                Cache::put($key, 1, now()->addDay());
                $index = 1;
            }
            $offset = ($index - 1) % count($candidates);
            $candidates = array_merge(array_slice($candidates, $offset), array_slice($candidates, 0, $offset));
        } else {
            usort($candidates, fn ($a, $b) => $a['priority'] <=> $b['priority']);
        }

        return $candidates;
    }
}
