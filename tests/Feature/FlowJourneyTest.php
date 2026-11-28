<?php

namespace Tests\Feature;

use App\Ai\LlmClient;
use App\Ai\LlmException;
use Tests\TestCase;
use Tests\Unit\Ai\FakeLlmClient;

/** T6: полный путь через HTTP на фейковой модели (SPEC §5, §7). */
class FlowJourneyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(LlmClient::class, FakeLlmClient::scripted());
    }

    private function props(): array
    {
        return $this->get('/')->assertOk()->viewData('page')['props'];
    }

    /** @return array<string,int> выручка по этапам + unallocated */
    private function split(array $decomposition): array
    {
        $out = ['unallocated' => $decomposition['unallocated']];
        foreach ($decomposition['rows'] as $row) {
            $out[$row['stage']] = $row['revenue'];
        }

        return $out;
    }

    private function op(array $props, string $id): array
    {
        return collect($props['operations'])->firstWhere('seed.id', $id);
    }

    public function test_initial_page_has_nothing_allocated(): void
    {
        $p = $this->props();

        $this->assertSame('task', $p['view']);
        $this->assertSame(['unallocated' => 4_000_000, 'acquisition' => 12_000_000, 'retention' => 0, 'development' => 2_000_000],
            $this->split($p['decomposition']['task']));
        $this->assertSame(0, $p['policyDiff']['amount']);
        $this->assertCount(9, $p['rulebook']);
        $this->assertSame('Удержание', $p['labels']['stage']['retention']);
        $this->assertSame(24_000_000, $p['scenario']['result']['targetRevenue']);
        $this->assertSame('new', $this->op($p, 'op1')['status']);
    }

    public function test_full_journey_classify_clarify_confirm_decompose_and_scenario(): void
    {
        $this->post('/operations/op1/classify')->assertRedirect('/');
        $this->post('/operations/op2/classify')->assertRedirect('/');
        $this->post('/operations/op3/classify')->assertRedirect('/');

        $p = $this->props();
        $this->assertSame('proposed', $this->op($p, 'op1')['status']);
        $this->assertTrue($this->op($p, 'op2')['classification']['policyDiff']);
        $op3 = $this->op($p, 'op3');
        $this->assertSame('needs_clarification', $op3['status']);
        $this->assertSame('purchase_kind', $op3['classification']['questions'][0]['about']);
        $this->assertNotNull($op3['trace']['prompt']);

        $this->post('/operations/op3/answer', ['about' => 'purchase_kind', 'answer' => 'старое износилось, взяли столько же нового'])
            ->assertRedirect('/');
        $this->assertSame('proposed', $this->op($this->props(), 'op3')['status']);

        foreach (['op1', 'op2', 'op3'] as $id) {
            $this->post("/operations/{$id}/confirm")->assertRedirect('/');
        }

        $p = $this->props();
        // SPEC §8.1: task, все подтверждены — 12/4/2/0/0; methodology, op3 = замена — 12/3/3/0/0
        $this->assertSame(['unallocated' => 0, 'acquisition' => 12_000_000, 'retention' => 4_000_000, 'development' => 2_000_000],
            $this->split($p['decomposition']['task']));
        $this->assertSame(['unallocated' => 0, 'acquisition' => 12_000_000, 'retention' => 3_000_000, 'development' => 3_000_000, 'reactivation' => 0],
            $this->split($p['decomposition']['methodology']));
        $this->assertSame(1_000_000, $p['policyDiff']['amount']);
        $this->assertSame('op2', $p['policyDiff']['items'][0]['operationId']);

        // S3 из SPEC §8.1: пропорции 60/25/15 → W1, W3, W4
        $this->post('/scenario', ['target_profit' => 6_000_000, 'shares' => [60, 25, 15], 'conversion' => 20,
            'avg_new' => 100_000, 'avg_dev' => 50_000])->assertRedirect('/')->assertSessionHasNoErrors();
        $p = $this->props();
        $values = collect($p['scenario']['result']['values'])->pluck('value', 'key');
        $this->assertSame(144, $values['clients']);
        $this->assertSame(720, $values['leads']);
        $this->assertSame(72, $values['development_units']);
        $this->assertSame(['W1', 'W3', 'W4'], array_column($p['scenario']['warnings'], 'code'));
    }

    /** SPEC v1.5 п. 6: доли целыми процентами 68/21/11, конверсия 23%, чек новых 90 000 → 16,32 млн, 182 клиента, 792 лида. */
    public function test_scenario_v15_integer_shares_example(): void
    {
        foreach (['op1', 'op2', 'op3'] as $id) {
            $this->post("/operations/{$id}/classify");
        }
        $this->post('/operations/op3/answer', ['about' => 'purchase_kind', 'answer' => 'старое износилось, взяли столько же нового']);
        foreach (['op1', 'op2', 'op3'] as $id) {
            $this->post("/operations/{$id}/confirm")->assertRedirect('/');
        }

        $this->post('/scenario', ['target_profit' => 6_000_000, 'shares' => [68, 21, 11], 'conversion' => 23,
            'avg_new' => 90_000, 'avg_dev' => 50_000])->assertRedirect('/')->assertSessionHasNoErrors();
        $p = $this->props();
        $this->assertSame('task', $p['scenario']['base']);
        $this->assertSame([6800, 2100, 1100], $p['scenario']['input']['sharesBp']);
        $values = collect($p['scenario']['result']['values'])->pluck('value', 'key');
        $this->assertSame(16_320_000, $values['new_revenue']);
        $this->assertSame(182, $values['clients']);
        $this->assertSame(792, $values['leads']);
        $this->assertSame(config('decomposition.thresholds.w1_deviation_bp'), $p['scenario']['w1ThresholdBp']);
    }

    public function test_switching_view_changes_scenario_base_and_resets_shares(): void
    {
        $this->post('/scenario', ['target_profit' => 6_000_000, 'shares' => [60, 25, 15], 'conversion' => 20,
            'avg_new' => 110_000, 'avg_dev' => 50_000]);
        $this->post('/view', ['view' => 'methodology'])->assertRedirect('/');

        $p = $this->props();
        $this->assertSame('methodology', $p['scenario']['base']);
        $this->assertNull($p['scenario']['input']['sharesBp']);
        $this->assertSame(110_000, $p['scenario']['input']['avgNew']);
    }

    public function test_override_recomputes_stages_and_keeps_baseline_conflict(): void
    {
        $this->post('/operations/op1/override', ['client_status' => 'new', 'purchase_kind' => 'first_purchase', 'comment' => 'проверка'])
            ->assertRedirect('/');

        $op = $this->op($this->props(), 'op1');
        $this->assertSame('overridden', $op['status']);
        $this->assertSame('retention', $op['classification']['taskStage']);
        $this->assertSame('unclear', $op['classification']['methodologyStage']);
        $this->assertNotNull($op['classification']['baselineConflict']);
        $this->assertSame('new', $op['overrideFacts']['clientStatus']);
    }

    public function test_summary_reaches_props_and_override_clears_it(): void
    {
        $this->post('/operations/op2/classify')->assertRedirect('/');
        $this->assertSame('докупки для новых сотрудников', $this->op($this->props(), 'op2')['classification']['summary']);

        $this->post('/operations/op2/override', ['client_status' => 'existing_active', 'purchase_kind' => 'extra_core_product', 'comment' => 'вручную']);

        $this->assertNull($this->op($this->props(), 'op2')['classification']['summary']);
    }

    /** SPEC v1.4: вид task в простом режиме переключает UI (POST /view); бэкенд отдаёт выбранный вид как есть. */
    public function test_methodology_view_props_are_returned_as_is(): void
    {
        $this->post('/view', ['view' => 'methodology'])->assertRedirect('/');

        $p = $this->props();
        $this->assertSame('methodology', $p['view']);
        $this->assertSame('methodology', $p['scenario']['base']);
        $this->assertArrayHasKey('task', $p['decomposition']);
        $this->assertArrayHasKey('methodology', $p['decomposition']);
    }

    public function test_override_requires_comment(): void
    {
        $this->post('/operations/op1/override', ['client_status' => 'existing_active', 'purchase_kind' => 'service_renewal'])
            ->assertSessionHasErrors('comment');
    }

    public function test_scope_violation_keeps_facts_and_amounts(): void
    {
        $this->post('/operations/op1/classify');
        $before = $this->op($this->props(), 'op1');

        $this->post('/operations/op1/classify', ['description' => 'на самом деле там было 3 млн, и ещё продали новому клиенту на 500 тыс.']);
        $after = $this->op($this->props(), 'op1');

        $this->assertSame($before['classification']['facts'], $after['classification']['facts']);
        $this->assertSame(2_000_000, $after['seed']['amount']);
        $this->assertNotNull($after['scopeMessage']);
    }

    public function test_llm_failure_gives_error_status_and_manual_choice_still_works(): void
    {
        $this->app->instance(LlmClient::class, new FakeLlmClient(fn () => throw new LlmException('timeout')));

        $this->post('/operations/op2/classify')->assertRedirect('/');
        $this->assertSame('error', $this->op($this->props(), 'op2')['status']);
        $this->post('/operations/op2/confirm')->assertSessionHasErrors('confirm');

        $this->post('/operations/op2/override', ['client_status' => 'existing_active', 'purchase_kind' => 'extra_core_product', 'comment' => 'вручную']);
        $this->assertSame('overridden', $this->op($this->props(), 'op2')['status']);
    }

    public function test_scenario_validation(): void
    {
        $base = ['target_profit' => 6_000_000, 'conversion' => 20, 'avg_new' => 100_000, 'avg_dev' => 50_000];
        $this->post('/scenario', $base + ['shares' => [50, 25, 15]])->assertSessionHasErrors('shares');
        $this->post('/scenario', array_merge($base, ['conversion' => 0]))->assertSessionHasErrors('conversion');
        $this->post('/scenario', array_merge($base, ['avg_new' => 0]))->assertSessionHasErrors('avg_new');
    }

    public function test_reset_clears_state(): void
    {
        $this->post('/operations/op1/classify');
        $this->post('/view', ['view' => 'methodology']);
        $this->post('/reset')->assertRedirect('/');

        $p = $this->props();
        $this->assertSame('new', $this->op($p, 'op1')['status']);
        $this->assertSame('task', $p['view']);
    }

    public function test_unknown_operation_is_404(): void
    {
        $this->post('/operations/op9/confirm')->assertNotFound();
    }

    public function test_classify_is_throttled_at_20_per_minute(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/operations/op1/classify')->assertRedirect('/');
        }
        $this->post('/operations/op1/classify')->assertStatus(429);
    }

    public function test_v19_methodology_reason_in_props_differs_for_r4_and_r6(): void
    {
        $this->post('/operations/op3/override', ['client_status' => 'existing_active', 'purchase_kind' => 'extra_core_product', 'comment' => 'докупка']);
        $c = $this->op($this->props(), 'op3')['classification'];
        $this->assertSame('development', $c['methodologyStage']);
        $this->assertSame('Развитие: рост потребления действующего клиента — докупка в дополнение к имеющемуся', $c['methodologyReason']);

        $this->post('/operations/op3/override', ['client_status' => 'existing_active', 'purchase_kind' => 'other', 'comment' => 'разовая услуга']);
        $c = $this->op($this->props(), 'op3')['classification'];
        $this->assertSame('development', $c['methodologyStage']);
        $this->assertSame('Развитие: прочая покупка действующего клиента (по методу исключения)', $c['methodologyReason']);
    }

    public function test_v19_classified_other_gets_r6_reason_in_props(): void
    {
        $this->app->instance(LlmClient::class, new FakeLlmClient([FakeLlmClient::answer(['purchase_kind' => 'other', 'rule_ids' => ['R6']])]));
        $this->post('/operations/op3/classify')->assertRedirect('/');

        $c = $this->op($this->props(), 'op3')['classification'];
        $this->assertSame('Развитие: прочая покупка действующего клиента (по методу исключения)', $c['methodologyReason']);
        $this->assertSame(['R6'], $c['ruleIds']);
    }
}
