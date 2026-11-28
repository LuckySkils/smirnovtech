<?php

namespace App\Domain\Decomposition;

/**
 * Последний валидный ответ модели (факты + пояснения) и то, что код из него вывел:
 * этапы по двум политикам, флаги policy_diff и baseline_conflict.
 */
final readonly class Classification
{
    /**
     * @param string[] $ruleIds уже отфильтрованы по rulebook и R1–R6 (SPEC v1.9)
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
        public ?string $summary = null,     // SPEC v1.4: что купили, человеческим языком, только для показа
        public ?string $taskReason = null,         // SPEC v1.6: фраза про этап по правилу задания — собирает код (StageReasons)
        public ?string $methodologyReason = null,  // SPEC v1.6: то же по методологии
    ) {}

    /**
     * Копия с фразами про этапы по шаблонам (SPEC v1.6 п. 3).
     * $methodologyRule — StagePolicy::methodologyRule (SPEC v1.9 п. 3: фраза R6 отличается от R4).
     */
    public function withReasons(StageReasons $reasons, ?string $methodologyRule = null): self
    {
        $conflict = $this->baselineConflict !== null;

        return new self(
            $this->facts, $this->confidence, $this->rationale, $this->ruleIds, $this->questions, $this->scopeViolation,
            $this->taskStage, $this->methodologyStage, $this->baselineConflict, $this->summary,
            $reasons->task($this->taskStage, $conflict),
            $reasons->methodology($this->methodologyStage, $conflict, $methodologyRule),
        );
    }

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
            $a['taskReason'] ?? null,       // сессии до v1.6
            $a['methodologyReason'] ?? null,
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
            'taskReason' => $this->taskReason,
            'methodologyReason' => $this->methodologyReason,
        ];
    }
}
