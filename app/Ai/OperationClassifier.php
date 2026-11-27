<?php

namespace App\Ai;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Classification;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\HistoryEntry;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\StagePolicy;

/**
 * Разбор операции (SPEC §4.2): промпт → LLM → валидация → (один повтор) → факты → этапы по StagePolicy.
 * Модель возвращает только факты; этапы, policy_diff и baseline_conflict считает код.
 */
final class OperationClassifier
{
    public const SCOPE_MESSAGE = 'Суммы за период зафиксированы, уточняем только механику операции';

    public const MAX_ATTEMPTS = 2;

    private readonly Rulebook $rulebook;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly PromptBuilder $prompts,
        private readonly ResponseValidator $validator,
        private readonly StagePolicy $policy,
        ?Rulebook $rulebook = null,
    ) {
        $this->rulebook = $rulebook ?? Rulebook::fromFile();
    }

    public function rulebook(): Rulebook
    {
        return $this->rulebook;
    }

    public function classify(Operation $op, Baseline $baseline): Operation
    {
        $messages = $this->prompts->build($op, $baseline, $this->rulebook);
        $prompt = PromptBuilder::render($messages);
        $schema = $this->validator->schemaArray();

        $raw = '';
        $result = null;
        $attempts = 0;
        while ($attempts < self::MAX_ATTEMPTS) {
            $attempts++;
            try {
                $raw = $this->llm->complete($messages, $schema);
            } catch (LlmException $e) {
                return $op->with(
                    status: OperationStatus::Error,
                    error: $e->getMessage().'. Выберите факты вручную или повторите разбор.',
                    trace: $this->trace($prompt, $raw, $attempts),
                );
            }

            $result = $this->validator->validate($raw, $this->rulebook);
            if ($result->ok) {
                break;
            }

            LlmLog::channel()->warning('llm.invalid_response', ['attempt' => $attempts, 'errors' => $result->errors]);
            $messages[] = ['role' => 'assistant', 'content' => $raw];
            $messages[] = ['role' => 'user', 'content' => 'Ответ не прошёл проверку: '.$result->errorText()
                .'. Верни исправленный ответ: только JSON-объект строго по формату из инструкции.'];
            $prompt = PromptBuilder::render($messages);
        }

        $trace = $this->trace($prompt, $raw, $attempts);

        if (! $result->ok) {
            return $op->with(
                status: OperationStatus::Error,
                error: 'Ответ модели не прошёл проверку ('.$result->errorText().'). Выберите факты вручную или повторите разбор.',
                trace: $trace,
            );
        }

        // §4.2 п.6: попытка изменить сумму, добавить операцию или текст не по теме — факты не меняются.
        if ($result->scopeViolation !== null) {
            $previous = $op->classification;

            return $op->with(
                // Сохраняем тип нарушения, но факты, этапы и вопросы — прежние.
                classification: $previous === null ? null : new Classification(
                    $previous->facts,
                    $previous->confidence,
                    $previous->rationale,
                    $previous->ruleIds,
                    $previous->questions,
                    $result->scopeViolation,
                    $previous->taskStage,
                    $previous->methodologyStage,
                    $previous->baselineConflict,
                    $previous->summary,
                ),
                status: $op->status === OperationStatus::Error
                    ? ($previous === null ? OperationStatus::New : self::statusFor($previous))
                    : $op->status,
                scopeMessage: self::SCOPE_MESSAGE,
                error: null,
                trace: $trace,
            );
        }

        $seed = $op->seed;
        $classification = new Classification(
            facts: $result->facts,
            confidence: $result->confidence,
            rationale: $result->rationale,
            ruleIds: $result->ruleIds,
            questions: $result->questions,
            scopeViolation: null,
            taskStage: $this->policy->taskStage($result->facts, $seed),
            methodologyStage: $this->policy->methodologyStage($result->facts, $seed),
            baselineConflict: $this->policy->baselineConflict($result->facts, $seed),
            summary: $result->summary,
        );

        return $op->with(
            status: self::statusFor($classification),
            classification: $classification,
            // Новый разбор заменяет прежний ручной выбор: статус больше не overridden.
            overrideFacts: null,
            overrideComment: null,
            scopeMessage: null,
            error: null,
            trace: $trace,
        );
    }

    /** Новое описание операции от пользователя — в историю (разбор запускает контроллер). */
    public function withDescription(Operation $op, string $text): Operation
    {
        return $op->with(history: [...$op->history, new HistoryEntry(HistoryEntry::KIND_DESCRIPTION, trim($text), null, now()->toIso8601String())]);
    }

    /** Ответ на уточняющий вопрос — в историю (разбор запускает контроллер). */
    public function withAnswer(Operation $op, QuestionAbout $about, string $text): Operation
    {
        return $op->with(history: [...$op->history, new HistoryEntry(HistoryEntry::KIND_ANSWER, trim($text), $about, now()->toIso8601String())]);
    }

    /** §4.2 п.5: есть вопросы, unknown в фактах или низкая уверенность → нужно уточнение. */
    public static function statusFor(Classification $c): OperationStatus
    {
        $unclear = $c->questions !== []
            || $c->facts->clientStatus === ClientStatus::Unknown
            || $c->facts->purchaseKind === PurchaseKind::Unknown
            || $c->confidence === Confidence::Low;

        return $unclear ? OperationStatus::NeedsClarification : OperationStatus::Proposed;
    }

    /** @return array{prompt: string, response: string, attempts: int} */
    private function trace(string $prompt, string $raw, int $attempts): array
    {
        return ['prompt' => $prompt, 'response' => $raw, 'attempts' => $attempts];
    }
}
