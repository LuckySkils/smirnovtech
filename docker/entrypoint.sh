#!/bin/sh
set -e

cd /app

# Разовые команды (php artisan key:generate --show, php artisan evals:run и т. п.) —
# выполняем как есть: проверка APP_KEY и прогрев кешей нужны только веб-серверу.
if [ "$1" != "frankenphp" ]; then
    exec "$@"
fi

if [ -z "$APP_KEY" ]; then
    echo "ОШИБКА: APP_KEY не задан. Сгенерируйте ключ и впишите его в .env:" >&2
    echo "  docker run --rm ghcr.io/luckyskils/smirnovtech:latest php artisan key:generate --show" >&2
    exit 1
fi

# storage/ — именованный том: структура каталогов могла не создаться (новый или старый том).
if ! mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs 2>/dev/null || [ ! -w storage/framework/sessions ]; then
    echo "ОШИБКА: storage/ недоступен для записи пользователю $(id -un) (uid $(id -u))." >&2
    echo "  Том создан старой версией образа? Пересоздайте его: docker compose down -v && docker compose up -d" >&2
    exit 1
fi

# Конфигурация кешируется при старте — из переменных окружения контейнера.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
