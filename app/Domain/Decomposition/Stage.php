<?php

namespace App\Domain\Decomposition;

enum Stage: string
{
    case Acquisition = 'acquisition';
    case Retention = 'retention';
    case Development = 'development';
    case Reactivation = 'reactivation';
    case Unclear = 'unclear';

    public function label(): string
    {
        return match ($this) {
            self::Acquisition => 'Привлечение',
            self::Retention => 'Удержание',
            self::Development => 'Развитие',
            self::Reactivation => 'Возврат',
            self::Unclear => 'Неясно',
        };
    }
}
