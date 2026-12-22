<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageLog extends Model
{
    protected $fillable = [
        'tenant_id', 'store_id', 'task_id', 'capability_code',
        'ai_provider_id', 'model_id', 'cost', 'charge', 'duration_ms',
        'success', 'stat_date',
    ];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:4',
            'charge' => 'decimal:2',
            'success' => 'boolean',
            'stat_date' => 'date',
        ];
    }
}
