<?php

namespace App\Domain\Decomposition;

enum ClientStatus: string
{
    case New = 'new';
    case ExistingActive = 'existing_active';
    case ExistingLapsed = 'existing_lapsed';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::New => 'новый клиент',
            self::ExistingActive => 'действующий',
            self::ExistingLapsed => 'давно не покупал',
            self::Unknown => 'неизвестно',
        };
    }
}
