<?php

namespace App\Domain\Decomposition;

use InvalidArgumentException;

/**
 * Фраза про этап (SPEC v1.6 п. 3): её собирает код по шаблону из resources/methodology/stage-reasons.json,
 * а не модель. Модель описывает только саму покупку (rationale) — этапа она не знает.
 */
final class StageReasons
{
    /** @var array<string, array<string, string>> */
    private array $templates;

    public function __construct(?string $path = null)
    {
        $path ??= __DIR__.'/../../../resources/methodology/stage-reasons.json';
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException("Stage reasons not found: {$path}");
        }
        $this->templates = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /** «Удержание: повторная покупка действующих клиентов, в CRM не отмечена как развитие». */
    public function task(Stage $stage, bool $baselineConflict = false): string
    {
        return $this->pick('task', $stage, $baselineConflict);
    }

    /** «Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся». */
    public function methodology(Stage $stage, bool $baselineConflict = false): string
    {
        return $this->pick('methodology', $stage, $baselineConflict);
    }

    private function pick(string $policy, Stage $stage, bool $conflict): string
    {
        if ($conflict && isset($this->templates[$policy.'_baseline_conflict'][$stage->value])) {
            return $this->templates[$policy.'_baseline_conflict'][$stage->value];
        }

        return $this->templates[$policy][$stage->value] ?? $stage->label();
    }
}
