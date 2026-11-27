<?php

namespace App\Ai;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\HistoryEntry;
use App\Domain\Decomposition\Operation;
use InvalidArgumentException;

/**
 * Сообщения для LLM (SPEC §4): системный промпт из resources/methodology/prompt.md
 * (плейсхолдеры {{rules}}, {{crm_dev_avg}}, {{banned_terms}}) + контекст операции. Весь пользовательский текст — внутри <user_text>.
 */
final class PromptBuilder
{
    public function __construct(
        private readonly ?string $templatePath = null,
        private readonly ?BannedTerms $banned = null,
    ) {}

    /** @return array<int, array{role: string, content: string}> */
    public function build(Operation $op, Baseline $baseline, Rulebook $rulebook): array
    {
        return [
            ['role' => 'system', 'content' => $this->system($baseline, $rulebook)],
            ['role' => 'user', 'content' => $this->user($op, $baseline)],
        ];
    }

    /** Сообщения одной строкой — для trace («Что ушло в модель») и логов. */
    public static function render(array $messages): string
    {
        return implode("\n\n", array_map(
            fn (array $m) => '['.$m['role']."]\n".$m['content'],
            $messages,
        ));
    }

    private function system(Baseline $baseline, Rulebook $rulebook): string
    {
        $path = $this->templatePath ?? (string) config('decomposition.prompt_path');
        $template = @file_get_contents($path);
        if ($template === false) {
            throw new InvalidArgumentException("Prompt template not found: {$path}");
        }

        return trim(strtr($template, [
            '{{rules}}' => $rulebook->toPromptList(),
            '{{crm_dev_avg}}' => self::rub($baseline->crmDevAvg()),
            // SPEC v1.6 п. 6: язык для руководителя — запрещённые слова из banned-terms.json.
            '{{banned_terms}}' => ($this->banned ?? new BannedTerms)->forPrompt(),
        ]));
    }

    private function user(Operation $op, Baseline $baseline): string
    {
        $seed = $op->seed;
        $lines = [
            "Операция {$seed->id} («{$seed->title}»), период — последние 12 месяцев.",
            'Сумма: '.self::rub($seed->amount).' (зафиксирована, не меняется).',
            'Количество покупок: '.($seed->quantity === null ? 'неизвестно' : (string) $seed->quantity).'.',
            'Отмечена в CRM как развитие: '.($seed->crmMarkedDevelopment ? 'да' : 'нет').'.',
            'Входит в первые покупки: '.($seed->isFirstPurchase
                ? 'да'
                : 'нет — первые покупки новых клиентов учтены отдельно, клиенты этой операции уже покупали раньше').'.',
            'Средний чек покупок развития из CRM для сравнения: '.self::rub($baseline->crmDevAvg())
                ." ({$baseline->crmDevCount} покупок).",
            '',
            'Исходное описание от предпринимателя:',
            // Описание из чата (SPEC §5.3a) заменяет текст задания.
            self::wrap($op->userText ?? $seed->originalText),
        ];

        if ($op->history === []) {
            $lines[] = '';
            $lines[] = 'Уточнений пока нет.';
        } else {
            $lines[] = '';
            $lines[] = 'История уточнений (от старых к новым, последняя — самая новая):';
            foreach (array_values($op->history) as $i => $entry) {
                $lines[] = ($i + 1).'. '.self::entryLabel($entry).':';
                $lines[] = self::wrap($entry->text);
            }
        }

        $lines[] = '';
        $lines[] = 'Извлеки факты и верни JSON по формату из инструкции.';

        return implode("\n", $lines);
    }

    private static function entryLabel(HistoryEntry $entry): string
    {
        if ($entry->kind === HistoryEntry::KIND_ANSWER) {
            return $entry->about === null
                ? 'Ответ на уточняющий вопрос'
                : "Ответ на вопрос про {$entry->about->value} ({$entry->about->label()})";
        }

        return 'Новое описание операции';
    }

    /** Текст пользователя как данные: теги <user_text> внутри него обезвреживаются, чтобы нельзя было «выйти» из блока. */
    private static function wrap(string $text): string
    {
        $safe = preg_replace('~<\s*/?\s*user_text\s*>~iu', '', $text) ?? '';

        return "<user_text>\n".trim($safe)."\n</user_text>";
    }

    private static function rub(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' ₽';
    }
}
