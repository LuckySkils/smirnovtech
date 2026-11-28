<?php

namespace App\Domain\Decomposition;

final readonly class ScenarioValue
{
    /**
     * key: target_profit, revenue, new_revenue, clients, leads, retention_revenue, development_revenue,
     *      development_units, conversion, avg_new, avg_dev
     * deviationBp: (value − fact) / fact; null, если факта нет
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $value,
        public ?int $fact,
        public ?int $deviationBp,
        public string $unit,
    ) {}

    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'value' => $this->value,
            'fact' => $this->fact, 'deviationBp' => $this->deviationBp, 'unit' => $this->unit,
        ];
    }
}
