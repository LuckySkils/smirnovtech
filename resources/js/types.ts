// Контракт props страницы Flow (docs/CONTRACTS.md §6). Зеркало toArray() в app/Domain/Decomposition.
// Деньги — целые рубли; доли, конверсии, отклонения — bp (1% = 100).

export type ClientStatus = 'new' | 'existing_active' | 'existing_lapsed' | 'unknown';
export type PurchaseKind =
    | 'first_purchase'
    | 'service_renewal'
    | 'planned_replacement'
    | 'extra_core_product'
    | 'extra_comfort'
    | 'other'
    | 'unknown';
export type Stage = 'acquisition' | 'retention' | 'development' | 'reactivation' | 'unclear';
export type Policy = 'task' | 'methodology';
export type Confidence = 'high' | 'medium' | 'low';
export type ScopeViolation = 'amount_change' | 'new_operation' | 'off_topic';
export type QuestionAbout = 'client_status' | 'purchase_kind';
export type OperationStatus = 'new' | 'needs_clarification' | 'proposed' | 'confirmed' | 'overridden' | 'error';
export type MetricStatus = 'fact' | 'calc' | 'to_compute';
export type WarningCode = 'W1' | 'W2' | 'W3' | 'W4' | 'W5';
export type Unit = 'rub' | 'count' | 'bp';

export interface Baseline {
    company: string;
    revenue: number;
    profit: number;
    leads: number;
    newClients: number;
    firstPurchaseRevenue: number;
    crmDevCount: number;
    crmDevRevenue: number;
    targetProfit: number;
    marginBp: number;
    conversionBp: number;
    avgNew: number;
    crmDevAvg: number;
    targetRevenue: number;
    unallocatedRevenue: number;
}

export interface OperationSeed {
    id: string;
    title: string;
    amount: number;
    quantity: number | null;
    crmMarkedDevelopment: boolean;
    isFirstPurchase: boolean;
    originalText: string;
}

export interface Facts {
    clientStatus: ClientStatus;
    purchaseKind: PurchaseKind;
    consumptionUnit: string | null;
}

export interface Question {
    about: QuestionAbout;
    text: string;
    options: string[];
}

export interface HistoryEntry {
    kind: 'description' | 'answer';
    text: string;
    about: QuestionAbout | null;
    at: string | null;
}

export interface Classification {
    facts: Facts;
    confidence: Confidence;
    rationale: string;
    ruleIds: string[];
    questions: Question[];
    scopeViolation: ScopeViolation | null;
    taskStage: Stage;
    methodologyStage: Stage;
    policyDiff: boolean;
    baselineConflict: string | null;
    /** SPEC v1.4: что купили, человеческим языком; null — не прошла проверку, ручной выбор или старая сессия. */
    summary: string | null;
    /** SPEC v1.6: фраза про этап по правилу задания — собирает код по stage-reasons.json; null — сессия до v1.6. */
    taskReason: string | null;
    /** SPEC v1.6: то же по методологии. */
    methodologyReason: string | null;
}

export interface Operation {
    seed: OperationSeed;
    status: OperationStatus;
    history: HistoryEntry[];
    classification: Classification | null;
    overrideFacts: Facts | null;
    overrideComment: string | null;
    scopeMessage: string | null;
    error: string | null;
    trace: { prompt: string; response: string; attempts: number } | null;
    /** Описание, введённое в чате (SPEC §5.3a); null — слот свободен. */
    userText: string | null;
}

/** Вопрос в ленте чата: уточнение модели (about) или выбор слота (candidates + sourceText). */
export interface ChatQuestion {
    about: QuestionAbout | null;
    text: string;
    options: string[];
    /** id слотов-кандидатов, параллельно options; null — вопрос модели. */
    candidates: string[] | null;
    /** Сообщение пользователя, для которого выбирается слот. */
    sourceText: string | null;
}

export interface ChatMessage {
    id: string;
    role: 'user' | 'system';
    kind: 'text' | 'info' | 'warning' | 'question' | 'analysis';
    text: string;
    operationId: string | null;
    question: ChatQuestion | null;
    /** SPEC v1.6: текст разбора для простого режима (фраза кода про этап + summary, без «Почему»); null — как text. */
    simpleText?: string | null;
    at: string;
}

export interface Metric {
    key: string;
    label: string;
    status: MetricStatus;
    value: number | null;
    unit: Unit;
    note: string | null;
    formula: string | null;
}

export interface StageRow {
    stage: Stage;
    label: string;
    revenue: number;
    metrics: Metric[];
    operationIds: string[];
    units: number | null;
    avgCheck: number | null;
}

export interface Decomposition {
    view: Policy;
    rows: StageRow[];
    unallocated: number;
    unallocatedOps: string[];
    totalRevenue: number;
    totalProfit: number;
    marginBp: number;
    shareBp: Partial<Record<Stage, number>>;
}

export interface PolicyDiff {
    amount: number;
    items: { operationId: string; amount: number; taskStage: Stage; methodologyStage: Stage }[];
}

export interface Insights {
    conclusions: string[];
    actions: string[];
}

export interface ScenarioInput {
    targetProfit: number;
    sharesBp: [number, number, number] | null; // [новые, удержание, развитие]
    conversionBp: number;
    avgNew: number;
    avgDev: number;
}

export type ScenarioValueKey =
    | 'target_profit'
    | 'revenue'
    | 'new_revenue'
    | 'clients'
    | 'leads'
    | 'retention_revenue'
    | 'development_revenue'
    | 'development_units'
    | 'conversion'
    | 'avg_new'
    | 'avg_dev';

export interface ScenarioValue {
    key: ScenarioValueKey;
    label: string;
    value: number;
    fact: number | null;
    deviationBp: number | null;
    unit: Unit;
}

export interface ScenarioResult {
    targetRevenue: number;
    fixed: number;
    values: ScenarioValue[];
    shareBp: Partial<Record<Stage, number>>;
}

export interface Warning {
    code: WarningCode;
    text: string;
    valueKeys: ScenarioValueKey[];
}

export interface Rule {
    id: string;
    text: string;
}

/** Этапы, у которых есть определение (всё, кроме «не разобрано»). */
export type DefinedStage = Exclude<Stage, 'unclear'>;
export type StageDefinitions = Record<DefinedStage, string>;

export interface FlowProps {
    baseline: Baseline;
    rulebook: Rule[];
    labels: {
        clientStatus: Record<ClientStatus, string>;
        purchaseKind: Record<PurchaseKind, string>;
        stage: Record<Stage, string>;
        operationStatus: Record<OperationStatus, string>;
    };
    operations: Operation[];
    /** Лента чата операций (SPEC §5.3a). */
    chat: ChatMessage[];
    /** id слотов без описания из чата. */
    slotsFree: string[];
    view: Policy;
    /** SPEC v1.8 п. 4: вид простого режима из config (decomposition.simple_mode_view). */
    simpleModeView: Policy;
    /** SPEC v1.8 п. 3: определения этапов по методологии (resources/methodology/stage-definitions.json). */
    stageDefinitions: StageDefinitions;
    decomposition: Record<Policy, Decomposition>;
    insights: Record<Policy, Insights>;
    policyDiff: PolicyDiff;
    scenario: {
        base: Policy;
        input: ScenarioInput;
        result: ScenarioResult;
        warnings: Warning[];
        /** SPEC v1.5: порог W1 (bp) из config — значки ⚠ в списке «Что нужно для цели». */
        w1ThresholdBp: number;
    };
    errors?: Record<string, string>;
}
