<?php

namespace Tests\Unit\Domain;

use App\Domain\Decomposition\Decomposition;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\ScenarioCalculator;
use App\Domain\Decomposition\ScenarioInput;
use App\Domain\Decomposition\ScenarioResult;
use App\Domain\Decomposition\ScenarioWarnings;
use App\Domain\Decomposition\Warning;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SPEC v1.1 §5.5, §6, §8.1: сценарии S0–S3 и их предупреждения. База — вид task, всё подтверждено. */
class ScenarioCalculatorTest extends TestCase
{
    use DomainFixtures;

    private function base(): Decomposition
    {
        return $this->decompose($this->ops(), Policy::Task);
    }

    private function input(int $profit = 6_000_000, ?array $shares = null, int $conv = 2000, int $avgNew = 100_000, int $avgDev = 50_000): ScenarioInput
    {
        return new ScenarioInput($profit, $shares, $conv, $avgNew, $avgDev);
    }

    private function scenario(ScenarioInput $in, ?Decomposition $base = null): ScenarioResult
    {
        return (new ScenarioCalculator)->calculate($base ?? $this->base(), $this->baseline(), $in);
    }

    private function v(ScenarioResult $r, string $key): int
    {
        return $r->value($key)->value;
    }

    /** Сценарии §8.1: вход, выручка новых, клиенты, лиды, удержание (+%), покупки развития. */
    public static function scenarios(): array
    {
        return [
            'S0' => [4_500_000, null, 100_000, 18_000_000, 12_000_000, 120, 600, 4_000_000, 0, 40],
            'S1' => [6_000_000, null, 100_000, 24_000_000, 16_000_000, 160, 800, 5_333_333, 3333, 54],
            'S2' => [6_000_000, null, 110_000, 24_000_000, 16_000_000, 146, 730, 5_333_333, 3333, 54],
            'S3' => [6_000_000, [6000, 2500, 1500], 100_000, 24_000_000, 14_400_000, 144, 720, 6_000_000, 5000, 72],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_scenario(int $profit, ?array $shares, int $avgNew, int $t, int $new, int $clients, int $leads, int $ret, int $retDev, int $devUnits): void
    {
        $r = $this->scenario($this->input($profit, $shares, avgNew: $avgNew));
        $this->assertSame($t, $r->targetRevenue);
        $this->assertSame(0, $r->fixed);
        $this->assertSame($t, $this->v($r, 'revenue'));
        $this->assertSame($new, $this->v($r, 'new_revenue'));
        $this->assertSame($clients, $this->v($r, 'clients'));
        $this->assertSame($leads, $this->v($r, 'leads'));
        $this->assertSame($ret, $this->v($r, 'retention_revenue'));
        $this->assertSame($retDev, $r->value('retention_revenue')->deviationBp);
        $this->assertSame($devUnits, $this->v($r, 'development_units'));
        $this->assertSame($t, $new + $ret + $this->v($r, 'development_revenue'), 'сумма рубль в рубль');
    }

    public function test_s0_reproduces_fact(): void
    {
        $r = $this->scenario($this->input(4_500_000));
        $this->assertSame(2_000_000, $this->v($r, 'development_revenue'));
        foreach ($r->values as $v) {
            $this->assertSame($v->fact, $v->value, $v->key);
            $this->assertSame(0, $v->deviationBp, $v->key);
        }
    }

    public function test_s1_details(): void
    {
        $r = $this->scenario($this->input());
        $this->assertSame(2_666_667, $this->v($r, 'development_revenue'));
        $this->assertSame(3500, $r->value('development_units')->deviationBp, '54 vs 40 = +35%');
        $this->assertSame(3333, $r->value('clients')->deviationBp);
        $this->assertSame([6_000_000, 4_500_000, 3333], [$this->v($r, 'target_profit'), $r->value('target_profit')->fact, $r->value('target_profit')->deviationBp]);
        $this->assertSame(18_000_000, $r->value('revenue')->fact);
        $this->assertSame(6667, $r->shareBp['acquisition']);
    }

    public function test_s2_leads_from_whole_clients(): void
    {
        $r = $this->scenario($this->input(avgNew: 110_000));
        $this->assertSame(730, $this->v($r, 'leads'), 'от целых клиентов: 146 / 20% = 730');
        $this->assertSame(2167, $r->value('clients')->deviationBp);
        $this->assertSame(2167, $r->value('leads')->deviationBp);
        $this->assertSame(1000, $r->value('avg_new')->deviationBp);
    }

    public function test_s3_details(): void
    {
        $r = $this->scenario($this->input(shares: [6000, 2500, 1500]));
        $this->assertSame(3_600_000, $this->v($r, 'development_revenue'));
        $this->assertSame(8000, $r->value('development_units')->deviationBp);
        $this->assertSame(['acquisition' => 6000, 'retention' => 2500, 'development' => 1500], array_intersect_key($r->shareBp, array_flip(['acquisition', 'retention', 'development'])));
    }

    // --- Предупреждения §8.1 ---

    /** @return array<string, string[]> code => valueKeys */
    private function warnings(ScenarioInput $in): array
    {
        $ws = (new ScenarioWarnings)->evaluate($this->base(), $this->scenario($in), self::THRESHOLDS);
        $out = [];
        foreach ($ws as $w) {
            $this->assertInstanceOf(Warning::class, $w);
            $this->assertNotSame('', $w->text);
            $out[$w->code->value] = $w->valueKeys;
        }

        return $out;
    }

    public function test_s0_no_warnings(): void
    {
        $this->assertSame([], $this->warnings($this->input(4_500_000)));
    }

    public function test_s1_warnings(): void
    {
        $w = $this->warnings($this->input());
        $this->assertSame(['W1', 'W3', 'W4'], array_keys($w));
        foreach (['clients', 'leads', 'retention_revenue', 'development_revenue'] as $key) {
            $this->assertContains($key, $w['W1']);
        }
        $this->assertNotContains('target_profit', $w['W1']);
        $this->assertNotContains('revenue', $w['W1']);
        $this->assertNotContains('new_revenue', $w['W1']);
    }

    public function test_s2_warnings(): void
    {
        $w = $this->warnings($this->input(avgNew: 110_000));
        $this->assertSame(['W1', 'W2', 'W3', 'W4'], array_keys($w));
        $this->assertContains('retention_revenue', $w['W1']);
        $this->assertContains('development_revenue', $w['W1']);
        $this->assertNotContains('clients', $w['W1'], 'клиенты +22% не превышают порог');
        $this->assertNotContains('leads', $w['W1'], 'лиды 730 = +21,7% не превышают порог');
        $this->assertSame(['avg_new'], $w['W2']);
    }

    public function test_s3_warnings(): void
    {
        $w = $this->warnings($this->input(shares: [6000, 2500, 1500]));
        $this->assertSame(['W1', 'W3', 'W4'], array_keys($w));
        $this->assertContains('retention_revenue', $w['W1']);
        $this->assertContains('development_revenue', $w['W1']);
        $this->assertNotContains('clients', $w['W1']);
        $this->assertNotContains('leads', $w['W1']);
    }

    public function test_w5_when_new_share_grows(): void
    {
        $ws = (new ScenarioWarnings)->evaluate($this->base(), $this->scenario($this->input(4_500_000, [8000, 1000, 1000])), self::THRESHOLDS);
        $w5 = array_values(array_filter($ws, fn (Warning $w) => $w->code->value === 'W5'));
        $this->assertCount(1, $w5);
        $this->assertStringContainsString('доля новых 67% → 80%', $w5[0]->text);
    }

    public function test_w2_for_development_check(): void
    {
        $w = $this->warnings($this->input(4_500_000, avgDev: 60_000));
        $this->assertSame(['avg_dev'], $w['W2']);
    }

    // --- Вход по умолчанию и fixed ---

    public function test_default_input(): void
    {
        $in = (new ScenarioCalculator)->defaultInput($this->base(), $this->baseline());
        $this->assertSame([6_000_000, null, 2000, 100_000, 50_000], [$in->targetProfit, $in->sharesBp, $in->conversionBp, $in->avgNew, $in->avgDev]);
    }

    public function test_default_avg_dev_falls_back_to_crm_when_check_unknown(): void
    {
        $base = $this->decompose($this->ops('expansion'), Policy::Methodology);
        $in = (new ScenarioCalculator)->defaultInput($base, $this->baseline());
        $this->assertSame(50_000, $in->avgDev);
        $r = $this->scenario($in, $base);
        $this->assertNull($r->value('development_units')->fact, 'факт неизвестен');
        $this->assertNull($r->value('development_units')->deviationBp);
        $this->assertSame(50_000, $r->value('avg_dev')->fact);
    }

    public function test_fixed_is_reactivation_plus_unallocated(): void
    {
        $base = $this->decompose($this->ops('lapsed'), Policy::Methodology);
        $r = $this->scenario($this->input(4_500_000), $base);
        $this->assertSame(1_000_000, $r->fixed);
        $this->assertSame([12_000_000, 2_000_000, 3_000_000], [$this->v($r, 'new_revenue'), $this->v($r, 'retention_revenue'), $this->v($r, 'development_revenue')]);
        $this->assertSame(60, $this->v($r, 'development_units'));

        $unclear = $this->decompose($this->ops('unclear'), Policy::Methodology);
        $this->assertSame(1_000_000, $this->scenario($this->input(), $unclear)->fixed);
    }

    // --- Валидация входа ---

    public static function invalidInputs(): array
    {
        return [
            'сумма долей ≠ 100%' => [6_000_000, [6000, 2500, 1000], 2000, 100_000, 50_000],
            'отрицательная доля' => [6_000_000, [11000, -500, -500], 2000, 100_000, 50_000],
            'не три доли' => [6_000_000, [5000, 5000], 2000, 100_000, 50_000],
            'конверсия 0' => [6_000_000, null, 0, 100_000, 50_000],
            'чек новых 0' => [6_000_000, null, 2000, 0, 50_000],
            'чек развития 0' => [6_000_000, null, 2000, 100_000, 0],
            'чек отрицательный' => [6_000_000, null, 2000, -1, 50_000],
            'прибыль 0' => [0, null, 2000, 100_000, 50_000],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input(int $profit, ?array $shares, int $conv, int $avgNew, int $avgDev): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->scenario(new ScenarioInput($profit, $shares, $conv, $avgNew, $avgDev));
    }

    /** SPEC v1.5 п. 6 (тест задан человеком): доли 68/21/11, конверсия 23%, чек новых 90 000 → 182 клиента, 182 / 23% = 791,3 → 792 лида. */
    public function test_v15_integer_shares_example(): void
    {
        $r = $this->scenario($this->input(6_000_000, [6800, 2100, 1100], 2300, 90_000, 50_000));
        $this->assertSame(16_320_000, $this->v($r, 'new_revenue'));
        $this->assertSame(182, $this->v($r, 'clients'));
        $this->assertSame(792, $this->v($r, 'leads'));
    }
    // --- v1.6 ---

    /** SPEC v1.6 п. 1: W1 только на рост, в т.ч. у вводимых рычагов. Конверсия 38% при факте 20% → +90%. */
    public function test_v16_w1_conversion_growth(): void
    {
        $r = $this->scenario($this->input(4_500_000, conv: 3800));
        $this->assertSame(9000, $r->value('conversion')->deviationBp);
        $w = $this->warnings($this->input(4_500_000, conv: 3800));
        $this->assertContains('conversion', $w['W1']);
    }

    /** SPEC v1.6 п. 1: снижение конверсии (15% при факте 20% = −25%… и ниже) W1 не даёт. */
    public function test_v16_w1_ignores_decrease(): void
    {
        $w = $this->warnings($this->input(4_500_000, conv: 1500));
        $this->assertNotContains('conversion', $w['W1'] ?? []);
        $w = $this->warnings($this->input(4_500_000, conv: 1000));
        $this->assertNotContains('conversion', $w['W1'] ?? [], 'конверсия −50% — снижение, не подсвечиваем');
    }

    /** SPEC v1.6 п. 2: значения по умолчанию простого режима (доли 67/22/11) → W5 нет (67% = 67%). */
    public function test_v16_simple_defaults_no_w5(): void
    {
        $w = $this->warnings($this->input(6_000_000, [6700, 2200, 1100], 2000, 100_000, 50_000));
        $this->assertArrayNotHasKey('W5', $w);
    }

    /** SPEC v1.6 п. 2: доля 68% при факте 67% → W5 есть (строго больше в целых процентах). */
    public function test_v16_w5_integer_percent(): void
    {
        $w = $this->warnings($this->input(6_000_000, [6800, 2100, 1100]));
        $this->assertArrayHasKey('W5', $w);
    }
}
