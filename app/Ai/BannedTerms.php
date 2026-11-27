<?php

namespace App\Ai;

use InvalidArgumentException;

/**
 * Слова, которых не должно быть в текстах для руководителя (SPEC v1.6 п. 6):
 * resources/methodology/banned-terms.json. stems — по основе (подстрока), words — целым словом; регистр не важен.
 */
final class BannedTerms
{
    /** @var string[] */
    private array $stems;

    /** @var string[] */
    private array $words;

    public function __construct(?string $path = null)
    {
        $path ??= resource_path('methodology/banned-terms.json');
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException("Banned terms not found: {$path}");
        }
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->stems = $data['stems'];
        $this->words = $data['words'];
    }

    /** @return string[] найденные термины */
    public function find(string $text): array
    {
        $lower = mb_strtolower($text);
        $found = [];
        foreach ($this->stems as $stem) {
            if (str_contains($lower, mb_strtolower($stem))) {
                $found[] = $stem;
            }
        }
        foreach ($this->words as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $text)) {
                $found[] = $word;
            }
        }

        return $found;
    }

    /** Список для промпта: «юнит потребления», «механика»… */
    public function forPrompt(): string
    {
        return implode(', ', array_map(fn (string $t) => '«'.$t.'»', [...$this->stems, ...$this->words]));
    }
}
