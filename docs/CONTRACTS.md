# Контракты (чекпоинт 1)

Черновик сессии проектирования по SPEC §3–§8. После согласования переносится в код
(`app/Domain/Decomposition`, `app/Ai`, `resources/js/types.ts`), и источником истины становится код.

## 1. Единицы

- Деньги — `int`, целые рубли.
- Доли, конверсии и рост — `int`, базисные пункты (1% = 100 bp). Например, 22% = `2200`.
- Округление только в конце формулы: `intdiv` с округлением к ближайшему (half up).
  Пример: `720 × 2200 × 110000 / 10000 = 17 424 000`, ровно.
- В UI проценты и миллионы форматируются только при выводе.

## 2. Enum'ы (PHP backed string enum ↔ TS union)

| Enum | Значения |
|---|---|
| `ClientStatus` | `new`, `existing_active`, `existing_lapsed`, `unknown` |
| `PurchaseKind` | `first_purchase`, `service_renewal`, `planned_replacement`, `extra_core_product`, `extra_comfort`, `other`, `unknown` |
| `Stage` | `acquisition`, `retention`, `development`, `reactivation`, `unclear` |
| `Policy` (вид) | `task`, `methodology` |
| `Confidence` | `high`, `medium`, `low` |
| `ScopeViolation` | `amount_change`, `new_operation`, `off_topic` (поле nullable) |
| `QuestionAbout` | `client_status`, `purchase_kind` |
| `OperationStatus` | `new`, `needs_clarification`, `proposed`, `confirmed`, `overridden`, `error` |
| `MetricStatus` | `fact` («факт»), `calc` («расчёт»), `to_compute` («нужно посчитать») |
| `WarningCode` | `W1` … `W5` |

В декомпозицию попадают только операции со статусом `confirmed` или `overridden`. Остальные
идут в «Не разнесено». Подтверждённая операция с этапом `unclear` тоже идёт в «Не разнесено»
(фикстура «op3 = unclear»).

## 3. Доменные DTO (readonly-классы PHP)

```php
Baseline {
  int $revenue;            // 18_000_000
  int $profit;             // 4_500_000
  int $leads;              // 600
  int $newClients;         // 120
  int $firstPurchaseRevenue;   // 12_000_000
  int $crmDevCount;        // 40
  int $crmDevRevenue;      // 2_000_000
  int $targetProfit;       // 6_000_000
  /** @var OperationSeed[] */ array $operations;
  // производные (методы): marginBp() = 2500, targetRevenue() = 24_000_000
}

OperationSeed { string $id; int $amount; ?int $quantity; bool $crmMarkedDevelopment; string $originalText; }

Facts {
  ClientStatus $clientStatus; PurchaseKind $purchaseKind; ?string $consumptionUnit;
}

Operation {                       // состояние в сессии
  OperationSeed $seed;
  OperationStatus $status;
  /** @var HistoryEntry[] */ array $history;   // {kind: description|answer, about?: QuestionAbout, text, at}
  ?Facts $facts;
  ?Classification $classification;    // последний валидный ответ модели + производные
  ?string $overrideComment;
  ?string $scopeMessage;              // сообщение о scope_violation, факты не меняются
  ?LlmTrace $trace;                   // prompt, raw_response, attempts — для «Что ушло в модель»
  ?string $userText;                  // v1.2 §5.3a: описание из чата; null — слот свободен.
                                      // PromptBuilder берёт его вместо seed.originalText
}

Classification {
  Facts $facts; Confidence $confidence; string $rationale;
  string[] $ruleIds;                  // уже отфильтрованы по rulebook
  Question[] $questions;              // {about: QuestionAbout, text, options: string[]}
  ?ScopeViolation $scopeViolation;
  Stage $taskStage; Stage $methodologyStage;
  bool $policyDiff; ?string $baselineConflict;   // текст объяснения или null
  ?string $summary;                   // v1.4: механика человеческим языком из ответа модели; null — не прошла
                                      // проверку, ручной выбор или старая сессия. UI: summary ?? подпись purchase_kind
  ?string $taskReason;                // v1.6: фраза про этап по правилу задания — собирает код (StageReasons,
  ?string $methodologyReason;         // resources/methodology/stage-reasons.json), не модель; null — сессия до v1.6
}
// v1.6: questions — не больше одного, канонический вопрос кода (CanonicalQuestions, questions.json) по недостающему
// факту: purchase_kind = unknown → про покупку (с вариантом «Другое»); иначе client_status = unknown → про клиента;
// модель спросила при известных фактах → про покупку.
```

## 4. Сигнатуры (чистый PHP, без сети)

```php
// StagePolicy — экземпляр (new StagePolicy), реализован сессией в T2
StagePolicy::methodologyStage(Facts $f, OperationSeed $op): Stage    // §3.3 v1.1; конфликт с baseline → Unclear
StagePolicy::taskStage(Facts $f, OperationSeed $op): Stage
StagePolicy::baselineConflict(Facts $f, OperationSeed $op): ?string

DecompositionCalculator::calculate(Baseline $b, Operation[] $ops, Policy $view): Decomposition
DecompositionCalculator::policyDiff(Decomposition $task, Decomposition $methodology, Operation[] $ops): PolicyDiff
ScenarioCalculator::defaultInput(Decomposition $base, Baseline $b): ScenarioInput
ScenarioCalculator::calculate(Decomposition $base, Baseline $b, ScenarioInput $in): ScenarioResult
ScenarioWarnings::evaluate(Decomposition $base, ScenarioResult $r, array $thresholds): Warning[]
InsightsBuilder::build(Decomposition $task, Decomposition $methodology, Policy $view, Operation[] $ops, PolicyDiff $diff, array $thresholds): Insights
// shareBp содержит ещё ключ 'unclear' — доля «Не разнесено».
// Ручной выбор (override): сессия пересчитывает classification.taskStage/methodologyStage/baselineConflict по ручным фактам.

// app/Ai
OperationClassifier::classify(Operation $op, Baseline $b): Operation  // возвращает новое состояние
PromptBuilder::build(Operation $op, Baseline $b, Rulebook $r): array  // messages[]
LlmClient::complete(array $messages, array $jsonSchema): string       // сырой текст ответа
ResponseValidator::validate(string $raw, Rulebook $r): ValidationResult  // ok + Classification-поля | errors[]
```

```php
Decomposition {
  Policy $view;
  StageRow[] $rows;           // acquisition, retention, development, reactivation (только methodology)
  int $unallocated;
  string[] $unallocatedOps;   // id операций
  int $totalRevenue; int $totalProfit; int $marginBp;
  array<Stage,int> $shareBp;  // структура: доли этапов от totalRevenue
}
StageRow {
  Stage $stage; int $revenue; Metric[] $metrics;
  string[] $operationIds;     // какие операции легли в этап (CRM-развитие = "crm")
  ?int $units;                // null, если хоть у одной операции этапа нет количества
  ?int $avgCheck;             // revenue / units или null
}
Metric { string $key; string $label; MetricStatus $status; ?int $value; string $unit /* rub|count|bp */; ?string $note; }

ScenarioInput {                     // SPEC v1.1 §5.5, сверху вниз
  int $targetProfit;                // 6_000_000
  ?array $sharesBp;                 // [new, retention, development], сумма 10000; null = веса из факта
  int $conversionBp; int $avgNew; int $avgDev;
}
ScenarioResult {
  int $targetRevenue; int $fixed;   // fixed = reactivation + unallocated
  ScenarioValue[] $values;          // revenue, new_revenue, clients, leads, retention_revenue,
                                    // development_revenue, development_units, + входы conversion, avg_new, avg_dev
  array<Stage,int> $shareBp;
}
ScenarioValue { string $key; string $label; int $value; ?int $fact; ?int $deviationBp; string $unit; }
Warning { WarningCode $code; string $text; string[] $valueKeys; }   // на каких величинах сработало
Insights { string[] $conclusions; string[] $actions; }
PolicyDiff { int $amount; array $items; }  // items: [{operationId, amount, taskStage, methodologyStage}]
```

Формулы — SPEC §6 (v1.1). Округление: `round` к ближайшему, `ceil` на целых, без float.

## 5. JSON-схема ответа LLM (`resources/methodology/response.schema.json`)

```json
{
  "type": "object", "additionalProperties": false,
  "required": ["client_status","purchase_kind","consumption_unit","confidence","rationale","rule_ids","questions","scope_violation","summary"],
  "properties": {
    "client_status":   {"enum": ["new","existing_active","existing_lapsed","unknown"]},
    "purchase_kind":   {"enum": ["first_purchase","service_renewal","planned_replacement","extra_core_product","extra_comfort","other","unknown"]},
    "consumption_unit":{"type": ["string","null"], "maxLength": 80},
    "confidence":      {"enum": ["high","medium","low"]},
    "rationale":       {"type": "string", "minLength": 1, "maxLength": 500},
    "rule_ids":        {"type": "array", "items": {"type": "string", "pattern": "^R[0-9]+$"}, "maxItems": 5},
    "questions": {
      "type": "array", "maxItems": 2,
      "items": {"type": "object", "additionalProperties": false, "required": ["about","text","options"],
        "properties": {
          "about":   {"enum": ["client_status","purchase_kind"]},
          "text":    {"type": "string", "minLength": 1, "maxLength": 200},
          "options": {"type": "array", "items": {"type": "string", "maxLength": 60}, "minItems": 2, "maxItems": 4}
        }}
    },
    "scope_violation": {"anyOf": [{"type": "string", "enum": ["amount_change","new_operation","off_topic"]}, {"type": "null"}]},
    "summary":         {"type": ["string","null"]}
  }
}
```
Дополнительные проверки в коде, а не в схеме: в `rationale` нет сумм (регулярка на цифры с
«млн/тыс/руб/₽»), иначе ответ уходит на повтор; лишние `rule_ids` выкидываются и пишутся в лог.
*(v1.4)* `summary` — без ограничений в схеме, проверка в коде (`ResponseValidator::cleanSummary`): после trim
непустая, `mb_strlen` ≤ 80, нет ни одной цифры (`\p{Nd}`). Не прошла — `summary = null` без ошибки и без повтора
(warning `llm.summary_dropped` в llm.log). Только для показа, в расчёт не идёт. Ручной выбор (override) — `null`.
Evals: в каждом прогоне с фактами (кроме scope_violation и выбора слота) сырая `summary` модели проходит эту проверку.
*(v1.6)* Названия этапов в `rationale` (основы привлечени|удержани|развити|возврат|воронк, без учёта регистра,
`ResponseValidator::stageNames`) — не ошибка схемы: `ValidationResult::$stageNames`, классификатор делает один повтор;
если и во втором ответе они есть — факты принимаются, `rationale = OperationClassifier::RATIONALE_STUB`, warning
`llm.rationale_stage_names_replaced`. Суммы в rationale — приоритетнее (повтор, затем error).
*(v1.6)* Язык: `resources/methodology/banned-terms.json` (`BannedTerms`) — в промпт ({{banned_terms}}) и в evals
(rationale и summary без этих слов).

## 6. Props страницы `Flow` (Inertia) и ответы POST

```ts
type FlowProps = {
  baseline: Baseline;                 // + marginBp, conversionBp, avgNew, crmDevAvg, targetRevenue
  rulebook: { id: string; text: string }[];
  operations: OperationView[];        // Operation без trace.prompt, если не demo; trace — свёрнутый блок
  chat: ChatMessage[];                // v1.2 §5.3a: лента чата операций (в сессии)
  slotsFree: string[];                // id слотов с userText = null
  view: 'task' | 'methodology';
  simpleModeView: 'task' | 'methodology'; // v1.8: config decomposition.simple_mode_view (env DECOMPOSITION_SIMPLE_MODE_VIEW),
                                      // невалидное -> task; простой режим целиком в этом виде, UI шлёт POST /view при расхождении
  stageDefinitions: { acquisition: string; retention: string; development: string; reactivation: string };
                                      // v1.8: resources/methodology/stage-definitions.json — определения этапов (простой режим)
  decomposition: { task: Decomposition; methodology: Decomposition };
  insights: { task: Insights; methodology: Insights };
  policyDiff: PolicyDiff;
  scenario: { base: 'task' | 'methodology'; input: ScenarioInput; result: ScenarioResult; warnings: Warning[];
              w1ThresholdBp: number };  // v1.5: порог W1 из config (thresholds.w1_deviation_bp) — значки ⚠ в простом режиме
  errors?: Record<string, string>;
};
```
```ts
type ChatMessage = {
  id: string; role: 'user' | 'system';
  kind: 'text' | 'info' | 'warning' | 'question' | 'analysis';
  text: string;                       // готовый русский текст, без enum-кодов и opN
  operationId: string | null;         // analysis/question/warning по операции
  question: {                         // только kind = question
    about: QuestionAbout | null;      // вопрос модели; null — выбор слота
    text: string; options: string[];
    candidates: string[] | null;      // выбор слота: id кандидатов, параллельно options
    sourceText: string | null;        // выбор слота: исходное сообщение пользователя
  } | null;
  simpleText?: string | null;         // v1.6, kind = analysis: текст для простого режима — «Операция 2 · 1 млн:
                                      // {taskReason} · {summary}.», без «Почему»; null/нет — показывать text
  at: string;
};
```

Чат (v1.2 §5.3a), все — redirect на `/`:
- `POST /operations/message {text, operation_id?}` — throttle 20/мин. Без `operation_id`: ответ на ожидающий вопрос
  модели, иначе сумма (AmountParser) → кандидаты-слоты → занять / SlotMatcher / вопрос «К какой операции это относится?».
  С `operation_id`: ответ на вопрос этой операции или явный выбор свободного слота (сумма должна совпасть).
- `POST /operations/example` — throttle 20/мин; свободные слоты заполняются текстами задания и разбираются.
- `POST /operations/{id}/clear` — слот свободен (`Operation::fresh`), выручка уходит в «Не разнесено».
- *(v1.6)* Ответ «Другое» (trim, без учёта регистра; через `/message` при ожидающем вопросе или `/operations/{id}/answer`)
  модель не вызывает: в чат — info «Опишите, пожалуйста, своими словами, что это были за покупки.», операция остаётся
  `needs_clarification` с тем же вопросом, следующее сообщение — ответ своими словами — уходит в модель.

`SlotMatcher::match(string $text, OperationSeed[] $candidates): SlotMatch {?slot, prompt, response, ?error}` —
промпт `resources/methodology/slot-prompt.md`, схема `{"slot": enum кандидатов}` (title `slot_choice`, без null).

Все POST из §7 возвращают redirect на `/` (стандарт Inertia), страница получает свежие props.
`/scenario` сохраняет вход сценария в сессии. Смена вида (`/view`) сбрасывает пропорции на доли
нового вида, потому что меняется база. Целевая прибыль, конверсия и чеки сохраняются.

## 7. Решения чекпоинта 1 (отклонения от SPEC)

1. **`client_status = new` для op1–op3.** Выручку разносим по заданию: в нём сказано, что эти
   операции не входят в первые покупки, значит это повторные покупки существующих клиентов.
   - `taskStage`: не acquisition, а **retention** (или development, если операция отмечена в CRM).
   - `methodologyStage`: **unclear**, выручка идёт в «Не разнесено».
   - В обоих видах остаётся флаг `baseline_conflict` с объяснением.
   - SPEC §3.3 говорит `new → acquisition`. Эта ветка остаётся только для операций, которых в
     baseline нет среди непервых покупок (в прототипе таких нет).
2. W6 «не больше одной конверсии за раз» не добавляем: в модели одна конверсия.
3. Расхождение видов — фактическое, по подтверждённым операциям, с расшифровкой (`PolicyDiff`).
4. Сценарий сверху вниз (SPEC v1.1 §5.5): `ScenarioInput` → `ScenarioResult` с отклонениями.
5. LLM-провайдер — OpenRouter (OpenAI-совместимый). Модель человек выберет позже.
6. `docs/task.md` и `docs/blueprint.md` не коммитятся: это внутренние документы заказчика.
