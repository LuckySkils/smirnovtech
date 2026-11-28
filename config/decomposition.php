<?php

/*
 * Параметры декомпозиции и сценария (SPEC §5.4, §5.5). Типичная правка на демо — здесь.
 * Проценты — в bp (1% = 100).
 */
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

    'thresholds' => [
        // W1: любая величина сценария отклонилась от факта больше чем на столько
        'w1_deviation_bp' => 2500,
        // Вывод «низкая устойчивость»: доля новых продаж больше
        'insight_new_share_bp' => 5000,
    ],
];
