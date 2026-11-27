<?php

namespace App\Domain\Decomposition;

final readonly class PolicyDiffItem
{
    public function __construct(
        public string $operationId,
        public int $amount,
        public Stage $taskStage,
        public Stage $methodologyStage,
    ) {}

    public function toArray(): array
    {
        return [
            'operationId' => $this->operationId, 'amount' => $this->amount,
            'taskStage' => $this->taskStage->value, 'methodologyStage' => $this->methodologyStage->value,
        ];
    }
}
