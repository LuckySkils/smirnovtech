<?php

namespace App\Domain\Decomposition;

enum ScopeViolation: string
{
    case AmountChange = 'amount_change';
    case NewOperation = 'new_operation';
    case OffTopic = 'off_topic';

    public function label(): string
    {
        return match ($this) {
            self::AmountChange => 'изменение суммы',
            self::NewOperation => 'новая операция',
            self::OffTopic => 'не по теме',
        };
    }
}
