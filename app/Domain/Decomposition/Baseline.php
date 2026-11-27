<?php

namespace App\Domain\Decomposition;

use InvalidArgumentException;

/** Точка А из resources/methodology/baseline.json. Деньги — целые рубли, доли — bp (1% = 100). */
final readonly class Baseline
{
    /** @param OperationSeed[] $operations */
    public function __construct(
        public string $company,
        public int $revenue,
        public int $profit,
        public int $leads,
        public int $newClients,
        public int $firstPurchaseRevenue,
        public int $crmDevCount,
        public int $crmDevRevenue,
        public int $targetProfit,
        public array $operations,
    ) {
        $sum = $firstPurchaseRevenue + $crmDevRevenue
            + array_sum(array_map(fn (OperationSeed $o) => $o->amount, $operations));
        if ($sum !== $revenue) {
            throw new InvalidArgumentException("Baseline invariant broken: parts sum to {$sum}, revenue is {$revenue}");
        }
    }

    public static function fromFile(string $path): self
    {
        $a = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return new self(
            company: $a['company'],
            revenue: (int) $a['revenue'],
            profit: (int) $a['profit'],
            leads: (int) $a['leads'],
            newClients: (int) $a['new_clients'],
            firstPurchaseRevenue: (int) $a['first_purchase_revenue'],
            crmDevCount: (int) $a['crm_development']['count'],
            crmDevRevenue: (int) $a['crm_development']['revenue'],
            targetProfit: (int) $a['target_profit'],
            operations: array_map(OperationSeed::fromArray(...), $a['operations']),
        );
    }

    public function operation(string $id): OperationSeed
    {
        foreach ($this->operations as $op) {
            if ($op->id === $id) {
                return $op;
            }
        }
        throw new InvalidArgumentException("Unknown operation {$id}");
    }

    /** Рентабельность в bp: 4,5 / 18 = 2500. */
    public function marginBp(): int
    {
        return intdiv($this->profit * 10000, $this->revenue);
    }

    /** Конверсия лид → клиент в bp: 120 / 600 = 2000. */
    public function conversionBp(): int
    {
        return intdiv($this->newClients * 10000, $this->leads);
    }

    public function avgNew(): int
    {
        return intdiv($this->firstPurchaseRevenue, $this->newClients);
    }

    public function crmDevAvg(): int
    {
        return intdiv($this->crmDevRevenue, $this->crmDevCount);
    }

    /** Нужная выручка для прибыли при фиксированной рентабельности: 6 000 000 → 24 000 000. */
    public function revenueForProfit(int $profit): int
    {
        return intdiv($profit * $this->revenue, $this->profit);
    }

    public function unallocatedRevenue(): int
    {
        return $this->revenue - $this->firstPurchaseRevenue - $this->crmDevRevenue;
    }
}
