#!/usr/bin/env bash
# 从备份目录恢复：bash deploy/restore.sh deploy/backups/20261223_103000
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY="${ROOT}/deploy"
SRC="${1:-}"

[ -n "${SRC}" ] && [ -d "${SRC}" ] || { echo "用法: bash deploy/restore.sh <备份目录>" >&2; exit 1; }
[ -f "${SRC}/database.sql.gz" ] || { echo "备份缺少 database.sql.gz" >&2; exit 1; }

cd "${DEPLOY}"
set -a; . ./.env.production; set +a

if [ -f "${SRC}/SHA256SUMS" ]; then
    (cd "${SRC}" && sha256sum -c SHA256SUMS) || { echo "备份校验失败，中止恢复" >&2; exit 1; }
fi

echo "⚠️ 此操作将覆盖当前数据库与存储卷，请确保已另行备份现有数据。"
read -r -p "输入 YES 继续：" confirm
[ "${confirm}" = "YES" ] || { echo "已取消"; exit 0; }

echo "[1/2] 恢复 MySQL ..."
gunzip -c "${SRC}/database.sql.gz" | docker compose exec -T mysql mysql \
    -u root -p"${DB_PASSWORD:-airetouch_secret}" "${DB_DATABASE:-airetouch}"

echo "[2/2] 恢复存储卷 ..."
if [ -f "${SRC}/storage.tar.gz" ]; then
    VOLUME="${COMPOSE_PROJECT_NAME:-ai-retouch}_app-storage"
    docker run --rm -v "${VOLUME}":/target -v "${SRC}":/backup:ro alpine \
        sh -c "rm -rf /target/* && tar xzf /backup/storage.tar.gz -C /target"
fi

docker compose restart app queue scheduler nginx
echo "恢复完成"
