<?php

namespace App\Contracts;

/**
 * 第三方 AI 供应商适配器统一接口。
 * M2 阶段为每个供应商实现此接口，业务层只依赖此契约，不直接调用外部 API。
 */
interface AiProviderAdapter
{
    /**
     * 提交一个修图任务，返回供应商侧任务 ID。
     *
     * @param  string  $capability  能力编码
     * @param  string  $imageUrl    可公开访问的图片 URL 或 data URI
     * @param  array  $params       调用参数
     * @param  string  $idempotencyKey 幂等键
     * @return array{task_id: string, status: string, raw: array}
     */
    public function submit(string $capability, string $imageUrl, array $params, string $idempotencyKey): array;

    /**
     * 查询任务结果。
     *
     * @return array{status: string, result_url: ?string, error: ?string, raw: array}
     */
    public function query(string $providerTaskId): array;

    /**
     * 连通性测试。
     */
    public function healthCheck(): bool;
}
