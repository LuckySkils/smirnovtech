<?php

namespace App\Domain\Decomposition;

/**
 * Последний валидный ответ модели (факты + пояснения) и то, что код из него вывел:
 * этапы по двум политикам, флаги policy_diff и baseline_conflict.
 */
final readonly class Classification
{
    /**
     * @param string[] $ruleIds уже отфильтрованы по rulebook
     * @param Question[] $questions
     */
    public function __construct(
        public Facts $facts,
        public Confidence $confidence,
        public string $rationale,
        public array $ruleIds,
        public array $questions,
        public ?ScopeViolation $scopeViolation,
        public Stage $taskStage,
        public Stage $methodologyStage,
        public ?string $baselineConflict,
        public ?string $summary = null,     // SPEC v1.4: механика человеческим языком, только для показа
    ) {}

    public function policyDiff(): bool
    {
        return $this->taskStage !== $this->methodologyStage;
    }

    public static function fromArray(array $a): self
    {
        return new self(
            Facts::fromArray($a['facts']),
            Confidence::from($a['confidence']),
            $a['rationale'],
            $a['ruleIds'],
            array_map(Question::fromArray(...), $a['questions']),
            isset($a['scopeViolation']) ? ScopeViolation::from($a['scopeViolation']) : null,
            Stage::from($a['taskStage']),
            Stage::from($a['methodologyStage']),
            $a['baselineConflict'] ?? null,
            $a['summary'] ?? null,          // сессии до v1.4 поля не знают
        );
    }

    public function toArray(): array
    {
        return [
            'facts' => $this->facts->toArray(),
            'confidence' => $this->confidence->value,
            'rationale' => $this->rationale,
            'ruleIds' => $this->ruleIds,
            'questions' => array_map(fn (Question $q) => $q->toArray(), $this->questions),
            'scopeViolation' => $this->scopeViolation?->value,
            'taskStage' => $this->taskStage->value,
            'methodologyStage' => $this->methodologyStage->value,
            'policyDiff' => $this->policyDiff(),
            'baselineConflict' => $this->baselineConflict,
            'summary' => $this->summary,
        ];
    }
}
