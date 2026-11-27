<?php

namespace Tests\Unit\Ai;

use App\Ai\LlmException;
use App\Ai\OperationClassifier;
use App\Ai\PromptBuilder;
use App\Ai\ResponseValidator;
use App\Ai\Rulebook;
use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\ScopeViolation;
use App\Domain\Decomposition\Stage;
use App\Domain\Decomposition\StagePolicy;
use Tests\TestCase;

class OperationClassifierTest extends TestCase
{
    private Baseline $baseline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baseline = Baseline::fromFile(config('decomposition.baseline_path'));
    }

    private function classifier(FakeLlmClient $llm): OperationClassifier
    {
        return new OperationClassifier($llm, new PromptBuilder, new ResponseValidator, new StagePolicy, Rulebook::fromFile());
    }

    private function op(string $id): Operation
    {
        return Operation::fresh($this->baseline->operation($id));
    }

    public function test_valid_answer_gives_proposed_and_stages(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer()]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
        $c = $result->classification;
        $this->assertSame(ClientStatus::ExistingActive, $c->facts->clientStatus);
        $this->assertSame(PurchaseKind::ServiceRenewal, $c->facts->purchaseKind);
        $this->assertSame(Stage::Retention, $c->taskStage);
        $this->assertSame(Stage::Retention, $c->methodologyStage);
        $this->assertFalse($c->policyDiff());
        $this->assertNull($c->baselineConflict);
        $this->assertSame(['R2', 'R9'], $c->ruleIds);
        $this->assertSame(1, $result->trace['attempts']);
        $this->assertStringContainsString('<user_text>', $result->trace['prompt']);
        $this->assertSame(FakeLlmClient::answer(), $result->trace['response']);
        $this->assertCount(1, $llm->calls);
    }

    public function test_summary_is_kept_in_classification_and_survives_session_round_trip(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['summary' => 'докупки для новых сотрудников', 'purchase_kind' => 'extra_core_product'])]);

        $c = $this->classifier($llm)->classify($this->op('op2'), $this->baseline)->classification;

        $this->assertSame('докупки для новых сотрудников', $c->summary);
        $this->assertSame('докупки для новых сотрудников', $c->toArray()['summary']);
        $this->assertSame('докупки для новых сотрудников', \App\Domain\Decomposition\Classification::fromArray($c->toArray())->summary);
    }

    public function test_bad_summary_falls_back_to_null_without_retry(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['summary' => 'продление на 12 месяцев'])]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertNull($result->classification->summary);
        $this->assertCount(1, $llm->calls);
    }

    public function test_old_session_classification_without_summary_reads_as_null(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer()]);
        $a = $this->classifier($llm)->classify($this->op('op1'), $this->baseline)->classification->toArray();
        unset($a['summary']);

        $this->assertNull(\App\Domain\Decomposition\Classification::fromArray($a)->summary);
    }

    public function test_development_for_op2_sets_policy_diff(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['purchase_kind' => 'extra_core_product', 'consumption_unit' => 'сотрудник клиента'])]);

        $c = $this->classifier($llm)->classify($this->op('op2'), $this->baseline)->classification;

        $this->assertSame(Stage::Retention, $c->taskStage);
        $this->assertSame(Stage::Development, $c->methodologyStage);
        $this->assertTrue($c->policyDiff());
        $this->assertSame('сотрудник клиента', $c->facts->consumptionUnit);
    }

    public function test_answer_with_questions_needs_clarification(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer([
            'purchase_kind' => 'unknown',
            'confidence' => 'low',
            'questions' => [['about' => 'purchase_kind', 'text' => 'Заменили или купили дополнительное?', 'options' => ['Заменили', 'Дополнительное']]],
        ])]);

        $result = $this->classifier($llm)->classify($this->op('op3'), $this->baseline);

        $this->assertSame(OperationStatus::NeedsClarification, $result->status);
        $this->assertSame(QuestionAbout::PurchaseKind, $result->classification->questions[0]->about);
        $this->assertSame(Stage::Unclear, $result->classification->methodologyStage);
    }

    public function test_low_confidence_or_unknown_without_questions_needs_clarification(): void
    {
        $low = $this->classifier(new FakeLlmClient([FakeLlmClient::answer(['confidence' => 'low'])]))
            ->classify($this->op('op1'), $this->baseline);
        $unknown = $this->classifier(new FakeLlmClient([FakeLlmClient::answer(['client_status' => 'unknown'])]))
            ->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::NeedsClarification, $low->status);
        $this->assertSame(OperationStatus::NeedsClarification, $unknown->status);
        $this->assertSame(Stage::Unclear, $unknown->classification->taskStage);
    }

    public function test_broken_json_is_retried_with_error_and_then_succeeds(): void
    {
        $llm = new FakeLlmClient(['{"client_status": "existing_active", ', FakeLlmClient::answer()]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertSame(2, $result->trace['attempts']);
        $retry = $llm->calls[1]['messages'];
        $this->assertCount(4, $retry);
        $this->assertSame('assistant', $retry[2]['role']);
        $this->assertStringContainsString('не прошёл проверку', $retry[3]['content']);
        $this->assertStringContainsString('JSON', $retry[3]['content']);
    }

    public function test_two_broken_answers_give_error_status(): void
    {
        $llm = new FakeLlmClient(['not json', '{"client_status": "boss"}']);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Error, $result->status);
        $this->assertNotNull($result->error);
        $this->assertNull($result->classification);
        $this->assertSame(2, $result->trace['attempts']);
        $this->assertCount(2, $llm->calls);
    }

    public function test_money_in_rationale_triggers_retry(): void
    {
        $llm = new FakeLlmClient([
            FakeLlmClient::answer(['rationale' => 'Продления принесли 2 млн, это удержание.']),
            FakeLlmClient::answer(),
        ]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertSame(2, $result->trace['attempts']);
        $this->assertStringContainsString('rationale', $llm->calls[1]['messages'][3]['content']);
    }

    public function test_unknown_rule_ids_are_dropped(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['rule_ids' => ['R2', 'R42', 'R2', 'R10']])]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertSame(['R2'], $result->classification->ruleIds);
    }

    public function test_scope_violation_keeps_previous_facts(): void
    {
        $classifier = $this->classifier(new FakeLlmClient([
            FakeLlmClient::answer(),
            FakeLlmClient::answer(['client_status' => 'new', 'purchase_kind' => 'first_purchase', 'scope_violation' => 'amount_change']),
        ]));
        $first = $classifier->classify($this->op('op1'), $this->baseline);
        $withText = $classifier->withDescription($first, 'на самом деле там было 3 млн, и ещё продали новому клиенту на 500 тыс.');

        $result = $classifier->classify($withText, $this->baseline);

        $this->assertSame(OperationClassifier::SCOPE_MESSAGE, $result->scopeMessage);
        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertEquals($first->classification->facts, $result->classification->facts);
        $this->assertSame(Stage::Retention, $result->classification->methodologyStage);
        $this->assertSame(ScopeViolation::AmountChange, $result->classification->scopeViolation);
        $this->assertSame(2_000_000, $result->seed->amount);
        $this->assertCount(1, $result->history);
    }

    public function test_scope_violation_on_new_operation_keeps_it_new(): void
    {
        $result = $this->classifier(new FakeLlmClient([FakeLlmClient::answer(['scope_violation' => 'off_topic'])]))
            ->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::New, $result->status);
        $this->assertNull($result->classification);
        $this->assertSame(OperationClassifier::SCOPE_MESSAGE, $result->scopeMessage);
    }

    public function test_first_purchase_for_op1_is_baseline_conflict(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['client_status' => 'new', 'purchase_kind' => 'first_purchase', 'rule_ids' => ['R1']])]);

        $c = $this->classifier($llm)->classify($this->op('op1'), $this->baseline)->classification;

        $this->assertNotNull($c->baselineConflict);
        $this->assertSame(Stage::Retention, $c->taskStage);
        $this->assertSame(Stage::Unclear, $c->methodologyStage);
    }

    public function test_llm_exception_gives_error_status(): void
    {
        $llm = new FakeLlmClient([new LlmException('Модель вернула ошибку HTTP 500')]);

        $result = $this->classifier($llm)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Error, $result->status);
        $this->assertStringContainsString('HTTP 500', $result->error);
        $this->assertCount(1, $llm->calls);
    }

    public function test_history_helpers_append_entries_and_reach_prompt(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer(['purchase_kind' => 'planned_replacement'])]);
        $classifier = $this->classifier($llm);

        $op = $classifier->withDescription($this->op('op3'), 'клиенты из старой базы');
        $op = $classifier->withAnswer($op, QuestionAbout::PurchaseKind, 'старое износилось, взяли столько же нового');
        $result = $classifier->classify($op, $this->baseline);

        $this->assertCount(2, $result->history);
        $this->assertSame(QuestionAbout::PurchaseKind, $result->history[1]->about);
        $user = $llm->calls[0]['messages'][1]['content'];
        $this->assertStringContainsString("<user_text>\nстарое износилось, взяли столько же нового\n</user_text>", $user);
        $this->assertSame(Stage::Retention, $result->classification->methodologyStage);
    }

    public function test_classifier_resolves_from_container_with_bound_client(): void
    {
        $this->app->instance(\App\Ai\LlmClient::class, new FakeLlmClient([FakeLlmClient::answer()]));

        $result = $this->app->make(OperationClassifier::class)->classify($this->op('op1'), $this->baseline);

        $this->assertSame(OperationStatus::Proposed, $result->status);
    }
}
