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
        'preset_id', 'service_package_id', 'name', 'scene', 'capabilities', 'params', 'total_images',
        'success_images', 'failed_images', 'total_tasks', 'success_tasks', 'failed_tasks',
        'status', 'review_status', 'notes', 'operator_id', 'delivered_at',
        'started_at', 'finished_at', 'priority', 'paused_at', 'assigned_to',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'params' => 'array',
            'delivered_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'paused_at' => 'datetime',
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
