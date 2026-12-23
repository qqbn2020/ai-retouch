<?php

namespace AiRetouch\Sdk;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\GuzzleException;

/**
 * AI 修图开放平台 PHP SDK。
 *
 * 用法：
 *   $client = new Client($baseUrl, $appKey, $appSecret);
 *   $batch = $client->createBatch('婚纱批次', ['cutout'], ['images' => [...]]);
 *   $progress = $client->batchProgress($batch['batch_no']);
 */
class Client
{
    private HttpClient $http;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $appKey,
        private readonly string $appSecret,
        ?HttpClient $http = null,
    ) {
        $this->http = $http ?? new HttpClient(['timeout' => 30]);
    }

    /** 能力字典 */
    public function capabilities(): array
    {
        return $this->request('GET', '/api/v1/open/v1/capabilities');
    }

    /** 创建批次 */
    public function createBatch(string $name, array $capabilities, array $options = []): array
    {
        $body = array_merge([
            'name' => $name,
            'capabilities' => $capabilities,
        ], $options);

        return $this->request('POST', '/api/v1/open/v1/batches', $body);
    }

    /** 查询批次进度 */
    public function batchProgress(string $batchNo): array
    {
        return $this->request('GET', '/api/v1/open/v1/batches/'.rawurlencode($batchNo));
    }

    /** 查询批次结果 */
    public function batchResults(string $batchNo): array
    {
        return $this->request('GET', '/api/v1/open/v1/batches/'.rawurlencode($batchNo).'/results');
    }

    /** 查询任务状态 */
    public function task(string $taskNo): array
    {
        return $this->request('GET', '/api/v1/open/v1/tasks/'.rawurlencode($taskNo));
    }

    /** 上传图片资产（image_base64 或 image_url），返回 image_id */
    public function uploadImage(array $data): array
    {
        return $this->request('POST', '/api/v1/open/v1/images', $data);
    }

    /** 创建单张任务：$options 支持 image_url / image_id / params / scene */
    public function createTask(string $capability, array $options = [], ?string $idempotencyKey = null): array
    {
        $body = array_merge(['capability' => $capability], $options);
        $headers = $idempotencyKey ? ['X-AIGC-Idempotency-Key' => $idempotencyKey] : [];

        return $this->request('POST', '/api/v1/open/v1/tasks', $body, $headers);
    }

    /** 取消排队中的任务 */
    public function cancelTask(string $taskNo): array
    {
        return $this->request('POST', '/api/v1/open/v1/tasks/'.rawurlencode($taskNo).'/cancel');
    }

    /** 额度查询 */
    public function quota(): array
    {
        return $this->request('GET', '/api/v1/open/v1/quota');
    }

    /** 获取成品图带签名的下载链接 */
    public function resultDownload(int $imageId): array
    {
        return $this->request('GET', '/api/v1/open/v1/results/'.$imageId.'/download');
    }

    /** 验签 Webhook 回调（第三方服务端收到推送后调用） */
    public function verifyWebhook(string $body, string $timestamp, string $signature): bool
    {
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.$body, $this->webhookSecret ?? $this->appSecret), $signature);
    }

    public function setWebhookSecret(string $secret): self
    {
        $this->webhookSecret = $secret;

        return $this;
    }

    private string $webhookSecret = '';

    /** 签名请求：HMAC-SHA256(method\npath\ntimestamp\nnonce\nbodyHash) */
    private function request(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $payload = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : '';
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(8));
        $bodyHash = hash('sha256', $payload);
        $canonical = implode("\n", [$method, ltrim($path, '/'), $timestamp, $nonce, $bodyHash]);
        $signature = hash_hmac('sha256', $canonical, $this->appSecret);

        try {
            $response = $this->http->request($method, rtrim($this->baseUrl, '/').$path, [
                'headers' => array_merge([
                    'X-AIGC-Key' => $this->appKey,
                    'X-AIGC-Timestamp' => $timestamp,
                    'X-AIGC-Nonce' => $nonce,
                    'X-AIGC-Signature' => $signature,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ], $extraHeaders),
                'body' => $payload,
            ]);

            return json_decode($response->getBody()->getContents(), true) ?? [];
        } catch (GuzzleException $e) {
            throw new \RuntimeException('开放平台请求失败：'.$e->getMessage(), 0, $e);
        }
    }
}
