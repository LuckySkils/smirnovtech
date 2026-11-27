<?php

namespace App\Domain\Decomposition;

/**
 * Декомпозиция выручки по этапам (SPEC §5.4). Учитываются только подтверждённые операции
 * (confirmed/overridden); остальные и подтверждённые с этапом unclear — в «Не разнесено».
 */
final class DecompositionCalculator
{
    public const FIRST_PURCHASES = 'first';

    public const CRM_DEVELOPMENT = 'crm';

    public function __construct(private readonly StagePolicy $policy = new StagePolicy) {}

    /** Этап подтверждённой операции в выбранном виде; null — операция не учитывается. */
    public function stageOf(Operation $op, Policy $view): ?Stage
    {
        $facts = $op->facts();
        if (! $op->counts() || $facts === null) {
            return null;
        }

        return $view === Policy::Task
            ? $this->policy->taskStage($facts, $op->seed)
            : $this->policy->methodologyStage($facts, $op->seed);
    }

    /** @param Operation[] $ops */
    public function calculate(Baseline $b, array $ops, Policy $view): Decomposition
    {
        $stages = [Stage::Acquisition, Stage::Retention, Stage::Development];
        if ($view === Policy::Methodology) {
            $stages[] = Stage::Reactivation;
        }

        // items[stage] = [[id, revenue, quantity|null], ...]
        $items = array_fill_keys(array_map(fn (Stage $s) => $s->value, $stages), []);
        $items[Stage::Acquisition->value][] = [self::FIRST_PURCHASES, $b->firstPurchaseRevenue, $b->newClients];
        $items[Stage::Development->value][] = [self::CRM_DEVELOPMENT, $b->crmDevRevenue, $b->crmDevCount];

        $unallocated = 0;
        $unallocatedOps = [];
        foreach ($ops as $op) {
            $stage = $this->stageOf($op, $view);
            if ($stage === null || ! isset($items[$stage->value])) {
                $unallocated += $op->seed->amount;
                $unallocatedOps[] = $op->seed->id;

                continue;
            }
            $items[$stage->value][] = [$op->seed->id, $op->seed->amount, $op->seed->quantity];
        }

        $total = $b->revenue;
        $rows = [];
        $shareBp = [];
        foreach ($stages as $stage) {
            $rows[] = $row = $this->row($b, $stage, $items[$stage->value]);
            $shareBp[$stage->value] = IntMath::shareBp($row->revenue, $total) ?? 0;
        }
        $shareBp[Stage::Unclear->value] = IntMath::shareBp($unallocated, $total) ?? 0;

        $marginBp = $b->marginBp();

        return new Decomposition(
            view: $view,
            rows: $rows,
            unallocated: $unallocated,
            unallocatedOps: $unallocatedOps,
            totalRevenue: $total,
            totalProfit: IntMath::roundDiv($total * $marginBp, 10000),
            marginBp: $marginBp,
            shareBp: $shareBp,
        );
    }

    /**
     * Расхождение видов (SPEC §5.4 v1.1): подтверждённые операции, у которых этап по правилу
     * задания и по методологии разный. Неподтверждённые в обоих видах не разнесены → не входят.
     *
     * @param Operation[] $ops
     */
    public function policyDiff(Decomposition $task, Decomposition $methodology, array $ops): PolicyDiff
    {
        $amount = 0;
        $items = [];
        foreach ($ops as $op) {
            $t = $this->stageOf($op, Policy::Task);
            $m = $this->stageOf($op, Policy::Methodology);
            if ($t === null || $m === null || $t === $m) {
                continue;
            }
            $amount += $op->seed->amount;
            $items[] = new PolicyDiffItem($op->seed->id, $op->seed->amount, $t, $m);
        }

        return new PolicyDiff($amount, $items);
    }

    /** @param array<int, array{0:string,1:int,2:?int}> $items */
    private function row(Baseline $b, Stage $stage, array $items): StageRow
    {
        $revenue = array_sum(array_column($items, 1));
        $missing = [];
        $units = $items === [] ? null : 0;
        foreach ($items as [$id, , $qty]) {
            if ($qty === null) {
                $missing[] = $id;
            } elseif ($units !== null) {
                $units += $qty;
            }
        }
        if ($missing !== []) {
            $units = null;
        }
        $avgCheck = $units ? IntMath::roundDiv($revenue, $units) : null;
        $note = $missing === [] ? null : 'у операций '.implode(', ', $missing).' нет количества покупок';

        $revenueMetric = new Metric('revenue', 'Выручка', MetricStatus::Fact, $revenue, 'rub');

        $metrics = match ($stage) {
            Stage::Acquisition => $this->acquisitionMetrics($b, $revenue, $units, $avgCheck, $note, $revenueMetric),
            Stage::Retention => [
                new Metric('clients_start', 'Клиенты на начало периода', MetricStatus::ToCompute, null, 'count'),
                new Metric('churn', 'Отток', MetricStatus::ToCompute, null, 'bp'),
                new Metric('retention_conversion', 'Конверсия в удержание', MetricStatus::ToCompute, null, 'bp'),
                new Metric('avg_income', 'Средний доход с клиента', MetricStatus::ToCompute, null, 'rub'),
                $revenueMetric,
            ],
            Stage::Development => [
                $units === null
                    ? new Metric('purchases', 'Покупки', MetricStatus::ToCompute, null, 'count', $note)
                    : new Metric('purchases', 'Покупки', MetricStatus::Fact, $units, 'count'),
                $avgCheck === null
                    ? new Metric('avg_check', 'Средний чек', MetricStatus::ToCompute, null, 'rub', $note)
                    : new Metric('avg_check', 'Средний чек', MetricStatus::Calc, $avgCheck, 'rub', null,
                        'выручка / покупки = '.IntMath::number($revenue).' / '.$units),
                $revenueMetric,
            ],
            default => [$revenueMetric],
        };

        $ids = array_column($items, 0);

        return new StageRow($stage, $revenue, $metrics, $ids, $units, $avgCheck);
    }

    /** @return Metric[] */
    private function acquisitionMetrics(Baseline $b, int $revenue, ?int $units, ?int $avgCheck, ?string $note, Metric $revenueMetric): array
    {
        return [
            new Metric('leads', 'Лиды', MetricStatus::Fact, $b->leads, 'count'),
            new Metric('sql_conversion', 'Конверсия в SQL', MetricStatus::ToCompute, null, 'bp'),
            $units === null || $b->leads <= 0
                ? new Metric('conversion', 'Конверсия лид → клиент', MetricStatus::ToCompute, null, 'bp', $note)
                : new Metric('conversion', 'Конверсия лид → клиент', MetricStatus::Calc, IntMath::roundDiv($units * 10000, $b->leads), 'bp', null,
                    "клиенты / лиды = {$units} / {$b->leads}"),
            $units === null
                ? new Metric('new_clients', 'Новые клиенты', MetricStatus::ToCompute, null, 'count', $note)
                : new Metric('new_clients', 'Новые клиенты', MetricStatus::Fact, $units, 'count'),
            $avgCheck === null
                ? new Metric('avg_check', 'Средний чек', MetricStatus::ToCompute, null, 'rub', $note)
                : new Metric('avg_check', 'Средний чек', MetricStatus::Calc, $avgCheck, 'rub', null,
                    'выручка / клиенты = '.IntMath::number($revenue).' / '.$units),
            $revenueMetric,
        ];
    }
}
