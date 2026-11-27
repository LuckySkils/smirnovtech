#!/bin/sh
set -e

cd /app

# storage/ is a volume: make sure the directory tree exists.
mkdir -p storage/app/private storage/app/public \
    storage/framework/cache/data storage/framework/sessions storage/framework/views \
    storage/logs

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one: php artisan key:generate --show" >&2
    exit 1
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
