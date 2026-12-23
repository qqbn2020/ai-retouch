<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderAdapter;
use App\Models\AiProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * 通用 HTTP 供应商适配器（配置驱动，无需为每个厂商写代码）。
 *
 * 后台在 ai_providers.protocol_config 中配置协议即可接入任意第三方 AI API：
 *   mode            sync（提交即返回成品）/ async（提交返回 task_id 后轮询）
 *   auth            type: api_key / bearer / oauth2 / none；header 自定义
 *   submit/query    method、path、body 模板、task_id/status/result_url/error 取值路径
 *   status_map      供应商状态 → processing/succeeded/failed
 *   health          探活请求
 *
 * 模板占位符：{{image_url}} {{capability}} {{model_id}} {{params}} {{params.xxx}}
 * {{idempotency_key}} {{task_id}} {{callback_url}}，字符串内嵌与整值替换均支持。
 *
 * 兼容现有网关：网关在 submit() 后总会立即调一次 query()，
 * 因此 sync 模式把提交结果缓存在实例内，query() 直接返回，不产生多余请求。
 */
class HttpProviderAdapter implements AiProviderAdapter
{
    private array $credentials = [];
    private ?AiProvider $provider = null;
    private array $syncResults = [];

    public function withCredentials(array $credentials): self
    {
        $this->credentials = $credentials;

        return $this;
    }

    public function withProvider(AiProvider $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    public function submit(string $capability, string $imageUrl, array $params, string $idempotencyKey): array
    {
        $config = $this->config();
        $submit = (array) ($config['submit'] ?? []);
        $modelId = (string) ($params['model_id'] ?? $params['model'] ?? '');

        $body = $this->render($submit['body'] ?? null, [
            'image_url' => $imageUrl,
            'capability' => $capability,
            'model_id' => $modelId,
            'params' => $params,
            'idempotency_key' => $idempotencyKey,
            'callback_url' => url('/api/v1/open/v1/callback'),
        ]) ?? [
            'image_url' => $imageUrl,
            'capability' => $capability,
            'model' => $modelId,
            'params' => $params,
        ];

        $json = $this->request(
            strtoupper((string) ($submit['method'] ?? 'POST')),
            $this->url((string) ($submit['path'] ?? '')),
            $body,
            ['Idempotency-Key' => $idempotencyKey],
        );

        $taskId = (string) (data_get($json, $submit['task_id_path'] ?? 'data.task_id')
            ?? data_get($json, 'task_id')
            ?? data_get($json, 'id')
            ?? '');

        $status = $this->status($json, $submit);
        $resultUrl = data_get($json, $submit['result_url_path'] ?? 'data.result_url');
        $error = data_get($json, $submit['error_path'] ?? 'data.message');

        if ($status === 'failed') {
            throw new RuntimeException('供应商提交失败：'.($error ?: '未知错误'));
        }

        if ($taskId === '') {
            if ($resultUrl) {
                // 同步直返型可能不带 task_id，用幂等键派生一个稳定 ID
                $taskId = 'sync_'.substr(hash('sha256', $idempotencyKey), 0, 24);
            } else {
                throw new RuntimeException('供应商响应缺少任务 ID，请检查 submit.task_id_path');
            }
        }

        $result = [
            'status' => $status,
            'result_url' => is_string($resultUrl) ? $resultUrl : null,
            'error' => $error ? (string) $error : null,
            'raw' => $this->raw($json),
        ];

        // 同步直返或提交即成功：缓存结果供网关紧随其后的 query() 使用
        if (($config['mode'] ?? 'async') === 'sync'
            || ($status === 'succeeded' && $result['result_url'])) {
            $this->syncResults[$taskId] = $result;
        }

        return [
            'task_id' => $taskId,
            'status' => $status === 'succeeded' ? 'succeeded' : 'processing',
            'raw' => $result['raw'],
        ];
    }

    public function query(string $providerTaskId): array
    {
        if (isset($this->syncResults[$providerTaskId])) {
            return $this->syncResults[$providerTaskId];
        }

        $config = $this->config();
        $query = (array) ($config['query'] ?? []);
        $url = $this->url($this->renderString((string) ($query['path'] ?? ''), ['task_id' => $providerTaskId]));
        $body = $this->render($query['body'] ?? null, ['task_id' => $providerTaskId]) ?? [];

        $json = $this->request(strtoupper((string) ($query['method'] ?? 'GET')), $url, $body);

        $result = [
            'status' => $this->status($json, $query),
            'result_url' => (($v = data_get($json, $query['result_url_path'] ?? 'data.result_url')) && is_string($v)) ? $v : null,
            'error' => (($v = data_get($json, $query['error_path'] ?? 'data.message')) !== null) ? (string) $v : null,
            'raw' => $this->raw($json),
        ];

        // 网关不校验 query 的 status（failed 会被误记为成功），适配器层主动抛异常走重试/降级
        if ($result['status'] === 'failed') {
            throw new RuntimeException('供应商任务失败：'.($result['error'] ?: '未知错误'));
        }

        return $result;
    }

    public function healthCheck(): bool
    {
        $config = $this->config();
        $health = (array) ($config['health'] ?? []);

        try {
            $this->request(
                strtoupper((string) ($health['method'] ?? 'GET')),
                $this->url((string) ($health['path'] ?? '')),
                [],
            );

            return true; // 2xx 即视为健康
        } catch (Throwable) {
            return false;
        }
    }

    // ---------------- 内部实现 ----------------

    private function config(): array
    {
        return (array) ($this->provider?->protocol_config ?? []);
    }

    /** 发起一次 HTTP 请求，统一处理鉴权、自定义头、超时与非 2xx。 */
    private function request(string $method, string $url, array $body, array $extraHeaders = []): array
    {
        $config = $this->config();
        $auth = (array) ($config['auth'] ?? []);
        $headers = array_merge((array) ($config['headers'] ?? []), $extraHeaders);

        $pending = Http::timeout((int) ($this->provider?->timeout_seconds ?: config('ai.gateway.default_timeout', 30)))
            ->acceptJson()
            ->asJson()
            ->withHeaders($headers);

        $secret = (string) ($this->credentials['api_key']
            ?? $this->credentials['key']
            ?? $this->credentials['token']
            ?? $this->credentials['secret']
            ?? '');

        $authType = (string) ($auth['type'] ?? $this->provider?->auth_type ?? 'api_key');
        $pending = match ($authType) {
            'bearer', 'oauth2' => $pending->withToken($secret),
            'api_key' => $pending->withHeaders([
                (string) ($auth['header'] ?? 'X-Api-Key') => $secret,
            ]),
            default => $pending,
        };

        $response = match ($method) {
            'GET' => $pending->get($url, $body),
            'PUT' => $pending->put($url, $body),
            'PATCH' => $pending->patch($url, $body),
            default => $pending->post($url, $body),
        };

        $json = $response->json();
        if (! is_array($json)) {
            $json = ['body' => mb_strcut((string) $response->body(), 0, 2000)];
        }

        if (! $response->successful()) {
            $message = (string) (data_get($json, (string) ($config['submit']['error_path'] ?? 'data.message'))
                ?? data_get($json, 'message')
                ?? data_get($json, 'error')
                ?? 'HTTP '.$response->status());
            throw new RuntimeException("供应商请求失败（{$response->status()}）：{$message}");
        }

        return $json;
    }

    private function url(string $path): string
    {
        $endpoint = rtrim((string) ($this->provider?->endpoint ?? ''), '/');
        if ($path === '') {
            return $endpoint;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return $endpoint.'/'.ltrim($path, '/');
    }

    /** 供应商状态 → 统一状态。status_map > 常见词 > 结果 URL 推断。 */
    private function status(array $json, array $section): string
    {
        $raw = data_get($json, $section['status_path'] ?? 'data.status');
        $map = (array) ($this->config()['status_map'] ?? []);

        if ($raw !== null && isset($map[(string) $raw])) {
            return (string) $map[(string) $raw];
        }

        $normalized = strtolower((string) $raw);
        $guessed = match (true) {
            in_array($normalized, ['succeeded', 'success', 'done', 'completed', 'finished', 'ok'], true) => 'succeeded',
            in_array($normalized, ['failed', 'failure', 'error', 'rejected'], true) => 'failed',
            in_array($normalized, ['processing', 'pending', 'queued', 'running', 'submitted', 'created'], true) => 'processing',
            default => null,
        };
        if ($guessed) {
            return $guessed;
        }

        // 无状态字段时按是否已返回成品 URL 推断
        return data_get($json, $section['result_url_path'] ?? 'data.result_url') ? 'succeeded' : 'processing';
    }

    /** 递归渲染模板：整值占位符支持数组/对象替换，字符串内嵌占位符做文本替换。 */
    private function render(mixed $template, array $vars): mixed
    {
        if ($template === null || $template === []) {
            return null;
        }

        $walk = function (mixed $value) use (&$walk, $vars): mixed {
            if (is_array($value)) {
                return array_map($walk, $value);
            }
            if (! is_string($value)) {
                return $value;
            }
            if (preg_match('/^\{\{(\w+(?:\.\w+)*)\}\}$/', $value, $m)) {
                return data_get($vars, $m[1], '');
            }

            return preg_replace_callback('/\{\{(\w+(?:\.\w+)*)\}\}/',
                fn ($m) => (string) (data_get($vars, $m[1], '')), $value);
        };

        return $walk($template);
    }

    private function renderString(string $template, array $vars): string
    {
        return (string) preg_replace_callback('/\{\{(\w+(?:\.\w+)*)\}\}/',
            fn ($m) => (string) (data_get($vars, $m[1], '')), $template);
    }

    private function raw(array $json): array
    {
        return array_slice($json, 0, 20, true);
    }
}
