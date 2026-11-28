#!/bin/sh
set -e

cd /app

# Разовые команды (php artisan key:generate --show, php artisan evals:run и т. п.) —
# выполняем как есть: проверка APP_KEY и прогрев кешей нужны только веб-серверу.
if [ "$1" != "frankenphp" ]; then
    exec "$@"
fi

# storage/ — именованный том: структура каталогов могла не создаться (новый или старый том).
if ! mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs 2>/dev/null || [ ! -w storage/framework/sessions ]; then
    echo "ОШИБКА: storage/ недоступен для записи пользователю $(id -un) (uid $(id -u))." >&2
    echo "  Том создан старой версией образа? Пересоздайте его: docker compose down -v && docker compose up -d" >&2
    exit 1
fi

# APP_KEY: если задан в .env — используется он. Если пуст — генерируется один раз и хранится в томе
# storage (storage/app/.app_key), поэтому сессии и cookie переживают перезапуск и пересоздание контейнера.
if [ -z "$APP_KEY" ]; then
    KEY_FILE=storage/app/.app_key
    if [ ! -s "$KEY_FILE" ]; then
        php artisan key:generate --show --no-ansi > "$KEY_FILE.tmp"
        mv "$KEY_FILE.tmp" "$KEY_FILE"
        chmod 600 "$KEY_FILE"
        echo "APP_KEY не задан в .env — создан новый ключ и сохранён в томе storage ($KEY_FILE)." >&2
    fi
    APP_KEY=$(cat "$KEY_FILE")
    export APP_KEY
fi

# Конфигурация кешируется при старте — из переменных окружения контейнера.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
