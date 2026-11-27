# PLAN (чекпоинт 2)

Источник требований — SPEC v1.1 и CONTRACTS.md. Ветки: каждый worker работает в своей ветке `feature/*` от `dev` в отдельном git worktree. Сессия проверяет результат, прогоняет тесты и мержит в `dev`. В `prod` — только после чекпоинта 5.

Общие файлы (`routes/web.php`, `composer.json`, `package.json`, `config/*`, `resources/js/types.ts`) меняет только сессия. Worker'у нужна зависимость → он пишет об этом в отчёте, сессия добавляет.

## Задачи

| # | Задача | Исполнитель | Зависит от | Оценка | Файлы |
|---|---|---|---|---|---|
| T1 | Каркас | W1 (subagent) | — | 40 мин | всё, кроме `app/Domain`, `app/Ai`, `resources/js/Pages` |
| T2 | Контракты в коде + данные | сессия | T1 | 20 мин | enum'ы, DTO, `types.ts`, `resources/methodology/*`, `config/decomposition.php` |
| T3 | Домен и расчёты | W2 (subagent) | T2 | 60 мин | `app/Domain/Decomposition`, `tests/Unit/Domain` |
| T4 | AI-слой и evals | W3 (subagent) | T2 | 60 мин | `app/Ai`, `app/Console/Commands/RunEvals.php`, `evals/`, `resources/methodology/prompt.md`, `tests/Unit/Ai` |
| T5 | UI на моках | W4 (subagent) | T2 | 60 мин | `resources/js/Pages`, `resources/js/components`, `resources/js/mocks` |
| T6 | Интеграция | сессия | T3, T4, T5 | 40 мин | `FlowController`, состояние в сессии, routes, feature-тесты |
| T7 | Прогон evals | сессия | T6 + модель и ключ | 20 мин | `docs/evals-report.md` |
| T8 | Деплой на NAS | сессия | T6 + SSH-доступ | 30 мин | Docker на NAS |
| T9 | Документы сдачи | сессия | T7 | 20 мин | README, DECISIONS, AI_LOG |

T3, T4 и T5 идут параллельно: файлы не пересекаются.

Критический путь: T1 → T2 → T3/T4/T5 → T6 → T7 → T8 → T9 ≈ **3 ч 50 мин**. Это на ~20 мин выше бюджета 3,5 ч. Резерв — T5: интерфейс без лишней полировки.

## Критерии приёмки

**T1 Каркас**
- Laravel 12 без стартер-кита, Inertia (`inertia-laravel` + `@inertiajs/react`), React, TypeScript, Vite.
- Без БД: сессии, кеш и очереди не используют базу (`SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`), миграций нет.
- `GET /` отдаёт пустую страницу `Flow` с заголовком.
- HTTP Basic Auth middleware на все маршруты, переменные `BASIC_AUTH_ENABLED` (по умолчанию `true`), `BASIC_AUTH_USER`, `BASIC_AUTH_PASSWORD`. Если включено, а логин или пароль пуст, — 401 всем. Если выключено — доступ открыт. Сравнение через `hash_equals`. Feature-тесты на все три режима.
- `php artisan test` зелёный, `npm run build` проходит, `npx tsc --noEmit` без ошибок.
- `Dockerfile` (FrankenPHP) + `docker-compose.yml` + `.env.example` с `LLM_*`. Docker локально не проверяется — его проверим на NAS в T8.

**T2 Контракты в коде**
- Enum'ы и DTO по CONTRACTS.md, `resources/js/types.ts` совпадает с PHP.
- `baseline.json`, `rulebook.md` (R1–R9), `response.schema.json`, `config/decomposition.php` (вид по умолчанию, пороги W1–W5 и выводов).

**T3 Домен**
- Сначала тесты §8.1 (декомпозиция, метрики, S0–S3 с наборами предупреждений, ветки `methodologyStage`/`taskStage`, `baseline_conflict`, расхождение), потом код.
- Ожидаемые значения в тестах буква в букву из SPEC. Менять их нельзя.
- В расчётах денег нет float, деления на ноль нет.
- Чистый PHP: никаких обращений к Laravel и сети внутри `app/Domain`.

**T4 AI**
- `LlmClient` для OpenRouter: `LLM_BASE_URL`, `LLM_API_KEY`, `LLM_MODEL`, timeout 30, temperature 0, `json_schema` или `json_object`.
- `ResponseValidator`: проверка по схеме (`opis/json-schema`), один повтор с текстом ошибки, фильтрация `rule_ids`, в `rationale` нет сумм.
- `OperationClassifier`: шаги §4.2, статусы, `scope_violation` не меняет факты.
- `<user_text>` в промпте, лог `storage/logs/llm.log` без ключа.
- Unit-тесты на подменённом `LlmClient`: валидные, битые и вредные ответы, повтор, статусы.
- `evals/cases.json` — 9 кейсов §8.2. `php artisan evals:run --runs=3` пишет `docs/evals-report.md`. Проверено на фейковом клиенте, настоящий прогон — T7.

**T5 UI**
- Секции 5.1–5.5 на русском по `FlowProps` из моков (`resources/js/mocks/*.json`, сгенерированы из фикстур).
- Все состояния карточки §5.3, переключатель вида, расшифровка расхождения, отклонения и предупреждения сценария.
- Бары на CSS, без библиотек графиков. `tsc` и `build` зелёные.

**T6 Интеграция**
- Маршруты §7, состояние в сессии, throttle 20 запросов в минуту на `/classify`.
- Feature-тесты: полный путь на фейковом LLM (разбор → вопрос → ответ → подтверждение → декомпозиция → сценарий), `/reset`.

**T7–T9** — чекпоинты 4 и 5, затем merge в `prod`.

## Чекпоинты с человеком
- **3** — после T3: расчёты зелёные.
- **4** — после T7: первый прогон evals.
- **5** — после T8: перед merge в `prod`.

## Блокеры
- T7: модель на OpenRouter и ключ в `.env`.
- T8: SSH-команда к NAS.
