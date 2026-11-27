<?php

namespace App\Ai;

/** Результат SlotMatcher: выбранный слот (null — спросить пользователя) и trace для логов и evals. */
final readonly class SlotMatch
{
    public function __construct(
        public ?string $slot,
        public string $prompt,
        public string $response,
        public ?string $error,
    ) {}
}
