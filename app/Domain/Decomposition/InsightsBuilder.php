<?php

namespace App\Domain\Decomposition;

/**
 * «Выводы» и «Что сделать» под декомпозицией (SPEC §5.4). Детерминированные шаблоны, не LLM.
 * Порог доли новых — thresholds['insight_new_share_bp'].
 */
final class InsightsBuilder
{
    /** «в развитии», «в возврате»… */
    private const IN_STAGE = [
        'acquisition' => 'в привлечении',
        'retention' => 'в удержании',
        'development' => 'в развитии',
        'reactivation' => 'в возврате',
    ];

    /** «записаны в удержание»… */
    private const TO_STAGE = [
        'acquisition' => 'в привлечение',
        'retention' => 'в удержание',
        'development' => 'в развитие',
        'reactivation' => 'в возврат',
    ];

    private readonly DecompositionCalculator $calc;

    public function __construct(StagePolicy $policy = new StagePolicy)
    {
        $this->calc = new DecompositionCalculator($policy);
    }

    /**
     * @param Operation[] $ops
     * @param array{insight_new_share_bp:int} $thresholds
     */
    public function build(Decomposition $task, Decomposition $methodology, Policy $view, array $ops, PolicyDiff $diff, array $thresholds): Insights
    {
        $d = $view === Policy::Task ? $task : $methodology;

        return new Insights($this->conclusions($d, $diff, $thresholds), $this->actions($d, $view, $ops));
    }

    /** @return string[] */
    private function conclusions(Decomposition $d, PolicyDiff $diff, array $thresholds): array
    {
        $out = [];

        $newShare = $d->shareBp[Stage::Acquisition->value] ?? 0;
        if ($newShare > (int) $thresholds['insight_new_share_bp']) {
            $out[] = IntMath::percent($newShare).' выручки дают новые продажи: при падении притока выручка упадёт так же (низкая устойчивость)';
        }

        // Расхождение политик: суммы по парам «по заданию → по методологии», unclear не называем
        $pairs = [];
        foreach ($diff->items as $item) {
            if (! isset(self::IN_STAGE[$item->methodologyStage->value], self::TO_STAGE[$item->taskStage->value])) {
                continue;
            }
            $key = $item->taskStage->value.'>'.$item->methodologyStage->value;
            $pairs[$key] ??= [$item->taskStage, $item->methodologyStage, 0];
            $pairs[$key][2] += $item->amount;
        }
        foreach ($pairs as [$t, $m, $amount]) {
            $out[] = 'По методологии '.self::IN_STAGE[$m->value].' ещё '.IntMath::millions($amount)
                .' — сейчас они записаны '.self::TO_STAGE[$t->value];
        }

        $missing = [];
        foreach ($d->row(Stage::Retention)?->metrics ?? [] as $metric) {
            if ($metric->status === MetricStatus::ToCompute) {
                $missing[] = mb_strtolower($metric->label);
            }
        }
        if ($missing !== []) {
            $out[] = 'Не хватает данных, чтобы оценить удержание: '.implode(', ', $missing);
        }

        return $out;
    }

    /**
     * @param Operation[] $ops
     * @return string[]
     */
    private function actions(Decomposition $d, Policy $view, array $ops): array
    {
        $out = [];
        $byId = [];
        foreach ($ops as $op) {
            $byId[$op->seed->id] = $op;
        }

        $retentionIds = $d->row(Stage::Retention)?->operationIds ?? [];
        foreach ($retentionIds as $id) {
            if (isset($byId[$id]) && $byId[$id]->seed->quantity === null) {
                $out[] = 'Посчитать число продлений и базу клиентов на начало периода';
                break;
            }
        }

        $devNotInCrm = [];
        foreach ($ops as $op) {
            if (! $op->seed->crmMarkedDevelopment && $this->calc->stageOf($op, Policy::Methodology) === Stage::Development) {
                $devNotInCrm[] = $op->seed->id;
            }
        }
        if ($devNotInCrm !== []) {
            $out[] = 'Заводить такие покупки в воронку развития в CRM: '.implode(', ', $devNotInCrm);
        }

        if ($d->revenue(Stage::Development) > 0) {
            $out[] = 'Фиксировать число сотрудников клиента при квалификации — это ёмкость для развития';
        }

        foreach ($ops as $op) {
            if ($this->calc->stageOf($op, $view) === Stage::Unclear) {
                $out[] = 'Уточнить механику операции '.$op->seed->id;
            }
        }

        return $out;
    }
}
