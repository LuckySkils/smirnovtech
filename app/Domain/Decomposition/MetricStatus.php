<?php

namespace App\Domain\Decomposition;

enum MetricStatus: string
{
    case Fact = 'fact';
    case Calc = 'calc';
    case ToCompute = 'to_compute';

    public function label(): string
    {
        return match ($this) {
            self::Fact => 'факт',
            self::Calc => 'расчёт',
            self::ToCompute => 'нужно посчитать',
        };
    }
}
