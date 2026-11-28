<?php

namespace App\Ai;

use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\Question;
use App\Domain\Decomposition\ScopeViolation;

/** Результат проверки ответа модели: либо поля для Classification, либо список ошибок текстом. */
final readonly class ValidationResult
{
    /**
     * @param string[] $ruleIds отфильтрованы по rulebook и по правилам классификации R1–R6 (SPEC v1.9)
     * @param Question[] $questions
     * @param string[] $droppedRuleIds выкинуты: нет в rulebook или правило-контекст (R7–R9)
     * @param string[] $errors
     */
    private function __construct(
        public bool $ok,
        public ?Facts $facts = null,
        public ?Confidence $confidence = null,
        public string $rationale = '',
        public array $ruleIds = [],
        public array $questions = [],
        public ?ScopeViolation $scopeViolation = null,
        public array $droppedRuleIds = [],
        public array $errors = [],
        public ?string $summary = null,
        public array $stageNames = [],      // SPEC v1.6: названия этапов в rationale — повод для одного повтора
    ) {}

    /**
     * @param string[] $ruleIds
     * @param Question[] $questions
     * @param string[] $droppedRuleIds
     */
    public static function valid(
        Facts $facts,
        Confidence $confidence,
        string $rationale,
        array $ruleIds,
        array $questions,
        ?ScopeViolation $scopeViolation,
        array $droppedRuleIds = [],
        ?string $summary = null,
        array $stageNames = [],
    ): self {
        return new self(true, $facts, $confidence, $rationale, $ruleIds, $questions, $scopeViolation, $droppedRuleIds, summary: $summary, stageNames: $stageNames);
    }

    /** @param string[] $errors */
    public static function invalid(array $errors): self
    {
        return new self(false, errors: array_values($errors));
    }

    public function errorText(): string
    {
        return implode('; ', $this->errors);
    }
}
