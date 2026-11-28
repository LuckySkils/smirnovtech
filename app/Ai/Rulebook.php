<?php

namespace App\Ai;

use InvalidArgumentException;

/**
 * Набор правил R1–Rn из resources/methodology/rulebook.md.
 * Формат строки правила: `- **Rn** — текст`. Остальные строки файла игнорируются.
 */
final readonly class Rulebook
{
    /** @param array<int, array{id: string, text: string}> $rules */
    public function __construct(public array $rules)
    {
        if ($rules === []) {
            throw new InvalidArgumentException('Rulebook is empty');
        }
    }

    public static function fromFile(?string $path = null): self
    {
        $path ??= (string) config('decomposition.rulebook_path');
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new InvalidArgumentException("Rulebook not found: {$path}");
        }

        return self::fromMarkdown($content);
    }

    public static function fromMarkdown(string $markdown): self
    {
        preg_match_all('/^\s*[-*]\s+\*\*(R\d+)\*\*\s+[—–-]\s+(.+?)\s*$/mu', $markdown, $m, PREG_SET_ORDER);

        $rules = [];
        foreach ($m as [, $id, $text]) {
            $rules[$id] = ['id' => $id, 'text' => $text];
        }

        return new self(array_values($rules));
    }

    /** @return string[] */
    public function ids(): array
    {
        return array_column($this->rules, 'id');
    }

    public function has(string $id): bool
    {
        return in_array($id, $this->ids(), true);
    }

    public function text(string $id): ?string
    {
        foreach ($this->rules as $rule) {
            if ($rule['id'] === $id) {
                return $rule['text'];
            }
        }

        return null;
    }

    /** Для промпта: «- R1 — текст» построчно. */
    public function toPromptList(): string
    {
        return implode("\n", array_map(fn (array $r) => "- {$r['id']} — {$r['text']}", $this->rules));
    }

    /** @return array<int, array{id: string, text: string}> для props UI */
    public function toArray(): array
    {
        return $this->rules;
    }
}
