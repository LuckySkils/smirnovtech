<?php

namespace App\Domain\Decomposition;

enum WarningCode: string
{
    case W1 = 'W1';
    case W2 = 'W2';
    case W3 = 'W3';
    case W4 = 'W4';
    case W5 = 'W5';

    public function label(): string
    {
        return match ($this) {
            self::W1 => 'Цель без опоры на факт',
            self::W2 => 'Чек выше факта',
            self::W3 => 'Развитие выше факта',
            self::W4 => 'Удержание выше факта',
            self::W5 => 'Устойчивость снизилась',
        };
    }
}
