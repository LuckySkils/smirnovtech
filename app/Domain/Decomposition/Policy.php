<?php

namespace App\Domain\Decomposition;

enum Policy: string
{
    case Task = 'task';
    case Methodology = 'methodology';

    public function label(): string
    {
        return match ($this) {
            self::Task => 'По правилу задания',
            self::Methodology => 'По методологии',
        };
    }
}
