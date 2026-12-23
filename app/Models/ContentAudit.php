<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentAudit extends Model
{
    protected $fillable = [
        'tenant_id', 'image_id', 'batch_id', 'customer_id', 'source', 'subject',
        'decision', 'score', 'labels', 'mode', 'provider', 'raw', 'status',
        'handled_by', 'handled_at', 'handle_note',
    ];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'raw' => 'array',
            'score' => 'float',
            'handled_at' => 'datetime',
        ];
    }
}
