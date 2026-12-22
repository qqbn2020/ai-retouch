<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Revision extends Model
{
    protected $fillable = [
        'tenant_id', 'batch_id', 'customer_id', 'revision_no',
        'reason', 'image_ids', 'status', 'handled_note', 'handled_at',
    ];

    protected function casts(): array
    {
        return ['image_ids' => 'array', 'handled_at' => 'datetime'];
    }
}
