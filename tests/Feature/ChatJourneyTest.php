<?php

namespace Tests\Feature;

use App\Ai\LlmClient;
use App\Http\OperationChat;
use Tests\TestCase;
use Tests\Unit\Ai\FakeLlmClient;

/** SPEC §5.3a: ввод операций через чат на фейковой модели. */
class ChatJourneyTest extends TestCase
{
    private FakeLlmClient $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = FakeLlmClient::scripted();
        $this->app->instance(LlmClient::class, $this->fake);
    }

    private function props(): array
    {
        return $this->get('/')->assertOk()->viewData('page')['props'];
    }

    private function op(array $props, string $id): array
    {
        return collect($props['operations'])->firstWhere('seed.id', $id);
    }

    private function say(string $text, ?string $operationId = null): void
    {
        $this->post('/operations/message', array_filter(['text' => $text, 'operation_id' => $operationId]))
            ->assertRedirect('/')->assertSessionHasNoErrors();
    }

    private function last(array $props): array
    {
        return end($props['chat']);
    }

    /** @return array<string,int> */
    private function split(array $decomposition): array
    {
        $out = ['unallocated' => $decomposition['unallocated']];
        foreach ($decomposition['rows'] as $row) {
            $out[$row['stage']] = $row['revenue'];
        }

        return $out;
    }

    private function slotCalls(): int
    {
        return count(array_filter($this->fake->calls, fn ($c) => isset($c['schema']['properties']['slot'])));
    }

    public function test_initial_props_have_empty_chat_and_three_free_slots(): void
    {
        $p = $this->props();

        $this->assertSame([], $p['chat']);
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);
        $this->assertNull($this->op($p, 'op1')['userText']);
    }

    public function test_message_without_amount_asks_for_amount(): void
    {
        $this->say('клиенты продлили обслуживание');

        $p = $this->props();
        $this->assertSame(['user', 'system'], array_column($p['chat'], 'role'));
        $this->assertSame(OperationChat::ASK_AMOUNT, $this->last($p)['text']);
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);
        $this->assertCount(0, $this->fake->calls);
    }

    public function test_amount_mismatch_is_refused_and_slot_stays_free(): void
    {
        $this->say('продали оборудование на 3 млн');

        $p = $this->props();
        $this->assertSame(
            'Сумма 3 млн не совпадает ни с одной свободной операцией из задания (2 млн, 1 млн, 1 млн). '
            .'В прототипе суммы за период зафиксированы — уточните, пожалуйста, описание.',
            $this->last($p)['text'],
        );
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);
        $this->assertCount(0, $this->fake->calls);
    }

    public function test_several_amounts_ask_for_one_operation_at_a_time(): void
    {
        $this->say('там было 3 млн и ещё 500 тыс.');

        $this->assertStringContainsString('одну операцию за раз', $this->last($this->props())['text']);
        $this->assertCount(0, $this->fake->calls);
    }

    public function test_single_candidate_is_occupied_without_slot_matcher(): void
    {
        $this->say('у кого кончился год сервиса, опять заплатили за обслугу — 2 млн');

        $p = $this->props();
        $op1 = $this->op($p, 'op1');
        $this->assertSame('у кого кончился год сервиса, опять заплатили за обслугу — 2 млн', $op1['userText']);
        $this->assertSame('proposed', $op1['status']);
        $this->assertSame(['op2', 'op3'], $p['slotsFree']);
        $this->assertSame(0, $this->slotCalls());
        $this->assertSame('analysis', $this->last($p)['kind']);
        $this->assertSame('op1', $this->last($p)['operationId']);
        // Описание из чата заменяет текст задания в промпте
        $prompt = $op1['trace']['prompt'];
        $this->assertStringContainsString('опять заплатили за обслугу', $prompt);
        $this->assertStringNotContainsString('годовой период обслуживания', $prompt);
    }

    public function test_two_candidates_go_through_slot_matcher_then_question_then_answer(): void
    {
        $this->say('старые клиенты повторно купили на 1 млн');

        $p = $this->props();
        $this->assertSame(1, $this->slotCalls());
        $op3 = $this->op($p, 'op3');
        $this->assertSame('старые клиенты повторно купили на 1 млн', $op3['userText']);
        $this->assertSame('needs_clarification', $op3['status']);
        $this->assertSame(['op1', 'op2'], $p['slotsFree']);
        $q = $this->last($p);
        $this->assertSame('question', $q['kind']);
        $this->assertSame('op3', $q['operationId']);
        $this->assertSame('purchase_kind', $q['question']['about']);
        $this->assertNotEmpty($q['question']['options']);

        // Следующее сообщение — ответ на вопрос, даже без суммы
        $this->say('старое износилось, взяли столько же нового');

        $p = $this->props();
        $op3 = $this->op($p, 'op3');
        $this->assertSame('proposed', $op3['status']);
        $this->assertSame('planned_replacement', $op3['classification']['facts']['purchaseKind']);
        $this->assertSame('answer', $op3['history'][0]['kind']);
        $this->assertSame('analysis', $this->last($p)['kind']);
    }

    public function test_slot_matcher_failure_asks_which_operation_and_explicit_choice_occupies_slot(): void
    {
        $this->say('купили у нас оборудование на 1 млн');

        $p = $this->props();
        $q = $this->last($p);
        $this->assertSame('question', $q['kind']);
        $this->assertSame(OperationChat::WHICH_SLOT, $q['text']);
        $this->assertSame(['op2', 'op3'], $q['question']['candidates']);
        $this->assertSame('купили у нас оборудование на 1 млн', $q['question']['sourceText']);
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);

        $this->say('купили у нас оборудование на 1 млн', 'op2');

        $p = $this->props();
        $this->assertSame('купили у нас оборудование на 1 млн', $this->op($p, 'op2')['userText']);
        $this->assertSame(['op1', 'op3'], $p['slotsFree']);
    }

    public function test_example_fills_all_slots_confirm_gives_task_decomposition_and_fourth_is_refused(): void
    {
        $this->post('/operations/example')->assertRedirect('/');

        $p = $this->props();
        $this->assertSame([], $p['slotsFree']);
        foreach (['op1', 'op2', 'op3'] as $id) {
            $this->assertSame($this->op($p, $id)['seed']['originalText'], $this->op($p, $id)['userText']);
        }
        $this->assertSame('needs_clarification', $this->op($p, 'op3')['status']);

        $this->say('Заменили изношенное: старое износилось');
        $this->assertSame('proposed', $this->op($this->props(), 'op3')['status']);

        foreach (['op1', 'op2', 'op3'] as $id) {
            $this->post("/operations/{$id}/confirm")->assertRedirect('/');
        }
        $p = $this->props();
        // SPEC §8.1: task, все подтверждены — 12/4/2/0/0
        $this->assertSame(['unallocated' => 0, 'acquisition' => 12_000_000, 'retention' => 4_000_000, 'development' => 2_000_000],
            $this->split($p['decomposition']['task']));

        $this->say('и ещё продали на 1 млн');
        $this->assertSame(OperationChat::ALL_OCCUPIED, $this->last($this->props())['text']);
    }

    public function test_clear_frees_slot_and_revenue_goes_back_to_unallocated(): void
    {
        $this->say('клиенты продлили обслуживание на 2 млн');
        $this->post('/operations/op1/confirm')->assertRedirect('/');
        $this->assertSame(2_000_000, $this->split($this->props()['decomposition']['task'])['unallocated']);

        $this->post('/operations/op1/clear')->assertRedirect('/');

        $p = $this->props();
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);
        $this->assertSame('new', $this->op($p, 'op1')['status']);
        $this->assertNull($this->op($p, 'op1')['classification']);
        $this->assertSame(4_000_000, $this->split($p['decomposition']['task'])['unallocated']);
    }

    public function test_scope_violation_in_answer_keeps_facts_and_warns(): void
    {
        $this->say('старые клиенты повторно купили на 1 млн');
        $this->say('на самом деле продали новому клиенту');

        $p = $this->props();
        $this->assertSame('needs_clarification', $this->op($p, 'op3')['status']);
        $this->assertNotNull($this->op($p, 'op3')['scopeMessage']);
        $this->assertContains('warning', array_column($p['chat'], 'kind'));
    }

    public function test_scope_violation_in_new_description_does_not_occupy_slot(): void
    {
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => FakeLlmClient::answer(['scope_violation' => 'new_operation'])));

        $this->say('продали новому клиенту на 2 млн');

        $p = $this->props();
        $this->assertSame(['op1', 'op2', 'op3'], $p['slotsFree']);
        $this->assertSame('warning', $this->last($p)['kind']);
    }

    public function test_message_and_example_are_throttled_clear_is_not(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/operations/message', ['text' => 'привет'])->assertRedirect('/');
        }
        $this->post('/operations/message', ['text' => 'привет'])->assertStatus(429);
        $this->post('/operations/example')->assertStatus(429);
        $this->post('/operations/op1/clear')->assertRedirect('/');
    }

    public function test_reset_clears_chat(): void
    {
        $this->say('привет');
        $this->post('/reset');

        $this->assertSame([], $this->props()['chat']);
    }

    public function test_empty_message_is_validation_error(): void
    {
        $this->post('/operations/message', ['text' => ''])->assertSessionHasErrors('text');
    }
    // --- SPEC v1.6 ---

    public function test_v16_canonical_question_then_other_asks_own_words_without_model(): void
    {
        $this->say('старые клиенты повторно купили на 1 млн');
        $q = $this->last($this->props());
        $this->assertSame('Это замена старого оборудования, докупка в дополнение к имеющемуся или клиенты долго у вас не покупали?', $q['text']);
        $this->assertContains('Другое', $q['question']['options']);
        $calls = count($this->fake->calls);

        // Кнопка «Другое» — явный ответ этой операции
        $this->say('Другое', 'op3');

        $p = $this->props();
        $this->assertCount($calls, $this->fake->calls, 'модель не вызывается');
        $this->assertSame('Опишите, пожалуйста, своими словами, что это были за покупки.', $this->last($p)['text']);
        $op3 = $this->op($p, 'op3');
        $this->assertSame('needs_clarification', $op3['status']);
        $this->assertSame([], $op3['history']);
        $this->assertSame(4_000_000, $this->split($p['decomposition']['task'])['unallocated'], 'операция не разнесена');

        // Набранное «другое» тоже не уходит в модель
        $this->say('  другое ');
        $this->assertCount($calls, $this->fake->calls);

        // Следующее сообщение — ответ своими словами — уходит в модель
        $this->say('старое износилось, взяли столько же нового');
        $p = $this->props();
        $this->assertCount($calls + 1, $this->fake->calls);
        $this->assertSame('planned_replacement', $this->op($p, 'op3')['classification']['facts']['purchaseKind']);
    }

    public function test_v16_other_via_answer_endpoint(): void
    {
        $this->say('старые клиенты повторно купили на 1 млн');
        $calls = count($this->fake->calls);

        $this->post('/operations/op3/answer', ['about' => 'purchase_kind', 'answer' => 'Другое'])->assertRedirect('/');

        $p = $this->props();
        $this->assertCount($calls, $this->fake->calls);
        $this->assertSame('needs_clarification', $this->op($p, 'op3')['status']);
        $this->assertSame('Опишите, пожалуйста, своими словами, что это были за покупки.', $this->last($p)['text']);
    }

    public function test_v18_chat_simple_text_follows_simple_mode_view(): void
    {
        config(['decomposition.simple_mode_view' => 'methodology']);
        $this->say('докупили оборудование для новых сотрудников на 1 млн');

        $m = collect($this->props()['chat'])->firstWhere('kind', 'analysis');
        $this->assertSame('Операция 2 · 1 млн: Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся · докупки для новых сотрудников.', $m['simpleText']);
    }

    public function test_v16_analysis_has_simple_text_with_code_reason(): void
    {
        $this->say('докупили оборудование для новых сотрудников на 1 млн');

        $p = $this->props();
        $m = collect($p['chat'])->firstWhere('kind', 'analysis');
        $this->assertSame('Операция 2 · 1 млн: Удержание: повторная покупка действующих клиентов, в CRM не отмечена как развитие · докупки для новых сотрудников.', $m['simpleText']);
        $this->assertStringContainsString('Почему:', $m['text']);
        $c = $this->op($p, 'op2')['classification'];
        $this->assertSame('Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся', $c['methodologyReason']);
    }
}
