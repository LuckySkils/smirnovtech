<?php

namespace App\Domain\Decomposition;

enum OperationStatus: string
{
    case New = 'new';
    case NeedsClarification = 'needs_clarification';
    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
    case Overridden = 'overridden';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Не разобрано',
            self::NeedsClarification => 'Нужно уточнение',
            self::Proposed => 'Предложено',
            self::Confirmed => 'Подтверждено',
            self::Overridden => 'Выбрано вручную',
            self::Error => 'Ошибка разбора',
        };
    }
}
