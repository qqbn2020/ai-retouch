# AI 修图系统

面向影楼/摄影机构的商业 AI 修图系统后端。基于 Laravel 12，AI 能力统一通过第三方 API 调用，后台可配置供应商、模型映射、路由策略与调用治理参数；配套影楼工作台、客户交付端（UniApp 小程序 + H5）与开放平台 API，支持批量修图、双渠道支付与合作方系统对接。

## 当前进度

- **M1 ✅** 项目骨架、数据库设计、多租户/RBAC、认证 API
- **M2 ✅** AI 适配网关、Mock 供应商、路由与主备切换、调用治理、配置管理 API
- **M3 ✅** 工作台与批量修图流水线（去重建批、链式修图、进度、复核、打包下载、失败重试）
- **M4 ✅** 客户交付端、双渠道支付、开放平台 API 与 Webhook、UniApp 骨架、PHP SDK
- **M5 ✅** AI 显式/隐式标识、网关长任务轮询与额度、Scheduler/Webhook 补投/监控告警、运营后台与工作台 Web 前端、真实支付签名与 UniApp 功能补全
- **M6 ✅** 配置驱动的通用 HTTP 供应商适配器（后台可配协议即可接入真实第三方 API）、内容审核、组织门店/账号 RBAC、套餐计费与退款发票、素材模板与服务组合、四语言 SDK、压测与私有化部署脚本、后台前端补全
- **M7 ✅** 功能缺口补齐：开放平台 5 个核心接口与幂等键、异步单任务 Job、task.succeeded/task.failed 事件、任务监控/重试/重放/导出、审计日志与用量查询、能力字典增删、批次暂停恢复/优先级/分配、前端 3 页与 SDK 同步

## 技术栈

| 层面 | 选型 |
|---|---|
| 后端框架 | Laravel 12（PHP ^8.2） |
| 鉴权 | Sanctum（员工 / 客户双 guard + staff 身份兜底）+ Spatie Permission（RBAC） |
| 队列/缓存 | Database queue + Scheduler 定时调度（并发闸门依赖 Redis 跨进程共享） |
| 存储 | 本地文件系统 / 可替换为对象存储 |
| 支付 | 微信支付 V3（Native + JSAPI，RSA-SHA256 签名）+ 支付宝 RSA2 + 沙箱适配器 |
| 合规 | GD 显式水印 + PNG tEXt / JPEG XMP 隐式元数据标识 |
| 开放平台 | AK/SK + HMAC-SHA256 签名鉴权 + Webhook 签名投递 |
| 客户端 | 运营后台/工作台 Vue 3 + Element Plus + Vite；客户交付端 UniApp（小程序 + H5） |
| 测试 | PHPUnit / Laravel Test（内存 SQLite，88 个测试） |
| 部署 | Docker Compose（PHP-FPM + Nginx + MySQL + Redis + 队列 + 调度）、备份/恢复脚本 |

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

- **运营后台**：AI 供应商/协议配置/能力/模型映射/路由策略、组织门店与账号权限矩阵、套餐计费与退款发票、素材模板与服务组合、内容审核、任务监控、合规标识、开放平台客户端与 Webhook 管理。
- **影楼工作台**：批量上传去重、服务组合、单图微调、进度跟踪、原图/结果对比、ZIP 打包、失败重试、人工复核。
- **客户交付端**：下单支付、进度通知、预览确认、返修申请、收图下载、评价。
- **开放平台**：供既有系统对接的鉴权、任务/进度/结果接口与 Webhook 回调，附 PHP SDK。

## 项目结构

```
app/
├── Contracts/          # AiProviderAdapter、PaymentGateway 接口
├── Enums/              # 任务/批次状态、能力码、路由策略
├── Console/Commands/   # Webhook 补投、供应商探活、指标汇总、订阅用量同步
├── Events/             # BatchProgressUpdated
├── Http/
│   ├── Controllers/Api/# 各端控制器
│   └── Middleware/     # api.client 签名鉴权、staff 身份兜底
├── Jobs/               # ProcessImagePipeline、PollAiTask、ProcessSingleTask
├── Models/             # 32 个业务模型 + Concerns（租户隔离 trait）
└── Services/
    ├── Ai/             # 适配器工厂、Mock / 通用 HTTP 适配器、路由、熔断、网关、供应商并发
    ├── Batch/          # 批次服务、并发闸门
    ├── Billing/        # 套餐订阅、退款、发票、对账单
    ├── Compliance/     # AI 内容标识（水印 + 元数据）、内容审核
    ├── Payment/        # 微信/支付宝/沙箱适配器、签名验签、支付编排
    └── ...             # 额度、监控、凭证加密、单号、Webhook 分发
admin-web/              # 运营后台 + 工作台（Vue 3 + Element Plus，18 个页面）
client/uni-app/         # 客户交付端（小程序 + H5）
deploy/                 # Dockerfile、Compose、安装/备份/恢复脚本、生产环境样例
benchmark/              # k6 与无依赖 Node 并发压测脚本
docs/                   # 各阶段交付文档
sdk/                    # PHP / Python / Node.js / Java SDK + Postman 集合
database/migrations/    # 43 个迁移
routes/console.php      # 定时调度（4 条）
tests/Feature/          # 18 个功能测试文件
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

当前 88 个测试全部通过（446 断言），涵盖 AI 标识、网关治理与长任务轮询、额度与并发、调度与告警、批量流水线、支付回调幂等与真实签名验签、开放平台签名鉴权、客户 token 隔离、微信授权登录与签名下载；M6 新增覆盖内容审核（本地规则/第三方映射/人工复核）、通用 HTTP 供应商适配器（同步/异步/网关全链路）、组织门店与 RBAC、套餐订阅退款发票、素材模板与服务组合；M7 新增覆盖开放平台上传/单任务/幂等/取消/下载、任务事件、任务监控重试重放导出、审计日志、用量统计、能力字典与批次协作。

Windows 本机若 `php artisan test` 因 OpenSSL 熵源不可用跳过 3 个支付签名测试，改用 `vendor/bin/phpunit` 独立进程即可全量通过（详见 docs/M5-合规监控与交付说明.md）。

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
| GET | `/ai/protocol-template` | 通用 HTTP 适配器协议模板 |
| PUT | `/ai/providers/{id}` | 保存 `protocol_config` 即接入真实第三方 API |
| POST/DELETE | `/ai/capabilities`、`/ai/capabilities/{id}` | 能力字典新增 / 删除 |

**组织与计费（员工）**

| 方法 | 路径 | 说明 |
|---|---|---|
| GET/POST | `/org/tenants`、`/org/stores`、`/org/users` | 租户 / 门店 / 账号管理 |
| GET | `/org/roles`、`/org/permissions` | 角色与权限矩阵 |
| PUT | `/org/roles/{id}` | 同步角色权限 |
| GET/POST | `/billing/plans`、`/billing/subscriptions` | 套餐定义 / 订阅开通 |
| GET/POST | `/billing/refunds`、`/billing/invoices` | 退款 / 发票（含审批与开具） |
| GET | `/billing/statement` | 对账单 |
| GET/POST | `/materials/templates`、`/materials/packages` | 素材模板 / 服务组合 |
| GET/POST | `/admin/moderation/configs`、`/admin/moderation/records` | 审核配置 / 记录与人工复核 |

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
| POST | `/batches/{id}/pause`、`/resume`、`/priority`、`/assign` | 暂停 / 恢复 / 优先级 / 分配 |
| GET | `/usage/summary` | 本店额度、消耗明细与成本统计 |
| POST | `/images/{id}/retouch` | 单图微调 |
| POST | `/images/{id}/review` | 复核 |

**客户交付端**

| 方法 | 路径 | 说明 |
|---|---|---|
| POST | `/customer/auth/send-code` | 发送验证码 |
| POST | `/customer/auth/login` | 客户登录 |
| POST | `/customer/auth/wechat` | 微信小程序授权登录 + 手机号绑定 |
| POST | `/customer/uploads` | 上传原图 |
| GET/POST | `/customer/orders` | 订单列表 / 下单（可带服务、能力、图片） |
| POST | `/customer/orders/{order}/pay` | 发起支付（带 openid 走 JSAPI） |
| POST | `/customer/batches/{batch}/confirm` | 确认收图 |
| POST | `/customer/batches/{batch}/revision` | 申请返修 |
| POST | `/customer/batches/{batch}/review` | 评价 |
| GET | `/customer/batches/{batch}/downloads` | 带有效期的成品下载链接 |
| GET | `/customer/deliveries/{image}/download` | 签名下载成品图（公开、限时） |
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
| POST | `/open/v1/images` | 上传图片资产（返回 image_id） |
| POST | `/open/v1/batches` | 创建修图批次 |
| POST | `/open/v1/tasks` | 创建单任务（异步，支持幂等键） |
| POST | `/open/v1/tasks/{no}/cancel` | 取消排队任务 |
| GET | `/open/v1/capabilities` | 能力字典 |
| GET | `/open/v1/batches/{no}` | 批次详情 |
| GET | `/open/v1/batches/{no}/results` | 结果列表 |
| GET | `/open/v1/tasks/{no}` | 任务详情 |
| GET | `/open/v1/quota` | 额度查询 |
| GET | `/open/v1/results/{id}/download` | 签名成品下载链接 |

**运营监控与合规配置（员工）**

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/admin/dashboard` | 看板指标快照 |
| GET/POST | `/admin/alerts`、`/admin/alerts/check` | 告警列表 / 手动检查 |
| GET | `/admin/tasks`、`/admin/tasks/export` | 任务监控列表 / CSV 导出 |
| POST | `/admin/tasks/{id}/retry`、`/replay` | 手动重试 / 任务重放 |
| GET | `/admin/audit-logs` | 操作审计日志 |
| GET/PUT | `/admin/label-configs`、`/admin/label-configs/{id}` | AI 标识配置 |

## 合规说明

已按《人工智能生成合成内容标识办法》（2025-09-01 施行）落地双重标识：成品图由 `AiContentLabeler` 添加显式文字水印，并在 PNG `tEXt` / JPEG `APP1 XMP` 写入隐式元数据（属性、服务提供者编码、内容编号）；配置可在运营后台调整，更新留审计日志。内容审核模块已落地（`local` / `third_party` / `both` 三种模式，命中拦截、疑似转人工、记录留痕与后台复核），接入客户上传、批量流水线与单图直调。同时注意肖像权与个人信息保护，证件照能力严禁用于伪造证件。

## 生产部署

启动队列消费者；并发闸门依赖 Redis 跨进程共享，生产环境将 `CACHE_STORE` 设为 `redis`：

```bash
CACHE_STORE=redis QUEUE_CONNECTION=database \
php artisan queue:work database --queue=retouch_high,retouch --tries=3 --timeout=300

# 系统 cron：* * * * * php artisan schedule:run
# 运营后台：cd admin-web && npm install && npm run build
```

私有化部署可直接使用 `bash deploy/install.sh`（Docker Compose 一键拉起 app / nginx / mysql / redis / queue / scheduler），备份与恢复见 `deploy/backup.sh`、`deploy/restore.sh`；压测见 `benchmark/README.md`。详见 [M6 私有化部署与压测手册](docs/M6-私有化部署与压测手册.md)。

上线前还需：关闭支付沙箱并配置商户密钥、接入短信服务、配置小程序 appid 与订阅消息模板、配置 `AI_LABEL_FONT_PATH` 中文字体、`FILESYSTEM_DISK` 换成公网可访问的对象存储、修改默认管理员密码。微信 V3（Native/JSAPI）与支付宝 RSA2 的真实下单与签名验签均已实现；真实 AI API 无需写代码，按 [M6 真实供应商接入指南](docs/M6-真实供应商接入指南.md) 在后台填写协议配置即可接入。

## 文档

- [M1 交付说明](README-M1.md)
- [数据库设计](docs/数据库设计.md)
- [M2 配置操作手册](docs/M2-配置操作手册.md)
- [AI 供应商适配器接口文档](docs/AI供应商适配器接口文档.md)
- [M3 工作台操作手册](docs/M3-工作台操作手册.md)
- [M4 开放平台开发者文档](docs/M4-开放平台开发者文档.md)
- [M4 客户交付端与支付手册](docs/M4-客户交付端与支付手册.md)
- [M5 合规监控与交付说明](docs/M5-合规监控与交付说明.md)
- [M6 真实供应商接入指南](docs/M6-真实供应商接入指南.md)
- [M6 私有化部署与压测手册](docs/M6-私有化部署与压测手册.md)
- [M7 功能缺口核查与补齐说明](docs/M7-缺口补齐说明.md)
- [SDK 总览（PHP / Python / Node.js / Java / Postman）](sdk/README.md)
