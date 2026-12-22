<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Image extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'batch_id', 'sort_order', 'original_path', 'original_name', 'sha256',
        'mime_type', 'width', 'height', 'size_bytes', 'result_path',
        'thumbnail_path', 'status', 'review_status', 'review_note', 'note',
        'error_message', 'metadata', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
