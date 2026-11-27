<?php

namespace App\Domain\Decomposition;

final readonly class Warning
{
    /** @param string[] $valueKeys на каких величинах сценария сработало */
    public function __construct(public WarningCode $code, public string $text, public array $valueKeys = []) {}

    public function toArray(): array
    {
        return ['code' => $this->code->value, 'text' => $this->text, 'valueKeys' => $this->valueKeys];
    }
}
