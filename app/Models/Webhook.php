<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Webhook extends Model
{
    use SoftDeletes;

    /** 可订阅的事件（与 WebhookDispatcher 派发点一致）。 */
    public const EVENTS = [
        'task.succeeded', 'task.failed', 'batch.completed',
        'quota.low', 'payment.succeeded', 'monitor.alert',
    ];

    protected $fillable = [
        'tenant_id', 'name', 'url', 'secret', 'events', 'status',
        'retry_times', 'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public static function subscribersFor(string $event, int $tenantId)
    {
        return static::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereJsonContains('events', $event)
            ->get();
    }
}
