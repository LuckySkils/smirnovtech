<?php

namespace Tests\Unit\Domain;

use App\Domain\Decomposition\DecompositionCalculator;
use App\Domain\Decomposition\Insights;
use App\Domain\Decomposition\InsightsBuilder;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\StagePolicy;
use PHPUnit\Framework\TestCase;

/** SPEC §5.4: детерминированные «Выводы» и «Что сделать». */
class InsightsBuilderTest extends TestCase
{
    use DomainFixtures;

    private function build(array $ops, Policy $view, array $thresholds = self::THRESHOLDS): Insights
    {
        $task = $this->decompose($ops, Policy::Task);
        $meth = $this->decompose($ops, Policy::Methodology);
        $diff = (new DecompositionCalculator(new StagePolicy))->policyDiff($task, $meth, $ops);

        return (new InsightsBuilder(new StagePolicy))->build($task, $meth, $view, $ops, $diff, $thresholds);
    }

    public function test_task_view_all_confirmed_op3_expansion(): void
    {
        $i = $this->build($this->ops('expansion'), Policy::Task);

        $this->assertSame([
            '67% выручки дают новые продажи: при падении притока выручка упадёт так же (низкая устойчивость)',
            'По методологии в развитии ещё 2 млн — сейчас они записаны в удержание',
            'Не хватает данных, чтобы оценить удержание: клиенты на начало периода, отток, конверсия в удержание, средний доход с клиента',
        ], $i->conclusions);

        $this->assertSame([
            'Посчитать число продлений и базу клиентов на начало периода',
            'Заводить такие покупки в воронку развития в CRM: op2, op3',
            'Фиксировать число сотрудников клиента при квалификации — это ёмкость для развития',
        ], $i->actions);
    }

    public function test_threshold_from_config(): void
    {
        $i = $this->build($this->ops(), Policy::Task, ['w1_deviation_bp' => 2500, 'insight_new_share_bp' => 7000]);
        foreach ($i->conclusions as $c) {
            $this->assertStringNotContainsString('низкая устойчивость', $c);
        }
    }

    public function test_nothing_confirmed_has_no_diff_conclusion(): void
    {
        $i = $this->build($this->freshOps(), Policy::Task);
        foreach ($i->conclusions as $c) {
            $this->assertStringNotContainsString('По методологии', $c);
        }
        $this->assertNotContains('Заводить такие покупки в воронку развития в CRM: op2', $i->actions);
    }

    public function test_unclear_operation_action(): void
    {
        $i = $this->build($this->ops('unclear'), Policy::Methodology);
        $this->assertContains('Уточнить механику операции op3', $i->actions);
        $this->assertContains('Заводить такие покупки в воронку развития в CRM: op2', $i->actions);
    }

    public function test_reactivation_diff_conclusion(): void
    {
        $i = $this->build($this->ops('lapsed'), Policy::Methodology);
        $this->assertContains('По методологии в развитии ещё 1 млн — сейчас они записаны в удержание', $i->conclusions);
        $this->assertContains('По методологии в возврате ещё 1 млн — сейчас они записаны в удержание', $i->conclusions);
    }
}
