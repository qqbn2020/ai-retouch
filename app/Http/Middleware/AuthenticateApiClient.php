<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Services\CredentialService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 开放平台签名鉴权：
 *   X-AIGC-Key: app_key
 *   X-AIGC-Timestamp: Unix 秒（5 分钟有效期内）
 *   X-AIGC-Nonce: 随机串（防重放）
 *   X-AIGC-Signature: HMAC-SHA256(secret, method\npath\ntimestamp\nnonce\nbody_hash)
 */
class AuthenticateApiClient
{
    public function __construct(private readonly CredentialService $credentials) {}

    public function handle(Request $request, Closure $next, string $scope = ''): Response
    {
        $appKey = $request->header('X-AIGC-Key');
        $timestamp = $request->header('X-AIGC-Timestamp');
        $nonce = $request->header('X-AIGC-Nonce');
        $signature = $request->header('X-AIGC-Signature');

        if (! $appKey || ! $timestamp || ! $nonce || ! $signature) {
            return response()->json(['message' => '缺少开放平台鉴权头'], 401);
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return response()->json(['message' => '请求已过期'], 401);
        }

        /** @var ApiClient|null $client */
        $client = ApiClient::where('app_key', $appKey)->first();
        if (! $client || $client->status !== 'active') {
            return response()->json(['message' => '无效的 API Key'], 401);
        }

        $secret = $this->credentials->decryptString($client->app_secret_encrypted);
        $bodyHash = hash('sha256', $request->getContent());
        $canonical = implode("\n", [
            $request->method(),
            $request->path(),
            $timestamp,
            $nonce,
            $bodyHash,
        ]);
        $expected = hash_hmac('sha256', $canonical, $secret);

        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => '签名校验失败'], 401);
        }

        // Nonce 防重放：5 分钟内同 key+nonce 只能使用一次
        $replayKey = "openapi:nonce:{$appKey}:{$nonce}";
        if (! \Illuminate\Support\Facades\Cache::add($replayKey, 1, now()->addMinutes(5))) {
            return response()->json(['message' => '重复请求（nonce 已使用）'], 401);
        }

        if ($scope !== '' && ! $client->hasScope($scope)) {
            return response()->json(['message' => '该客户端无权限访问：'.$scope], 403);
        }

        $client->update(['last_used_at' => now()]);
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
