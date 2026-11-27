<?php

namespace App\Domain\Decomposition;

enum Confidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'высокая',
            self::Medium => 'средняя',
            self::Low => 'низкая',
        };
    }
}
