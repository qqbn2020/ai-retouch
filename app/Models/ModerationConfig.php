<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModerationConfig extends Model
{
    protected $fillable = [
        'tenant_id', 'enabled', 'mode', 'provider', 'endpoint', 'auth_type',
        'credentials_encrypted', 'request_template', 'response_mapping',
        'rules', 'reject_action', 'failure_action',
    ];

    protected $hidden = ['credentials_encrypted'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'request_template' => 'array',
            'response_mapping' => 'array',
            'rules' => 'array',
        ];
    }

    /** 取租户级配置，未配置时回退全局默认（tenant_id = null）。 */
    public static function resolve(?int $tenantId): ?self
    {
        $tenantConfig = $tenantId !== null
            ? static::where('tenant_id', $tenantId)->first()
            : null;

        return $tenantConfig ?? static::whereNull('tenant_id')->first();
    }
}
