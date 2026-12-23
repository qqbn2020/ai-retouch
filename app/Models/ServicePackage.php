<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServicePackage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'code', 'name', 'scene', 'capabilities', 'params',
        'template_ids', 'price', 'cover_path', 'description', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'params' => 'array',
            'template_ids' => 'array',
            'price' => 'float',
        ];
    }

    /** 该租户可用的服务组合：平台公共 + 本租户专属。 */
    public static function visibleTo(?int $tenantId)
    {
        return static::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('tenant_id')
                ->when($tenantId, fn ($w) => $w->orWhere('tenant_id', $tenantId)))
            ->orderBy('sort_order');
    }
}
