<?php

namespace App\Domain\Decomposition;

final readonly class PolicyDiff
{
    /** @param PolicyDiffItem[] $items только подтверждённые операции с разным этапом */
    public function __construct(public int $amount, public array $items) {}

    public function toArray(): array
    {
        return ['amount' => $this->amount, 'items' => array_map(fn (PolicyDiffItem $i) => $i->toArray(), $this->items)];
    }
}


