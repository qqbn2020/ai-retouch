<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiProvider extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'code', 'description', 'endpoint', 'auth_type',
        'credentials_encrypted', 'protocol_config', 'region', 'env', 'status', 'priority',
        'timeout_seconds', 'retry_times', 'rate_limit_per_minute',
        'concurrency_limit', 'circuit_breaker_threshold',
        'last_health_check_at', 'health_status',
    ];

    protected $hidden = ['credentials_encrypted'];

    protected function casts(): array
    {
        return [
            'last_health_check_at' => 'datetime',
            'status' => 'string',
            'protocol_config' => 'array',
        ];
    }

    public function capabilities(): HasMany
    {
        return $this->hasMany(AiProviderCapability::class);
    }

    public function usageLogs(): HasMany
    {
        return $this->hasMany(UsageLog::class);
    }
}
