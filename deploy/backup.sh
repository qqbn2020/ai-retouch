#!/usr/bin/env bash
# 全量备份：MySQL 数据 + 存储卷（原图/成品/素材）
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY="${ROOT}/deploy"
cd "${DEPLOY}"

[ -f .env.production ] || { echo "缺少 deploy/.env.production" >&2; exit 1; }
set -a; . ./.env.production; set +a

STAMP="$(date +%Y%m%d_%H%M%S)"
OUT="${DEPLOY}/backups/${STAMP}"
mkdir -p "${OUT}"

echo "[1/2] 备份 MySQL ..."
docker compose exec -T mysql mysqldump \
    -u root -p"${DB_PASSWORD:-airetouch_secret}" \
    --single-transaction --routines --triggers \
    "${DB_DATABASE:-airetouch}" | gzip > "${OUT}/database.sql.gz"

echo "[2/2] 备份存储卷 ..."
VOLUME="${COMPOSE_PROJECT_NAME:-ai-retouch}_app-storage"
docker run --rm -v "${VOLUME}":/source:ro -v "${OUT}":/backup alpine \
    tar czf /backup/storage.tar.gz -C /source .

sha256sum "${OUT}"/* > "${OUT}/SHA256SUMS"
echo "备份完成：${OUT}"
