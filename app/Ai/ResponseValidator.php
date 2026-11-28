<?php

namespace App\Ai;

use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\Question;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\ScopeViolation;
use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Проверка сырого ответа модели (SPEC §4.2, шаги 1–2): JSON, схема, enum'ы, rule_ids, суммы в rationale.
 * Лишние rule_ids (нет в rulebook или не правило классификации R1–R6, SPEC v1.9) — не ошибка: выкидываются и пишутся в llm.log.
 */
final class ResponseValidator
{
    private ?object $schema = null;

    /** @param string[]|null $classificationRuleIds допустимые в rule_ids (SPEC v1.9 п. 2); null — из config */
    public function __construct(
        private readonly ?string $schemaPath = null,
        private readonly ?array $classificationRuleIds = null,
    ) {}

    /** @return string[] правила, по которым определяется этап (R1–R6) — только они допустимы в rule_ids */
    public function classificationRuleIds(): array
    {
        return $this->classificationRuleIds ?? (array) config('decomposition.classification_rule_ids', []);
    }

    public function validate(string $raw, Rulebook $rulebook): ValidationResult
    {
        $json = self::stripFences($raw);
        try {
            $data = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return ValidationResult::invalid(['ответ не является корректным JSON: '.$e->getMessage()]);
        }
        if (! is_object($data)) {
            return ValidationResult::invalid(['ответ должен быть JSON-объектом']);
        }

        $result = (new Validator(max_errors: 10))->validate($data, $this->schema());
        if (! $result->isValid()) {
            $errors = [];
            foreach ((new ErrorFormatter)->format($result->error(), true) as $path => $messages) {
                foreach ((array) $messages as $message) {
                    $errors[] = "схема: {$path}: {$message}";
                }
            }

            return ValidationResult::invalid($errors ?: ['ответ не соответствует схеме']);
        }

        /** @var array<string, mixed> $a */
        $a = json_decode($json, true, 32, JSON_THROW_ON_ERROR);

        // Схема уже проверила enum'ы, но сверяем и с PHP-enum'ами: схема и код могут разойтись.
        $errors = [];
        $client = ClientStatus::tryFrom($a['client_status']);
        $kind = PurchaseKind::tryFrom($a['purchase_kind']);
        $confidence = Confidence::tryFrom($a['confidence']);
        $scope = $a['scope_violation'] === null ? null : ScopeViolation::tryFrom($a['scope_violation']);
        if ($client === null) {
            $errors[] = "client_status: недопустимое значение {$a['client_status']}";
        }
        if ($kind === null) {
            $errors[] = "purchase_kind: недопустимое значение {$a['purchase_kind']}";
        }
        if ($confidence === null) {
            $errors[] = "confidence: недопустимое значение {$a['confidence']}";
        }
        if ($a['scope_violation'] !== null && $scope === null) {
            $errors[] = "scope_violation: недопустимое значение {$a['scope_violation']}";
        }

        $rationale = trim($a['rationale']);
        if ($rationale === '') {
            $errors[] = 'rationale: пустое пояснение';
        } elseif (self::containsMoney($rationale)) {
            $errors[] = 'rationale: пояснение не должно содержать сумм, процентов и чисел от 1000 — только механику операции словами';
        }

        $questions = [];
        foreach ($a['questions'] as $q) {
            $about = QuestionAbout::tryFrom($q['about']);
            if ($about === null) {
                $errors[] = "questions.about: недопустимое значение {$q['about']}";

                continue;
            }
            $questions[] = new Question($about, trim($q['text']), array_values(array_map('trim', $q['options'])));
        }

        if ($errors !== []) {
            return ValidationResult::invalid($errors);
        }

        // §4.2 п. 2 + SPEC v1.9 п. 2: неизвестные ID и правила-контекст (R7–R9) выкидываются, это не ошибка.
        $allowed = $this->classificationRuleIds();
        $ruleIds = [];
        $unknown = [];
        $context = [];
        foreach (array_unique($a['rule_ids']) as $id) {
            if (! $rulebook->has($id)) {
                $unknown[] = $id;
            } elseif (! in_array($id, $allowed, true)) {
                $context[] = $id;
            } else {
                $ruleIds[] = $id;
            }
        }
        if ($unknown !== []) {
            LlmLog::channel()->warning('llm.unknown_rule_ids_dropped', ['dropped' => $unknown]);
        }
        if ($context !== []) {
            LlmLog::channel()->warning('llm.non_classification_rule_ids_dropped', ['dropped' => $context]);
        }
        $dropped = [...$unknown, ...$context];

        $unit = is_string($a['consumption_unit']) ? trim($a['consumption_unit']) : null;

        // SPEC v1.4: summary — только текст для показа. Не прошла проверку — отбрасываем без повтора запроса.
        $rawSummary = $a['summary'] ?? null;
        $summary = self::cleanSummary(is_string($rawSummary) ? $rawSummary : null);
        if ($summary === null && $rawSummary !== null) {
            LlmLog::channel()->warning('llm.summary_dropped', ['summary' => $rawSummary]);
        }

        return ValidationResult::valid(
            new Facts($client, $kind, $unit === '' ? null : $unit),
            $confidence,
            $rationale,
            $ruleIds,
            $questions,
            $scope,
            $dropped,
            $summary,
            self::stageNames($rationale),
        );
    }

    /** SPEC v1.6 п. 3: rationale описывает только покупку; этап объясняет код. Текст для повторного запроса. */
    public const STAGE_NAMES_ERROR = 'rationale: не называй этапы (привлечение, удержание, развитие, возврат, воронка) — этап определяет код; опиши только саму покупку: кто купил, что и зачем';

    /**
     * Названия этапов в тексте — по основам слов, без учёта регистра: «удержание», «в развитие», «Возврат»…
     *
     * @return string[] найденные основы
     */
    public static function stageNames(string $text): array
    {
        preg_match_all('/привлечени|удержани|развити|возврат|воронк/iu', $text, $m);

        return array_values(array_unique(array_map(mb_strtolower(...), $m[0])));
    }

    public const SUMMARY_MAX = 80;

    /** Механика человеческим языком (SPEC v1.4): непустая, ≤ 80 символов, без цифр; иначе null. */
    public static function cleanSummary(?string $summary): ?string
    {
        $summary = $summary === null ? '' : trim($summary);
        if ($summary === '' || mb_strlen($summary) > self::SUMMARY_MAX || preg_match('/\p{Nd}/u', $summary)) {
            return null;
        }

        return $summary;
    }

    /**
     * Суммы в тексте: число рядом с «млн|тыс|руб|₽|%» или любое число ≥ 1000 (в т.ч. «2 000 000»).
     * Номера правил (R2) и мелкие числа («12 месяцев», «20 покупок») суммой не считаются.
     */
    public static function containsMoney(string $text): bool
    {
        if (preg_match('/\d[\d\s\x{00A0}.,]*\s*(млн|миллион|тыс|руб|₽|%|процент)/iu', $text)) {
            return true;
        }
        preg_match_all('/\d{1,3}(?:[ \x{00A0}]\d{3})+|\d+/u', $text, $m);
        foreach ($m[0] as $number) {
            if ((int) preg_replace('/\D/u', '', $number) >= 1000) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> схема как массив — для response_format */
    public function schemaArray(): array
    {
        return json_decode((string) file_get_contents($this->path()), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Некоторые модели в режиме json_object заворачивают ответ в ```json … ```. */
    private static function stripFences(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/su', $raw, $m)) {
            return $m[1];
        }

        return $raw;
    }

    private function schema(): object
    {
        return $this->schema ??= json_decode((string) file_get_contents($this->path()), false, flags: JSON_THROW_ON_ERROR);
    }

    private function path(): string
    {
        return $this->schemaPath ?? (string) config('decomposition.schema_path');
    }
}
