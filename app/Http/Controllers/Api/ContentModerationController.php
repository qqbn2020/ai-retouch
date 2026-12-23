<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentAudit;
use App\Models\ModerationConfig;
use App\Services\Compliance\ContentModerationService;
use App\Services\CredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 内容审核后台：规则配置、审核记录、人工复核。
 */
class ContentModerationController extends Controller
{
    public function __construct(
        private readonly ContentModerationService $moderation,
        private readonly CredentialService $credentials,
    ) {}

    /** 配置列表（全局默认 + 租户级覆盖） */
    public function configs(): JsonResponse
    {
        return response()->json(['data' => ModerationConfig::orderByRaw('tenant_id IS NULL DESC')->orderBy('tenant_id')->get()]);
    }

    /** 新增租户级配置；重复返回 422 */
    public function storeConfig(Request $request): JsonResponse
    {
        $data = $this->validateConfig($request, true);
        $data['tenant_id'] = $request->integer('tenant_id');

        if (ModerationConfig::where('tenant_id', $data['tenant_id'])->exists()) {
            return response()->json(['message' => '该租户已存在审核配置，请改用更新接口'], 422);
        }

        $config = ModerationConfig::create($this->encryptCredentials($data));
        AuditLog::record('moderation_config', 'create', after: $config->toArray(),
            targetType: ModerationConfig::class, targetId: $config->id);

        return response()->json(['data' => $config], 201);
    }

    /** 更新配置（含密钥覆盖更新，不回显明文） */
    public function updateConfig(Request $request, ModerationConfig $moderationConfig): JsonResponse
    {
        $data = $this->encryptCredentials($this->validateConfig($request, false));
        $before = $moderationConfig->toArray();

        $moderationConfig->update($data);
        AuditLog::record('moderation_config', 'update', before: $before, after: $moderationConfig->toArray(),
            targetType: ModerationConfig::class, targetId: $moderationConfig->id);

        return response()->json(['data' => $moderationConfig->refresh(), 'message' => '审核配置已更新']);
    }

    /** 审核记录（可按租户、决策、来源、时间筛选） */
    public function records(Request $request): JsonResponse
    {
        $query = ContentAudit::query()
            ->when($request->filled('decision'), fn ($q) => $q->where('decision', $request->string('decision')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->when($request->filled('tenant_id'), fn ($q) => $q->where('tenant_id', $request->integer('tenant_id')))
            ->orderByDesc('id');

        // 非平台级账号只能看本租户记录
        if ($request->user()?->tenant_id !== null) {
            $query->where('tenant_id', $request->user()->tenant_id);
        }

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    /** 人工复核：approve=放行 / reject=维持拦截 */
    public function handle(Request $request, ContentAudit $contentAudit): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:approve,reject',
            'note' => 'sometimes|string|max:500|nullable',
        ]);

        $audit = $this->moderation->handle($contentAudit, $data['action'], $request->user()?->id, $data['note'] ?? null);
        AuditLog::record('content_audit', $data['action'], after: $audit->toArray(),
            targetType: ContentAudit::class, targetId: $audit->id);

        return response()->json(['data' => $audit, 'message' => '复核完成']);
    }

    /** 手动发起一次审核（联调/抽查用） */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => 'required|string|max:500',
            'tenant_id' => 'sometimes|integer|nullable',
            'note' => 'sometimes|string|max:500|nullable',
            'mime_type' => 'sometimes|string|max:100|nullable',
            'size_bytes' => 'sometimes|integer|min:0',
        ]);

        $result = $this->moderation->check($data['subject'], [
            'tenant_id' => $data['tenant_id'] ?? $request->user()?->tenant_id,
            'source' => 'manual',
            'note' => $data['note'] ?? null,
            'mime_type' => $data['mime_type'] ?? null,
            'size_bytes' => $data['size_bytes'] ?? null,
        ]);

        return response()->json(['data' => $result]);
    }

    /** 审核汇总（近 7 天） */
    public function stats(): JsonResponse
    {
        $base = ContentAudit::where('created_at', '>=', now()->subDays(7));
        if (request()->user()?->tenant_id !== null) {
            $base->where('tenant_id', request()->user()->tenant_id);
        }

        return response()->json(['data' => [
            'total' => (clone $base)->count(),
            'pass' => (clone $base)->where('decision', 'pass')->count(),
            'review' => (clone $base)->where('decision', 'review')->count(),
            'reject' => (clone $base)->where('decision', 'reject')->count(),
            'pending_handled' => (clone $base)->where('status', 'pending_handled')->count(),
        ]]);
    }

    private function validateConfig(Request $request, bool $creating): array
    {
        $rules = [
            'enabled' => 'sometimes|boolean',
            'mode' => 'sometimes|in:local,third_party,both',
            'provider' => 'sometimes|string|max:50|nullable',
            'endpoint' => 'sometimes|string|max:500|nullable',
            'auth_type' => 'sometimes|in:api_key,bearer,none',
            'credentials' => 'sometimes|string|max:4000|nullable',
            'request_template' => 'sometimes|array|nullable',
            'response_mapping' => 'sometimes|array|nullable',
            'rules' => 'sometimes|array|nullable',
            'reject_action' => 'sometimes|in:block,review',
            'failure_action' => 'sometimes|in:pass,review,reject',
        ];
        if ($creating) {
            $rules['tenant_id'] = 'required|integer|min:1';
        }

        return $request->validate($rules);
    }

    private function encryptCredentials(array $data): array
    {
        if (array_key_exists('credentials', $data)) {
            $data['credentials_encrypted'] = filled($data['credentials'])
                ? $this->credentials->encryptString((string) $data['credentials'])
                : null;
            unset($data['credentials']);
        }

        return $data;
    }
}
