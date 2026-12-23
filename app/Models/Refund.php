<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    protected $fillable = [
        'refund_no', 'tenant_id', 'order_id', 'payment_id', 'amount', 'reason',
        'status', 'channel', 'trade_no', 'raw', 'handled_by', 'handled_at',
    ];

    protected function casts(): array
    {
        return ['raw' => 'array', 'amount' => 'float', 'handled_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
