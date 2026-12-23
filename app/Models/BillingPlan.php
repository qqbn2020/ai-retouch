<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BillingPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'code', 'name', 'type', 'quota', 'price', 'currency',
        'validity_days', 'capabilities', 'description', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['capabilities' => 'array', 'price' => 'float', 'quota' => 'integer'];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** 该租户可见的套餐：平台公共 + 本租户专属。 */
    public static function visibleTo(?int $tenantId)
    {
        return static::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('tenant_id')->when($tenantId, fn ($w) => $w->orWhere('tenant_id', $tenantId)))
            ->orderBy('sort_order');
    }
}
