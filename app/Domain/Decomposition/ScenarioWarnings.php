<?php

namespace App\Domain\Decomposition;

/**
 * Проверки реалистичности сценария (SPEC v1.1 §5.5): W1–W5, каждое называет величины,
 * на которых сработало. Пороги — из config/decomposition.php, передаются массивом.
 */
final class ScenarioWarnings
{
    /** Величины для W1. Целевая прибыль, выручка и выручка новых — сама цель, не проверяются. */
    private const W1_KEYS = [
        'clients', 'leads', 'retention_revenue', 'development_revenue', 'development_units',
        'conversion', 'avg_new', 'avg_dev',
    ];

    /**
     * @param array{w1_deviation_bp:int} $thresholds
     * @return Warning[]
     */
    public function evaluate(Decomposition $base, ScenarioResult $r, array $thresholds): array
    {
        $warnings = [];

        // W1 (v1.6): величина выросла к факту больше порога. Снижение — пессимистичное допущение, не подсвечиваем.
        $limit = (int) $thresholds['w1_deviation_bp'];
        $w1 = array_values(array_filter(
            self::W1_KEYS,
            fn (string $k) => ($d = $r->value($k)?->deviationBp) !== null && $d > $limit,
        ));
        if ($w1 !== []) {
            $warnings[] = new Warning(WarningCode::W1,
                'Цель без опоры на факт. В методологии шаг — от факта: 10→12%, 250→275 тыс.'.$this->named($r, $w1), $w1);
        }

        // W2: средний чек новых или развития выше факта
        $w2 = array_values(array_filter(['avg_new', 'avg_dev'], fn (string $k) => $this->aboveFact($r, $k)));
        if ($w2 !== []) {
            $warnings[] = new Warning(WarningCode::W2,
                'Есть ли клиенты, которые уже платят столько? Рост на величину инфляции — не рост.'.$this->named($r, $w2), $w2);
        }

        // W3: выручка развития выше факта
        if ($this->aboveFact($r, 'development_revenue')) {
            $warnings[] = new Warning(WarningCode::W3,
                'Ёмкость неизвестна: сколько сотрудников у клиентов и сколько уже оснащено?'.$this->named($r, ['development_revenue']),
                ['development_revenue']);
        }

        // W4: выручка удержания выше факта
        if ($this->aboveFact($r, 'retention_revenue')) {
            $warnings[] = new Warning(WarningCode::W4,
                'Нет базы на начало периода и конверсии в продление. При годовом цикле рост развития попадёт в удержание только в следующем году.'
                .$this->named($r, ['retention_revenue']),
                ['retention_revenue']);
        }

        // W5 (v1.6): доля новых выше факта. Обе доли — в одинаковой точности, целые проценты (half up),
        // сравнение строгое: 66,67% факта и 67% сценария — одно и то же «67%», W5 нет.
        $new = $r->value('new_revenue')?->value ?? 0;
        $factNew = $base->revenue(Stage::Acquisition);
        $factTotal = $base->totalRevenue;
        $t = $r->targetRevenue;
        if ($t > 0 && $factTotal > 0) {
            $from = IntMath::roundDiv($factNew * 100, $factTotal);
            $to = IntMath::roundDiv($new * 100, $t);
            if ($to > $from) {
                $warnings[] = new Warning(WarningCode::W5, "Устойчивость снизилась: доля новых {$from}% → {$to}%", ['new_revenue']);
            }
        }

        return $warnings;
    }

    private function aboveFact(ScenarioResult $r, string $key): bool
    {
        $v = $r->value($key);

        return $v !== null && $v->fact !== null && $v->value > $v->fact;
    }

    /** « (Клиенты +33%, Лиды +33%)» — на каких величинах сработало. */
    private function named(ScenarioResult $r, array $keys): string
    {
        $parts = [];
        foreach ($keys as $k) {
            $v = $r->value($k);
            $parts[] = $v->label.($v->deviationBp !== null ? ' '.IntMath::percent($v->deviationBp, true) : '');
        }

        return ' ('.implode(', ', $parts).')';
    }
}
