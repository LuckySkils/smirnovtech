<?php

namespace App\Domain\Decomposition;

final readonly class ScenarioResult
{
    /**
     * @param ScenarioValue[] $values
     * @param array<string,int> $shareBp
     */
    public function __construct(
        public int $targetRevenue,
        public int $fixed,
        public array $values,
        public array $shareBp,
    ) {}

    public function value(string $key): ?ScenarioValue
    {
        foreach ($this->values as $v) {
            if ($v->key === $key) {
                return $v;
            }
        }

        return null;
    }

    public function toArray(): array
    {
        return [
            'targetRevenue' => $this->targetRevenue, 'fixed' => $this->fixed,
            'values' => array_map(fn (ScenarioValue $v) => $v->toArray(), $this->values),
            'shareBp' => $this->shareBp,
        ];
    }
}
