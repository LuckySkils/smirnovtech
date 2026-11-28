<?php

namespace App\Domain\Decomposition;

/** Операция из baseline. Сумма, количество и отметка CRM неизменны (R8). */
final readonly class OperationSeed
{
    public function __construct(
        public string $id,
        public string $title,
        public int $amount,
        public ?int $quantity,
        public bool $crmMarkedDevelopment,
        public bool $isFirstPurchase,
        public string $originalText,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(
            id: $a['id'],
            title: $a['title'],
            amount: (int) $a['amount'],
            quantity: isset($a['quantity']) ? (int) $a['quantity'] : null,
            crmMarkedDevelopment: (bool) $a['crm_marked_development'],
            isFirstPurchase: (bool) $a['is_first_purchase'],
            originalText: $a['text'],
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'amount' => $this->amount,
            'quantity' => $this->quantity,
            'crmMarkedDevelopment' => $this->crmMarkedDevelopment,
            'isFirstPurchase' => $this->isFirstPurchase,
            'originalText' => $this->originalText,
        ];
    }
}
