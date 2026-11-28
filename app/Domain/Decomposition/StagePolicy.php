<?php

namespace App\Domain\Decomposition;

/**
 * Факты → этап пути клиента (SPEC §3.3, v1.1). Правила в коде, не в LLM.
 */
final class StagePolicy
{
    /** Вид «по методологии»: этап по механике покупки (R1–R6). */
    public function methodologyStage(Facts $f, OperationSeed $op): Stage
    {
        return match ($this->methodologyRule($f, $op)) {
            'R1' => Stage::Acquisition,
            'R2' => Stage::Retention,
            'R3' => Stage::Reactivation,
            'R4', 'R6' => Stage::Development,
            default => Stage::Unclear,
        };
    }

    /**
     * SPEC v1.9 п. 3: по какому правилу методологии (R1–R6) выведен этап; null — этап не определён (unclear),
     * в т.ч. при противоречии baseline. Нужен, чтобы фраза этапа различала R4 и R6. rule_ids модели не подменяет.
     */
    public function methodologyRule(Facts $f, OperationSeed $op): ?string
    {
        if ($this->baselineConflict($f, $op) !== null) {
            return null; // v1.1: противоречие данным → «Не разнесено»
        }

        return match (true) {
            $f->clientStatus === ClientStatus::New => 'R1',
            $f->clientStatus === ClientStatus::ExistingLapsed => 'R3',
            in_array($f->purchaseKind, [PurchaseKind::ServiceRenewal, PurchaseKind::PlannedReplacement], true) => 'R2',
            in_array($f->purchaseKind, [PurchaseKind::ExtraCoreProduct, PurchaseKind::ExtraComfort], true) => 'R4',
            $f->clientStatus === ClientStatus::ExistingActive && $f->purchaseKind === PurchaseKind::Other => 'R6',
            default => null,
        };
    }

    /** Вид «по правилу задания» (R7): повторные покупки — удержание, кроме отмеченных в CRM как развитие. */
    public function taskStage(Facts $f, OperationSeed $op): Stage
    {
        $existing = in_array($f->clientStatus, [ClientStatus::ExistingActive, ClientStatus::ExistingLapsed], true);

        return match (true) {
            $f->clientStatus === ClientStatus::New && $op->isFirstPurchase => Stage::Acquisition,
            $op->crmMarkedDevelopment => Stage::Development,
            $existing => Stage::Retention,
            $f->clientStatus === ClientStatus::New => Stage::Retention, // v1.1: не первая покупка по данным → повторная
            default => Stage::Unclear,                                  // client_status = unknown
        };
    }

    /**
     * SPEC v1.7: какие неизвестные факты стоит спрашивать — только те, от значения которых меняется этап
     * хотя бы в одном из видов. Перебираются правдоподобные значения факта (без противоречащих baseline:
     * «новый клиент» / «первая покупка» для операций, которые не первые покупки). Порядок: сначала тип покупки.
     *
     * @return QuestionAbout[]
     */
    public function decidingUnknowns(Facts $f, OperationSeed $op): array
    {
        $out = [];
        if ($f->purchaseKind === PurchaseKind::Unknown) {
            $kinds = array_filter(PurchaseKind::cases(), fn (PurchaseKind $k) => $k !== PurchaseKind::Unknown
                && ($op->isFirstPurchase || $k !== PurchaseKind::FirstPurchase));
            if ($this->varies(array_map(fn ($k) => new Facts($f->clientStatus, $k, $f->consumptionUnit), $kinds), $op)) {
                $out[] = QuestionAbout::PurchaseKind;
            }
        }
        if ($f->clientStatus === ClientStatus::Unknown) {
            $statuses = array_filter(ClientStatus::cases(), fn (ClientStatus $s) => $s !== ClientStatus::Unknown
                && ($op->isFirstPurchase || $s !== ClientStatus::New));
            if ($this->varies(array_map(fn ($s) => new Facts($s, $f->purchaseKind, $f->consumptionUnit), $statuses), $op)) {
                $out[] = QuestionAbout::ClientStatus;
            }
        }

        return $out;
    }

    /** @param Facts[] $variants */
    private function varies(array $variants, OperationSeed $op): bool
    {
        $seen = [];
        foreach ($variants as $v) {
            $seen[$this->taskStage($v, $op)->value.'|'.$this->methodologyStage($v, $op)->value] = true;
        }

        return count($seen) > 1;
    }

    /** Противоречие baseline: операция не входит в первые покупки, а факты говорят «новый клиент / первая покупка». */
    public function baselineConflict(Facts $f, OperationSeed $op): ?string
    {
        if ($op->isFirstPurchase) {
            return null;
        }
        if ($f->clientStatus === ClientStatus::New || $f->purchaseKind === PurchaseKind::FirstPurchase) {
            return 'По исходным данным эта операция не входит в первые покупки: они учтены отдельно (12 млн). '
                .'Значит, клиенты уже покупали раньше, и ответ «новый клиент / первая покупка» противоречит данным.';
        }

        return null;
    }
}
