// Моки FlowProps для разработки интерфейса без бэкенда (T5).
// a — ничего не разобрано; b — вид task, op1/op2 подтверждены, op3 ждёт уточнения;
// c — вид methodology: расхождение видов, конфликт с baseline, сценарий с предупреждениями;
// d — ошибки: разбор упал, конфликт с baseline у предложения, ошибка валидации сценария.
import stageDefinitions from '../../methodology/stage-definitions.json';
import type { ChatMessage, Classification, FlowProps, Insights, Operation, StageDefinitions } from '../types';
import {
    baseline,
    decomposition,
    labels,
    newOperation,
    op1Classification,
    op2Classification,
    rulebook,
    scenarioResult,
    seeds,
    trace,
    warningText,
} from './shared';

const common = {
    baseline,
    rulebook,
    labels,
    chat: [] as ChatMessage[],
    slotsFree: [] as string[],
    simpleModeView: 'task' as const,
    stageDefinitions: stageDefinitions satisfies StageDefinitions,
};

const NEW_SHARE = '67% выручки дают новые продажи: при падении притока выручка упадёт так же (низкая устойчивость)';
const NO_RETENTION_METRICS = 'Не хватает данных, чтобы оценить удержание: клиенты на начало периода, отток, конверсия в удержание';

const conflictText =
    'В исходных данных эта операция не входит в первые покупки: первые покупки (12,0 млн) учтены отдельно. Значит, это повторная покупка существующего клиента, а не новый клиент.';

const nothingConfirmed = (view: 'task' | 'methodology') =>
    decomposition({
        view,
        retention: { revenue: 0, ops: [], opsWithoutQty: [] },
        development: { revenue: 2_000_000, ops: ['crm'], units: 40, opsWithoutQty: [] },
        unallocated: 4_000_000,
        unallocatedOps: ['op1', 'op2', 'op3'],
    });

const insightsNothing: Insights = {
    conclusions: [NEW_SHARE, NO_RETENTION_METRICS],
    actions: ['Уточнить механику операций op1, op2, op3', 'Фиксировать число сотрудников клиента при квалификации — это ёмкость для развития'],
};

// Сценарий при неразобранных операциях: 4 млн «не разнесено» постоянны, 20 млн делятся 12:0:2.
const scenarioNothing = scenarioResult({
    targetProfit: 6_000_000,
    fixed: 4_000_000,
    newRevenue: 17_142_857,
    retentionRevenue: 0,
    retentionFact: 0,
    developmentRevenue: 2_857_143,
    developmentFact: 2_000_000,
    developmentUnits: 58,
    developmentUnitsFact: 40,
    avgDev: 50_000,
    avgDevFact: 50_000,
});

const warningsNothing: FlowProps['scenario']['warnings'] = [
    { code: 'W1', text: warningText.W1, valueKeys: ['new_revenue', 'clients', 'leads', 'development_revenue', 'development_units'] },
    { code: 'W3', text: warningText.W3, valueKeys: ['development_revenue'] },
];

// ---------- a ----------

const a: FlowProps = {
    ...common,
    operations: [0, 1, 2].map(newOperation),
    view: 'task',
    decomposition: { task: nothingConfirmed('task'), methodology: nothingConfirmed('methodology') },
    insights: { task: insightsNothing, methodology: insightsNothing },
    policyDiff: { amount: 0, items: [] },
    scenario: {
        base: 'task',
        w1ThresholdBp: 2500,
        input: { targetProfit: 6_000_000, sharesBp: null, conversionBp: 2000, avgNew: 100_000, avgDev: 50_000 },
        result: scenarioNothing,
        warnings: warningsNothing,
    },
    errors: {},
};

// ---------- b ----------

const op1Confirmed: Operation = {
    ...newOperation(0),
    status: 'confirmed',
    classification: op1Classification,
    trace: trace('op1', { client_status: 'existing_active', purchase_kind: 'service_renewal', rule_ids: ['R2', 'R9'] }),
};

const op2Confirmed: Operation = {
    ...newOperation(1),
    status: 'confirmed',
    classification: op2Classification,
    trace: trace('op2', { client_status: 'existing_active', purchase_kind: 'extra_core_product', rule_ids: ['R4', 'R5'] }),
};

const op3Question: Classification = {
    facts: { clientStatus: 'existing_active', purchaseKind: 'unknown', consumptionUnit: null },
    confidence: 'low',
    rationale: 'Из описания неясно, зачем клиенты купили оборудование снова: заменили старое или докупили новое.',
    ruleIds: ['R2', 'R4', 'R6'],
    questions: [
        {
            about: 'purchase_kind',
            text: 'Эти клиенты заменили старое оборудование или купили дополнительное?',
            options: ['Заменили изношенное', 'Купили дополнительное', 'Давно у нас не покупали'],
        },
    ],
    scopeViolation: null,
    taskStage: 'retention',
    methodologyStage: 'unclear',
    policyDiff: true,
    baselineConflict: null,
    summary: null,
    taskReason: null,
    methodologyReason: null,
};

// Для демо карточек: декомпозиция task взята из фикстуры «task, все подтверждены» (12/4/2/0/0),
// хотя op3 в этом моке ещё ждёт уточнения. Вид methodology — фикстура «op3 = unclear».
const b: FlowProps = {
    ...common,
    operations: [
        op1Confirmed,
        op2Confirmed,
        {
            ...newOperation(2),
            status: 'needs_clarification',
            classification: op3Question,
            trace: trace('op3', { client_status: 'existing_active', purchase_kind: 'unknown', confidence: 'low' }),
        },
    ],
    view: 'task',
    decomposition: {
        task: decomposition({
            view: 'task',
            retention: { revenue: 4_000_000, ops: ['op1', 'op2', 'op3'], opsWithoutQty: ['op1', 'op3'] },
            development: { revenue: 2_000_000, ops: ['crm'], units: 40, opsWithoutQty: [] },
            unallocated: 0,
            unallocatedOps: [],
        }),
        methodology: decomposition({
            view: 'methodology',
            retention: { revenue: 2_000_000, ops: ['op1'], opsWithoutQty: ['op1'] },
            development: { revenue: 3_000_000, ops: ['crm', 'op2'], units: 60, opsWithoutQty: [] },
            unallocated: 1_000_000,
            unallocatedOps: ['op3'],
        }),
    },
    insights: {
        task: {
            conclusions: [NEW_SHARE, 'По методологии в развитии ещё 1,0 млн — сейчас они записаны в удержание', NO_RETENTION_METRICS],
            actions: [
                'Посчитать число продлений и базу клиентов на начало периода',
                'Заводить такие покупки в воронку развития в CRM',
                'Фиксировать число сотрудников клиента при квалификации — это ёмкость для развития',
                'Уточнить механику операции op3',
            ],
        },
        methodology: {
            conclusions: [NEW_SHARE, NO_RETENTION_METRICS],
            actions: [
                'Посчитать число продлений и базу клиентов на начало периода',
                'Заводить такие покупки в воронку развития в CRM',
                'Уточнить механику операции op3',
            ],
        },
    },
    policyDiff: {
        amount: 1_000_000,
        items: [{ operationId: 'op2', amount: 1_000_000, taskStage: 'retention', methodologyStage: 'development' }],
    },
    // Сценарий S1 (SPEC §8.1).
    scenario: {
        base: 'task',
        w1ThresholdBp: 2500,
        input: { targetProfit: 6_000_000, sharesBp: null, conversionBp: 2000, avgNew: 100_000, avgDev: 50_000 },
        result: scenarioResult({
            targetProfit: 6_000_000,
            fixed: 0,
            newRevenue: 16_000_000,
            retentionRevenue: 5_333_333,
            retentionFact: 4_000_000,
            developmentRevenue: 2_666_667,
            developmentFact: 2_000_000,
            developmentUnits: 54,
            developmentUnitsFact: 40,
            avgDev: 50_000,
            avgDevFact: 50_000,
        }),
        warnings: [
            { code: 'W1', text: warningText.W1, valueKeys: ['clients', 'leads', 'retention_revenue', 'development_revenue', 'development_units'] },
            { code: 'W3', text: warningText.W3, valueKeys: ['development_revenue'] },
            { code: 'W4', text: warningText.W4, valueKeys: ['retention_revenue'] },
        ],
    },
    errors: {},
};

// ---------- c ----------

const c: FlowProps = {
    ...common,
    operations: [
        op1Confirmed,
        {
            ...op2Confirmed,
            history: [{ kind: 'description', text: 'На самом деле там было 3 млн, и ещё продали новому клиенту на 500 тыс.', about: null, at: '2026-11-27T10:15:00+03:00' }],
            scopeMessage: 'Суммы за период зафиксированы, уточняем только, что это были за покупки',
        },
        {
            ...newOperation(2),
            status: 'overridden',
            history: [{ kind: 'description', text: 'Это новые клиенты, они впервые у нас купили.', about: null, at: '2026-11-27T10:20:00+03:00' }],
            classification: {
                facts: { clientStatus: 'new', purchaseKind: 'first_purchase', consumptionUnit: null },
                confidence: 'medium',
                rationale: 'По описанию клиенты купили впервые — это первая покупка.',
                ruleIds: ['R1'],
                questions: [],
                scopeViolation: null,
                // Этапы пересчитаны по ручным фактам (плановая замена).
                taskStage: 'retention',
                methodologyStage: 'retention',
                policyDiff: false,
                baselineConflict: conflictText,
                summary: null,
                taskReason: null,
                methodologyReason: null,
            },
            overrideFacts: { clientStatus: 'existing_active', purchaseKind: 'planned_replacement', consumptionUnit: null },
            overrideComment: 'Уточнил у менеджеров: клиенты заменили изношенное оборудование по графику.',
            trace: trace('op3', { client_status: 'new', purchase_kind: 'first_purchase', rule_ids: ['R1'] }),
        },
    ],
    view: 'methodology',
    decomposition: {
        task: decomposition({
            view: 'task',
            retention: { revenue: 4_000_000, ops: ['op1', 'op2', 'op3'], opsWithoutQty: ['op1', 'op3'] },
            development: { revenue: 2_000_000, ops: ['crm'], units: 40, opsWithoutQty: [] },
            unallocated: 0,
            unallocatedOps: [],
        }),
        // Фикстура «methodology, op3 = замена»: 12 / 3 / 3 / 0 / 0.
        methodology: decomposition({
            view: 'methodology',
            retention: { revenue: 3_000_000, ops: ['op1', 'op3'], opsWithoutQty: ['op1', 'op3'] },
            development: { revenue: 3_000_000, ops: ['crm', 'op2'], units: 60, opsWithoutQty: [] },
            unallocated: 0,
            unallocatedOps: [],
        }),
    },
    insights: {
        task: b.insights.task,
        methodology: {
            conclusions: [NEW_SHARE, 'По методологии в развитии ещё 1,0 млн — сейчас они записаны в удержание', NO_RETENTION_METRICS],
            actions: [
                'Посчитать число продлений и базу клиентов на начало периода',
                'Заводить такие покупки в воронку развития в CRM',
                'Фиксировать число сотрудников клиента при квалификации — это ёмкость для развития',
            ],
        },
    },
    policyDiff: b.policyDiff,
    // База — вид methodology: веса 12:3:3, развитие 60 покупок по 50 тыс.
    scenario: {
        base: 'methodology',
        w1ThresholdBp: 2500,
        input: { targetProfit: 6_000_000, sharesBp: null, conversionBp: 2000, avgNew: 100_000, avgDev: 50_000 },
        result: scenarioResult({
            targetProfit: 6_000_000,
            fixed: 0,
            newRevenue: 16_000_000,
            retentionRevenue: 4_000_000,
            retentionFact: 3_000_000,
            developmentRevenue: 4_000_000,
            developmentFact: 3_000_000,
            developmentUnits: 80,
            developmentUnitsFact: 60,
            avgDev: 50_000,
            avgDevFact: 50_000,
        }),
        warnings: [
            { code: 'W1', text: warningText.W1, valueKeys: ['clients', 'leads', 'retention_revenue', 'development_revenue', 'development_units'] },
            { code: 'W3', text: warningText.W3, valueKeys: ['development_revenue'] },
            { code: 'W4', text: warningText.W4, valueKeys: ['retention_revenue'] },
        ],
    },
    errors: {},
};

// ---------- d ----------

const d: FlowProps = {
    ...a,
    operations: [
        {
            ...newOperation(0),
            status: 'error',
            history: [{ kind: 'description', text: seeds[0].originalText, about: null, at: null }],
            error: 'Модель дважды ответила не по схеме. Выберите факты вручную.',
            trace: { prompt: 'system: …', response: '{"client_status": "постоянный"}', attempts: 2 },
        },
        { ...newOperation(1), status: 'proposed', classification: op2Classification, trace: op2Confirmed.trace },
        {
            ...newOperation(2),
            status: 'proposed',
            classification: {
                facts: { clientStatus: 'new', purchaseKind: 'first_purchase', consumptionUnit: null },
                confidence: 'medium',
                rationale: 'Клиенты названы старыми, но описание похоже на первую покупку.',
                ruleIds: ['R1'],
                questions: [],
                scopeViolation: null,
                taskStage: 'retention',
                methodologyStage: 'unclear',
                policyDiff: true,
                baselineConflict: conflictText,
                summary: null,
                taskReason: null,
                methodologyReason: null,
            },
            trace: trace('op3', { client_status: 'new', purchase_kind: 'first_purchase', rule_ids: ['R1'] }),
        },
    ],
    scenario: {
        ...a.scenario,
        input: { ...a.scenario.input, sharesBp: [6000, 2500, 2000] },
    },
    errors: { shares: 'Сумма пропорций должна быть 100%, сейчас 105%' },
};

// SPEC §5.3a: разобранные операции считаются описанными в чате (userText), неразобранные — свободными слотами.
function withChat(p: FlowProps, chat: ChatMessage[] = []): FlowProps {
    const operations = p.operations.map((o) => (o.status === 'new' ? o : { ...o, userText: o.userText ?? o.seed.originalText }));
    return { ...p, operations, chat, slotsFree: operations.filter((o) => o.userText === null).map((o) => o.seed.id) };
}

const msg = (id: string, role: ChatMessage['role'], kind: ChatMessage['kind'], text: string, extra: Partial<ChatMessage> = {}): ChatMessage => ({
    id,
    role,
    kind,
    text,
    operationId: null,
    question: null,
    at: '2026-11-27T10:00:00+03:00',
    ...extra,
});

const chatB: ChatMessage[] = [
    msg('m1', 'user', 'text', 'Клиенты продлевают годовое обслуживание, за год 2 млн'),
    msg('m2', 'system', 'analysis', 'Операция 1 · 2 млн: Удержание — продление обслуживания. Почему: клиенты продлевают сервисный год по графику.', { operationId: 'op1' }),
    msg('m3', 'user', 'text', 'продали на 3 млн'),
    msg('m4', 'system', 'warning', 'Сумма 3 млн не совпадает ни с одной свободной операцией из задания (1 млн, 1 млн). В прототипе суммы за период зафиксированы — уточните, пожалуйста, описание.'),
    msg('m5', 'user', 'text', 'старые клиенты повторно купили на 1 млн'),
    msg('m6', 'system', 'analysis', 'Операция 3 · 1 млн: Неясно — неизвестно. Почему: не ясно, заменили клиенты оборудование или купили дополнительное.', { operationId: 'op3' }),
    msg('m7', 'system', 'question', 'Эти клиенты заменили старое оборудование или купили дополнительное?', {
        operationId: 'op3',
        question: { about: 'purchase_kind', text: 'Эти клиенты заменили старое оборудование или купили дополнительное?', options: ['Заменили изношенное', 'Купили дополнительное', 'Давно у нас не покупали'], candidates: null, sourceText: null },
    }),
];

export const mocks: Record<string, FlowProps> = { a: withChat(a), b: withChat(b, chatB), c: withChat(c), d: withChat(d) };
