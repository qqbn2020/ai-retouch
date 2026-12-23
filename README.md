# AI 修图系统

面向影楼/摄影机构的商业 AI 修图系统后端。基于 Laravel 12，AI 能力统一通过第三方 API 调用，后台可配置供应商、模型映射、路由策略与调用治理参数；配套影楼工作台、客户交付端（UniApp 小程序 + H5）与开放平台 API，支持批量修图、双渠道支付与合作方系统对接。

## 当前进度

- **M1 ✅** 项目骨架、数据库设计、多租户/RBAC、认证 API
- **M2 ✅** AI 适配网关、Mock 供应商、路由与主备切换、调用治理、配置管理 API
- **M3 ✅** 工作台与批量修图流水线（去重建批、链式修图、进度、复核、打包下载、失败重试）
- **M4 ✅** 客户交付端、双渠道支付、开放平台 API 与 Webhook、UniApp 骨架、PHP SDK
- **M5 ⏳** 合规标识、监控报表与上线

## 技术栈

| 层面 | 选型 |
|---|---|
| 后端框架 | Laravel 12（PHP ^8.2） |
| 鉴权 | Sanctum（员工 Customer 双 guard）+ Spatie Permission（RBAC） |
| 队列/缓存 | Database queue（并发闸门依赖 Redis 跨进程共享） |
| 存储 | 本地文件系统 / 可替换为对象存储 |
| 支付 | 微信支付 V3 + 支付宝 RSA2（含沙箱适配器） |
| 开放平台 | AK/SK + HMAC-SHA256 签名鉴权 + Webhook 签名投递 |
| 客户端 | UniApp（Vue 3 + TypeScript + Vite，一套代码编译小程序与 H5） |
| 测试 | PHPUnit / Laravel Test（内存 SQLite） |

## 系统架构

系统分四个端，共用一套 Laravel 后端。**AI 适配网关是唯一的外部 AI 调用出口**，业务层不直接依赖任何具体供应商：

```
运营后台 ─┐
影楼工作台 ─┼─→ Laravel 后端 ─→ AI 适配网关 ─→ 第三方 AI API（可配置/主备切换）
客户交付端 ─┤        │              │
开放平台 API ─┘        │              └─→ 限流 · 熔断 · 重试 · 降级 · 成本记账
                       ├─→ MySQL/Redis
                       └─→ Webhook 回调（批次完成 / 支付成功）
```

- **运营后台**：AI 供应商/能力/模型映射/路由策略配置、任务监控、权限与门店、合规标识、开放平台客户端与 Webhook 管理。
- **影楼工作台**：批量上传去重、服务组合、单图微调、进度跟踪、原图/结果对比、ZIP 打包、失败重试、人工复核。
- **客户交付端**：下单支付、进度通知、预览确认、返修申请、收图下载、评价。
- **开放平台**：供既有系统对接的鉴权、任务/进度/结果接口与 Webhook 回调，附 PHP SDK。

## 项目结构

```
app/
├── Contracts/          # AiProviderAdapter、PaymentGateway 接口
├── Enums/              # 任务/批次状态、能力码、路由策略
├── Events/             # BatchProgressUpdated（Webhook 预留）
├── Http/
│   ├── Controllers/Api/# 各端控制器
│   └── Middleware/     # api.client 签名鉴权、staff 身份兜底
├── Jobs/               # ProcessImagePipeline（链式修图）
├── Models/             # 24 个业务模型 + Concerns（租户隔离 trait）
└── Services/
    ├── Ai/             # 适配器工厂、Mock、路由、熔断、网关
    ├── Batch/          # 批次服务、并发闸门
    ├── Payment/        # 微信/支付宝/沙箱适配器、签名验签、支付编排
    └── ...             # 凭证加密、单号生成、Webhook 分发
client/uni-app/         # UniApp 小程序 + H5 骨架
docs/                   # 各阶段交付文档
sdk/php/                # 开放平台 PHP SDK
database/migrations/    # 31 个迁移
tests/Feature/          # 功能测试
```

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

Seeder 会初始化 15 项修图能力、Mock 联调供应商及默认路由规则，开箱即可调用 `/api/v1/gateway/retouch` 跑通模拟修图。支付默认沙箱模式，客户验证码固定为 `123456`。

## 测试

```bash
php artisan test
```

当前 35 个测试全部通过（137 断言），涵盖网关治理、批量流水线、支付回调幂等与验签、开放平台签名鉴权、客户 token 隔离。

## 核心 API

所有接口以 `/api/v1` 为前缀。员工接口用 `auth:sanctum` + `staff`，客户接口用 `auth:customer`，开放平台用 AK/SK 签名，支付回调由渠道服务器调用并自行验签。完整清单与请求样例见下方文档。

**认证与公共**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/auth/login` | 员工登录 |
| GET | `/health` | 健康检查 |

**AI 网关与配置（员工）**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/gateway/retouch` | 提交修图任务 |
| GET | `/gateway/tasks/{no}` | 查询任务 |
| GET/POST | `/ai/providers` | AI 供应商配置 / 连通性测试 |
| GET/POST | `/ai/routing-rules` | 路由策略配置 |
| GET/POST | `/ai/mappings` | 模型映射配置 |
| GET/POST | `/ai/presets` | 参数预设配置 |

**影楼工作台（员工）**

| 方法 | 路径 | 说明 |
|---|---|---|
| GET/POST | `/batches` | 批次列表 / 创建 |
| POST | `/batches/{id}/images` | 批量录入图片（去重） |
| POST | `/batches/{id}/upload` | 上传图片（去重） |
| POST | `/batches/{id}/start` | 启动批次（拆解入队） |
| GET | `/batches/{id}/progress` | 进度统计 |
| GET | `/batches/{id}/results` | 结果列表 |
| GET | `/batches/{id}/download` | 打包下载 ZIP |
| POST | `/batches/{id}/retry-failed` | 失败重试 |
| POST | `/images/{id}/retouch` | 单图微调 |
| POST | `/images/{id}/review` | 复核 |

**客户交付端**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/customer/auth/send-code` | 发送验证码 |
| POST | `/customer/auth/login` | 客户登录 |
| GET/POST | `/customer/orders` | 订单列表 / 下单 |
| POST | `/customer/orders/{order}/pay` | 发起支付 |
| POST | `/customer/batches/{batch}/confirm` | 确认收图 |
| POST | `/customer/batches/{batch}/revision` | 申请返修 |
| POST | `/customer/batches/{batch}/review` | 评价 |
| GET | `/customer/notifications` | 通知列表 |

**支付回调**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/pay/wechat/notify` | 微信支付回调 |
| POST | `/pay/alipay/notify` | 支付宝回调 |
| POST | `/pay/sandbox/notify` | 沙箱回调 |

**开放平台（签名鉴权，路径为 `/api/v1/open/v1/...`）**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/open/v1/batches` | 创建修图批次 |
| GET | `/open/v1/capabilities` | 能力字典 |
| GET | `/open/v1/batches/{no}` | 批次详情 |
| GET | `/open/v1/batches/{no}/results` | 结果列表 |
| GET | `/open/v1/tasks/{no}` | 任务详情 |

## 合规说明

系统已预留 AI 生成合成内容标识配置（`label_configs` 表，显式 + 隐式标识），完整落地与内容审核在 M5 阶段实现。商用需遵守《人工智能生成合成内容标识办法》（2025-09-01 施行）：在输出图片添加显式标识、在文件元数据写入隐式标识；同时注意肖像权与个人信息保护，证件照能力严禁用于伪造证件。

## 生产部署

启动队列消费者；并发闸门依赖 Redis 跨进程共享，生产环境将 `CACHE_STORE` 设为 `redis`：

```bash
CACHE_STORE=redis QUEUE_CONNECTION=database \
php artisan queue:work database --queue=retouch --tries=3 --timeout=300
```

上线前还需：关闭支付沙箱并配置商户密钥、接入短信服务、配置小程序 appid、修改默认管理员密码。微信/支付宝适配器为生产接入骨架（签名验签工具已实现，真实商户 API 调用处标注 TODO，按手册补齐配置即可启用）。

## 文档

- [M1 交付说明](README-M1.md)
- [数据库设计](docs/数据库设计.md)
- [M2 配置操作手册](docs/M2-配置操作手册.md)
- [AI 供应商适配器接口文档](docs/AI供应商适配器接口文档.md)
- [M3 工作台操作手册](docs/M3-工作台操作手册.md)
- [M4 开放平台开发者文档](docs/M4-开放平台开发者文档.md)
- [M4 客户交付端与支付手册](docs/M4-客户交付端与支付手册.md)
