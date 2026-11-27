<?php

namespace App\Domain\Decomposition;

final readonly class Decomposition
{
    /**
     * @param StageRow[] $rows acquisition, retention, development; reactivation — только в виде methodology
     * @param string[] $unallocatedOps
     * @param array<string,int> $shareBp ключ — Stage::value, база — totalRevenue
     */
    public function __construct(
        public Policy $view,
        public array $rows,
        public int $unallocated,
        public array $unallocatedOps,
        public int $totalRevenue,
        public int $totalProfit,
        public int $marginBp,
        public array $shareBp,
    ) {}

    public function row(Stage $stage): ?StageRow
    {
        foreach ($this->rows as $row) {
            if ($row->stage === $stage) {
                return $row;
            }
        }

        return null;
    }

    public function revenue(Stage $stage): int
    {
        return $this->row($stage)?->revenue ?? 0;
    }

    public function toArray(): array
    {
        return [
            'view' => $this->view->value,
            'rows' => array_map(fn (StageRow $r) => $r->toArray(), $this->rows),
            'unallocated' => $this->unallocated, 'unallocatedOps' => $this->unallocatedOps,
            'totalRevenue' => $this->totalRevenue, 'totalProfit' => $this->totalProfit,
            'marginBp' => $this->marginBp, 'shareBp' => $this->shareBp,
        ];
    }
}
