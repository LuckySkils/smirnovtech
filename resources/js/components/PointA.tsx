// §5.2 Секция 1 — Точка А, только чтение.
import { count, money, percent } from '../lib/format';
import type { Baseline } from '../types';
import { Section, Tip } from './ui';

export default function PointA({ baseline: b, operationsCount }: { baseline: Baseline; operationsCount: number }) {
    const mln = (rub: number) => money(rub, false);
    const avgNew = b.newClients ? Math.round(b.firstPurchaseRevenue / b.newClients) : 0;

    return (
        <Section title="1. Точка А — факт за 12 месяцев">
            <dl className="space-y-2 text-gray-800">
                <div>
                    Выручка <b>{mln(b.revenue)}</b> · Прибыль <b>{mln(b.profit)}</b> · Рентабельность <b>{percent(b.marginBp)}</b>
                    <Tip text={`Рентабельность = прибыль / выручка = ${mln(b.profit)} / ${mln(b.revenue)}`} />
                </div>
                <div>
                    Лиды <b>{count(b.leads)}</b> → Клиенты <b>{count(b.newClients)}</b> (конверсия <b>{percent(b.conversionBp)}</b>
                    <Tip text={`Конверсия = клиенты / лиды = ${count(b.newClients)} / ${count(b.leads)}`} />) → Средний чек{' '}
                    <b>{money(b.avgNew || avgNew, false)}</b>
                    <Tip text={`Средний чек = выручка первых покупок / клиенты = ${mln(b.firstPurchaseRevenue)} / ${count(b.newClients)}`} />
                </div>
                <div>
                    Развитие из CRM: <b>{count(b.crmDevCount)}</b> покупок × <b>{money(b.crmDevAvg, false)}</b> = <b>{mln(b.crmDevRevenue)}</b>
                    <Tip text={`Средний чек развития = ${mln(b.crmDevRevenue)} / ${count(b.crmDevCount)}`} />
                </div>
                <div>
                    Не разнесено: <b>{mln(b.unallocatedRevenue)}</b>{' '}
                    <span className="text-gray-500">({operationsCount} операции ниже)</span>
                </div>
            </dl>
        </Section>
    );
}
