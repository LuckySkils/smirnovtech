<?php

namespace App\Domain\Decomposition;

final readonly class Metric
{
    /** @param string $unit rub|count|bp */
    public function __construct(
        public string $key,
        public string $label,
        public MetricStatus $status,
        public ?int $value,
        public string $unit,
        public ?string $note = null,
        public ?string $formula = null,
    ) {}

    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'status' => $this->status->value,
            'value' => $this->value, 'unit' => $this->unit, 'note' => $this->note, 'formula' => $this->formula,
        ];
    }
}
