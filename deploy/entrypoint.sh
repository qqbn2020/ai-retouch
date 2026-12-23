#!/usr/bin/env bash
set -euo pipefail

cd /var/www

# 等待数据库就绪（最多 90 秒）
if [ "${DB_CONNECTION:-mysql}" = "mysql" ]; then
    echo "[entrypoint] 等待 MySQL ${DB_HOST:-mysql}:${DB_PORT:-3306} ..."
    for i in $(seq 1 30); do
        if mysqladmin ping -h "${DB_HOST:-mysql}" -P "${DB_PORT:-3306}" \
            -u "${DB_USERNAME:-root}" -p"${DB_PASSWORD:-}" --silent 2>/dev/null; then
            echo "[entrypoint] 数据库已就绪"
            break
        fi
        sleep 3
    done
fi

# 生产配置缓存（每次启动重建，避免挂载卷里残留旧配置）
php artisan config:clear || true
php artisan cache:clear || true

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link || true

echo "[entrypoint] 启动命令: $*"
exec "$@"
