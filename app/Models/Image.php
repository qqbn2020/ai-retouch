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
        'tenant_id', 'batch_id', 'original_path', 'original_name', 'sha256',
        'mime_type', 'width', 'height', 'size_bytes', 'result_path',
        'thumbnail_path', 'status', 'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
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
