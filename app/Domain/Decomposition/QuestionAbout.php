<?php

namespace App\Domain\Decomposition;

enum QuestionAbout: string
{
    case ClientStatus = 'client_status';
    case PurchaseKind = 'purchase_kind';

    public function label(): string
    {
        return match ($this) {
            self::ClientStatus => 'кто клиент',
            self::PurchaseKind => 'механика покупки',
        };
    }
}
