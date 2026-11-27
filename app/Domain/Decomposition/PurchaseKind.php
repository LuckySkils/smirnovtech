<?php

namespace App\Domain\Decomposition;

enum PurchaseKind: string
{
    case FirstPurchase = 'first_purchase';
    case ServiceRenewal = 'service_renewal';
    case PlannedReplacement = 'planned_replacement';
    case ExtraCoreProduct = 'extra_core_product';
    case ExtraComfort = 'extra_comfort';
    case Other = 'other';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::FirstPurchase => 'первая покупка',
            self::ServiceRenewal => 'продление обслуживания',
            self::PlannedReplacement => 'плановая замена',
            self::ExtraCoreProduct => 'доп. основной продукт',
            self::ExtraComfort => 'доп. комфорт (аксессуары, расходники)',
            self::Other => 'другое',
            self::Unknown => 'неизвестно',
        };
    }
}
