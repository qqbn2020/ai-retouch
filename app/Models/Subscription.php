<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = [
        'tenant_id', 'billing_plan_id', 'order_id', 'status', 'quota_total',
        'quota_used', 'amount', 'started_at', 'expired_at', 'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'started_at' => 'datetime',
            'expired_at' => 'datetime',
            'amount' => 'float',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BillingPlan::class, 'billing_plan_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
