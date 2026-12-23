<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Template extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'type', 'name', 'file_path', 'preview_path',
        'config', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['config' => 'array'];
    }

    /** 平台公共素材 + 本租户私有素材。 */
    public static function visibleTo(?int $tenantId)
    {
        return static::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('tenant_id')
                ->when($tenantId, fn ($w) => $w->orWhere('tenant_id', $tenantId)))
            ->orderBy('sort_order');
    }
}
