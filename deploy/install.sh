#!/usr/bin/env bash
# 私有化部署一键安装（在项目根目录执行：bash deploy/install.sh）
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY="${ROOT}/deploy"
cd "${ROOT}"

if ! command -v docker >/dev/null 2>&1; then
    echo "错误：未检测到 docker，请先安装 Docker 与 Compose 插件" >&2
    exit 1
fi

if [ ! -f "${DEPLOY}/.env.production" ]; then
    cp "${DEPLOY}/env.production.example" "${DEPLOY}/.env.production"
    echo "已生成 deploy/.env.production，请先填写 APP_KEY、数据库密码、支付密钥等"
fi

if ! grep -q '^APP_KEY=base64:' "${DEPLOY}/.env.production"; then
    echo "生成 APP_KEY ..."
    KEY="base64:$(openssl rand -base64 32)"
    sed -i "s|^APP_KEY=.*|APP_KEY=${KEY}|" "${DEPLOY}/.env.production"
fi

mkdir -p "${DEPLOY}/logs" "${DEPLOY}/backups"
cd "${DEPLOY}"

echo "构建镜像 ..."
docker compose build

echo "启动基础服务 ..."
docker compose up -d mysql redis
docker compose up -d app

echo "初始化数据库（迁移 + 基础数据） ..."
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan db:seed --force --class=DatabaseSeeder

echo "启动队列、调度与 Web 服务 ..."
docker compose up -d nginx queue scheduler

echo "部署完成："
docker compose ps
echo "访问 http://localhost:${HTTP_PORT:-8080}/api/v1/health 检查健康状态"
echo "默认管理员 admin@example.com / admin123456，请立即修改密码"
