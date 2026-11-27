<?php

namespace App\Ai;

use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\Question;
use App\Domain\Decomposition\QuestionAbout;
use InvalidArgumentException;

/**
 * Уточняющий вопрос задаёт код, а не модель (SPEC v1.6 п. 4–5): текст и варианты — из
 * resources/methodology/questions.json, вопрос выбирается по недостающему факту.
 */
final class CanonicalQuestions
{
    private array $data;

    public function __construct(?string $path = null)
    {
        $path ??= resource_path('methodology/questions.json');
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException("Questions not found: {$path}");
        }
        $this->data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Нужен ли вопрос и какой: purchase_kind = unknown → про покупку; иначе client_status = unknown → про клиента;
     * модель спросила при известных фактах → про покупку. Иначе вопроса нет.
     *
     * @param Question[] $modelQuestions
     * @return Question[] не больше одного
     */
    public function forFacts(Facts $facts, array $modelQuestions): array
    {
        $about = match (true) {
            $facts->purchaseKind === PurchaseKind::Unknown => QuestionAbout::PurchaseKind,
            $facts->clientStatus === ClientStatus::Unknown => QuestionAbout::ClientStatus,
            $modelQuestions !== [] => QuestionAbout::PurchaseKind,
            default => null,
        };

        return $about === null ? [] : [$this->question($about)];
    }

    public function question(QuestionAbout $about): Question
    {
        $q = $this->data['questions'][$about->value];

        return new Question($about, $q['text'], $q['options']);
    }

    /** Ответ «Другое» (trim, без учёта регистра): модель не вызывается, код просит описать своими словами. */
    public function isOther(string $answer): bool
    {
        return mb_strtolower(trim($answer)) === mb_strtolower($this->data['other']);
    }

    public function ownWords(): string
    {
        return $this->data['own_words'];
    }
}
