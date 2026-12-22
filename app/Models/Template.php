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
}
