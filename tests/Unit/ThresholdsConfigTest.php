<?php

namespace Tests\Unit;

use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\ScenarioCalculator;
use App\Domain\Decomposition\ScenarioInput;
use App\Domain\Decomposition\ScenarioWarnings;
use Tests\TestCase;
use Tests\Unit\Domain\DomainFixtures;

/** Пороги из .env (решение человека): доли → bp; неверное значение → значение по умолчанию. */
class ThresholdsConfigTest extends TestCase
{
    use DomainFixtures;

    private const VARS = ['SCENARIO_W1_THRESHOLD', 'INSIGHT_NEW_SHARE_THRESHOLD'];

    protected function tearDown(): void
    {
        foreach (self::VARS as $k) {
            $this->setEnv($k, null);
        }
        parent::tearDown();
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    /** Свежее чтение config/decomposition.php с текущим окружением. */
    private function thresholds(): array
    {
        return (require config_path('decomposition.php'))['thresholds'];
    }

    public function test_defaults_are_25_and_50_percent(): void
    {
        $this->assertSame(['w1_deviation_bp' => 2500, 'insight_new_share_bp' => 5000], $this->thresholds());
    }

    public function test_fractions_are_converted_to_bp(): void
    {
        $this->setEnv('SCENARIO_W1_THRESHOLD', '0.5');
        $this->setEnv('INSIGHT_NEW_SHARE_THRESHOLD', '0.6');

        $this->assertSame(['w1_deviation_bp' => 5000, 'insight_new_share_bp' => 6000], $this->thresholds());
    }

    public function test_invalid_values_fall_back_to_defaults(): void
    {
        $this->setEnv('SCENARIO_W1_THRESHOLD', 'abc');
        $this->setEnv('INSIGHT_NEW_SHARE_THRESHOLD', '-1');

        $this->assertSame(['w1_deviation_bp' => 2500, 'insight_new_share_bp' => 5000], $this->thresholds());
    }

    public function test_s1_has_no_w1_with_threshold_50_percent(): void
    {
        $this->setEnv('SCENARIO_W1_THRESHOLD', '0.5');
        $base = $this->decompose($this->ops(), Policy::Task);
        $s1 = (new ScenarioCalculator)->calculate($base, $this->baseline(), new ScenarioInput(6_000_000, null, 2000, 100_000, 50_000));

        $codes = fn (array $t) => array_map(fn ($w) => $w->code->value, (new ScenarioWarnings)->evaluate($base, $s1, $t));

        // S1: рост +33–35% — выше порога 25%, но ниже 50%
        $this->assertContains('W1', $codes(self::THRESHOLDS));
        $this->assertNotContains('W1', $codes($this->thresholds()));
        $this->assertSame(['W3', 'W4'], $codes($this->thresholds()));
    }
}
