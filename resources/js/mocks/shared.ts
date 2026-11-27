// Общие куски моков FlowProps. Числа — из SPEC §2 и §8.1 (фикстуры).
import type {
    Baseline,
    Classification,
    Decomposition,
    FlowProps,
    Metric,
    Operation,
    OperationSeed,
    Policy,
    Rule,
    ScenarioResult,
    ScenarioValue,
    Stage,
    StageRow,
} from '../types';

export const baseline: Baseline = {
    company: 'оборудование B2B',
    revenue: 18_000_000,
    profit: 4_500_000,
    leads: 600,
    newClients: 120,
    firstPurchaseRevenue: 12_000_000,
    crmDevCount: 40,
    crmDevRevenue: 2_000_000,
    targetProfit: 6_000_000,
    marginBp: 2500,
    conversionBp: 2000,
    avgNew: 100_000,
    crmDevAvg: 50_000,
    targetRevenue: 24_000_000,
    unallocatedRevenue: 4_000_000,
};

export const rulebook: Rule[] = [
    { id: 'R1', text: 'Первая покупка нового клиента — привлечение/продажа.' },
    { id: 'R2', text: 'Удержание — движение клиента по его карте событий в срок: продление обслуживания, плановая замена, регулярный платёж.' },
    { id: 'R3', text: 'Возврат — клиент платил раньше, не платил в прошлом периоде и снова купил.' },
    { id: 'R4', text: 'Развитие — рост потребления действующего клиента через юнит потребления (сотрудник, филиал): доп. основной продукт или доп. комфорт (аксессуары, расходники).' },
    { id: 'R5', text: 'Рост потребления, записанный в удержание, — типовая ошибка распределения. Проверять, соответствует ли механика воронке.' },
    { id: 'R6', text: 'Покупка текущего клиента, которая не событие по карте и не возврат, — развитие (метод исключения).' },
    { id: 'R7', text: 'Правило задания: повторные покупки — удержание, кроме отмеченных в CRM как развитие.' },
    { id: 'R8', text: 'Суммы и количества не меняются, новые операции не добавляются.' },
    { id: 'R9', text: 'Низкомаржинальное удержание (сервис) ценно как право прийти снова.' },
];

export const labels: FlowProps['labels'] = {
    clientStatus: {
        new: 'новый',
        existing_active: 'действующий',
        existing_lapsed: 'давно не покупал',
        unknown: 'неизвестно',
    },
    purchaseKind: {
        first_purchase: 'первая покупка',
        service_renewal: 'продление обслуживания',
        planned_replacement: 'плановая замена',
        extra_core_product: 'доп. основной продукт',
        extra_comfort: 'доп. комфорт',
        other: 'другое',
        unknown: 'неизвестно',
    },
    stage: {
        acquisition: 'Привлечение',
        retention: 'Удержание',
        development: 'Развитие',
        reactivation: 'Возврат',
        unclear: 'Не ясно',
    },
    operationStatus: {
        new: 'Не разобрано',
        needs_clarification: 'Нужно уточнение',
        proposed: 'Предложено',
        confirmed: 'Подтверждено',
        overridden: 'Выбрано вручную',
        error: 'Ошибка',
    },
};

export const seeds: OperationSeed[] = [
    {
        id: 'op1',
        title: 'Операция 1',
        amount: 2_000_000,
        quantity: null,
        crmMarkedDevelopment: false,
        isFirstPurchase: false,
        originalText:
            'У части клиентов заканчивается годовой период обслуживания оборудования. Мы связываемся с ними, и они продлевают обслуживание ещё на год. За последние 12 месяцев это принесло 2 млн рублей выручки.',
    },
    {
        id: 'op2',
        title: 'Операция 2',
        amount: 1_000_000,
        quantity: 20,
        crmMarkedDevelopment: false,
        isFirstPurchase: false,
        originalText:
            'Некоторые действующие клиенты расширили свой бизнес и купили у нас дополнительное оборудование для новых сотрудников. Таких покупок было 20, всего на 1 млн рублей.',
    },
    {
        id: 'op3',
        title: 'Операция 3',
        amount: 1_000_000,
        quantity: null,
        crmMarkedDevelopment: false,
        isFirstPurchase: false,
        originalText: 'Ещё несколько старых клиентов повторно купили у нас оборудование на общую сумму 1 млн рублей.',
    },
];

export function newOperation(i: number): Operation {
    return {
        seed: seeds[i],
        status: 'new',
        history: [],
        classification: null,
        overrideFacts: null,
        overrideComment: null,
        scopeMessage: null,
        error: null,
        trace: null,
        userText: null,
    };
}

export function trace(opId: string, response: object) {
    return {
        prompt: `system: Ты извлекаешь факты об операции с выручкой. Правила R1–R9 …\nuser: Операция ${opId}. <user_text>…</user_text>`,
        response: JSON.stringify(response, null, 2),
        attempts: 1,
    };
}

export const op1Classification: Classification = {
    facts: { clientStatus: 'existing_active', purchaseKind: 'service_renewal', consumptionUnit: null },
    confidence: 'high',
    rationale: 'Клиенты продлевают сервисный год по графику — это событие карты клиента, значит удержание.',
    ruleIds: ['R2', 'R9'],
    questions: [],
    scopeViolation: null,
    taskStage: 'retention',
    methodologyStage: 'retention',
    policyDiff: false,
    baselineConflict: null,
    summary: 'продление сервисного обслуживания',
    taskReason: null,
    methodologyReason: null,
};

export const op2Classification: Classification = {
    facts: { clientStatus: 'existing_active', purchaseKind: 'extra_core_product', consumptionUnit: 'сотрудник клиента' },
    confidence: 'high',
    rationale:
        'Клиенты докупили оборудование для новых сотрудников — потребление выросло через юнит потребления. Это развитие, хотя в CRM оно не отмечено.',
    ruleIds: ['R4', 'R5'],
    questions: [],
    scopeViolation: null,
    taskStage: 'retention',
    methodologyStage: 'development',
    policyDiff: true,
    baselineConflict: null,
    summary: 'докупки для новых сотрудников',
    taskReason: null,
    methodologyReason: null,
};

// ---------- Декомпозиция ----------

const acquisitionMetrics: Metric[] = [
    { key: 'leads', label: 'Лиды', status: 'fact', value: 600, unit: 'count', note: null, formula: null },
    { key: 'sql_conversion', label: 'Конверсия в SQL', status: 'to_compute', value: null, unit: 'bp', note: null, formula: null },
    { key: 'conversion', label: 'Конверсия лид → клиент', status: 'calc', value: 2000, unit: 'bp', note: null, formula: 'клиенты / лиды = 120 / 600' },
    { key: 'new_clients', label: 'Новые клиенты', status: 'fact', value: 120, unit: 'count', note: null, formula: null },
    { key: 'avg_check', label: 'Средний чек', status: 'calc', value: 100_000, unit: 'rub', note: null, formula: 'выручка / клиенты = 12,0 млн / 120' },
    { key: 'revenue', label: 'Выручка', status: 'fact', value: 12_000_000, unit: 'rub', note: null, formula: null },
];

function noQtyNote(ops: string[]): string | null {
    return ops.length ? `у операций ${ops.join(', ')} нет количества покупок` : null;
}

function retentionMetrics(revenue: number, opsWithoutQty: string[]): Metric[] {
    return [
        { key: 'clients_start', label: 'Клиенты на начало периода', status: 'to_compute', value: null, unit: 'count', note: null, formula: null },
        { key: 'churn', label: 'Отток', status: 'to_compute', value: null, unit: 'bp', note: null, formula: null },
        { key: 'retention_conversion', label: 'Конверсия в удержание', status: 'to_compute', value: null, unit: 'bp', note: null, formula: null },
        { key: 'avg_check', label: 'Средний доход с клиента', status: 'to_compute', value: null, unit: 'rub', note: noQtyNote(opsWithoutQty), formula: null },
        { key: 'revenue', label: 'Выручка', status: 'fact', value: revenue, unit: 'rub', note: null, formula: null },
    ];
}

function developmentMetrics(revenue: number, units: number | null, opsWithoutQty: string[]): Metric[] {
    const avg = units ? Math.round(revenue / units) : null;
    return [
        { key: 'units', label: 'Покупки', status: units === null ? 'to_compute' : 'fact', value: units, unit: 'count', note: noQtyNote(opsWithoutQty), formula: null },
        {
            key: 'avg_check',
            label: 'Средний чек',
            status: avg === null ? 'to_compute' : 'calc',
            value: avg,
            unit: 'rub',
            note: noQtyNote(opsWithoutQty),
            formula: units ? `выручка / покупки = ${String(revenue / 1_000_000).replace('.', ',')} млн / ${units}` : null,
        },
        { key: 'revenue', label: 'Выручка', status: 'fact', value: revenue, unit: 'rub', note: null, formula: null },
    ];
}

interface DecompositionSpec {
    view: Policy;
    retention: { revenue: number; ops: string[]; opsWithoutQty: string[] };
    development: { revenue: number; ops: string[]; units: number | null; opsWithoutQty: string[] };
    reactivation?: { revenue: number; ops: string[] };
    unallocated: number;
    unallocatedOps: string[];
}

const share = (part: number) => Math.round((part * 10_000) / 18_000_000);

export function decomposition(s: DecompositionSpec): Decomposition {
    const rows: StageRow[] = [
        { stage: 'acquisition', label: 'Привлечение', revenue: 12_000_000, metrics: acquisitionMetrics, operationIds: [], units: 120, avgCheck: 100_000 },
        {
            stage: 'retention',
            label: 'Удержание',
            revenue: s.retention.revenue,
            metrics: retentionMetrics(s.retention.revenue, s.retention.opsWithoutQty),
            operationIds: s.retention.ops,
            units: null,
            avgCheck: null,
        },
        {
            stage: 'development',
            label: 'Развитие',
            revenue: s.development.revenue,
            metrics: developmentMetrics(s.development.revenue, s.development.units, s.development.opsWithoutQty),
            operationIds: s.development.ops,
            units: s.development.units,
            avgCheck: s.development.units ? Math.round(s.development.revenue / s.development.units) : null,
        },
    ];
    const reactivation = s.reactivation ?? { revenue: 0, ops: [] };
    if (s.view === 'methodology') {
        rows.push({
            stage: 'reactivation',
            label: 'Возврат',
            revenue: reactivation.revenue,
            metrics: [{ key: 'revenue', label: 'Выручка', status: 'fact', value: reactivation.revenue, unit: 'rub', note: null, formula: null }],
            operationIds: reactivation.ops,
            units: null,
            avgCheck: null,
        });
    }
    const shareBp: Partial<Record<Stage, number>> = {
        acquisition: share(12_000_000),
        retention: share(s.retention.revenue),
        development: share(s.development.revenue),
    };
    if (reactivation.revenue) shareBp.reactivation = share(reactivation.revenue);
    if (s.unallocated) shareBp.unclear = share(s.unallocated);
    return {
        view: s.view,
        rows,
        unallocated: s.unallocated,
        unallocatedOps: s.unallocatedOps,
        totalRevenue: 18_000_000,
        totalProfit: 4_500_000,
        marginBp: 2500,
        shareBp,
    };
}

// ---------- Сценарий ----------

const dev = (value: number, fact: number) => Math.round(((value - fact) * 10_000) / fact);

interface ScenarioSpec {
    targetProfit: number;
    fixed: number;
    newRevenue: number;
    retentionRevenue: number;
    retentionFact: number;
    developmentRevenue: number;
    developmentFact: number;
    developmentUnits: number;
    developmentUnitsFact: number | null;
    avgDev: number;
    avgDevFact: number;
}

export function scenarioResult(s: ScenarioSpec): ScenarioResult {
    const targetRevenue = (s.targetProfit * 10_000) / 2500;
    const clients = Math.ceil(s.newRevenue / 100_000);
    const leads = Math.ceil(s.newRevenue / 20_000);
    const values: ScenarioValue[] = [
        { key: 'target_profit', label: 'Целевая прибыль', value: s.targetProfit, fact: 4_500_000, deviationBp: dev(s.targetProfit, 4_500_000), unit: 'rub' },
        { key: 'revenue', label: 'Выручка', value: targetRevenue, fact: 18_000_000, deviationBp: dev(targetRevenue, 18_000_000), unit: 'rub' },
        { key: 'new_revenue', label: 'Новые', value: s.newRevenue, fact: 12_000_000, deviationBp: dev(s.newRevenue, 12_000_000), unit: 'rub' },
        { key: 'clients', label: 'Клиенты', value: clients, fact: 120, deviationBp: dev(clients, 120), unit: 'count' },
        { key: 'leads', label: 'Лиды', value: leads, fact: 600, deviationBp: dev(leads, 600), unit: 'count' },
        {
            key: 'retention_revenue',
            label: 'Удержание',
            value: s.retentionRevenue,
            fact: s.retentionFact || null,
            deviationBp: s.retentionFact ? dev(s.retentionRevenue, s.retentionFact) : null,
            unit: 'rub',
        },
        {
            key: 'development_revenue',
            label: 'Развитие',
            value: s.developmentRevenue,
            fact: s.developmentFact,
            deviationBp: dev(s.developmentRevenue, s.developmentFact),
            unit: 'rub',
        },
        {
            key: 'development_units',
            label: 'Покупки развития',
            value: s.developmentUnits,
            fact: s.developmentUnitsFact,
            deviationBp: s.developmentUnitsFact ? dev(s.developmentUnits, s.developmentUnitsFact) : dev(s.developmentRevenue, s.developmentFact),
            unit: 'count',
        },
        { key: 'conversion', label: 'Конверсия лид → клиент', value: 2000, fact: 2000, deviationBp: 0, unit: 'bp' },
        { key: 'avg_new', label: 'Средний чек новых', value: 100_000, fact: 100_000, deviationBp: 0, unit: 'rub' },
        { key: 'avg_dev', label: 'Средний чек развития', value: s.avgDev, fact: s.avgDevFact, deviationBp: dev(s.avgDev, s.avgDevFact), unit: 'rub' },
    ];
    const sources = s.newRevenue + s.retentionRevenue + s.developmentRevenue;
    const shareBp: Partial<Record<Stage, number>> = {
        acquisition: Math.round((s.newRevenue * 10_000) / sources),
        retention: Math.round((s.retentionRevenue * 10_000) / sources),
        development: Math.round((s.developmentRevenue * 10_000) / sources),
    };
    return { targetRevenue, fixed: s.fixed, values, shareBp };
}

// Тексты предупреждений — SPEC §5.5.
export const warningText = {
    W1: 'Цель без опоры на факт. В методологии шаг — от факта: 10→12%, 250→275 тыс.',
    W2: 'Есть ли клиенты, которые уже платят столько? Рост на величину инфляции — не рост',
    W3: 'Ёмкость неизвестна: сколько сотрудников у клиентов и сколько уже оснащено?',
    W4: 'Нет базы на начало периода и конверсии в продление. При годовом цикле рост развития попадёт в удержание только в следующем году',
} as const;
