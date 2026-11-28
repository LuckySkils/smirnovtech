<?php

namespace Tests\Unit\Ai;

use App\Ai\OperationClassifier;
use App\Ai\PromptBuilder;
use App\Ai\ResponseValidator;
use App\Ai\Rulebook;
use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\Stage;
use App\Domain\Decomposition\StagePolicy;
use Tests\TestCase;

/**
 * SPEC v1.7 (решение человека): спрашивать только тот недостающий факт, который меняет этап хотя бы в одном из видов.
 * «Долго не покупали» → возврат при любом типе покупки, поэтому вопрос про тип покупки лишний.
 */
class DecidingQuestionTest extends TestCase
{
    private Baseline $baseline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baseline = Baseline::fromFile(config('decomposition.baseline_path'));
    }

    public function test_lapsed_client_with_unknown_purchase_kind_needs_no_question(): void
    {
        $f = new Facts(ClientStatus::ExistingLapsed, PurchaseKind::Unknown);

        $this->assertSame([], (new StagePolicy)->decidingUnknowns($f, $this->baseline->operation('op3')));
    }

    public function test_active_client_with_unknown_purchase_kind_asks_about_purchase(): void
    {
        $f = new Facts(ClientStatus::ExistingActive, PurchaseKind::Unknown);

        $this->assertSame([QuestionAbout::PurchaseKind], (new StagePolicy)->decidingUnknowns($f, $this->baseline->operation('op3')));
    }

    public function test_unknown_client_with_known_purchase_asks_about_client(): void
    {
        // Доп. оборудование: действующий → развитие, давно не покупал → возврат — этап по методологии меняется.
        $f = new Facts(ClientStatus::Unknown, PurchaseKind::ExtraCoreProduct);

        $this->assertSame([QuestionAbout::ClientStatus], (new StagePolicy)->decidingUnknowns($f, $this->baseline->operation('op3')));
    }

    public function test_both_unknown_asks_purchase_first(): void
    {
        $f = new Facts(ClientStatus::Unknown, PurchaseKind::Unknown);

        $this->assertSame(QuestionAbout::PurchaseKind, (new StagePolicy)->decidingUnknowns($f, $this->baseline->operation('op3'))[0]);
    }

    public function test_classifier_lapsed_unknown_kind_is_proposed_as_reactivation_without_question(): void
    {
        $llm = new FakeLlmClient([FakeLlmClient::answer([
            'client_status' => 'existing_lapsed',
            'purchase_kind' => 'unknown',
            'confidence' => 'medium',
            'questions' => [['about' => 'purchase_kind', 'text' => 'Что купили?', 'options' => ['Замену', 'Докупку']]],
        ])]);
        $classifier = new OperationClassifier($llm, new PromptBuilder, new ResponseValidator, new StagePolicy, Rulebook::fromFile());

        $result = $classifier->classify(Operation::fresh($this->baseline->operation('op3')), $this->baseline);

        $this->assertSame([], $result->classification->questions);
        $this->assertSame(OperationStatus::Proposed, $result->status);
        $this->assertSame(Stage::Reactivation, $result->classification->methodologyStage);
        $this->assertSame(Stage::Retention, $result->classification->taskStage);
    }
}
