<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Preset extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'name', 'scene', 'capabilities', 'params',
        'description', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'params' => 'array',
        ];
    }
}
