<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiProvider;
use App\Models\AuditLog;
use App\Services\Ai\AdapterFactory;
use App\Services\CredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiProviderController extends Controller
{
    public function __construct(
        private readonly CredentialService $credentials,
        private readonly AdapterFactory $adapters,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => AiProvider::orderBy('priority')->get()->map(fn (AiProvider $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'endpoint' => $p->endpoint,
                'auth_type' => $p->auth_type,
                'region' => $p->region,
                'env' => $p->env,
                'status' => $p->status,
                'priority' => $p->priority,
                'timeout_seconds' => $p->timeout_seconds,
                'retry_times' => $p->retry_times,
                'rate_limit_per_minute' => $p->rate_limit_per_minute,
                'concurrency_limit' => $p->concurrency_limit,
                'circuit_breaker_threshold' => $p->circuit_breaker_threshold,
                'health_status' => $p->health_status,
                'protocol_config' => $p->protocol_config,
                'credentials' => $this->credentials->masked($p),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:50|unique:ai_providers,code',
            'description' => 'sometimes|string|max:500|nullable',
            'endpoint' => 'required|string|max:500',
            'auth_type' => 'sometimes|in:api_key,bearer,oauth2',
            'credentials' => 'sometimes|array',
            'region' => 'sometimes|string|max:50|nullable',
            'env' => 'sometimes|in:production,sandbox',
            'status' => 'sometimes|in:active,inactive,error',
            'priority' => 'sometimes|integer|min:0|max:255',
            'timeout_seconds' => 'sometimes|integer|min:1|max:300',
            'retry_times' => 'sometimes|integer|min:0|max:10',
            'rate_limit_per_minute' => 'sometimes|integer|min:1',
            'concurrency_limit' => 'sometimes|integer|min:1|max:255',
            'circuit_breaker_threshold' => 'sometimes|integer|min:1|max:100',
            'protocol_config' => 'sometimes|array|nullable',
        ]);

        if (isset($data['credentials'])) {
            $data['credentials_encrypted'] = $this->credentials->encrypt($data['credentials']);
            unset($data['credentials']);
        }

        $provider = AiProvider::create($data);
        AuditLog::record('ai_provider', 'create', targetType: AiProvider::class, targetId: $provider->id, after: $provider->toArray());

        return response()->json(['data' => $provider->refresh(), 'message' => '供应商已创建'], 201);
    }

    /** 通用 HTTP 适配器协议模板：后台新增真实供应商时可一键载入后修改 */
    public function protocolTemplate(): JsonResponse
    {
        return response()->json(['data' => [
            'mode' => 'async',
            'auth' => ['type' => 'api_key', 'header' => 'X-Api-Key'],
            'headers' => [],
            'submit' => [
                'method' => 'POST',
                'path' => '/v1/retouch/submit',
                'body' => [
                    'image_url' => '{{image_url}}',
                    'capability' => '{{capability}}',
                    'model' => '{{model_id}}',
                    'params' => '{{params}}',
                ],
                'task_id_path' => 'data.task_id',
                'status_path' => 'data.status',
                'result_url_path' => 'data.result_url',
                'error_path' => 'data.message',
            ],
            'query' => [
                'method' => 'GET',
                'path' => '/v1/retouch/query/{{task_id}}',
                'status_path' => 'data.status',
                'result_url_path' => 'data.result_url',
                'error_path' => 'data.message',
            ],
            'status_map' => [
                'PENDING' => 'processing', 'RUNNING' => 'processing',
                'SUCCESS' => 'succeeded', 'FAILED' => 'failed',
            ],
            'health' => ['method' => 'GET', 'path' => '/v1/health'],
        ]]);
    }

    public function show(AiProvider $provider): JsonResponse
    {
        return response()->json([
            'data' => array_merge($provider->toArray(), [
                'credentials' => $this->credentials->masked($provider),
            ]),
        ]);
    }

    public function update(Request $request, AiProvider $provider): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'description' => 'sometimes|string|max:500|nullable',
            'endpoint' => 'sometimes|string|max:500',
            'auth_type' => 'sometimes|in:api_key,bearer,oauth2',
            'credentials' => 'sometimes|array',
            'region' => 'sometimes|string|max:50|nullable',
            'env' => 'sometimes|in:production,sandbox',
            'status' => 'sometimes|in:active,inactive,error',
            'priority' => 'sometimes|integer|min:0|max:255',
            'timeout_seconds' => 'sometimes|integer|min:1|max:300',
            'retry_times' => 'sometimes|integer|min:0|max:10',
            'rate_limit_per_minute' => 'sometimes|integer|min:1',
            'concurrency_limit' => 'sometimes|integer|min:1|max:255',
            'circuit_breaker_threshold' => 'sometimes|integer|min:1|max:100',
            'protocol_config' => 'sometimes|array|nullable',
        ]);

        $before = $provider->toArray();

        if (isset($data['credentials'])) {
            $data['credentials_encrypted'] = $this->credentials->encrypt($data['credentials']);
            unset($data['credentials']);
        }

        $provider->update($data);
        AuditLog::record('ai_provider', 'update', before: $before, after: $provider->toArray(), targetType: AiProvider::class, targetId: $provider->id);

        return response()->json(['data' => $provider->refresh(), 'message' => '供应商已更新']);
    }

    public function destroy(AiProvider $provider): JsonResponse
    {
        AuditLog::record('ai_provider', 'delete', before: $provider->toArray(), targetType: AiProvider::class, targetId: $provider->id);
        $provider->delete();

        return response()->json(['message' => '供应商已删除']);
    }

    /** 连通性测试：确认凭证与适配器可用 */
    public function healthCheck(AiProvider $provider): JsonResponse
    {
        try {
            $ok = $this->adapters->make($provider)->healthCheck();
            $provider->update(['health_status' => $ok ? 'healthy' : 'unhealthy', 'last_health_check_at' => now()]);

            return response()->json(['healthy' => $ok, 'message' => $ok ? '连通正常' : '连通失败']);
        } catch (\Throwable $e) {
            $provider->update(['health_status' => 'unhealthy', 'last_health_check_at' => now()]);

            return response()->json(['healthy' => false, 'message' => $e->getMessage()], 502);
        }
    }
}
