# Декомпозиция выручки

## Запуск

Нужен Docker с Compose. Образ: `ghcr.io/luckyskils/smirnovtech:latest`.

1. Создайте `.env` из примера и впишите в него `LLM_API_KEY`, `BASIC_AUTH_USER`, `BASIC_AUTH_PASSWORD` и `APP_KEY`:

   ```sh
   cp .env.example .env
   # APP_KEY — сгенерировать и вставить вывод в .env:
   docker run --rm ghcr.io/luckyskils/smirnovtech:latest php artisan key:generate --show
   ```

   Пока логин или пароль пусты, приложение отвечает 401 на все страницы.

2. Запустите:

   ```sh
   docker compose up -d
   ```

3. Откройте http://localhost:8080 и войдите с логином и паролем из `.env`. Если порт 8080 занят, задайте другой в `APP_PORT`.

### Проверка AI (evals)

Прогон кейсов `evals/cases.json` через настоящую модель (нужен `LLM_API_KEY`):

```sh
docker compose exec app php artisan evals:run --runs=3
```

Отчёт пишется в `docs/evals-report.md` внутри контейнера: `docker compose exec app cat docs/evals-report.md`.

### Сборка из исходников

Вместо готового образа из GHCR — собрать локально:

```sh
docker compose -f docker-compose.yml -f docker-compose.build.yml up -d --build
```
