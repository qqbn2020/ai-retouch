<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiProviderCapability extends Model
{
    protected $fillable = [
        'ai_provider_id', 'capability_code', 'model_id', 'model_name',
        'params', 'unit_price', 'currency', 'max_image_size',
        'supported_formats', 'avg_duration_ms', 'quality_score', 'status',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'supported_formats' => 'array',
            'unit_price' => 'decimal:4',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }
}
