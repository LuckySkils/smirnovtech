<?php

/*
 * Параметры декомпозиции и сценария (SPEC §5.4, §5.5). Типичная правка на демо — здесь.
 * Проценты — в bp (1% = 100).
 */
$fractionToBp = static function (mixed $value, float $default): int {
    $f = is_numeric($value) ? (float) $value : $default;
    if ($f <= 0 || $f > 10) {
        $f = $default;
    }

    return (int) round($f * 10000);
};

return [
    'baseline_path' => resource_path('methodology/baseline.json'),
    'rulebook_path' => resource_path('methodology/rulebook.md'),
    'schema_path' => resource_path('methodology/response.schema.json'),
    'prompt_path' => resource_path('methodology/prompt.md'),
    'stage_reasons_path' => resource_path('methodology/stage-reasons.json'),
    // SPEC v1.8 п. 3: определения этапов под строками декомпозиции в простом режиме.
    'stage_definitions_path' => resource_path('methodology/stage-definitions.json'),

    // SPEC v1.9 п. 2: в rule_ids ответа модели — только правила, по которым определяется этап по методологии.
    // Остальные правила rulebook (R7–R9) — контекст: валидатор выкидывает их из rule_ids с записью в лог.
    'classification_rule_ids' => ['R1', 'R2', 'R3', 'R4', 'R5', 'R6'],

    // Вид по умолчанию: task | methodology
    'default_view' => env('DECOMPOSITION_DEFAULT_VIEW', 'task'),

    // SPEC v1.8 п. 4: вид простого режима целиком (декомпозиция, свёрнутый шаг, сценарий): task | methodology.
    // Невалидное значение -> task.
    'simple_mode_view' => env('DECOMPOSITION_SIMPLE_MODE_VIEW', 'task'),

    // Пороги задаются долями (0.25 = 25%) в .env и переводятся в bp (1% = 100). Неверное значение → значение по умолчанию.
    'thresholds' => [
        // W1: отклонение от факта, после которого план считается оторванным от факта
        'w1_deviation_bp' => $fractionToBp(env('SCENARIO_W1_THRESHOLD'), 0.25),
        // Вывод «низкая устойчивость»: доля новых продаж в выручке больше этой
        'insight_new_share_bp' => $fractionToBp(env('INSIGHT_NEW_SHARE_THRESHOLD'), 0.5),
    ],
];
