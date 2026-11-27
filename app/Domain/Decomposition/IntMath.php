<?php

namespace App\Domain\Decomposition;

use InvalidArgumentException;

/** Целочисленная арифметика без float: деление с округлением и форматирование для текстов. */
final class IntMath
{
    /** round(n / d) к ближайшему, половина — от нуля (half up для положительных). */
    public static function roundDiv(int $n, int $d): int
    {
        if ($d <= 0) {
            throw new InvalidArgumentException('Divisor must be positive');
        }

        return $n >= 0 ? intdiv(2 * $n + $d, 2 * $d) : -intdiv(-2 * $n + $d, 2 * $d);
    }

    /** ceil(n / d) для n ≥ 0. */
    public static function ceilDiv(int $n, int $d): int
    {
        if ($d <= 0 || $n < 0) {
            throw new InvalidArgumentException('ceilDiv expects n >= 0 and d > 0');
        }

        return intdiv($n + $d - 1, $d);
    }

    /** Доля part / whole в bp; null, если база 0. */
    public static function shareBp(int $part, int $whole): ?int
    {
        return $whole > 0 ? self::roundDiv($part * 10000, $whole) : null;
    }

    /** bp → целые проценты: 6667 → «67%», со знаком при $signed: 3333 → «+33%». */
    public static function percent(int $bp, bool $signed = false): string
    {
        $p = self::roundDiv($bp, 100);

        return ($signed && $p > 0 ? '+' : '').$p.'%';
    }

    /** Рубли → «2 млн», «1,5 млн» (до десятых). */
    public static function millions(int $rub): string
    {
        $tenths = self::roundDiv($rub, 100_000);
        $frac = abs($tenths) % 10;

        return intdiv($tenths, 10).($frac ? ','.$frac : '').' млн';
    }

    /** 12000000 → «12 000 000». */
    public static function number(int $n): string
    {
        return number_format($n, 0, '', ' ');
    }
}
