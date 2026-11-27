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
        if ($this->baselineConflict($f, $op) !== null) {
            return Stage::Unclear; // v1.1: противоречие данным → «Не разнесено»
        }

        return match (true) {
            $f->clientStatus === ClientStatus::New => Stage::Acquisition,                  // R1
            $f->clientStatus === ClientStatus::ExistingLapsed => Stage::Reactivation,      // R3
            in_array($f->purchaseKind, [PurchaseKind::ServiceRenewal, PurchaseKind::PlannedReplacement], true) => Stage::Retention, // R2
            in_array($f->purchaseKind, [PurchaseKind::ExtraCoreProduct, PurchaseKind::ExtraComfort], true) => Stage::Development, // R4
            $f->clientStatus === ClientStatus::ExistingActive && $f->purchaseKind === PurchaseKind::Other => Stage::Development, // R6
            default => Stage::Unclear,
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
