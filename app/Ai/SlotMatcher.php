<?php

namespace App\Ai;

use App\Domain\Decomposition\OperationSeed;
use InvalidArgumentException;

/**
 * Выбор слота операции по смыслу (SPEC §5.3a), когда свободных слотов с той же суммой несколько.
 * Один короткий вызов LLM: строгий JSON {"slot": <id из кандидатов>}, enum строится по кандидатам.
 * Код проверяет, что выбранный слот есть среди кандидатов; иначе (или при ошибке модели) slot = null —
 * тогда чат спрашивает пользователя «К какой операции это относится?».
 */
final class SlotMatcher
{
    public function __construct(
        private readonly LlmClient $llm,
        private readonly ?string $templatePath = null,
    ) {}

    /** @param OperationSeed[] $candidates */
    public function match(string $text, array $candidates): SlotMatch
    {
        $ids = array_values(array_map(fn (OperationSeed $s) => $s->id, $candidates));
        if (count($ids) < 2) {
            throw new InvalidArgumentException('SlotMatcher вызывается только при нескольких кандидатах');
        }

        $messages = $this->messages($text, $candidates);
        $prompt = PromptBuilder::render($messages);

        try {
            $raw = $this->llm->complete($messages, self::schema($ids));
        } catch (LlmException $e) {
            return new SlotMatch(null, $prompt, '', $e->getMessage());
        }

        $data = json_decode(self::stripFences($raw), true);
        $slot = is_array($data) && is_string($data['slot'] ?? null) ? $data['slot'] : null;
        if ($slot === null || ! in_array($slot, $ids, true)) {
            LlmLog::channel()->warning('llm.slot_invalid', ['candidates' => $ids, 'response' => $raw]);

            return new SlotMatch(null, $prompt, $raw, 'Ответ модели вне списка кандидатов');
        }

        return new SlotMatch($slot, $prompt, $raw, null);
    }

    /** Схема строится по кандидатам; enum без null — строгий режим провайдера null в enum не принимает. */
    public static function schema(array $ids): array
    {
        return [
            'title' => 'slot_choice',
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['slot'],
            'properties' => ['slot' => ['type' => 'string', 'enum' => array_values($ids)]],
        ];
    }

    /** @param OperationSeed[] $candidates */
    private function messages(string $text, array $candidates): array
    {
        $path = $this->templatePath ?? resource_path('methodology/slot-prompt.md');
        $system = @file_get_contents($path);
        if ($system === false) {
            throw new InvalidArgumentException("Slot prompt not found: {$path}");
        }

        $lines = ['Операции из задания (кандидаты):'];
        foreach ($candidates as $seed) {
            $lines[] = "- {$seed->id}: «{$seed->originalText}» Количество покупок: "
                .($seed->quantity === null ? 'неизвестно' : (string) $seed->quantity).'.';
        }
        $safe = trim(preg_replace('~<\s*/?\s*user_text\s*>~iu', '', $text) ?? '');
        $lines[] = '';
        $lines[] = 'Сообщение предпринимателя:';
        $lines[] = "<user_text>\n{$safe}\n</user_text>";
        $lines[] = '';
        $lines[] = 'К какой операции из списка относится сообщение? Верни JSON {"slot": "<id>"}.';

        return [
            ['role' => 'system', 'content' => trim($system)],
            ['role' => 'user', 'content' => implode("\n", $lines)],
        ];
    }

    private static function stripFences(string $raw): string
    {
        return trim(preg_replace('~^\s*```(?:json)?\s*|\s*```\s*$~i', '', $raw) ?? $raw);
    }
}
