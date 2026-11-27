<?php

namespace App\Domain\Decomposition;

/**
 * Состояние операции в сессии. Иммутабельно: изменения через with().
 * В декомпозицию попадают только Confirmed и Overridden (см. counts()).
 */
final readonly class Operation
{
    /**
     * @param HistoryEntry[] $history
     * @param array{prompt: string, response: string, attempts: int}|null $trace для «Что ушло в модель»
     * @param string|null $userText описание, введённое в чате (SPEC §5.3a); null — слот свободен
     */
    public function __construct(
        public OperationSeed $seed,
        public OperationStatus $status = OperationStatus::New,
        public array $history = [],
        public ?Classification $classification = null,
        public ?Facts $overrideFacts = null,
        public ?string $overrideComment = null,
        public ?string $scopeMessage = null,
        public ?string $error = null,
        public ?array $trace = null,
        public ?string $userText = null,
    ) {}

    public static function fresh(OperationSeed $seed): self
    {
        return new self($seed);
    }

    public function with(mixed ...$changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    /** Слот занят описанием из чата (SPEC §5.3a). */
    public function isOccupied(): bool
    {
        return $this->userText !== null;
    }

    /** Попадает ли операция в декомпозицию. */
    public function counts(): bool
    {
        return in_array($this->status, [OperationStatus::Confirmed, OperationStatus::Overridden], true);
    }

    /** Действующие факты: ручной выбор важнее ответа модели. */
    public function facts(): ?Facts
    {
        return $this->overrideFacts ?? $this->classification?->facts;
    }

    public function toArray(): array
    {
        return [
            'seed' => $this->seed->toArray(),
            'status' => $this->status->value,
            'history' => array_map(fn (HistoryEntry $h) => $h->toArray(), $this->history),
            'classification' => $this->classification?->toArray(),
            'overrideFacts' => $this->overrideFacts?->toArray(),
            'overrideComment' => $this->overrideComment,
            'scopeMessage' => $this->scopeMessage,
            'error' => $this->error,
            'trace' => $this->trace,
            'userText' => $this->userText,
        ];
    }

    public static function fromArray(array $a): self
    {
        return new self(
            seed: OperationSeed::fromArray([
                'id' => $a['seed']['id'],
                'title' => $a['seed']['title'],
                'amount' => $a['seed']['amount'],
                'quantity' => $a['seed']['quantity'],
                'crm_marked_development' => $a['seed']['crmMarkedDevelopment'],
                'is_first_purchase' => $a['seed']['isFirstPurchase'],
                'text' => $a['seed']['originalText'],
            ]),
            status: OperationStatus::from($a['status']),
            history: array_map(HistoryEntry::fromArray(...), $a['history']),
            classification: isset($a['classification']) ? Classification::fromArray($a['classification']) : null,
            overrideFacts: isset($a['overrideFacts']) ? Facts::fromArray($a['overrideFacts']) : null,
            overrideComment: $a['overrideComment'] ?? null,
            scopeMessage: $a['scopeMessage'] ?? null,
            error: $a['error'] ?? null,
            trace: $a['trace'] ?? null,
            userText: $a['userText'] ?? null,
        );
    }
}
