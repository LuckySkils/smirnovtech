<?php

namespace Tests\Unit;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Контракты T2: baseline.json и производные величины (SPEC §2, §5.2). */
class BaselineTest extends TestCase
{
    private function baseline(): Baseline
    {
        return Baseline::fromFile(__DIR__.'/../../resources/methodology/baseline.json');
    }

    public function test_baseline_parts_sum_to_revenue(): void
    {
        $b = $this->baseline();
        $this->assertSame(18_000_000, $b->revenue);
        $this->assertSame(4_000_000, $b->unallocatedRevenue());
        $this->assertCount(3, $b->operations);
    }

    public function test_derived_metrics(): void
    {
        $b = $this->baseline();
        $this->assertSame(2500, $b->marginBp());
        $this->assertSame(2000, $b->conversionBp());
        $this->assertSame(100_000, $b->avgNew());
        $this->assertSame(50_000, $b->crmDevAvg());
        $this->assertSame(24_000_000, $b->revenueForProfit(6_000_000));
    }

    public function test_operations_are_not_first_purchases_and_not_crm_marked(): void
    {
        foreach ($this->baseline()->operations as $op) {
            $this->assertFalse($op->isFirstPurchase);
            $this->assertFalse($op->crmMarkedDevelopment);
        }
    }

    public function test_broken_invariant_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $b = $this->baseline();
        new Baseline($b->company, 19_000_000, $b->profit, $b->leads, $b->newClients, $b->firstPurchaseRevenue,
            $b->crmDevCount, $b->crmDevRevenue, $b->targetProfit, $b->operations);
    }

    public function test_operation_round_trips_through_array(): void
    {
        $op = Operation::fresh($this->baseline()->operation('op2'))->with(status: OperationStatus::Confirmed);
        $copy = Operation::fromArray(json_decode(json_encode($op->toArray()), true));
        $this->assertEquals($op, $copy);
        $this->assertTrue($copy->counts());
    }
}
