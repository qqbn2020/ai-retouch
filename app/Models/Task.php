<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $fillable = [
        'task_no', 'tenant_id', 'batch_id', 'image_id', 'capability_code',
        'ai_provider_id', 'model_id', 'params', 'status', 'retry_count',
        'max_retries', 'cost', 'duration_ms', 'error_message',
        'request_summary', 'response_summary', 'idempotency_key',
        'webhook_event', 'client_request_id', 'replayed_from',
        'queued_at', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'request_summary' => 'array',
            'response_summary' => 'array',
            'cost' => 'decimal:4',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }
}
