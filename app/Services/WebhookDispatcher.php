<?php

namespace App\Services;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Http;

/**
 * Webhook 分发：向订阅了事件的端点投递签名请求，失败按退避重试。
 * 签名头 X-AIGC-Signature = HMAC-SHA256(secret, timestamp.body)。
 */
class WebhookDispatcher
{
    public function dispatch(string $event, array $payload, int $tenantId): int
    {
        $count = 0;
        $body = json_encode([
            'event' => $event,
            'payload' => $payload,
            'timestamp' => time(),
        ], JSON_UNESCAPED_UNICODE);

        foreach (Webhook::subscribersFor($event, $tenantId) as $webhook) {
            $delivery = WebhookDelivery::create([
                'webhook_id' => $webhook->id,
                'tenant_id' => $tenantId,
                'event' => $event,
                'payload' => $payload,
                'url' => $webhook->url,
                'status' => 'pending',
            ]);
            $this->send($delivery, $body, $webhook->secret);
            $webhook->update(['last_triggered_at' => now()]);
            $count++;
        }

        return $count;
    }

    /** 重试失败的投递（供调度器调用） */
    public function retryPending(int $limit = 50): int
    {
        $deliveries = WebhookDelivery::where('status', 'failed')
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->limit($limit)->get();

        $retried = 0;
        foreach ($deliveries as $delivery) {
            $body = json_encode([
                'event' => $delivery->event,
                'payload' => $delivery->payload,
                'timestamp' => time(),
            ], JSON_UNESCAPED_UNICODE);
            $this->send($delivery, $body, $delivery->webhook->secret ?? '');
            $retried++;
        }

        return $retried;
    }

    private function send(WebhookDelivery $delivery, string $body, string $secret): void
    {
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.$body, $secret);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-AIGC-Event' => $delivery->event,
                'X-AIGC-Timestamp' => $timestamp,
                'X-AIGC-Signature' => $signature,
                'X-AIGC-Delivery' => (string) $delivery->id,
            ])->timeout(10)->post($delivery->url, json_decode($body, true));

            $delivery->increment('attempts');
            $ok = $response->successful();
            $delivery->update([
                'status' => $ok ? 'success' : 'failed',
                'response_code' => $response->status(),
                'response_body' => mb_strcut($response->body(), 0, 2000),
                'error' => $ok ? null : 'HTTP '.$response->status(),
                'delivered_at' => $ok ? now() : null,
                'next_retry_at' => $ok ? null : now()->addMinutes(2 ** min($delivery->attempts, 5)),
            ]);
        } catch (\Throwable $e) {
            $delivery->increment('attempts');
            $delivery->update([
                'status' => 'failed',
                'error' => mb_strcut($e->getMessage(), 0, 500),
                'next_retry_at' => now()->addMinutes(2 ** min($delivery->attempts, 5)),
            ]);
        }
    }
}
