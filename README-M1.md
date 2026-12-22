# AI 修图系统 — M1 交付说明

## 已完成内容

### 1. 项目骨架
- Laravel 12.12.2 + PHP 8.3+，依赖：`laravel/sanctum`（API 鉴权）、`spatie/laravel-permission`（RBAC）。
- 队列驱动：database（本地/开发）；生产 Linux 服务器可加装 `pcntl/posix` 后启用 Horizon。
- 统一 API 异常响应格式（`bootstrap/app.php`）。

### 2. 数据库设计
- 24 个迁移文件，覆盖组织权限、AI 配置、生产链路、客户交易、合规运营、系统支撑 6 组。
- 15 项修图能力字典通过 Seeder 初始化。
- 详见 `docs/数据库设计.md`。

### 3. 核心代码
- **Models**：16 个业务模型 + User 改造（多租户/角色/API Token）。
- **Enums**：TaskStatus、CapabilityCode、BatchStatus、RouteStrategy。
- **Services**：AiProviderAdapter 接口（M2 实现）、CredentialService（密钥加密）、NoGenerator（单号）。
- **Traits**：BelongsToTenant（全局作用域自动隔离租户数据）。
- **路由**：
  - `POST /api/v1/auth/login` 登录
  - `POST /api/v1/auth/logout` 登出
  - `GET  /api/v1/auth/me` 当前用户
  - `GET  /api/v1/capabilities` 能力字典（需鉴权）
  - `GET  /api/v1/health` 健康检查

### 4. 测试
- `tests/Feature/ApiSmokeTest.php`：健康检查、登录成功/失败、鉴权拦截，共 4 个用例全部通过（14 个断言）。

## 本地启动

```bash
cd ai-retouch
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

默认管理员：`admin@example.com` / `admin123456`（上线前必须修改）。

## 验证命令

```bash
php artisan test              # 全部测试
php artisan migrate:status    # 迁移状态
php artisan route:list --path=api
```

## 与后续阶段的衔接

| M1 预留 | M2 接入点 |
|---|---|
| `AiProviderAdapter` 接口 | 实现各第三方供应商适配器 |
| `ai_providers` / `ai_provider_capabilities` / `ai_routing_rules` 表 | AI 配置后台与路由决策 |
| `tasks` 表状态机与幂等键 | 任务队列与调用治理 |
| `label_configs` 表 | 导出时加显式/隐式标识 |
| `webhooks` 表 | 开放平台回调 |

## 尚未包含（按开发计划属于后续阶段）
- 四端前端工程（M1 只完成后端骨架与 API 契约）
- AI 供应商配置后台界面（M2）
- 批量上传与修图流水线（M3）
- 小程序与开放平台（M4）
- 合规标识的实际图片处理、监控报表、压测（M5）
