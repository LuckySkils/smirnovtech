// Тексты и форматирование простого режима (SPEC §5.0 v1.3): без кодов, без opN, человеческим языком.
import type { FlowProps, Operation, ScenarioValue, ScenarioValueKey, Stage, Warning } from '../types';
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

/** Этап в предложном падеже: «1 млн в удержании». */
const stageIn: Record<Stage, string> = {
    acquisition: 'привлечении',
    retention: 'удержании',
    development: 'развитии',
    reactivation: 'возврате',
    unclear: 'неразобранном',
};

/** SPEC v1.4: что делать, если по методологии операция в другом этапе. */
const methodologyAction: Record<Stage, string> = {
    development: 'заводите такие покупки в CRM как развитие',
    reactivation: 'заводите таких клиентов в воронку возврата',
    unclear: 'уточните, что это за покупки',
    retention: 'заводите такие покупки в CRM как удержание',
    acquisition: 'заводите таких клиентов как новых',
};

/** SPEC v1.4: механика человеческим языком — summary модели или подпись purchase_kind (unknown не показываем). */
export function mechanic(op: Operation, labels: FlowProps['labels']): string | null {
    const c = op.classification;
    if (op.status !== 'overridden' && c?.summary) return c.summary;
    const facts = op.overrideFacts ?? c?.facts ?? null;
    if (!facts || facts.purchaseKind === 'unknown') return null;
    return labels.purchaseKind[facts.purchaseKind];
}

/**
 * «Что сделать дальше», часть (а): по строке на подтверждённую операцию, у которой этап по методологии другой.
 * «1 млн в удержании — докупки для новых сотрудников. По методологии это развитие: заводите такие покупки в CRM как развитие».
 */
export function stageActions(props: FlowProps): string[] {
    const lines: string[] = [];
    for (const op of props.operations) {
        const c = op.classification;
        if (!c || (op.status !== 'confirmed' && op.status !== 'overridden') || c.taskStage === c.methodologyStage) continue;
        const what = mechanic(op, props.labels);
        const m = c.methodologyStage;
        const verdict = m === 'unclear' ? 'По методологии этап неясен' : `По методологии это ${stageInPhrase[m]}`;
        lines.push(`${short(op.seed.amount)} в ${stageIn[c.taskStage]}${what ? ` — ${what}` : ''}. ${verdict}: ${methodologyAction[m]}`);
    }
    return lines;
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

/** Блок «Что сделать дальше», часть (б): пункты «что посчитать» из метрик «нужно посчитать» и действий, без кодов. */
function toCompute(props: FlowProps): string[] {
    const view = 'task';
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

    return [...new Set(items)];
}

/** SPEC v1.4 «Что сделать дальше»: (а) действия по этапу методологии, (б) 2–3 пункта «что посчитать»; всего не больше 5. */
export function nextSteps(props: FlowProps): string[] {
    const actions = stageActions(props).slice(0, 3);
    // «Заводить такие покупки в воронку развития в CRM» уже сказано в строке (а) про развитие.
    const devSaid = actions.some((t) => t.endsWith('в CRM как развитие'));
    const rest = toCompute(props).filter((t) => !(devSaid && /развити/i.test(t) && /CRM/.test(t)));
    return [...actions, ...rest.slice(0, Math.min(3, 5 - actions.length))];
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
