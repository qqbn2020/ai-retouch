<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiCapability extends Model
{
    protected $fillable = [
        'code', 'name', 'category', 'description', 'default_params',
        'param_schema', 'icon', 'sort_order', 'status',
    ];

    protected function casts(): array
    {
        return [
            'default_params' => 'array',
            'param_schema' => 'array',
        ];
    }
}
