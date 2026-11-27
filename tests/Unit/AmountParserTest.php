<?php

namespace Tests\Unit;

use App\Domain\Decomposition\AmountParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SPEC §5.3a: сумму из текста извлекает код. */
class AmountParserTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            ['продлили обслуживание на 2 млн', 2_000_000],
            ['2 млн рублей', 2_000_000],
            ['2 000 000 ₽', 2_000_000],
            ["2\u{00A0}000\u{00A0}000 руб.", 2_000_000],
            ['2000000 руб', 2_000_000],
            ['1,5 млн', 1_500_000],
            ['1.5 млн', 1_500_000],
            ['500 тыс.', 500_000],
            ['на 500 тысяч рублей', 500_000],
            ['купили на миллион', 1_000_000],
            ['Два миллиона выручки', 2_000_000],
            ['полтора миллиона', 1_500_000],
            ['1 млн 200 тыс.', 1_200_000],
            ['пятьсот тысяч', 500_000],
            ['Таких покупок было 20, всего на 1 млн рублей.', 1_000_000],
            ['За последние 12 месяцев это принесло 2 млн рублей выручки.', 2_000_000],
            ['старые клиенты повторно купили на 1 млн', 1_000_000],
            ['было 2 млн, то есть 2 000 000 ₽', 2_000_000],
        ];
    }

    #[DataProvider('amounts')]
    public function test_parses_amount(string $text, int $expected): void
    {
        $this->assertSame($expected, (new AmountParser)->parse($text));
    }

    public static function notAmounts(): array
    {
        return [
            ['20 покупок'],
            ['за 12 месяцев'],
            ['клиенты продлили обслуживание'],
            ['три офиса и 40 сотрудников'],
            [''],
        ];
    }

    #[DataProvider('notAmounts')]
    public function test_numbers_without_money_unit_are_not_amounts(string $text): void
    {
        $this->assertSame([], (new AmountParser)->all($text));
        $this->assertNull((new AmountParser)->parse($text));
    }

    public function test_several_different_amounts_give_null_and_list(): void
    {
        $p = new AmountParser;
        $text = 'на самом деле там было 3 млн, и ещё продали новому клиенту на 500 тыс.';

        $this->assertNull($p->parse($text));
        $this->assertSame([3_000_000, 500_000], $p->all($text));
    }
}
