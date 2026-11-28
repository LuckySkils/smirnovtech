<?php

namespace App\Http;

use App\Ai\OperationClassifier;
use App\Ai\SlotMatcher;
use App\Domain\Decomposition\AmountParser;
use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;

/**
 * Ввод операций через чат (SPEC §5.3a). Сумму берёт код (AmountParser), слот — по сумме,
 * при нескольких кандидатах — SlotMatcher, разбор — OperationClassifier. Ответы системы пишутся в ленту чата.
 */
final class OperationChat
{
    public const ASK_AMOUNT = 'Укажите, пожалуйста, сумму операции.';

    public const ALL_OCCUPIED = 'Все три операции из задания уже описаны. Чтобы заменить операцию, удалите её плашку.';

    public const WHICH_SLOT = 'К какой операции это относится?';

    public const FAILED = 'Не получилось разобрать. Попробуйте ещё раз или опишите операцию другими словами.';

    public function __construct(
        private readonly FlowState $state,
        private readonly Baseline $baseline,
        private readonly OperationClassifier $classifier,
        private readonly SlotMatcher $matcher,
        private readonly AmountParser $amounts,
    ) {}

    /** Сообщение пользователя. $operationId — явный выбор (кнопка-кандидат или вариант ответа на вопрос). */
    public function message(string $text, ?Operation $target = null): void
    {
        $text = trim($text);

        if ($target !== null) {
            $this->explicit($text, $target);

            return;
        }

        $this->state->addChat('user', 'text', $text);

        // Пока на вопрос модели не ответили, следующее сообщение — ответ на него.
        if ($pending = $this->pendingQuestion()) {
            $this->answer($pending, $text);

            return;
        }

        $free = array_filter($this->state->operations(), fn (Operation $o) => ! $o->isOccupied());
        if ($free === []) {
            $this->say('info', self::ALL_OCCUPIED);

            return;
        }

        $amounts = $this->amounts->all($text);
        if ($amounts === []) {
            $this->say('info', self::ASK_AMOUNT);

            return;
        }
        if (count($amounts) > 1) {
            $this->say('info', 'В сообщении несколько сумм: '.implode(', ', array_map(self::money(...), $amounts))
                .'. Опишите, пожалуйста, одну операцию за раз — с одной суммой.');

            return;
        }

        $amount = $amounts[0];
        $candidates = array_values(array_filter($free, fn (Operation $o) => $o->seed->amount === $amount));

        if ($candidates === []) {
            $this->say('warning', 'Сумма '.self::money($amount).' не совпадает ни с одной свободной операцией из задания ('
                .implode(', ', array_map(fn (Operation $o) => self::money($o->seed->amount), $free))
                .'). В прототипе суммы за период зафиксированы — уточните, пожалуйста, описание.');

            return;
        }

        if (count($candidates) === 1) {
            $this->occupy($candidates[0], $text);

            return;
        }

        $match = $this->matcher->match($text, array_map(fn (Operation $o) => $o->seed, $candidates));
        if ($match->slot !== null) {
            $this->occupy($this->state->operation($match->slot), $text);

            return;
        }

        $this->state->addChat('system', 'question', self::WHICH_SLOT, null, [
            'about' => null,
            'text' => self::WHICH_SLOT,
            'options' => array_map(fn (Operation $o) => $this->candidateLabel($o), $candidates),
            'candidates' => array_map(fn (Operation $o) => $o->seed->id, $candidates),
            'sourceText' => $text,
        ]);
    }

    /** [Вставить пример из задания]: свободные слоты заполняются текстами задания и разбираются. */
    public function example(): void
    {
        $free = array_filter($this->state->operations(), fn (Operation $o) => ! $o->isOccupied());
        if ($free === []) {
            $this->say('info', self::ALL_OCCUPIED);

            return;
        }
        foreach ($free as $op) {
            $this->state->addChat('user', 'text', $op->seed->originalText);
            $this->occupy($op, $op->seed->originalText);
        }
    }

    /** Крестик на плашке: описание удаляется, слот свободен, выручка уходит в «Не разнесено». */
    public function clear(Operation $op): void
    {
        $this->state->save(Operation::fresh($op->seed));
        $this->say('info', "Описание операции {$this->number($op)} удалено. Её можно описать заново.");
    }

    private function explicit(string $text, Operation $op): void
    {
        if ($op->isOccupied() && $this->questionOf($op) !== null) {
            $this->state->addChat('user', 'text', $text);
            $this->answer($op, $text);

            return;
        }

        if ($op->isOccupied()) {
            $this->state->addChat('user', 'text', $text);
            $this->say('info', "Операция {$this->number($op)} уже описана. Чтобы заменить её, удалите плашку.");

            return;
        }

        // Выбор слота кнопкой: текст сообщения уже в ленте, показываем только выбор.
        $this->state->addChat('user', 'text', 'Операция '.$this->number($op));
        $amount = $this->amounts->parse($text);
        if ($amount !== $op->seed->amount) {
            $this->say('warning', 'Сумма в описании не совпадает с суммой операции '.$this->number($op)
                .' ('.self::money($op->seed->amount).'). В прототипе суммы за период зафиксированы — уточните, пожалуйста, описание.');

            return;
        }
        $this->occupy($op, $text);
    }

    private function occupy(Operation $op, string $text): void
    {
        $classified = $this->classifier->classify(Operation::fresh($op->seed)->with(userText: $text), $this->baseline);

        // Описание целиком вне рамок (изменить сумму, добавить операцию) — слот не занимаем.
        if ($classified->scopeMessage !== null && $classified->classification?->facts === null) {
            $this->say('warning', OperationClassifier::SCOPE_MESSAGE.'.', $op->seed->id);

            return;
        }

        $this->state->save($classified);
        $this->report($classified);
    }

    /**
     * SPEC v1.6 п. 5: ответ «Другое» без текста — модель не вызываем. Операция остаётся «нужно уточнение»,
     * вопрос остаётся открытым, поэтому следующее сообщение — ответ своими словами — уходит в модель.
     */
    public function askOwnWords(Operation $op): void
    {
        $this->say('info', $this->classifier->questions()->ownWords().'.', $op->seed->id);
    }

    private function answer(Operation $op, string $text): void
    {
        if ($this->classifier->questions()->isOther($text)) {
            $this->askOwnWords($op);

            return;
        }

        $question = $this->questionOf($op);
        $op = $this->classifier->withAnswer($op, $question->about, $text);
        $classified = $this->classifier->classify($op, $this->baseline);
        $this->state->save($classified);
        $this->report($classified);
    }

    /** Ответ системы после разбора: разбор, вопрос, предупреждение. */
    private function report(Operation $op): void
    {
        $id = $op->seed->id;

        if ($op->status === OperationStatus::Error) {
            $this->say('warning', "Операция {$this->number($op)}: ".self::FAILED, $id);

            return;
        }
        if ($op->scopeMessage !== null) {
            $this->say('warning', $op->scopeMessage.'.', $id);
        }

        $c = $op->classification;
        if ($c === null) {
            return;
        }

        // SPEC v1.4: этап — по правилу задания (task), что купили — summary модели или подпись purchase_kind.
        // Второй вид показывает плашка в режиме разработчика.
        $what = $c->summary ?? $c->facts->purchaseKind->label();
        $head = "Операция {$this->number($op)} · ".self::money($op->seed->amount).': ';
        $text = $head.$c->taskStage->label().' · '.$what.'. Почему: '.$c->rationale;
        // SPEC v1.6 п. 3: в простом режиме — фраза кода про этап + summary, без пояснения модели.
        // SPEC v1.8 п. 4: этап — в виде простого режима из конфига (simple_mode_view), как на плашке и в декомпозиции.
        $simpleReason = config('decomposition.simple_mode_view') === 'methodology'
            ? ($c->methodologyReason ?? $c->methodologyStage->label())
            : ($c->taskReason ?? $c->taskStage->label());
        $simple = $head.$simpleReason.' · '.$what.'.';
        $this->state->addChat('system', 'analysis', $text, $id, null, $simple);

        if ($op->status === OperationStatus::NeedsClarification) {
            $q = $c->questions[0] ?? null;
            if ($q !== null) {
                $this->state->addChat('system', 'question', $q->text, $id, [
                    'about' => $q->about->value,
                    'text' => $q->text,
                    'options' => $q->options,
                    'candidates' => null,
                    'sourceText' => null,
                ]);
            } else {
                $this->say('info', "Расскажите об операции {$this->number($op)} подробнее: кто эти клиенты и что именно они купили?", $id);
            }
        }
    }

    /** Занятая операция, которая ждёт ответа на вопрос модели. */
    private function pendingQuestion(): ?Operation
    {
        foreach ($this->state->operations() as $op) {
            if ($op->isOccupied() && $this->questionOf($op) !== null) {
                return $op;
            }
        }

        return null;
    }

    private function questionOf(Operation $op): ?\App\Domain\Decomposition\Question
    {
        return $op->status === OperationStatus::NeedsClarification ? ($op->classification?->questions[0] ?? null) : null;
    }

    private function candidateLabel(Operation $op): string
    {
        $seed = $op->seed;
        $qty = $seed->quantity === null ? '' : ', покупок: '.$seed->quantity;

        return "Операция {$this->number($op)} ({$this->shortText($seed->originalText)}{$qty})";
    }

    private function shortText(string $text): string
    {
        $first = preg_split('~(?<=[.!?])\s~u', $text)[0];

        return mb_strlen($first) > 90 ? rtrim(mb_substr($first, 0, 88)).'…' : rtrim($first, '.');
    }

    private function number(Operation $op): string
    {
        return preg_match('~(\d+)$~', $op->seed->id, $m) ? $m[1] : $op->seed->id;
    }

    private function say(string $kind, string $text, ?string $operationId = null): void
    {
        $this->state->addChat('system', $kind, $text, $operationId);
    }

    /** 3 000 000 → «3 млн», 1 500 000 → «1,5 млн», 500 000 → «500 тыс.», 999 → «999 ₽». */
    public static function money(int $rub): string
    {
        if ($rub >= 1_000_000) {
            return rtrim(rtrim(number_format($rub / 1_000_000, 2, ',', ' '), '0'), ',').' млн';
        }
        if ($rub >= 1_000) {
            return rtrim(rtrim(number_format($rub / 1_000, 1, ',', ' '), '0'), ',').' тыс.';
        }

        return $rub.' ₽';
    }
}
