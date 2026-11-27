<?php

namespace App\Domain\Decomposition;

/**
 * Сумма операции из текста пользователя (SPEC §5.3a). Сумму извлекает код, не LLM.
 *
 * Сумма — число с денежной единицей: «2 млн», «1,5 млн», «500 тыс.», «2 000 000 ₽», «2000000 руб»,
 * «миллион», «два миллиона», «полтора миллиона», «1 млн 200 тыс.». Числа без единицы («20 покупок»,
 * «12 месяцев») — не сумма.
 */
final class AmountParser
{
    private const NUM = '\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?:[.,]\d+)?|\d+(?:[.,]\d+)?';

    private const MLN = 'млн\.?|миллион(?:ов|а)?';

    private const THS = 'тыс\.?|тысяч[аиу]?';

    private const CUR = '₽|руб(?:лей|ля|ль)?\.?|р\.';

    /** Слова-числа: значение в половинках (полтора = 3), чтобы не считать во float. */
    private const WORDS = [
        'пол' => 1, 'полтора' => 3, 'полторы' => 3,
        'один' => 2, 'одна' => 2, 'одну' => 2, 'одного' => 2,
        'два' => 4, 'две' => 4, 'двух' => 4, 'три' => 6, 'трех' => 6, 'четыре' => 8, 'четырех' => 8,
        'пять' => 10, 'шесть' => 12, 'семь' => 14, 'восемь' => 16, 'девять' => 18, 'десять' => 20,
        'двадцать' => 40, 'тридцать' => 60, 'сорок' => 80, 'пятьдесят' => 100, 'шестьдесят' => 120,
        'семьдесят' => 140, 'восемьдесят' => 160, 'девяносто' => 180,
        'сто' => 200, 'двести' => 400, 'триста' => 600, 'четыреста' => 800, 'пятьсот' => 1000,
        'шестьсот' => 1200, 'семьсот' => 1400, 'восемьсот' => 1600, 'девятьсот' => 1800,
    ];

    /** Одна сумма или null: суммы нет либо их несколько разных (тогда см. all()). */
    public function parse(string $text): ?int
    {
        $all = $this->all($text);

        return count($all) === 1 ? $all[0] : null;
    }

    /** @return int[] все разные суммы в рублях в порядке появления */
    public function all(string $text): array
    {
        $text = str_replace('ё', 'е', mb_strtolower($text));
        $words = implode('|', array_map(fn ($w) => preg_quote($w, '~'), self::wordsByLength()));
        $q = '(?:'.self::NUM.')|(?:(?:'.$words.')(?!\p{L})\s*)+';
        $end = '(?!\p{L})';

        $re = '~(?<![\p{L}\d.,])(?:'
            .'(?:(?<q1>'.$q.')\s*)?(?<m1>'.self::MLN.')'.$end.'(?:\s*(?:и\s+)?(?<q2>'.$q.')\s*(?:'.self::THS.')'.$end.')?'
            .'|(?:(?<q3>'.$q.')\s*)?(?:'.self::THS.')'.$end
            .'|(?<q4>'.self::NUM.')\s*(?:'.self::CUR.')(?![\p{L}\d])'
            .')~u';

        preg_match_all($re, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $out = [];
        foreach ($matches as $m) {
            $amount = match (true) {
                isset($m['m1']) => $this->quantity($m['q1'] ?? null, 1_000_000)
                    + (isset($m['q2']) ? $this->quantity($m['q2'], 1_000) : 0),
                isset($m['q4']) => $this->quantity($m['q4'], 1),
                default => $this->quantity($m['q3'] ?? null, 1_000),
            };
            if ($amount > 0 && ! in_array($amount, $out, true)) {
                $out[] = $amount;
            }
        }

        return $out;
    }

    /** «1,5» × 1 000 000 = 1 500 000; «полтора» × 1 000 000; пусто («миллион») = 1 × множитель. */
    private function quantity(?string $q, int $multiplier): int
    {
        $q = trim((string) $q);
        if ($q === '') {
            return $multiplier;
        }

        if (preg_match('~^\d~', $q)) {
            $q = preg_replace('~[\s\x{00A0}\x{202F}]~u', '', $q);
            [$int, $frac] = array_pad(preg_split('~[.,]~', $q, 2), 2, '');
            $value = (int) $int * $multiplier;
            if ($frac !== '') {
                $value += intdiv((int) $frac * $multiplier, 10 ** strlen($frac));
            }

            return $value;
        }

        $halves = 0;
        foreach (preg_split('~\s+~u', $q, flags: PREG_SPLIT_NO_EMPTY) as $w) {
            $halves += self::WORDS[$w] ?? 0;
        }

        return intdiv($halves * $multiplier, 2);
    }

    /** Длинные слова раньше коротких: «полтора» не должно читаться как «пол». */
    private static function wordsByLength(): array
    {
        $w = array_keys(self::WORDS);
        usort($w, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return $w;
    }
}
