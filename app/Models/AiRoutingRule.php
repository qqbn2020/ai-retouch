<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiRoutingRule extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'store_id', 'capability_code', 'scene', 'strategy',
        'rules', 'fallback_action', 'enabled', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'enabled' => 'boolean',
        ];
    }

    public function scopeApplicable($query, string $capabilityCode, ?int $tenantId, ?int $storeId, ?string $scene)
    {
        return $query->where('capability_code', $capabilityCode)
            ->where('enabled', true)
            ->where(function ($q) use ($tenantId, $storeId) {
                $q->whereNull('tenant_id')
                  ->orWhere('tenant_id', $tenantId);
            })
            ->where(function ($q) use ($storeId) {
                $q->whereNull('store_id')
                  ->orWhere('store_id', $storeId);
            })
            ->where(function ($q) use ($scene) {
                $q->whereNull('scene')
                  ->orWhere('scene', $scene);
            })
            ->orderByRaw('(tenant_id IS NOT NULL) DESC, (store_id IS NOT NULL) DESC, (scene IS NOT NULL) DESC, sort_order ASC');
    }
}
