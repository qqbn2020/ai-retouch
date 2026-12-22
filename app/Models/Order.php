<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_no', 'tenant_id', 'store_id', 'customer_id', 'type', 'quantity',
        'amount', 'paid_amount', 'status', 'payment_method', 'paid_at',
        'snapshot', 'remark',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'paid_at' => 'datetime',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
