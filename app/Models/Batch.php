<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Batch extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'batch_no', 'tenant_id', 'store_id', 'order_id', 'customer_id',
        'preset_id', 'name', 'scene', 'capabilities', 'total_images',
        'success_images', 'failed_images', 'status', 'operator_id', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'delivered_at' => 'datetime',
        ];
    }

    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function preset(): BelongsTo
    {
        return $this->belongsTo(Preset::class);
    }
}
