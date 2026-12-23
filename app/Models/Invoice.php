<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_no', 'tenant_id', 'order_id', 'amount', 'title', 'tax_no',
        'type', 'status', 'email', 'address', 'file_path', 'remark', 'issued_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'float', 'issued_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
