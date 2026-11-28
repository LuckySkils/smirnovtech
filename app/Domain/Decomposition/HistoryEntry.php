<?php

namespace App\Domain\Decomposition;

/** Запись истории уточнений: новое описание операции или ответ на вопрос. */
final readonly class HistoryEntry
{
    public const KIND_DESCRIPTION = 'description';

    public const KIND_ANSWER = 'answer';

    public function __construct(
        public string $kind,
        public string $text,
        public ?QuestionAbout $about = null,
        public ?string $at = null,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(
            $a['kind'],
            $a['text'],
            isset($a['about']) ? QuestionAbout::from($a['about']) : null,
            $a['at'] ?? null,
        );
    }

    public function toArray(): array
    {
        return ['kind' => $this->kind, 'text' => $this->text, 'about' => $this->about?->value, 'at' => $this->at];
    }
}
