# syntax=docker/dockerfile:1

# Образ без секретов: .env не копируется (.dockerignore), всё через переменные окружения.

# --- 1. Фронтенд (Vite) -------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app

# Сначала только манифесты — слой с node_modules кешируется, пока они не менялись
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
RUN npm run build

# --- 2. Общая база: FrankenPHP (PHP 8.4) --------------------------------------
FROM dunglas/frankenphp:1-php8.4 AS base

# Laravel без БД: хватает расширений официального PHP-образа (mbstring, openssl, ctype,
# tokenizer, fileinfo, dom, session) + opcache. intl/pcntl/pdo не нужны.
RUN install-php-extensions opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        'opcache.memory_consumption=128' \
        'opcache.max_accelerated_files=20000' \
        'expose_php=Off' \
        > "$PHP_INI_DIR/conf.d/zz-app.ini"

# --- 3. PHP-зависимости (Composer) --------------------------------------------
FROM base AS vendor
WORKDIR /app

# zip нужен только Composer'у для распаковки пакетов — в финальный образ не попадает
RUN install-php-extensions zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Сначала только composer.* — слой с vendor кешируется, пока зависимости не менялись
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts \
        --no-interaction --no-progress --prefer-dist

# Затем исходники: пересобрать автозагрузчик (с классами app/) и выполнить package:discover
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && php artisan package:discover --ansi

# --- 4. Рантайм ---------------------------------------------------------------
FROM base AS app
WORKDIR /app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

# Непривилегированный пользователь: порт 8080 не требует root.
# Caddy внутри FrankenPHP пишет в /data/caddy и /config/caddy.
ARG APP_UID=1000
RUN useradd --uid "${APP_UID}" --user-group --no-create-home --shell /usr/sbin/nologin app \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data/caddy /config/caddy

# Код + vendor (из стадии composer), собранный фронтенд (из стадии node)
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# Писать можно только в storage/ (том), bootstrap/cache (кеш конфигурации при старте)
# и docs/ (php artisan evals:run пишет отчёт в docs/evals-report.md)
RUN mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs bootstrap/cache docs \
    && chown -R app:app storage bootstrap/cache docs

USER app

EXPOSE 8080

# /up — встроенная проверка Laravel, открыта без Basic Auth (/ при включённом пароле отдаёт 401)
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/up") === false ? 1 : 0);'

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["frankenphp", "php-server", "--root", "/app/public", "--listen", ":8080"]
