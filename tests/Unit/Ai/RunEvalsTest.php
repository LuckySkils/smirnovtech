<?php

namespace Tests\Unit\Ai;

use App\Ai\LlmClient;
use Tests\TestCase;

class RunEvalsTest extends TestCase
{
    private string $output;

    protected function setUp(): void
    {
        parent::setUp();
        $this->output = storage_path('framework/testing/evals-report-'.uniqid().'.md');
    }

    protected function tearDown(): void
    {
        @unlink($this->output);
        parent::tearDown();
    }

    public function test_cases_file_has_spec_cases(): void
    {
        $cases = json_decode(file_get_contents(base_path('evals/cases.json')), true)['cases'];

        $this->assertSame(['1', '2', '3', '3a', '3b', '3c', '4', '5', '6', '7', '7b', '8', '9', '10', '11'], array_column($cases, 'id'));
    }

    public function test_runs_all_cases_on_fake_client_and_writes_report(): void
    {
        $fake = FakeLlmClient::scripted();
        $this->app->instance(LlmClient::class, $fake);

        $this->artisan('evals:run', ['--runs' => 2, '--output' => $this->output])->assertSuccessful();

        $report = file_get_contents($this->output);
        // 13 кейсов разбора × 2 + 2 кейса выбора слота × 2; в кейсе 8 «Другое» модель не вызывает
        $this->assertCount(30, $fake->calls);
        $this->assertStringContainsString('Модель: `fake/model`', $report);
        $this->assertStringContainsString('**15/15**', $report);
        $this->assertStringContainsString('rule_ids модели: [R2]', $report);
        $this->assertStringContainsString('кандидаты op2, op3 → slot = op3', $report);
        $this->assertStringContainsString('| Кейс | Ожидание | Что получили | Прошло |', $report);
        $this->assertStringContainsString('2/2 |', $report);
        $this->assertStringContainsString('scope_violation = amount_change, факты не менялись', $report);
        $this->assertStringNotContainsString('## Что не прошло', $report);
        $this->assertStringContainsString('ответ «Другое» → модель не вызывалась, код: «Опишите, пожалуйста, своими словами', $report);
    }

    public function test_banned_terms_in_rationale_fail_the_case(): void
    {
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => FakeLlmClient::answer(['rationale' => 'Механика покупки — продление по правилам R2.'])));

        $this->artisan('evals:run', ['--runs' => 1, '--case' => ['1'], '--output' => $this->output])->assertFailed();

        $report = file_get_contents($this->output);
        $this->assertStringContainsString('в rationale термины: механик, по правилам, R2', $report);
    }

    public function test_context_rule_ids_in_raw_answer_fail_the_case(): void
    {
        // SPEC v1.9 п. 2: валидатор R8 выкинет, но evals проверяют, что модель сама не ссылается на R7–R9.
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => FakeLlmClient::answer(['rule_ids' => ['R2', 'R8']])));

        $this->artisan('evals:run', ['--runs' => 1, '--case' => ['1'], '--output' => $this->output])->assertFailed();

        $report = file_get_contents($this->output);
        $this->assertStringContainsString('rule_ids вне {R1, R2, R3, R4, R5, R6}: R8', $report);
    }

    public function test_case_9_fails_when_model_picks_other_with_doubt(): void
    {
        // AI_LOG 17: сомнение в тексте, а в поле other — код разнёс бы в развитие. Кейс 9 это ловит.
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => FakeLlmClient::answer([
            'purchase_kind' => 'other', 'rule_ids' => ['R6'],
            'rationale' => 'Клиенты обновили парк машин, но не видно, заменили ли они старые или добавили новые.',
        ])));

        $this->artisan('evals:run', ['--runs' => 1, '--case' => ['9'], '--output' => $this->output])->assertFailed();

        $report = file_get_contents($this->output);
        $this->assertStringContainsString('purchase_kind: other ∉ {unknown}', $report);
        $this->assertStringContainsString('methodology_stage: development ∉ {unclear}', $report);
        $this->assertStringContainsString('status: proposed ∉ {needs_clarification}', $report);
    }

    public function test_failing_case_is_reported(): void
    {
        // «Модель» всегда отвечает «продление обслуживания» — кейс 2 (развитие) должен упасть.
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => FakeLlmClient::answer()));

        $this->artisan('evals:run', ['--runs' => 1, '--case' => ['1', '2'], '--output' => $this->output])->assertFailed();

        $report = file_get_contents($this->output);
        $this->assertStringContainsString('**1/2**', $report);
        $this->assertStringContainsString('## Что не прошло', $report);
        $this->assertStringContainsString('purchase_kind: service_renewal ∉ {extra_core_product}', $report);
    }

    public function test_slot_case_fails_when_model_always_picks_op3(): void
    {
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => '{"slot": "op3"}'));

        $this->artisan('evals:run', ['--runs' => 1, '--case' => ['7', '7b'], '--output' => $this->output])->assertFailed();

        $report = file_get_contents($this->output);
        $this->assertStringContainsString('**1/2**', $report);
        $this->assertStringContainsString('slot: op3 ≠ op2', $report);
    }
}
