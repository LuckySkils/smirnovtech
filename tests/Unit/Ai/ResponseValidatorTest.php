<?php

namespace Tests\Unit\Ai;

use App\Ai\ResponseValidator;
use App\Ai\Rulebook;
use App\Domain\Decomposition\ScopeViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResponseValidatorTest extends TestCase
{
    private function validate(string $raw)
    {
        return (new ResponseValidator)->validate($raw, Rulebook::fromFile());
    }

    public function test_valid_answer(): void
    {
        $r = $this->validate(FakeLlmClient::answer(['scope_violation' => 'new_operation', 'consumption_unit' => '  ']));

        $this->assertTrue($r->ok);
        $this->assertSame(ScopeViolation::NewOperation, $r->scopeViolation);
        $this->assertNull($r->facts->consumptionUnit);
    }

    public function test_code_fences_are_tolerated(): void
    {
        $this->assertTrue($this->validate("```json\n".FakeLlmClient::answer()."\n```")->ok);
    }

    public function test_enum_and_schema_errors(): void
    {
        $r = $this->validate(FakeLlmClient::answer(['purchase_kind' => 'upsell', 'extra' => 1]));

        $this->assertFalse($r->ok);
        $this->assertStringContainsString('схема', $r->errorText());
    }

    public function test_missing_field_is_error(): void
    {
        $a = json_decode(FakeLlmClient::answer(), true);
        unset($a['questions']);

        $this->assertFalse($this->validate(json_encode($a))->ok);
    }

    public function test_unknown_rule_ids_are_dropped_not_errors(): void
    {
        $r = $this->validate(FakeLlmClient::answer(['rule_ids' => ['R4', 'R99']]));

        $this->assertTrue($r->ok);
        $this->assertSame(['R4'], $r->ruleIds);
        $this->assertSame(['R99'], $r->droppedRuleIds);
    }

    public function test_summary_is_kept_when_valid(): void
    {
        $r = $this->validate(FakeLlmClient::answer(['summary' => '  докупки для новых сотрудников ']));

        $this->assertTrue($r->ok);
        $this->assertSame('докупки для новых сотрудников', $r->summary);
    }

    /** SPEC v1.4: неподходящая summary отбрасывается без ошибки — ответ валиден, повтора нет. */
    #[DataProvider('badSummaries')]
    public function test_bad_summary_becomes_null_without_error(?string $summary): void
    {
        $r = $this->validate(FakeLlmClient::answer(['summary' => $summary]));

        $this->assertTrue($r->ok);
        $this->assertSame([], $r->errors);
        $this->assertNull($r->summary);
    }

    public static function badSummaries(): array
    {
        return [
            'длиннее 80' => [str_repeat('докупка ', 11)],
            'ровно 81' => [str_repeat('я', 81)],
            'с цифрами' => ['докупки для 20 новых сотрудников'],
            'с цифрой не ASCII' => ['докупки для ٣ офисов'],
            'пустая' => ['   '],
            'null' => [null],
        ];
    }

    public function test_summary_of_exactly_80_chars_is_kept(): void
    {
        $this->assertSame(str_repeat('я', 80), $this->validate(FakeLlmClient::answer(['summary' => str_repeat('я', 80)]))->summary);
    }

    public function test_summary_is_required_in_schema(): void
    {
        $a = json_decode(FakeLlmClient::answer(), true);
        unset($a['summary']);

        $this->assertFalse($this->validate(json_encode($a))->ok);
    }

    #[DataProvider('moneyTexts')]
    public function test_money_detection(string $text, bool $money): void
    {
        $this->assertSame($money, ResponseValidator::containsMoney($text));
    }

    public static function moneyTexts(): array
    {
        return [
            ['Принесло 2 млн рублей.', true],
            ['Около 500 тыс.', true],
            ['Чек 50 000 ₽', true],
            ['Рост на 33%', true],
            ['Выручка 2000000', true],
            ['Сумма 1 000 000', true],
            ['Продление по правилу R2 раз в 12 месяцев.', false],
            ['Клиенты докупили оборудование для новых сотрудников.', false],
            ['Было 20 покупок для второго офиса.', false],
        ];
    }

    public function test_rulebook_parses_r1_to_r9(): void
    {
        $rb = Rulebook::fromFile();

        $this->assertSame(['R1', 'R2', 'R3', 'R4', 'R5', 'R6', 'R7', 'R8', 'R9'], $rb->ids());
        $this->assertStringStartsWith('Первая покупка нового клиента', $rb->text('R1'));
        $this->assertStringNotContainsString('**', $rb->toPromptList());
    }
    // --- SPEC v1.6 п. 3, 6 ---

    public static function stageNameTexts(): array
    {
        return [
            'удержание' => ['Это удержание клиентов.', ['удержани']],
            'регистр и падеж' => ['Отнесли в РАЗВИТИЕ и в воронку.', ['развити', 'воронк']],
            'возврат' => ['Возврат после перерыва.', ['возврат']],
            'привлечение' => ['Похоже на привлечение.', ['привлечени']],
            'чисто' => ['Клиенты наняли новых сотрудников и купили им оборудование.', []],
            'вернулись — не этап' => ['Клиенты вернулись после перерыва.', []],
        ];
    }

    #[DataProvider('stageNameTexts')]
    public function test_stage_names_in_rationale(string $text, array $found): void
    {
        $this->assertSame($found, ResponseValidator::stageNames($text));
        $r = $this->validate(FakeLlmClient::answer(['rationale' => $text]));
        $this->assertTrue($r->ok, 'названия этапов — не ошибка схемы, а повод для повтора в классификаторе');
        $this->assertSame($found, $r->stageNames);
    }

    public function test_banned_terms(): void
    {
        $b = new \App\Ai\BannedTerms;
        $this->assertSame(['механик', 'по правилам', 'R2'], $b->find('Механика покупки по правилам R2.'));
        $this->assertSame(['юнит потребления'], $b->find('Юнит потребления — сотрудник.'));
        $this->assertSame([], $b->find('Покупку отметили в CRM, по методологии это другое. R10 и R22 не в счёт.'));
    }

    public function test_v19_context_rules_are_dropped_from_rule_ids(): void
    {
        $r = $this->validate(FakeLlmClient::answer(['rule_ids' => ['R6', 'R8', 'R9', 'R7', 'R42']]));

        $this->assertTrue($r->ok);
        $this->assertSame(['R6'], $r->ruleIds);
        $this->assertSame(['R42', 'R8', 'R9', 'R7'], $r->droppedRuleIds);
    }

    public function test_v19_allowed_rule_ids_come_from_config(): void
    {
        $this->assertSame(['R1', 'R2', 'R3', 'R4', 'R5', 'R6'], (new ResponseValidator)->classificationRuleIds());

        $r = (new ResponseValidator(null, ['R2']))->validate(FakeLlmClient::answer(['rule_ids' => ['R2', 'R4']]), Rulebook::fromFile());
        $this->assertSame(['R2'], $r->ruleIds);
        $this->assertSame(['R4'], $r->droppedRuleIds);
    }
}
