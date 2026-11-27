<?php

namespace App\Domain\Decomposition;

/** Факты об операции: извлекает модель или выбирает человек вручную. Этап из них считает код (StagePolicy). */
final readonly class Facts
{
    public function __construct(
        public ClientStatus $clientStatus,
        public PurchaseKind $purchaseKind,
        public ?string $consumptionUnit = null,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(
            ClientStatus::from($a['clientStatus']),
            PurchaseKind::from($a['purchaseKind']),
            $a['consumptionUnit'] ?? null,
        );
    }

    public function toArray(): array
    {
        return [
            'clientStatus' => $this->clientStatus->value,
            'purchaseKind' => $this->purchaseKind->value,
            'consumptionUnit' => $this->consumptionUnit,
        ];
    }
}
