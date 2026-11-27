// Тексты и форматирование простого режима (SPEC §5.0 v1.3): без кодов, без opN, человеческим языком.
import type { FlowProps, Policy, ScenarioValue, ScenarioValueKey, Stage, Warning } from '../types';
import { money, signedPercent } from './format';

/** Названия этапов в простом режиме. */
export const simpleStageName: Record<Stage, string> = {
    acquisition: 'Новые',
    retention: 'Удержание',
    development: 'Развитие',
    reactivation: 'Возврат',
    unclear: 'Не разобрано',
};

/** Этап в середине фразы: «это развитие, а не удержание». */
const stageInPhrase: Record<Stage, string> = {
    acquisition: 'новые продажи',
    retention: 'удержание',
    development: 'развитие',
    reactivation: 'возврат',
    unclear: 'не разобрано',
};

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

/** Одна фраза о разнице видов. */
export function policyDiffPhrase(props: FlowProps, allConfirmed: boolean): string {
    const diff = props.policyDiff;
    if (diff.amount === 0 || diff.items.length === 0) {
        return allConfirmed ? 'Разницы нет: оба способа дают одинаковую картину' : 'Пока разницы нет — подтвердите операции';
    }
    // Суммируем по паре «как сейчас → по методологии».
    const groups = new Map<string, { amount: number; task: Stage; methodology: Stage }>();
    for (const i of diff.items) {
        const k = `${i.taskStage}-${i.methodologyStage}`;
        const g = groups.get(k) ?? { amount: 0, task: i.taskStage, methodology: i.methodologyStage };
        g.amount += i.amount;
        groups.set(k, g);
    }
    const parts = [...groups.values()].map((g) => `${short(g.amount)} — это ${stageInPhrase[g.methodology]}, а не ${stageInPhrase[g.task]}`);
    return `По методологии ${parts.join('; ')}`;
}

/** Метрика «нужно посчитать» внутри фразы «посчитать …». */
const metricToCompute: Record<string, string> = {
    sql_conversion: 'сколько лидов доходят до реальной сделки',
    clients_start: 'базу клиентов на начало года',
    churn: 'отток',
    retention_conversion: 'долю продлений',
    avg_check: 'средний чек',
    units: 'число покупок',
};

const lowerFirst = (t: string) => t.charAt(0).toLowerCase() + t.slice(1);

/** Блок «Что посчитать дальше»: 3–4 пункта из метрик «нужно посчитать» и действий, без кодов. */
export function nextSteps(props: FlowProps, view: Policy): string[] {
    const d = props.decomposition[view];
    const items: string[] = [];

    for (const row of d.rows) {
        if (row.revenue <= 0) continue;
        const missing = row.metrics.filter((m) => m.status === 'to_compute').map((m) => metricToCompute[m.key] ?? lowerFirst(m.label));
        if (missing.length === 0) continue;
        items.push(`${simpleStageName[row.stage]}: посчитать ${[...new Set(missing)].join(', ')}`);
    }

    const hasRetention = items.some((t) => t.startsWith('Удержание'));
    let unclearAdded = false;
    for (const raw of props.insights[view].actions) {
        let t = raw;
        // «Посчитать число продлений…» уже покрыто пунктом об удержании.
        if (hasRetention && /^Посчитать число продлений/.test(t)) continue;
        // «Уточнить механику операции op3» → один общий пункт.
        if (/^Уточнить механику/.test(t)) {
            if (unclearAdded) continue;
            unclearAdded = true;
            t = 'Разобрать оставшиеся операции — пока они не попали ни в один этап';
        }
        // Хвост со списком операций («…в CRM: op2») не нужен.
        t = t.replace(/:\s*(op\d+(,\s*)?)+$/, '').replace(/\bop\d+\b/g, '').replace(/\s{2,}/g, ' ').trim();
        items.push(t);
    }

    return [...new Set(items)].slice(0, 4);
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
