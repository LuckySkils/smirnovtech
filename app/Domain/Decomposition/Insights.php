<?php

namespace App\Domain\Decomposition;

final readonly class Insights
{
    /** @param string[] $conclusions @param string[] $actions */
    public function __construct(public array $conclusions, public array $actions) {}

    public function toArray(): array
    {
        return ['conclusions' => $this->conclusions, 'actions' => $this->actions];
    }
}
