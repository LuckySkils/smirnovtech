<?php

namespace Tests\Unit\Domain;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Classification;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\DecompositionCalculator;
use App\Domain\Decomposition\Decomposition;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\StagePolicy;

/** Фикстуры SPEC §8.1: baseline из файла и операции op1–op3 с фактами. */
trait DomainFixtures
{
    protected const THRESHOLDS = ['w1_deviation_bp' => 2500, 'insight_new_share_bp' => 5000];

    protected function baseline(): Baseline
    {
        return Baseline::fromFile(__DIR__.'/../../../resources/methodology/baseline.json');
    }

    /** Варианты уточнения op3 (SPEC §8.1). */
    protected static function op3Facts(string $variant): Facts
    {
        return match ($variant) {
            'replacement' => new Facts(ClientStatus::ExistingActive, PurchaseKind::PlannedReplacement),
            'expansion' => new Facts(ClientStatus::ExistingActive, PurchaseKind::ExtraCoreProduct, 'сотрудник клиента'),
            'lapsed' => new Facts(ClientStatus::ExistingLapsed, PurchaseKind::Other),
            'unclear' => new Facts(ClientStatus::Unknown, PurchaseKind::Unknown),
        };
    }

    /** Операция с ответом модели (факты + этапы по StagePolicy) и заданным статусом. */
    protected function op(string $id, Facts $facts, OperationStatus $status = OperationStatus::Confirmed): Operation
    {
        $seed = $this->baseline()->operation($id);
        $p = new StagePolicy;

        return Operation::fresh($seed)->with(
            status: $status,
            classification: new Classification(
                facts: $facts,
                confidence: Confidence::High,
                rationale: 'тест',
                ruleIds: [],
                questions: [],
                scopeViolation: null,
                taskStage: $p->taskStage($facts, $seed),
                methodologyStage: $p->methodologyStage($facts, $seed),
                baselineConflict: $p->baselineConflict($facts, $seed),
            ),
        );
    }

    /** op1 — продление сервиса, op2 — доп. оборудование, op3 — по варианту. */
    protected function ops(string $op3 = 'replacement', OperationStatus $status = OperationStatus::Confirmed): array
    {
        return [
            $this->op('op1', new Facts(ClientStatus::ExistingActive, PurchaseKind::ServiceRenewal), $status),
            $this->op('op2', new Facts(ClientStatus::ExistingActive, PurchaseKind::ExtraCoreProduct, 'сотрудник клиента'), $status),
            $this->op('op3', self::op3Facts($op3), $status),
        ];
    }

    /** Операции в исходном состоянии: не разобраны. */
    protected function freshOps(): array
    {
        return array_map(Operation::fresh(...), $this->baseline()->operations);
    }

    protected function decompose(array $ops, Policy $view): Decomposition
    {
        return (new DecompositionCalculator(new StagePolicy))->calculate($this->baseline(), $ops, $view);
    }
}
