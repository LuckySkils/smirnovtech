<?php

namespace Tests\Unit\Domain;

use App\Domain\Decomposition\ClientStatus as C;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\OperationSeed;
use App\Domain\Decomposition\PurchaseKind as K;
use App\Domain\Decomposition\Stage;
use App\Domain\Decomposition\StagePolicy;
use App\Domain\Decomposition\StageReasons;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SPEC §3.3 (v1.1): все ветки methodologyStage и taskStage, baseline_conflict. */
class StagePolicyTest extends TestCase
{
    use DomainFixtures;

    private function seed(bool $firstPurchase = false, bool $crm = false): OperationSeed
    {
        return new OperationSeed('opX', 'Операция X', 1_000_000, null, $crm, $firstPurchase, 'текст');
    }

    public static function methodologyCases(): array
    {
        return [
            'R1 new, первая покупка по baseline' => [C::New, K::FirstPurchase, true, Stage::Acquisition],
            'R3 lapsed' => [C::ExistingLapsed, K::Other, false, Stage::Reactivation],
            'R3 lapsed важнее механики' => [C::ExistingLapsed, K::ServiceRenewal, false, Stage::Reactivation],
            'R2 service_renewal' => [C::ExistingActive, K::ServiceRenewal, false, Stage::Retention],
            'R2 planned_replacement' => [C::ExistingActive, K::PlannedReplacement, false, Stage::Retention],
            'R2 при неизвестном клиенте' => [C::Unknown, K::ServiceRenewal, false, Stage::Retention],
            'R4 extra_core_product' => [C::ExistingActive, K::ExtraCoreProduct, false, Stage::Development],
            'R4 extra_comfort' => [C::ExistingActive, K::ExtraComfort, false, Stage::Development],
            'R6 active + other' => [C::ExistingActive, K::Other, false, Stage::Development],
            'иначе: active + unknown' => [C::ExistingActive, K::Unknown, false, Stage::Unclear],
            'иначе: unknown + other' => [C::Unknown, K::Other, false, Stage::Unclear],
            'иначе: unknown + unknown' => [C::Unknown, K::Unknown, false, Stage::Unclear],
            'v1.1 new для не первой покупки → unclear' => [C::New, K::ExtraCoreProduct, false, Stage::Unclear],
            'v1.1 first_purchase для не первой покупки → unclear' => [C::ExistingActive, K::FirstPurchase, false, Stage::Unclear],
        ];
    }

    #[DataProvider('methodologyCases')]
    public function test_methodology_stage(C $c, K $k, bool $firstPurchase, Stage $expected): void
    {
        $this->assertSame($expected, (new StagePolicy)->methodologyStage(new Facts($c, $k), $this->seed($firstPurchase)));
    }

    public static function taskCases(): array
    {
        return [
            'new + первая покупка → acquisition' => [C::New, K::FirstPurchase, true, false, Stage::Acquisition],
            'CRM-развитие → development' => [C::ExistingActive, K::ServiceRenewal, false, true, Stage::Development],
            'CRM-развитие при неизвестном клиенте' => [C::Unknown, K::Unknown, false, true, Stage::Development],
            'active → retention' => [C::ExistingActive, K::ExtraCoreProduct, false, false, Stage::Retention],
            'lapsed → retention' => [C::ExistingLapsed, K::Other, false, false, Stage::Retention],
            'v1.1 new, не первая покупка → retention' => [C::New, K::FirstPurchase, false, false, Stage::Retention],
            'unknown → unclear' => [C::Unknown, K::ServiceRenewal, false, false, Stage::Unclear],
        ];
    }

    #[DataProvider('taskCases')]
    public function test_task_stage(C $c, K $k, bool $firstPurchase, bool $crm, Stage $expected): void
    {
        $this->assertSame($expected, (new StagePolicy)->taskStage(new Facts($c, $k), $this->seed($firstPurchase, $crm)));
    }

    public function test_task_stage_ignores_mechanics_for_op1_to_op3(): void
    {
        $p = new StagePolicy;
        foreach ($this->baseline()->operations as $seed) {
            foreach ([K::ServiceRenewal, K::PlannedReplacement, K::ExtraCoreProduct, K::ExtraComfort, K::Other] as $k) {
                $this->assertSame(Stage::Retention, $p->taskStage(new Facts(C::ExistingActive, $k), $seed));
            }
        }
    }

    public static function conflictCases(): array
    {
        return [
            'first_purchase' => [C::ExistingActive, K::FirstPurchase],
            'client new' => [C::New, K::ExtraCoreProduct],
            'оба' => [C::New, K::FirstPurchase],
        ];
    }

    #[DataProvider('conflictCases')]
    public function test_baseline_conflict_for_op1_to_op3(C $c, K $k): void
    {
        $p = new StagePolicy;
        foreach (['op1', 'op2', 'op3'] as $id) {
            $seed = $this->baseline()->operation($id);
            $f = new Facts($c, $k);
            $this->assertNotNull($p->baselineConflict($f, $seed), $id);
            $this->assertSame(Stage::Unclear, $p->methodologyStage($f, $seed), $id);
            $this->assertSame(Stage::Retention, $p->taskStage($f, $seed), $id);
        }
    }

    public function test_no_conflict_for_consistent_facts_or_first_purchase_seed(): void
    {
        $p = new StagePolicy;
        $this->assertNull($p->baselineConflict(new Facts(C::ExistingActive, K::ServiceRenewal), $this->baseline()->operation('op1')));
        $this->assertNull($p->baselineConflict(new Facts(C::New, K::FirstPurchase), $this->seed(firstPurchase: true)));
    }

    // --- SPEC v1.9 п. 3: правило, по которому выведен этап по методологии ---

    public static function methodologyRuleCases(): array
    {
        return [
            'R1' => [C::New, K::FirstPurchase, true, 'R1'],
            'R2 renewal' => [C::ExistingActive, K::ServiceRenewal, false, 'R2'],
            'R2 replacement' => [C::ExistingActive, K::PlannedReplacement, false, 'R2'],
            'R3' => [C::ExistingLapsed, K::Other, false, 'R3'],
            'R4 extra_core_product' => [C::ExistingActive, K::ExtraCoreProduct, false, 'R4'],
            'R4 extra_comfort' => [C::ExistingActive, K::ExtraComfort, false, 'R4'],
            'R6 active + other' => [C::ExistingActive, K::Other, false, 'R6'],
            'unclear' => [C::ExistingActive, K::Unknown, false, null],
            'baseline_conflict' => [C::New, K::ExtraCoreProduct, false, null],
        ];
    }

    #[DataProvider('methodologyRuleCases')]
    public function test_v19_methodology_rule(C $c, K $k, bool $firstPurchase, ?string $expected): void
    {
        $this->assertSame($expected, (new StagePolicy)->methodologyRule(new Facts($c, $k), $this->seed($firstPurchase)));
    }

    public function test_v19_stage_reason_differs_for_r4_and_r6(): void
    {
        $r = new StageReasons;
        $this->assertSame('Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся', $r->methodology(Stage::Development, false, 'R4'));
        $this->assertSame('Развитие: прочая покупка действующего клиента (по методу исключения)', $r->methodology(Stage::Development, false, 'R6'));
        $this->assertSame('Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся', $r->methodology(Stage::Development));
        $this->assertSame('Удержание: событие по графику — продление или плановая замена', $r->methodology(Stage::Retention, false, 'R2'));
    }
}
