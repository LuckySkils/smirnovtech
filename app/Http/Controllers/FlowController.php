<?php

namespace App\Http\Controllers;

use App\Ai\OperationClassifier;
use App\Ai\Rulebook;
use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Classification;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\DecompositionCalculator;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\InsightsBuilder;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\ScenarioCalculator;
use App\Domain\Decomposition\ScenarioInput;
use App\Domain\Decomposition\ScenarioWarnings;
use App\Domain\Decomposition\Stage;
use App\Domain\Decomposition\StagePolicy;
use App\Domain\Decomposition\StageReasons;
use App\Http\FlowState;
use App\Http\OperationChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Inertia\Inertia;
use Inertia\Response;

/** Одна страница и её действия (SPEC §7). Вся логика — в домене и app/Ai, здесь только состояние и props. */
class FlowController extends Controller
{
    public function __construct(
        private readonly Baseline $baseline,
        private readonly FlowState $state,
        private readonly DecompositionCalculator $decomposition,
        private readonly ScenarioCalculator $scenario,
        private readonly ScenarioWarnings $warnings,
        private readonly InsightsBuilder $insights,
        private readonly StagePolicy $policy,
    ) {}

    public function show(): Response
    {
        $b = $this->baseline;
        $ops = array_values($this->state->operations());
        $view = $this->state->view();
        $thresholds = config('decomposition.thresholds');

        $task = $this->decomposition->calculate($b, $ops, Policy::Task);
        $methodology = $this->decomposition->calculate($b, $ops, Policy::Methodology);
        $diff = $this->decomposition->policyDiff($task, $methodology, $ops);
        $base = $view === Policy::Task ? $task : $methodology;

        $input = $this->state->scenarioInput() ?? $this->scenario->defaultInput($base, $b);
        try {
            $result = $this->scenario->calculate($base, $b, $input);
        } catch (InvalidArgumentException) {
            // Сохранённый вход стал невалиден для новой базы — сценарий по умолчанию.
            $input = $this->scenario->defaultInput($base, $b);
            $result = $this->scenario->calculate($base, $b, $input);
        }

        return Inertia::render('Flow', [
            'baseline' => [
                'company' => $b->company,
                'revenue' => $b->revenue,
                'profit' => $b->profit,
                'leads' => $b->leads,
                'newClients' => $b->newClients,
                'firstPurchaseRevenue' => $b->firstPurchaseRevenue,
                'crmDevCount' => $b->crmDevCount,
                'crmDevRevenue' => $b->crmDevRevenue,
                'targetProfit' => $b->targetProfit,
                'marginBp' => $b->marginBp(),
                'conversionBp' => $b->conversionBp(),
                'avgNew' => $b->avgNew(),
                'crmDevAvg' => $b->crmDevAvg(),
                'targetRevenue' => $b->revenueForProfit($b->targetProfit),
                'unallocatedRevenue' => $b->unallocatedRevenue(),
            ],
            'rulebook' => Rulebook::fromFile()->toArray(),
            'labels' => [
                'clientStatus' => self::labels(ClientStatus::cases()),
                'purchaseKind' => self::labels(PurchaseKind::cases()),
                'stage' => self::labels(Stage::cases()),
                'operationStatus' => self::labels(OperationStatus::cases()),
            ],
            'operations' => array_map(fn (Operation $o) => $o->toArray(), $ops),
            'chat' => $this->state->chat(),
            'slotsFree' => $this->state->slotsFree(),
            'view' => $view->value,
            // SPEC v1.8 п. 4: вид простого режима из config, невалидное значение -> task.
            'simpleModeView' => self::simpleModeView()->value,
            // SPEC v1.8 п. 3: определения этапов для простого режима.
            'stageDefinitions' => self::stageDefinitions(),
            'decomposition' => ['task' => $task->toArray(), 'methodology' => $methodology->toArray()],
            'insights' => [
                'task' => $this->insights->build($task, $methodology, Policy::Task, $ops, $diff, $thresholds)->toArray(),
                'methodology' => $this->insights->build($task, $methodology, Policy::Methodology, $ops, $diff, $thresholds)->toArray(),
            ],
            'policyDiff' => $diff->toArray(),
            'scenario' => [
                'base' => $view->value,
                'input' => $input->toArray(),
                'result' => $result->toArray(),
                'warnings' => array_map(fn ($w) => $w->toArray(), $this->warnings->evaluate($base, $result, $thresholds)),
                // SPEC v1.5: порог W1 — для значков ⚠ в списке «Что нужно для цели» (простой режим).
                'w1ThresholdBp' => (int) $thresholds['w1_deviation_bp'],
            ],
        ]);
    }

    public function classify(Request $request, string $id, OperationClassifier $classifier): RedirectResponse
    {
        $op = $this->findOrFail($id);
        $data = $request->validate(['description' => ['nullable', 'string', 'max:2000']]);

        $description = trim((string) ($data['description'] ?? ''));
        if ($description !== '') {
            $op = $classifier->withDescription($op, $description);
        }
        $this->state->save($classifier->classify($op, $this->baseline));

        return $this->back();
    }

    /** SPEC §5.3a: сообщение в чат операций. operation_id — явный выбор слота или ответ на вопрос этой операции. */
    public function message(Request $request, OperationChat $chat): RedirectResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'operation_id' => ['nullable', 'string'],
        ], ['text.required' => 'Напишите сообщение.']);

        $target = isset($data['operation_id']) ? $this->findOrFail($data['operation_id']) : null;
        $chat->message($data['text'], $target);

        return $this->back();
    }

    /** SPEC §5.3a: [Вставить пример из задания] — свободные слоты заполняются текстами задания. */
    public function example(OperationChat $chat): RedirectResponse
    {
        $chat->example();

        return $this->back();
    }

    /** SPEC §5.3a: крестик на плашке — слот снова свободен. */
    public function clear(string $id, OperationChat $chat): RedirectResponse
    {
        $chat->clear($this->findOrFail($id));

        return $this->back();
    }

    public function answer(Request $request, string $id, OperationClassifier $classifier, OperationChat $chat): RedirectResponse
    {
        $op = $this->findOrFail($id);
        $data = $request->validate([
            'about' => ['required', Rule::enum(QuestionAbout::class)],
            'answer' => ['required', 'string', 'max:500'],
        ]);

        // SPEC v1.6 п. 5: «Другое» без текста — модель не вызываем, просим описать своими словами.
        if ($classifier->questions()->isOther($data['answer'])) {
            $chat->askOwnWords($op);

            return $this->back();
        }

        $op = $classifier->withAnswer($op, QuestionAbout::from($data['about']), trim($data['answer']));
        $this->state->save($classifier->classify($op, $this->baseline));

        return $this->back();
    }

    public function confirm(string $id): RedirectResponse
    {
        $op = $this->findOrFail($id);
        if ($op->classification === null || $op->status === OperationStatus::Error) {
            throw ValidationException::withMessages(['confirm' => 'Нечего подтверждать: сначала разберите операцию или выберите факты вручную.']);
        }
        if ($op->status !== OperationStatus::Overridden) {
            $this->state->save($op->with(status: OperationStatus::Confirmed));
        }

        return $this->back();
    }

    public function override(Request $request, string $id, StageReasons $reasons): RedirectResponse
    {
        $op = $this->findOrFail($id);
        $data = $request->validate([
            'client_status' => ['required', Rule::enum(ClientStatus::class)],
            'purchase_kind' => ['required', Rule::enum(PurchaseKind::class)],
            'comment' => ['required', 'string', 'max:500'],
        ]);

        $facts = new Facts(
            ClientStatus::from($data['client_status']),
            PurchaseKind::from($data['purchase_kind']),
            $op->classification?->facts->consumptionUnit,
        );
        $prev = $op->classification;
        // Этапы и конфликт с baseline пересчитываются по ручным фактам (CONTRACTS §4).
        $classification = (new Classification(
            facts: $facts,
            confidence: $prev?->confidence ?? Confidence::High,
            rationale: 'Выбрано вручную: '.trim($data['comment']),
            ruleIds: [],
            questions: [],
            scopeViolation: null,
            taskStage: $this->policy->taskStage($facts, $op->seed),
            methodologyStage: $this->policy->methodologyStage($facts, $op->seed),
            baselineConflict: $this->policy->baselineConflict($facts, $op->seed),
            summary: null,              // описание покупки от модели к ручным фактам не относится (SPEC v1.4)
        ))->withReasons($reasons, $this->policy->methodologyRule($facts, $op->seed));

        $this->state->save($op->with(
            status: OperationStatus::Overridden,
            classification: $classification,
            overrideFacts: $facts,
            overrideComment: trim($data['comment']),
            error: null,
        ));

        return $this->back();
    }

    public function view(Request $request): RedirectResponse
    {
        $data = $request->validate(['view' => ['required', Rule::enum(Policy::class)]]);
        $this->state->setView(Policy::from($data['view']));

        // База сценария сменилась: пропорции — снова из факта нового вида, остальной вход сохраняется.
        $in = $this->state->scenarioInput();
        if ($in !== null) {
            $this->state->setScenarioInput(new ScenarioInput($in->targetProfit, null, $in->conversionBp, $in->avgNew, $in->avgDev));
        }

        return $this->back();
    }

    public function scenario(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target_profit' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'shares' => ['nullable', 'array', 'size:3'],
            'shares.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'conversion' => ['required', 'numeric', 'gt:0', 'max:100'],
            'avg_new' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'avg_dev' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ], [
            'shares.size' => 'Нужны доли трёх источников.',
        ]);

        $shares = null;
        if (isset($data['shares'])) {
            $shares = array_map(fn ($p) => (int) round((float) $p * 100), array_values($data['shares']));
            if (array_sum($shares) !== 10000) {
                throw ValidationException::withMessages(['shares' => 'Сумма долей должна быть 100%.']);
            }
        }

        $in = new ScenarioInput(
            (int) $data['target_profit'],
            $shares,
            (int) round((float) $data['conversion'] * 100),
            (int) $data['avg_new'],
            (int) $data['avg_dev'],
        );

        $ops = array_values($this->state->operations());
        $base = $this->decomposition->calculate($this->baseline, $ops, $this->state->view());
        try {
            $this->scenario->calculate($base, $this->baseline, $in);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['target_profit' => $e->getMessage()]);
        }
        $this->state->setScenarioInput($in);

        return $this->back();
    }

    public function reset(): RedirectResponse
    {
        $this->state->reset();

        return $this->back();
    }

    private function findOrFail(string $id): Operation
    {
        return $this->state->operation($id) ?? abort(404);
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('flow');
    }

    private static function simpleModeView(): Policy
    {
        $value = config('decomposition.simple_mode_view');

        return is_string($value) ? (Policy::tryFrom(trim($value)) ?? Policy::Task) : Policy::Task;
    }

    /** @return array<string, string> acquisition, retention, development, reactivation */
    private static function stageDefinitions(): array
    {
        $data = json_decode((string) file_get_contents(config('decomposition.stage_definitions_path')), true, flags: JSON_THROW_ON_ERROR);
        $out = [];
        foreach ([Stage::Acquisition, Stage::Retention, Stage::Development, Stage::Reactivation] as $stage) {
            $out[$stage->value] = (string) ($data[$stage->value] ?? '');
        }

        return $out;
    }

    /** @param \BackedEnum[] $cases */
    private static function labels(array $cases): array
    {
        $out = [];
        foreach ($cases as $c) {
            $out[$c->value] = $c->label();
        }

        return $out;
    }
}
