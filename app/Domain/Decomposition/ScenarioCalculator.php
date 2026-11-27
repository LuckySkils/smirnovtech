<?php

namespace App\Domain\Decomposition;

use InvalidArgumentException;

/**
 * Сценарий к цели сверху вниз, от денег (SPEC v1.1 §5.5, §6):
 * целевая прибыль → выручка → источники → штуки → лиды. Только целые числа.
 */
final class ScenarioCalculator
{
    public const LABELS = [
        'target_profit' => 'Целевая прибыль',
        'revenue' => 'Выручка',
        'new_revenue' => 'Выручка новых',
        'clients' => 'Клиенты',
        'leads' => 'Лиды',
        'retention_revenue' => 'Выручка удержания',
        'development_revenue' => 'Выручка развития',
        'development_units' => 'Покупки развития',
        'conversion' => 'Конверсия лид → клиент',
        'avg_new' => 'Средний чек новых',
        'avg_dev' => 'Средний чек развития',
    ];

    public function defaultInput(Decomposition $base, Baseline $b): ScenarioInput
    {
        return new ScenarioInput(
            targetProfit: $b->targetProfit,
            sharesBp: null,
            conversionBp: $b->conversionBp(),
            avgNew: $b->avgNew(),
            avgDev: $this->factAvgDev($base, $b),
        );
    }

    public function calculate(Decomposition $base, Baseline $b, ScenarioInput $in): ScenarioResult
    {
        $this->validate($in);

        $t = $b->revenueForProfit($in->targetProfit);
        $fixed = $base->revenue(Stage::Reactivation) + $base->unallocated;
        $pool = $t - $fixed;
        if ($pool < 0) {
            throw new InvalidArgumentException('Целевая выручка меньше постоянной части (возврат и не разнесено)');
        }

        $factNew = $base->revenue(Stage::Acquisition);
        $factRet = $base->revenue(Stage::Retention);
        $factDev = $base->revenue(Stage::Development);

        // Веса: введённые доли или фактические выручки источников (не округлённые доли).
        [$wNew, , $wDev] = $w = $in->sharesBp ?? [$factNew, $factRet, $factDev];
        $sumW = array_sum($w);
        if ($sumW <= 0) {
            throw new InvalidArgumentException('Нет базы для пропорций источников');
        }

        $new = IntMath::roundDiv($pool * $wNew, $sumW);
        $dev = IntMath::roundDiv($pool * $wDev, $sumW);
        $ret = $pool - $new - $dev; // остаток: сумма сходится рубль в рубль
        if ($ret < 0) {              // двойное округление вверх при нулевом весе удержания
            $dev += $ret;
            $ret = 0;
        }

        $clients = IntMath::ceilDiv($new, $in->avgNew);
        $leads = IntMath::ceilDiv($new * 10000, $in->avgNew * $in->conversionBp); // от неокруглённых клиентов
        $devUnits = IntMath::ceilDiv($dev, $in->avgDev);

        $values = [
            $this->value('target_profit', $in->targetProfit, $b->profit, 'rub'),
            $this->value('revenue', $t, $base->totalRevenue, 'rub'),
            $this->value('new_revenue', $new, $factNew, 'rub'),
            $this->value('clients', $clients, $b->newClients, 'count'),
            $this->value('leads', $leads, $b->leads, 'count'),
            $this->value('retention_revenue', $ret, $factRet, 'rub'),
            $this->value('development_revenue', $dev, $factDev, 'rub'),
            $this->value('development_units', $devUnits, $base->row(Stage::Development)?->units, 'count'),
            $this->value('conversion', $in->conversionBp, $b->conversionBp(), 'bp'),
            $this->value('avg_new', $in->avgNew, $b->avgNew(), 'rub'),
            $this->value('avg_dev', $in->avgDev, $this->factAvgDev($base, $b), 'rub'),
        ];

        $shareBp = [
            Stage::Acquisition->value => IntMath::shareBp($new, $t) ?? 0,
            Stage::Retention->value => IntMath::shareBp($ret, $t) ?? 0,
            Stage::Development->value => IntMath::shareBp($dev, $t) ?? 0,
        ];
        if ($base->row(Stage::Reactivation) !== null) {
            $shareBp[Stage::Reactivation->value] = IntMath::shareBp($base->revenue(Stage::Reactivation), $t) ?? 0;
        }
        $shareBp[Stage::Unclear->value] = IntMath::shareBp($base->unallocated, $t) ?? 0;

        return new ScenarioResult($t, $fixed, $values, $shareBp);
    }

    /** Отклонение (value − fact) / fact в bp; null, если факта нет или он 0 (факты не бывают отрицательными). */
    public static function deviationBp(int $value, ?int $fact): ?int
    {
        return $fact !== null && $fact > 0 ? IntMath::roundDiv(($value - $fact) * 10000, $fact) : null;
    }

    private function value(string $key, int $value, ?int $fact, string $unit): ScenarioValue
    {
        return new ScenarioValue($key, self::LABELS[$key], $value, $fact, self::deviationBp($value, $fact), $unit);
    }

    private function factAvgDev(Decomposition $base, Baseline $b): int
    {
        return $base->row(Stage::Development)?->avgCheck ?? $b->crmDevAvg();
    }

    private function validate(ScenarioInput $in): void
    {
        if ($in->targetProfit <= 0) {
            throw new InvalidArgumentException('Целевая прибыль должна быть больше 0');
        }
        if ($in->conversionBp <= 0) {
            throw new InvalidArgumentException('Конверсия должна быть больше 0');
        }
        if ($in->avgNew <= 0 || $in->avgDev <= 0) {
            throw new InvalidArgumentException('Средний чек должен быть больше 0');
        }
        if ($in->sharesBp !== null) {
            $s = $in->sharesBp;
            if (count($s) !== 3 || array_keys($s) !== [0, 1, 2]) {
                throw new InvalidArgumentException('Нужны три доли: новые, удержание, развитие');
            }
            foreach ($s as $share) {
                if (! is_int($share) || $share < 0) {
                    throw new InvalidArgumentException('Доли не могут быть отрицательными');
                }
            }
            if (array_sum($s) !== 10000) {
                throw new InvalidArgumentException('Сумма долей должна быть 100%');
            }
        }
    }
}
