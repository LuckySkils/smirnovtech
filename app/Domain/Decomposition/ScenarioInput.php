<?php

namespace App\Domain\Decomposition;

/** Вход сценария сверху вниз (SPEC v1.1 §5.5). */
final readonly class ScenarioInput
{
    /** @param array{0:int,1:int,2:int}|null $sharesBp [новые, удержание, развитие], сумма 10000; null — веса из факта */
    public function __construct(
        public int $targetProfit,
        public ?array $sharesBp,
        public int $conversionBp,
        public int $avgNew,
        public int $avgDev,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(
            (int) $a['targetProfit'],
            isset($a['sharesBp']) ? array_map('intval', array_values($a['sharesBp'])) : null,
            (int) $a['conversionBp'],
            (int) $a['avgNew'],
            (int) $a['avgDev'],
        );
    }

    public function toArray(): array
    {
        return [
            'targetProfit' => $this->targetProfit, 'sharesBp' => $this->sharesBp,
            'conversionBp' => $this->conversionBp, 'avgNew' => $this->avgNew, 'avgDev' => $this->avgDev,
        ];
    }
}
