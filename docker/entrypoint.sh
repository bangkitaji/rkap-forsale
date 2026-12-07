#!/bin/sh
set -e

# Ensure required writable directories exist on mounted volumes
mkdir -p \
    /app/storage/framework/cache/data \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/logs \
    /app/bootstrap/cache \
    /app/public/assets/img/brand/uploaded

# Link storage if not already present
if [ ! -L /app/public/storage ]; then
    php artisan storage:link --no-interaction || true
fi

# Cache configuration, routes, views, and events when booting web container
if [ "${RKAP_CACHE_ON_BOOT:-true}" = "true" ]; then
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction
fi

# Optional automatic database migration (enable explicitly via RKAP_AUTO_MIGRATE=true)
if [ "${RKAP_AUTO_MIGRATE:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
