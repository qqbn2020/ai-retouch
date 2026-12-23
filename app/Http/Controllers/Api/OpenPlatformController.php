<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\Webhook;
use App\Services\CredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** 开放平台配置：AK/SK 客户端与 Webhook 订阅管理（运营后台） */
class OpenPlatformController extends Controller
{
    public function __construct(private readonly CredentialService $credentials) {}

    public function clients(Request $request): JsonResponse
    {
        return response()->json(
            ApiClient::when($request->user()->tenant_id !== null, fn ($q) => $q->where('tenant_id', $request->user()->tenant_id))
                ->orderByDesc('id')->get()
        );
    }

    public function createClient(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'scopes' => 'sometimes|array',
            'scopes.*' => ['string', Rule::in(ApiClient::SCOPES)],
            'sandbox' => 'sometimes|boolean',
        ]);

        $appKey = 'ak_'.Str::lower(Str::random(20));
        $appSecret = 'sk_'.Str::random(40);

        $client = ApiClient::create([
            'tenant_id' => $request->user()->tenant_id ?? 0,
            'name' => $data['name'],
            'app_key' => $appKey,
            'app_secret_encrypted' => $this->credentials->encryptString($appSecret),
            'scopes' => $data['scopes'] ?? ['*'],
            'sandbox' => $data['sandbox'] ?? false,
            'status' => 'active',
        ]);

        // app_secret 仅创建时返回一次，之后不可再取明文
        return response()->json([
            'id' => $client->id,
            'name' => $client->name,
            'app_key' => $appKey,
            'app_secret' => $appSecret,
            'scopes' => $client->scopes,
            'sandbox' => $client->sandbox,
        ], 201);
    }

    public function toggleClient(Request $request, ApiClient $client): JsonResponse
    {
        $client->update(['status' => $client->status === 'active' ? 'disabled' : 'active']);

        return response()->json(['status' => $client->status]);
    }

    public function webhooks(Request $request): JsonResponse
    {
        return response()->json(
            Webhook::when($request->user()->tenant_id !== null, fn ($q) => $q->where('tenant_id', $request->user()->tenant_id))
                ->orderByDesc('id')->get()
        );
    }

    public function createWebhook(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'url' => 'required|url|max:500',
            'secret' => 'required|string|max:200',
            'events' => 'required|array|min:1',
            'events.*' => ['string', Rule::in(Webhook::EVENTS)],
        ]);

        $webhook = Webhook::create([
            'tenant_id' => $request->user()->tenant_id ?? 0,
            'name' => $data['name'],
            'url' => $data['url'],
            'secret' => $data['secret'],
            'events' => $data['events'],
            'status' => 'active',
        ]);

        return response()->json($webhook, 201);
    }

    public function deliveries(Request $request, Webhook $webhook): JsonResponse
    {
        return response()->json(
            $webhook-> deliveries()->orderByDesc('id')->paginate($request->integer('per_page', 20))
        );
    }
}
