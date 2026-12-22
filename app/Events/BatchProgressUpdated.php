<?php

namespace App\Events;

use App\Models\Batch;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * 批次进度变化事件。M3 用于工作台进度推送（Webhook/广播在 M4 接入），
 * 这里先落地事件，便于后续订阅而不改生产代码。
 */
class BatchProgressUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Batch $batch,
        public readonly string $reason = 'progress',
    ) {}
}
