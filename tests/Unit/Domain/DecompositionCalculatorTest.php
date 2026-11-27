<?php

namespace Tests\Unit\Domain;

use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\DecompositionCalculator;
use App\Domain\Decomposition\Decomposition;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\Metric;
use App\Domain\Decomposition\MetricStatus;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\Stage;
use App\Domain\Decomposition\StagePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SPEC §8.1: таблица декомпозиции, метрики, расхождение видов. */
class DecompositionCalculatorTest extends TestCase
{
    use DomainFixtures;

    private const M = 1_000_000;

    /** [новые, удержание, развитие, возврат, не разнесено] в млн ₽. */
    private function assertSplit(Decomposition $d, array $expected): void
    {
        [$new, $ret, $dev, $react, $unalloc] = $expected;
        $this->assertSame($new * self::M, $d->revenue(Stage::Acquisition), 'Новые');
        $this->assertSame($ret * self::M, $d->revenue(Stage::Retention), 'Удержание');
        $this->assertSame($dev * self::M, $d->revenue(Stage::Development), 'Развитие');
        $this->assertSame($react * self::M, $d->revenue(Stage::Reactivation), 'Возврат');
        $this->assertSame($unalloc * self::M, $d->unallocated, 'Не разнесено');
        $this->assertSame(18 * self::M, $d->totalRevenue);
        $this->assertSame(4_500_000, $d->totalProfit);
        $this->assertSame(2500, $d->marginBp);
    }

    private function metric(Decomposition $d, Stage $stage, string $key): Metric
    {
        foreach ($d->row($stage)->metrics as $m) {
            if ($m->key === $key) {
                return $m;
            }
        }
        $this->fail("Нет метрики {$stage->value}.{$key}");
    }

    // --- Таблица §8.1 ---

    public function test_nothing_confirmed(): void
    {
        foreach ([Policy::Task, Policy::Methodology] as $view) {
            $d = $this->decompose($this->freshOps(), $view);
            $this->assertSplit($d, [12, 0, 2, 0, 4]);
            $this->assertSame(['op1', 'op2', 'op3'], $d->unallocatedOps);
        }
    }

    public function test_proposed_but_not_confirmed_is_unallocated(): void
    {
        $d = $this->decompose($this->ops('replacement', OperationStatus::Proposed), Policy::Methodology);
        $this->assertSplit($d, [12, 0, 2, 0, 4]);
    }

    public static function op3Variants(): array
    {
        return [['replacement'], ['expansion'], ['lapsed']];
    }

    #[DataProvider('op3Variants')]
    public function test_task_all_confirmed(string $op3): void
    {
        $d = $this->decompose($this->ops($op3), Policy::Task);
        $this->assertSplit($d, [12, 4, 2, 0, 0]);
        $this->assertSame([], $d->unallocatedOps);
        $this->assertSame(['op1', 'op2', 'op3'], $d->row(Stage::Retention)->operationIds);
        $this->assertNull($d->row(Stage::Reactivation), 'в виде task возврата нет');
    }

    public function test_methodology_op3_replacement(): void
    {
        $d = $this->decompose($this->ops('replacement'), Policy::Methodology);
        $this->assertSplit($d, [12, 3, 3, 0, 0]);
        $this->assertNotNull($d->row(Stage::Reactivation));
        $this->assertSame(['op1', 'op3'], $d->row(Stage::Retention)->operationIds);
        $this->assertSame(['crm', 'op2'], $d->row(Stage::Development)->operationIds);
    }

    public function test_methodology_op3_expansion(): void
    {
        $this->assertSplit($this->decompose($this->ops('expansion'), Policy::Methodology), [12, 2, 4, 0, 0]);
    }

    public function test_methodology_op3_lapsed(): void
    {
        $d = $this->decompose($this->ops('lapsed'), Policy::Methodology);
        $this->assertSplit($d, [12, 2, 3, 1, 0]);
        $this->assertSame(['op3'], $d->row(Stage::Reactivation)->operationIds);
    }

    public function test_methodology_op3_unclear(): void
    {
        $d = $this->decompose($this->ops('unclear'), Policy::Methodology);
        $this->assertSplit($d, [12, 2, 3, 0, 1]);
        $this->assertSame(['op3'], $d->unallocatedOps);
    }

    public function test_overridden_counts_and_uses_override_facts(): void
    {
        $ops = $this->ops('unclear');
        $ops[2] = $ops[2]->with(
            status: OperationStatus::Overridden,
            overrideFacts: new Facts(ClientStatus::ExistingActive, PurchaseKind::ExtraCoreProduct),
            overrideComment: 'открыли филиал',
        );
        $this->assertSplit($this->decompose($ops, Policy::Methodology), [12, 2, 4, 0, 0]);
    }

    public function test_baseline_conflict_goes_to_retention_in_task_and_unallocated_in_methodology(): void
    {
        $ops = $this->ops();
        $ops[2] = $this->op('op3', new Facts(ClientStatus::New, PurchaseKind::FirstPurchase));
        $this->assertSplit($this->decompose($ops, Policy::Task), [12, 4, 2, 0, 0]);
        $this->assertSplit($this->decompose($ops, Policy::Methodology), [12, 2, 3, 0, 1]);
    }

    public function test_shares(): void
    {
        $d = $this->decompose($this->ops(), Policy::Task);
        $this->assertSame(6667, $d->shareBp['acquisition']);
        $this->assertSame(2222, $d->shareBp['retention']);
        $this->assertSame(1111, $d->shareBp['development']);
    }

    // --- Метрики §8.1 ---

    public function test_acquisition_metrics(): void
    {
        $d = $this->decompose($this->ops(), Policy::Task);
        $row = $d->row(Stage::Acquisition);
        $this->assertSame(['first'], $row->operationIds);
        $this->assertSame(120, $row->units);
        $this->assertSame(100_000, $row->avgCheck);

        $this->assertSame(
            ['leads', 'sql_conversion', 'conversion', 'new_clients', 'avg_check', 'revenue'],
            array_map(fn (Metric $m) => $m->key, $row->metrics),
        );
        $leads = $this->metric($d, Stage::Acquisition, 'leads');
        $this->assertSame([MetricStatus::Fact, 600], [$leads->status, $leads->value]);
        $sql = $this->metric($d, Stage::Acquisition, 'sql_conversion');
        $this->assertSame([MetricStatus::ToCompute, null], [$sql->status, $sql->value]);
        $conv = $this->metric($d, Stage::Acquisition, 'conversion');
        $this->assertSame([MetricStatus::Calc, 2000, 'bp'], [$conv->status, $conv->value, $conv->unit]);
        $this->assertSame('клиенты / лиды = 120 / 600', $conv->formula);
        $clients = $this->metric($d, Stage::Acquisition, 'new_clients');
        $this->assertSame([MetricStatus::Fact, 120], [$clients->status, $clients->value]);
        $avg = $this->metric($d, Stage::Acquisition, 'avg_check');
        $this->assertSame([MetricStatus::Calc, 100_000, 'rub'], [$avg->status, $avg->value, $avg->unit]);
        $rev = $this->metric($d, Stage::Acquisition, 'revenue');
        $this->assertSame([MetricStatus::Fact, 12_000_000], [$rev->status, $rev->value]);
    }

    public function test_retention_metrics_are_to_compute(): void
    {
        foreach ([[Policy::Task, 4], [Policy::Methodology, 3]] as [$view, $mln]) {
            $d = $this->decompose($this->ops(), $view);
            $row = $d->row(Stage::Retention);
            $this->assertNull($row->units);
            $this->assertNull($row->avgCheck, 'чек удержания = null');
            foreach (['clients_start', 'churn', 'retention_conversion', 'avg_income'] as $key) {
                $m = $this->metric($d, Stage::Retention, $key);
                $this->assertSame([MetricStatus::ToCompute, null], [$m->status, $m->value], $key);
            }
            $rev = $this->metric($d, Stage::Retention, 'revenue');
            $this->assertSame([MetricStatus::Fact, $mln * self::M], [$rev->status, $rev->value]);
        }
    }

    public function test_development_metrics_task_40_units(): void
    {
        $d = $this->decompose($this->ops(), Policy::Task);
        $row = $d->row(Stage::Development);
        $this->assertSame(['crm'], $row->operationIds);
        $this->assertSame([40, 50_000], [$row->units, $row->avgCheck]);
        $p = $this->metric($d, Stage::Development, 'purchases');
        $this->assertSame([MetricStatus::Fact, 40], [$p->status, $p->value]);
        $a = $this->metric($d, Stage::Development, 'avg_check');
        $this->assertSame([MetricStatus::Calc, 50_000], [$a->status, $a->value]);
    }

    public function test_development_metrics_methodology_60_units_with_op2(): void
    {
        $d = $this->decompose($this->ops('replacement'), Policy::Methodology);
        $row = $d->row(Stage::Development);
        $this->assertSame([60, 50_000], [$row->units, $row->avgCheck]);
        $this->assertSame(60, $this->metric($d, Stage::Development, 'purchases')->value);
        $this->assertSame(50_000, $this->metric($d, Stage::Development, 'avg_check')->value);
        $this->assertSame(3 * self::M, $this->metric($d, Stage::Development, 'revenue')->value);
    }

    public function test_development_avg_check_null_when_op3_expansion(): void
    {
        $d = $this->decompose($this->ops('expansion'), Policy::Methodology);
        $row = $d->row(Stage::Development);
        $this->assertNull($row->units);
        $this->assertNull($row->avgCheck);
        foreach (['purchases', 'avg_check'] as $key) {
            $m = $this->metric($d, Stage::Development, $key);
            $this->assertSame([MetricStatus::ToCompute, null], [$m->status, $m->value], $key);
            $this->assertSame('у операций op3 нет количества покупок', $m->note);
        }
    }

    public function test_reactivation_row_has_revenue_metric(): void
    {
        $d = $this->decompose($this->ops('lapsed'), Policy::Methodology);
        $m = $this->metric($d, Stage::Reactivation, 'revenue');
        $this->assertSame([MetricStatus::Fact, self::M], [$m->status, $m->value]);
    }

    // --- Расхождение видов (SPEC §5.4 v1.1) ---

    private function diffFor(array $ops): array
    {
        $calc = new DecompositionCalculator(new StagePolicy);
        $diff = $calc->policyDiff($this->decompose($ops, Policy::Task), $this->decompose($ops, Policy::Methodology), $ops);

        return [$diff->amount, array_map(fn ($i) => [$i->operationId, $i->amount, $i->taskStage, $i->methodologyStage], $diff->items)];
    }

    public function test_policy_diff_op3_replacement(): void
    {
        $this->assertSame(
            [1_000_000, [['op2', 1_000_000, Stage::Retention, Stage::Development]]],
            $this->diffFor($this->ops('replacement')),
        );
    }

    public function test_policy_diff_op3_expansion(): void
    {
        [$amount, $items] = $this->diffFor($this->ops('expansion'));
        $this->assertSame(2_000_000, $amount);
        $this->assertSame(['op2', 'op3'], array_column($items, 0));
    }

    public function test_policy_diff_nothing_confirmed(): void
    {
        $this->assertSame([0, []], $this->diffFor($this->freshOps()));
        $this->assertSame([0, []], $this->diffFor($this->ops('expansion', OperationStatus::Proposed)));
    }
}
