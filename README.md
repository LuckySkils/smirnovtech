# Декомпозиция выручки

## Запуск

Понадобится компьютер с Windows, macOS или Linux и интернет. Программировать не нужно.

### 1. Установите Docker

Скачайте **Docker Desktop**: https://docs.docker.com/get-docker/ — выберите свою систему и установите как обычную программу.
Запустите Docker Desktop и дождитесь внизу окна надписи **«Engine running»**.

### 2. Скачайте проект

1. Откройте страницу проекта: https://github.com/LuckySkils/smirnovtech
2. Нажмите зелёную кнопку **Code** → **Download ZIP**.
3. Распакуйте скачанный архив (правой кнопкой → «Извлечь всё» / двойной щелчок на macOS).
4. Откройте терминал в распакованной папке (в ней лежит файл `docker-compose.yml`):
   - **Windows:** правой кнопкой по папке → **«Открыть в Терминале»**;
   - **macOS:** правой кнопкой по папке → **«Службы»** → **«Новый терминал по адресу папки»**.

### 3. Настройте

В терминале выполните (работает и в Windows PowerShell):

```
cp .env.example .env
```

Откройте файл `.env` Блокнотом (или TextEdit на macOS) и заполните три строки после знака `=`:

| Строка | Что вписать |
|---|---|
| `LLM_API_KEY=` | Ключ OpenRouter: зарегистрируйтесь на https://openrouter.ai/keys, нажмите **Create Key**, скопируйте ключ |
| `BASIC_AUTH_USER=` | Любой логин, например `demo` |
| `BASIC_AUTH_PASSWORD=` | Любой пароль |

Остальное не трогайте. `APP_KEY` создаётся автоматически. Сохраните файл.

### 4. Запустите

```
docker compose up -d
```

Первый запуск занимает 1–2 минуты: Docker скачивает программу.

### 5. Откройте

Откройте в браузере http://localhost:8080 и введите логин и пароль из `.env`.

Если на шаге 4 появилась ошибка со словами **«port is already allocated»** или страница не открывается — порт 8080 занят другой программой. Замените в `.env` строку `APP_PORT=8080` на `APP_PORT=8090`, сохраните файл, повторите шаг 4 и откройте http://localhost:8090.

---

Остановить: `docker compose down`.
После правки `.env`: `docker compose up -d --force-recreate`.
Обновить до новой версии: `docker compose pull`, затем `docker compose up -d`.

## Для разработчика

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
