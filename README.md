# AI 修图系统

面向影楼/摄影机构的商业 AI 修图系统后端。基于 Laravel 12，AI 能力统一通过第三方 API 调用，后台可配置供应商、模型映射、路由策略与调用治理参数。

## 当前进度

- **M1 ✅** 项目骨架、数据库设计、多租户/RBAC、认证 API
- **M2 ✅** AI 适配网关、Mock 供应商、路由与主备切换、调用治理、配置管理 API
- **M3 ✅** 工作台与批量修图流水线（去重建批、链式修图、进度、复核、打包下载、失败重试）
- **M4 ✅** 客户交付端、双渠道支付、开放平台 API 与 Webhook、UniApp 骨架、PHP SDK
- **M5 ⏳** 合规标识、监控报表与上线

## 文档

- [M1 交付说明](README-M1.md)
- [数据库设计](docs/数据库设计.md)
- [M2 配置操作手册](docs/M2-配置操作手册.md)
- [M3 工作台操作手册](docs/M3-工作台操作手册.md)
- [M4 开放平台开发者文档](docs/M4-开放平台开发者文档.md)
- [M4 客户交付端与支付手册](docs/M4-客户交付端与支付手册.md)

## 快速启动

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

默认管理员：`admin@example.com` / `admin123456`（上线前必须修改）。

Seeder 会初始化 15 项修图能力、Mock 联调供应商及默认路由规则，开箱即可调用 `/api/v1/gateway/retouch` 跑通模拟修图。

## 测试

```bash
php artisan test
```

当前 35 个测试全部通过（137 断言），涵盖网关治理、批量流水线、支付回调、开放平台签名鉴权。

## 核心 API

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/api/v1/auth/login` | 登录 |
| GET | `/api/v1/capabilities` | 能力字典 |
| POST | `/api/v1/gateway/retouch` | 提交修图任务 |
| GET | `/api/v1/gateway/tasks/{no}` | 查询任务 |
| GET/POST | `/api/v1/ai/providers` | AI 供应商配置 |
| GET/POST | `/api/v1/ai/routing-rules` | 路由策略配置 |
| GET/POST | `/api/v1/ai/mappings` | 模型映射配置 |
| GET/POST | `/api/v1/batches` | 批次列表 / 创建 |
| POST | `/api/v1/batches/{id}/images` | 批量录入图片（去重） |
| POST | `/api/v1/batches/{id}/start` | 启动批次（拆解入队） |
| GET | `/api/v1/batches/{id}/progress` | 进度统计 |
| GET | `/api/v1/batches/{id}/download` | 打包下载 ZIP |
| POST | `/api/v1/batches/{id}/retry-failed` | 失败重试 |

生产环境需启动队列消费者（并发闸门依赖 Redis 跨进程共享）：

```bash
CACHE_STORE=redis QUEUE_CONNECTION=database \
php artisan queue:work database --queue=retouch --tries=3 --timeout=300
```
