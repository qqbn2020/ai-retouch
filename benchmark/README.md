# 性能压测

## 两种方式

### 1. 无依赖 Node 压测（推荐先跑）

```bash
node benchmark/load-test.mjs \
  --url http://localhost:8080 --key ak_xxx --secret sk_xxx \
  --vus 20 --duration 30 --mode mixed
```

直接复用 `sdk/nodejs` 的签名实现，因此压测同时验证了 SDK 与服务端签名一致性。
`--mode read` 只压能力字典；`--mode mixed` 每轮先 GET 再 POST 创建批次。

### 2. k6（更完整的场景与阈值断言）

```bash
k6 run -e BASE_URL=http://localhost:8080 \
       -e APP_KEY=ak_xxx -e APP_SECRET=sk_xxx \
       benchmark/k6-openapi.js
```

内置阶梯加压（0→20→50→0 VU）、`http_req_failed < 1%`、`p95 < 800ms`、`p99 < 1500ms` 阈值，结束后写出 `benchmark/k6-summary.json`。

## 验收指标（建议）

| 指标 | 目标 |
|---|---|
| 读接口成功率 | ≥ 99.9% |
| 写接口成功率 | ≥ 99% |
| p95 延迟 | < 800 ms |
| p99 延迟 | < 1500 ms |
| 队列积压 | 压测结束后 10 分钟内归零 |
| 错误率突增 | 监控 `monitor:aggregate` 与告警去重生效 |

## 压测前检查

1. `CACHE_STORE=redis`、`QUEUE_CONNECTION=database`，队列消费者与调度器已启动
2. 关闭 `PAYMENT_SANDBOX` 之外不影响压测的无关外部调用；AI 供应商建议使用 `MockAdapter` 或 `Http::fake` 等价沙箱，避免产生真实费用
3. `FILESYSTEM_DISK` 使用对象存储或本地盘均可，但批量下载/ZIP 场景需单独测磁盘 IO
4. 压测数据使用独立租户，事后清理压测批次与 `usage_logs`

## 压测之外需关注

- 批量修图主瓶颈在第三方 AI API 与队列并发，不在 HTTP 层；应额外按 `AI_BATCH_CONCURRENCY` 逐步加压，观察 `AiProviderConcurrency` 与 `BatchConcurrency` 闸门是否生效
- 长任务轮询（`PollAiTask`）会持续占用队列槽位，需观察 `AI_POLL_MAX_ATTEMPTS` 与死信
- 生产建议把 `queue:work` 部署多副本并把 `CACHE_STORE` 指向同一 Redis 实例
