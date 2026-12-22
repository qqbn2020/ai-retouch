<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabelConfig extends Model
{
    protected $fillable = [
        'tenant_id', 'explicit_enabled', 'explicit_text', 'explicit_position',
        'explicit_font_size', 'explicit_color', 'implicit_enabled',
        'implicit_fields', 'provider_code',
    ];

    protected function casts(): array
    {
        return [
            'explicit_enabled' => 'boolean',
            'implicit_enabled' => 'boolean',
            'implicit_fields' => 'array',
        ];
    }

    public static function forTenant(?int $tenantId): self
    {
        return static::where('tenant_id', $tenantId)->first()
            ?? static::whereNull('tenant_id')->first()
            ?? new static();
    }
}
