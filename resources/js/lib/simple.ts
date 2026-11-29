// Тексты и форматирование простого режима (SPEC §5.0 v1.3): без кодов, без opN, человеческим языком.
import type { Decomposition, DefinedStage, FlowProps, Operation, ScenarioValue, ScenarioValueKey, Stage, Warning } from '../types';
import { count, money, percent, signedPercent } from './format';

/** Названия этапов в простом режиме. */
export const simpleStageName: Record<Stage, string> = {
    acquisition: 'Новые',
    retention: 'Удержание',
    development: 'Развитие',
    reactivation: 'Возврат',
    unclear: 'Не разобрано',
};

/**
 * SPEC v1.8 п. 3: этапы, которые простой режим показывает строками и определениями.
 * Новые / Удержание / Развитие — всегда; Возврат — только если в показанном виде его выручка больше 0.
 */
export function simpleShownStages(d: Decomposition): DefinedStage[] {
    const reactivation = d.rows.find((r) => r.stage === 'reactivation')?.revenue ?? 0;
    return reactivation > 0 ? ['acquisition', 'retention', 'development', 'reactivation'] : ['acquisition', 'retention', 'development'];
}

/** Этап в родительном падеже — «из удержания». */
const stageGenitive: Record<Stage, string> = {
    acquisition: 'новых',
    retention: 'удержания',
    development: 'развития',
    reactivation: 'возврата',
    unclear: 'не разобранного',
};

/**
 * Строка о расхождении с методологией под определениями этапов (простой режим, вид task).
 * «Цифры — по правилу вашей CRM. По методологии 1 млн из удержания — развитие, 0,5 млн — возврат.»
 * Суммы группируются по паре этапов (задание → методология); «из …» не повторяется подряд.
 * Этап по методологии «не разобрано» не показываем; других расхождений нет — null.
 */
export function methodologyDiffLine(diff: FlowProps['policyDiff']): string | null {
    const groups: { from: Stage; to: Stage; amount: number }[] = [];
    for (const it of diff.items) {
        // Только суммы, у которых методология определяет другой этап; «не разобрано» в строку не попадает.
        if (it.taskStage === it.methodologyStage || it.methodologyStage === 'unclear' || it.amount <= 0) continue;
        const g = groups.find((x) => x.from === it.taskStage && x.to === it.methodologyStage);
        if (g) g.amount += it.amount;
        else groups.push({ from: it.taskStage, to: it.methodologyStage, amount: it.amount });
    }
    if (groups.length === 0) return null;
    groups.sort((a, b) => order(a.from) - order(b.from) || order(a.to) - order(b.to));
    const parts = groups.map((g, i) => {
        const from = i > 0 && groups[i - 1].from === g.from ? '' : ` из ${stageGenitive[g.from]}`;
        return `${short(g.amount)}${from} — ${simpleStageName[g.to].toLowerCase()}`;
    });
    return `Цифры — по правилу вашей CRM. По методологии ${parts.join(', ')}.`;
}

const stageOrder: Stage[] = ['acquisition', 'retention', 'development', 'reactivation', 'unclear'];
const order = (s: Stage) => stageOrder.indexOf(s);

/** 18 000 000 → «18 млн», 4 500 000 → «4,5 млн», 100 000 → «100 тыс.». */
export function short(rub: number): string {
    return money(rub, false).replace(/,0 млн$/, ' млн');
}

/** Склонение: plural(120, ['клиент', 'клиента', 'клиентов']) → «клиентов». */
export function plural(n: number, forms: [string, string, string]): string {
    const a = Math.abs(n) % 100;
    const b = a % 10;
    if (a > 10 && a < 20) return forms[2];
    if (b === 1) return forms[0];
    if (b >= 2 && b <= 4) return forms[1];
    return forms[2];
}

/** SPEC v1.4: механика человеческим языком — summary модели или подпись purchase_kind (unknown не показываем). */
export function mechanic(op: Operation, labels: FlowProps['labels']): string | null {
    const c = op.classification;
    if (op.status !== 'overridden' && c?.summary) return c.summary;
    const facts = op.overrideFacts ?? c?.facts ?? null;
    if (!facts || facts.purchaseKind === 'unknown') return null;
    return labels.purchaseKind[facts.purchaseKind];
}

/**
 * SPEC v1.5: доли в целых процентах методом наибольшего остатка, сумма ровно 100.
 * [12, 4, 2] → [67, 22, 11]. Все веса 0 → нули.
 */
export function largestRemainderPercents(weights: number[]): number[] {
    const total = weights.reduce((a, x) => a + x, 0);
    if (total <= 0) return weights.map(() => 0);
    const exact = weights.map((w) => (w * 100) / total);
    const floors = exact.map(Math.floor);
    let left = 100 - floors.reduce((a, x) => a + x, 0);
    // Остаток раздаём по убыванию дробной части; при равенстве — по порядку источников.
    const order = exact.map((e, i) => ({ i, r: e - floors[i] })).sort((x, y) => y.r - x.r || x.i - y.i);
    for (const { i } of order) {
        if (left <= 0) break;
        floors[i] += 1;
        left -= 1;
    }
    return floors;
}

/** Названия величин сценария внутри фразы. */
const valueInPhrase: Record<ScenarioValueKey, string> = {
    target_profit: 'прибыль',
    revenue: 'выручка',
    new_revenue: 'выручка новых',
    clients: 'клиенты',
    leads: 'лиды',
    retention_revenue: 'удержание',
    development_revenue: 'развитие',
    development_units: 'покупки развития',
    conversion: 'конверсия',
    avg_new: 'чек новых',
    avg_dev: 'чек развития',
};

/** Предупреждение сценария одной фразой, без кода. */
export function warningPhrase(w: Warning, values: Map<ScenarioValueKey, ScenarioValue>): string {
    switch (w.code) {
        case 'W1': {
            const what = w.valueKeys.map((k) => {
                const v = values.get(k);
                return `${valueInPhrase[k]}${v?.deviationBp != null ? ` ${signedPercent(v.deviationBp)}` : ''}`;
            });
            return what.length ? `Цель далеко от факта: ${what.join(', ')}` : 'Цель далеко от факта';
        }
        case 'W2':
            return 'Чек выше факта: есть ли клиенты, которые уже платят столько?';
        case 'W3':
            return 'Рост развития: неизвестно, сколько ещё можно продать текущим клиентам';
        case 'W4':
            return 'Рост удержания: нет базы клиентов на начало периода и доли продлений';
        case 'W5':
            return 'Доля новых растёт — выручка становится менее устойчивой';
        default:
            return w.text;
    }
}

/**
 * Цепочка расчёта новых одной строкой; все числа — из result.values сервера (решение человека к v1.5:
 * лиды считаются от целых клиентов). «Выручка новых 16,32 млн ÷ чек 90 тыс. = 182 клиента ÷ 23% = 792 лида».
 */
export function newClientsChain(values: Map<ScenarioValueKey, ScenarioValue>): string | null {
    const rev = values.get('new_revenue')?.value;
    const avg = values.get('avg_new')?.value;
    const conv = values.get('conversion')?.value;
    const clients = values.get('clients')?.value;
    const leads = values.get('leads')?.value;
    if (rev == null || avg == null || conv == null || clients == null || leads == null) return null;
    return (
        `Выручка новых ${short(rev)} ÷ чек ${short(avg)} = ${count(clients)} ${plural(clients, ['клиент', 'клиента', 'клиентов'])}` +
        ` ÷ ${percent(conv, 1)} = ${count(leads)} ${plural(leads, ['лид', 'лида', 'лидов'])}`
    );
}

export interface NeedLine {
    label: string;
    value: string;
    fact: string;
    /** Прирост к факту, bp; null — факта нет. */
    deviationBp: number | null;
    /** Пояснение, если прирост посчитан не по самой величине. */
    note: string | null;
    warn: boolean;
}

/**
 * SPEC v1.5 п. 4: список «Что нужно для цели» — лиды, рост удержания, покупки развития.
 * У каждой строки прирост к факту; ⚠, если прирост выше порога W1 (v1.6: только рост). Нет факта покупок развития — прирост по выручке развития.
 */
export function goalNeeds(values: Map<ScenarioValueKey, ScenarioValue>, w1ThresholdBp: number): NeedLine[] {
    const warn = (d: number | null) => growthWarn(d, w1ThresholdBp);
    const lines: NeedLine[] = [];

    const leads = values.get('leads');
    if (leads) {
        lines.push({
            label: 'Лиды в год',
            value: count(leads.value),
            fact: leads.fact !== null ? count(leads.fact) : 'неизвестно',
            deviationBp: leads.deviationBp,
            note: null,
            warn: warn(leads.deviationBp),
        });
    }

    const ret = values.get('retention_revenue');
    if (ret) {
        lines.push({
            label: 'Выручка удержания',
            value: short(ret.value),
            fact: ret.fact !== null ? short(ret.fact) : 'неизвестно',
            deviationBp: ret.deviationBp,
            note: null,
            warn: warn(ret.deviationBp),
        });
    }

    const units = values.get('development_units');
    const devRev = values.get('development_revenue');
    if (units) {
        const byRevenue = units.fact === null && devRev != null;
        const d = byRevenue ? devRev.deviationBp : units.deviationBp;
        lines.push({
            label: 'Покупки развития',
            value: count(units.value),
            fact: units.fact !== null ? count(units.fact) : 'неизвестно',
            deviationBp: d,
            note: byRevenue ? `по выручке развития: ${short(devRev.value)}, сейчас ${devRev.fact !== null ? short(devRev.fact) : '—'}` : null,
            warn: warn(d),
        });
    }

    return lines;
}

/** SPEC v1.6 п. 1: ⚠ только на рост выше порога W1; снижение — пессимистичное допущение, не подсвечиваем. */
export function growthWarn(deviationBp: number | null, w1ThresholdBp: number): boolean {
    return deviationBp !== null && deviationBp > w1ThresholdBp;
}

/** Прирост введённого значения к факту, bp (как ScenarioCalculator::deviationBp): 38 при факте 20 → 9000. Факта нет — null. */
export function deviationOf(value: number, fact: number | null): number | null {
    if (fact === null || fact === 0 || !Number.isFinite(value)) return null;
    return Math.round(((value - fact) * 10000) / fact);
}

/** Прирост к факту для строки списка: «+31%»; факта нет — «—». */
export function growth(deviationBp: number | null): string {
    return deviationBp === null ? '—' : signedPercent(deviationBp);
}
