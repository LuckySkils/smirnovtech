<?php

namespace App\Domain\Decomposition;

final readonly class Question
{
    /** @param string[] $options */
    public function __construct(
        public QuestionAbout $about,
        public string $text,
        public array $options,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(QuestionAbout::from($a['about']), $a['text'], array_values($a['options']));
    }

    public function toArray(): array
    {
        return ['about' => $this->about->value, 'text' => $this->text, 'options' => $this->options];
    }
}
