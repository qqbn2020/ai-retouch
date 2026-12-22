<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $fillable = [
        'tenant_id', 'customer_id', 'batch_id', 'order_id',
        'rating', 'title', 'content', 'images', 'status',
    ];

    protected function casts(): array
    {
        return ['images' => 'array', 'rating' => 'integer'];
    }
}
