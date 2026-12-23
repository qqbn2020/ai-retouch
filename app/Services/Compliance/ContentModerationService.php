<?php

namespace App\Services\Compliance;

use App\Models\ContentAudit;
use App\Models\ModerationConfig;
use App\Services\CredentialService;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * 内容审核服务。
 *
 * 支持三种模式（租户级 moderation_configs.mode 可覆盖全局默认）：
 *   - local       纯本地规则（关键词/MIME/大小），零外部依赖
 *   - third_party 调用后台配置的第三方审核 API（请求/响应模板可配）
 *   - both        先本地规则，命中即拦截，未命中再送第三方
 *
 * 决策：pass（放行）/ review（转人工复核）/ reject（拦截）。
 * 所有结果落 content_audits 留痕，reject 与 review 进入待处理队列。
 */
class ContentModerationService
{
    public function __construct(private readonly CredentialService $credentials) {}

    /**
     * 审核一张图片。
     *
     * @param  string  $subject  图片路径或可访问 URL
     * @param  array{tenant_id:?int,image_id:?int,batch_id:?int,customer_id:?int,source:?string,note:?string,mime_type:?string,size_bytes:?int,scene:?string}  $context
     * @return array{decision:string,score:?float,labels:array,mode:string,provider:?string,raw:?array,audit_id:?int}
     */
    public function check(string $subject, array $context = []): array
    {
        if (! (bool) config('moderation.enabled', true)) {
            return $this->passthrough('disabled');
        }

        $config = ModerationConfig::resolve($context['tenant_id'] ?? null);
        if ($config && ! $config->enabled) {
            return $this->passthrough('disabled');
        }

        $mode = $config?->mode ?: (string) config('moderation.mode', 'local');
        $rules = array_merge((array) config('moderation.rules', []), $config?->rules ?? []);

        $result = [
            'decision' => 'pass',
            'score' => null,
            'labels' => [],
            'mode' => $mode,
            'provider' => $config?->provider,
            'raw' => null,
        ];

        if ($mode === 'local' || $mode === 'both') {
            $local = $this->localCheck($subject, $rules, $context);
            $result['labels'] = $local['labels'];
            $result['score'] = $local['score'];

            if ($local['decision'] === 'reject') {
                $result['decision'] = $config?->reject_action === 'review' ? 'review' : 'reject';
                return $this->persist($result, $subject, $context);
            }
            if ($local['decision'] === 'review') {
                $result['decision'] = 'review';
                if ($mode === 'local') {
                    return $this->persist($result, $subject, $context);
                }
            }
        }

        if ($mode === 'third_party' || $mode === 'both') {
            $remote = $this->thirdPartyCheck($subject, $config, $context);
            $result['raw'] = $remote['raw'];
            $result['provider'] = $config?->provider;
            $result['labels'] = array_values(array_unique(array_merge($result['labels'], $remote['labels'])));
            $result['score'] = $remote['score'] ?? $result['score'];
            $result['decision'] = $this->stronger($result['decision'], $remote['decision']);

            if ($remote['failed']) {
                $fallback = $config?->failure_action ?: (string) config('moderation.failure_action', 'review');
                $result['decision'] = $this->stronger($result['decision'], $fallback);
                $result['labels'][] = 'provider_unavailable';
            }
        }

        return $this->persist($result, $subject, $context);
    }

    /** 本地规则引擎：关键词、MIME 白名单、文件大小上限。 */
    private function localCheck(string $subject, array $rules, array $context): array
    {
        $haystack = mb_strtolower($subject.' '.($context['note'] ?? ''));
        $labels = [];
        $decision = 'pass';

        foreach ((array) ($rules['blocked_keywords'] ?? []) as $keyword) {
            if ($keyword !== '' && str_contains($haystack, mb_strtolower((string) $keyword))) {
                $labels[] = 'keyword:'.$keyword;
                $decision = 'reject';
            }
        }

        if ($decision !== 'reject') {
            foreach ((array) ($rules['review_keywords'] ?? []) as $keyword) {
                if ($keyword !== '' && str_contains($haystack, mb_strtolower((string) $keyword))) {
                    $labels[] = 'review_keyword:'.$keyword;
                    $decision = 'review';
                }
            }
        }

        $allowedMimes = (array) ($rules['allowed_mimes'] ?? []);
        $mime = $context['mime_type'] ?? null;
        if ($mime && $allowedMimes && ! in_array($mime, $allowedMimes, true)) {
            // MIME 可伪造，仅转人工复核，不直接拦截
            $labels[] = 'mime:'.$mime;
            $decision = $this->stronger($decision, 'review');
        }

        $maxBytes = ((float) ($rules['max_size_mb'] ?? 0)) * 1024 * 1024;
        $size = (int) ($context['size_bytes'] ?? 0);
        if ($maxBytes > 0 && $size > $maxBytes) {
            $labels[] = 'oversize';
            $decision = 'reject';
        }

        return [
            'decision' => $decision,
            'labels' => $labels,
            'score' => $decision === 'reject' ? 1.0 : ($decision === 'review' ? 0.5 : 0.0),
        ];
    }

    /** 调用后台配置的第三方审核 API；请求与响应映射均可配置。 */
    private function thirdPartyCheck(string $subject, ?ModerationConfig $config, array $context): array
    {
        $empty = ['decision' => 'pass', 'labels' => [], 'score' => null, 'raw' => null, 'failed' => false];

        if (! $config || blank($config->endpoint)) {
            return ['decision' => 'pass', 'labels' => [], 'score' => null, 'raw' => ['reason' => 'endpoint_not_configured'], 'failed' => true];
        }

        $secret = $config->credentials_encrypted
            ? $this->credentials->decryptString($config->credentials_encrypted)
            : '';

        try {
            $request = Http::timeout((int) config('moderation.timeout', 10))
                ->acceptJson()
                ->asJson();

            $request = match ($config->auth_type) {
                'bearer' => $request->withToken($secret),
                'api_key' => $request->withHeaders(['X-Api-Key' => $secret, 'Authorization' => 'Bearer '.$secret]),
                default => $request,
            };

            $imageUrl = $this->publicUrl($subject);
            $payload = $this->renderTemplate($config->request_template ?? [], [
                'image_url' => $imageUrl,
                'subject' => $subject,
                'tenant_id' => $context['tenant_id'] ?? null,
                'scene' => $context['scene'] ?? null,
                'note' => $context['note'] ?? null,
            ]);
            if (! $payload) {
                $payload = ['image_url' => $imageUrl];
            }

            $response = $request->post($config->endpoint, $payload);
            $json = $response->json() ?? [];
            $raw = [
                'http_status' => $response->status(),
                'body' => is_array($json) ? array_slice($json, 0, 20, true) : null,
            ];

            if (! $response->successful()) {
                return ['decision' => 'pass', 'labels' => [], 'score' => null, 'raw' => $raw, 'failed' => true];
            }

            $mapping = $config->response_mapping ?? [];
            $decisionRaw = $mapping['decision_path'] ?? null
                ? data_get($json, $mapping['decision_path'])
                : null;
            $score = $mapping['score_path'] ?? null
                ? data_get($json, $mapping['score_path'])
                : null;
            $labels = $mapping['labels_path'] ?? null
                ? data_get($json, $mapping['labels_path'])
                : [];
            $threshold = (float) ($mapping['threshold'] ?? 0.8);

            $decision = $this->normalizeDecision($decisionRaw, $score, $threshold);

            return [
                'decision' => $decision,
                'labels' => is_array($labels) ? array_values(array_map('strval', $labels)) : (array) $labels,
                'score' => is_numeric($score) ? (float) $score : null,
                'raw' => $raw,
                'failed' => false,
            ];
        } catch (Throwable $e) {
            return [
                'decision' => 'pass',
                'labels' => [],
                'score' => null,
                'raw' => ['error' => mb_strcut($e->getMessage(), 0, 200)],
                'failed' => true,
            ];
        }
    }

    /** 把供应商各异的返回值归一化到 pass/review/reject。 */
    private function normalizeDecision(mixed $raw, mixed $score, float $threshold): string
    {
        if (is_bool($raw)) {
            return $raw ? 'pass' : 'reject';
        }
        if (is_string($raw)) {
            return match (strtolower(trim($raw))) {
                'pass', 'passed', 'normal', 'ok', '合规', '正常', '通过' => 'pass',
                'reject', 'block', 'blocked', 'violation', '违规', '不通过', '拦截' => 'reject',
                'review', 'suspect', 'suspicious', '疑似', '待复核', '人工' => 'review',
                default => '',
            } ?: (is_numeric($score) && (float) $score >= $threshold ? 'reject' : 'pass');
        }
        if (is_numeric($raw)) {
            return (float) $raw >= $threshold ? 'reject' : 'pass';
        }

        return is_numeric($score) && (float) $score >= $threshold ? 'reject' : 'pass';
    }

    /** 递归替换模板中的 {{key}} 占位符，未提供的占位符置空。 */
    private function renderTemplate(array $template, array $vars): array
    {
        $render = function (mixed $value) use (&$render, $vars): mixed {
            if (is_array($value)) {
                return array_map($render, $value);
            }
            if (! is_string($value)) {
                return $value;
            }
            return preg_replace_callback('/\{\{(\w+)\}\}/', fn ($m) => $vars[$m[1]] ?? '', $value);
        };

        return $render($template);
    }

    private function publicUrl(string $subject): string
    {
        if (filter_var($subject, FILTER_VALIDATE_URL)) {
            return $subject;
        }

        return url(\Illuminate\Support\Facades\Storage::url($subject));
    }

    /** 决策取更严格的一方：reject > review > pass。 */
    private function stronger(string $a, string $b): string
    {
        $rank = ['pass' => 0, 'review' => 1, 'reject' => 2];

        return ($rank[$a] ?? 0) >= ($rank[$b] ?? 0) ? $a : $b;
    }

    private function persist(array $result, string $subject, array $context): array
    {
        $audit = ContentAudit::create([
            'tenant_id' => $context['tenant_id'] ?? null,
            'image_id' => $context['image_id'] ?? null,
            'batch_id' => $context['batch_id'] ?? null,
            'customer_id' => $context['customer_id'] ?? null,
            'source' => $context['source'] ?? 'manual',
            'subject' => mb_strcut($subject, 0, 500),
            'decision' => $result['decision'],
            'score' => $result['score'],
            'labels' => $result['labels'],
            'mode' => $result['mode'],
            'provider' => $result['provider'],
            'raw' => $result['raw'],
            'status' => $result['decision'] === 'pass' ? 'done' : 'pending_handled',
        ]);

        $result['audit_id'] = $audit->id;

        return $result;
    }

    private function passthrough(string $reason): array
    {
        return [
            'decision' => 'pass', 'score' => null, 'labels' => [], 'mode' => 'disabled',
            'provider' => null, 'raw' => ['reason' => $reason], 'audit_id' => null,
        ];
    }

    /** 人工复核：approve 放行 / reject 维持拦截，均留审计记录。 */
    public function handle(ContentAudit $audit, string $action, ?int $operatorId = null, ?string $note = null): ContentAudit
    {
        $audit->update([
            'status' => 'done',
            'decision' => $action === 'reject' ? 'reject' : 'pass',
            'handled_by' => $operatorId,
            'handled_at' => now(),
            'handle_note' => $note,
        ]);

        return $audit->refresh();
    }
}
