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
use App\Domain\Decomposition\StageReasons;

/**
 * Разбор операции (SPEC §4.2): промпт → LLM → валидация → (один повтор) → факты → этапы по StagePolicy.
 * Модель возвращает только факты; этапы, policy_diff и baseline_conflict считает код.
 */
final class OperationClassifier
{
    public const SCOPE_MESSAGE = 'Суммы за период зафиксированы, уточняем только, что это были за покупки';

    public const MAX_ATTEMPTS = 2;

    /** SPEC v1.6: и во втором ответе в rationale названия этапов — факты принимаем, пояснение заменяем. */
    public const RATIONALE_STUB = 'Пояснение к покупке недоступно — проверьте факты ниже';

    private readonly Rulebook $rulebook;

    private readonly StageReasons $reasons;

    private readonly CanonicalQuestions $questions;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly PromptBuilder $prompts,
        private readonly ResponseValidator $validator,
        private readonly StagePolicy $policy,
        ?Rulebook $rulebook = null,
        ?StageReasons $reasons = null,
        ?CanonicalQuestions $questions = null,
    ) {
        $this->rulebook = $rulebook ?? Rulebook::fromFile();
        $this->reasons = $reasons ?? new StageReasons(config('decomposition.stage_reasons_path'));
        $this->questions = $questions ?? new CanonicalQuestions;
    }

    public function questions(): CanonicalQuestions
    {
        return $this->questions;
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
            if ($result->ok && ($result->stageNames === [] || $attempts >= self::MAX_ATTEMPTS)) {
                break;
            }

            // Суммы и схема — ошибка (повтор, затем error). Названия этапов в rationale (SPEC v1.6) — только повод
            // для одного повтора: во втором ответе они не ошибка, rationale заменяется заглушкой (ниже).
            $error = $result->ok ? ResponseValidator::STAGE_NAMES_ERROR : $result->errorText();
            LlmLog::channel()->warning($result->ok ? 'llm.rationale_stage_names' : 'llm.invalid_response', [
                'attempt' => $attempts,
                'errors' => $result->ok ? $result->stageNames : $result->errors,
            ]);
            $messages[] = ['role' => 'assistant', 'content' => $raw];
            $messages[] = ['role' => 'user', 'content' => 'Ответ не прошёл проверку: '.$error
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
                    $previous->taskReason,
                    $previous->methodologyReason,
                ),
                status: $op->status === OperationStatus::Error
                    ? ($previous === null ? OperationStatus::New : self::statusFor($previous))
                    : $op->status,
                scopeMessage: self::SCOPE_MESSAGE,
                error: null,
                trace: $trace,
            );
        }

        $rationale = $result->rationale;
        if ($result->stageNames !== []) {
            LlmLog::channel()->warning('llm.rationale_stage_names_replaced', ['stage_names' => $result->stageNames, 'rationale' => $rationale]);
            $rationale = self::RATIONALE_STUB;
        }

        $seed = $op->seed;
        $classification = (new Classification(
            facts: $result->facts,
            confidence: $result->confidence,
            rationale: $rationale,
            ruleIds: $result->ruleIds,
            // SPEC v1.6 п. 4: вопрос задаёт код — один канонический, по недостающему факту.
            questions: $this->questions->forFacts(
                $result->facts,
                $result->questions,
                $this->policy->decidingUnknowns($result->facts, $seed),
                $result->confidence === Confidence::Low,
            ),
            scopeViolation: null,
            taskStage: $this->policy->taskStage($result->facts, $seed),
            methodologyStage: $this->policy->methodologyStage($result->facts, $seed),
            baselineConflict: $this->policy->baselineConflict($result->facts, $seed),
            summary: $result->summary,
        ))->withReasons($this->reasons, $this->policy->methodologyRule($result->facts, $seed));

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

    /**
     * §4.2 п.5, уточнено в v1.7: нужно уточнение, только если задан вопрос. Вопрос задаётся по неизвестному факту,
     * который меняет этап, или при низкой уверенности (CanonicalQuestions::forFacts). Неизвестный факт, не влияющий
     * на этап, уточнения не требует. Низкая уверенность без вопроса (факт неизвестен, но этап от него не зависит) —
     * тоже не повод блокировать: этап однозначен.
     */
    public static function statusFor(Classification $c): OperationStatus
    {
        return $c->questions !== [] ? OperationStatus::NeedsClarification : OperationStatus::Proposed;
    }

    /** @return array{prompt: string, response: string, attempts: int} */
    private function trace(string $prompt, string $raw, int $attempts): array
    {
        return ['prompt' => $prompt, 'response' => $raw, 'attempts' => $attempts];
    }
}
