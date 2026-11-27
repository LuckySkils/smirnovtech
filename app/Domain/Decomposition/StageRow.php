<?php

namespace App\Domain\Decomposition;

final readonly class StageRow
{
    /**
     * @param Metric[] $metrics
     * @param string[] $operationIds id операций этапа; CRM-развитие — "crm", первые покупки — "first"
     */
    public function __construct(
        public Stage $stage,
        public int $revenue,
        public array $metrics,
        public array $operationIds,
        public ?int $units,
        public ?int $avgCheck,
    ) {}

    public function toArray(): array
    {
        return [
            'stage' => $this->stage->value, 'label' => $this->stage->label(), 'revenue' => $this->revenue,
            'metrics' => array_map(fn (Metric $m) => $m->toArray(), $this->metrics),
            'operationIds' => $this->operationIds, 'units' => $this->units, 'avgCheck' => $this->avgCheck,
        ];
    }
}
