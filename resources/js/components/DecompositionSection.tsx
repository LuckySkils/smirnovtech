// §5.4 Секция 3 — Декомпозиция выручки.
import type { ReactNode } from 'react';
import { formatValue, money, percent } from '../lib/format';
import { humanizeOpIds, useMode } from '../lib/mode';
import { usePost } from '../lib/usePost';
import type { FlowProps, Metric, MetricStatus, Policy, Stage, StageRow } from '../types';
import { Plaque, Section, Spinner, Tip, stageColor } from './ui';

export const viewLabel: Record<Policy, string> = {
    task: 'По правилу задания',
    methodology: 'По методологии',
};

// SPEC §5.0: в простом режиме — подписи без терминов задания.
const simpleViewLabel: Record<Policy, string> = {
    task: 'Как у вас принято',
    methodology: 'По методологии',
};

export function useViewLabel(): Record<Policy, string> {
    return useMode().isSimple ? simpleViewLabel : viewLabel;
}

const metricStatusLabel: Record<MetricStatus, string> = {
    fact: 'факт',
    calc: 'расчёт',
    to_compute: 'нужно посчитать',
};

// Метрики привлечения делятся на три подэтапа по ключу.
const acquisitionGroup = (key: string) => (key === 'leads' ? 'Привлечение' : key === 'sql_conversion' ? 'Актуализация' : 'Продажа');

type OpName = (id: string) => string;

/** Имя операции: в режиме разработчика — id (op1), в простом — название («Операция 1»). */
function useOpName(props: FlowProps): OpName {
    const { isSimple } = useMode();
    const titles = new Map(props.operations.map((o) => [o.seed.id, o.seed.title]));
    return (id) => (id === 'crm' ? 'CRM' : isSimple ? (titles.get(id) ?? humanizeOpIds(id)) : id);
}

const opsText = (ids: string[], opName: OpName) => ids.map(opName).join(', ');

/** `tableOnly` — только таблица CEO-метрик (простой режим, под «Подробнее»). */
export default function DecompositionSection({ props, tableOnly = false }: { props: FlowProps; tableOnly?: boolean }) {
    const { busy, post } = usePost();
    // Таблица под «Подробнее» простого режима — всегда по правилу задания (SPEC v1.4).
    const view: Policy = tableOnly ? 'task' : props.view;
    const d = props.decomposition[view];
    const insights = props.insights[view];
    const diff = props.policyDiff;
    const stageLabel = (s: Stage) => props.labels.stage[s];
    const { isSimple } = useMode();
    const labels = useViewLabel();
    const opName = useOpName(props);
    const text = (t: string) => (isSimple ? humanizeOpIds(t) : t);

    // Подтверждённые операции с конфликтом baseline: плашка остаётся и в декомпозиции.
    const conflicts = props.operations.filter(
        (o) => o.classification?.baselineConflict && (o.status === 'confirmed' || o.status === 'overridden'),
    );

    const rows = d.rows.filter((r) => r.stage !== 'reactivation' || view === 'methodology');

    const table = (
        <div className="mt-4 overflow-x-auto">
            <table className="w-full min-w-[36rem] border-collapse text-sm">
                <thead>
                    <tr className="border-b border-line-strong text-left text-muted">
                        <th className="py-2 pr-3 font-medium">Этап</th>
                        <th className="py-2 pr-3 font-medium">Метрика (CEO)</th>
                        <th className="py-2 pr-3 font-medium">Статус</th>
                        <th className="py-2 text-right font-medium">Факт</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <StageRows key={row.stage} row={row} opName={opName} />
                    ))}
                    <FullRow label="Не разнесено">
                        {money(d.unallocated, false)}
                        {d.unallocatedOps.length > 0 && <span className="text-muted"> · выручка неподтверждённых операций: {opsText(d.unallocatedOps, opName)}</span>}
                    </FullRow>
                    <FullRow label="Итого" strong>
                        Выручка {money(d.totalRevenue, false)} · Прибыль {money(d.totalProfit, false)} · Рентабельность {percent(d.marginBp)}
                    </FullRow>
                </tbody>
            </table>
        </div>
    );

    if (tableOnly) return table;

    return (
        <Section
            title="3. Декомпозиция выручки"
            aside={<Spinner show={busy} />}
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <fieldset className="flex flex-wrap gap-4">
                    <legend className="sr-only">Вид</legend>
                    <span className="text-muted">Вид:</span>
                    {(['task', 'methodology'] as Policy[]).map((v) => (
                        <label key={v} className="flex cursor-pointer items-center gap-1.5">
                            <input
                                type="radio"
                                name="view"
                                checked={view === v}
                                disabled={busy}
                                onChange={() => post('/view', { view: v })}
                            />
                            {labels[v]}
                        </label>
                    ))}
                </fieldset>
                <div className="text-right">
                    <div>
                        Расхождение видов: <b>{money(diff.amount, false)}</b>
                        <Tip text="Сумма подтверждённых операций, у которых этап по правилу задания и по методологии разный" />
                    </div>
                    {diff.items.length > 0 ? (
                        <ul className="text-sm text-muted">
                            {diff.items.map((i) => (
                                <li key={i.operationId}>
                                    {opName(i.operationId)} — {money(i.amount, false)}: {stageLabel(i.taskStage).toLowerCase()} →{' '}
                                    {stageLabel(i.methodologyStage).toLowerCase()}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm text-muted">появится после подтверждения операций</p>
                    )}
                </div>
            </div>

            {conflicts.length > 0 && (
                <div className="mt-3 space-y-2">
                    {conflicts.map((o) => (
                        <Plaque key={o.seed.id} tone="red">
                            {opName(o.seed.id)}: {o.classification?.baselineConflict}
                        </Plaque>
                    ))}
                </div>
            )}

            {table}

            <StructureBar shareBp={d.shareBp} stageLabel={stageLabel} />

            <div className="mt-5 grid gap-4 md:grid-cols-2">
                <div>
                    <h3 className="mb-1 font-semibold">Выводы</h3>
                    <List items={insights.conclusions.map(text)} empty="Выводов нет" />
                </div>
                <div>
                    <h3 className="mb-1 font-semibold">Что сделать</h3>
                    <List items={insights.actions.map(text)} empty="Пробелов в данных нет" />
                </div>
            </div>
        </Section>
    );
}

function StageRows({ row, opName }: { row: StageRow; opName: OpName }) {
    const { isSimple } = useMode();
    const text = (t: string) => (isSimple ? humanizeOpIds(t) : t);
    const isAcq = row.stage === 'acquisition';
    let prevGroup = '';
    return (
        <>
            {row.metrics.map((m, i) => {
                const group = isAcq ? acquisitionGroup(m.key) : row.label;
                const showLabel = isAcq ? group !== prevGroup : i === 0;
                prevGroup = group;
                return (
                    <tr key={`${row.stage}-${m.key}-${i}`} className={i === 0 ? 'border-t border-line' : ''}>
                        <td className="py-1.5 pr-3 align-top">
                            {showLabel && (
                                <>
                                    <span className="font-medium">{group}</span>
                                    {!isAcq && row.operationIds.length > 0 && <div className="text-xs text-muted">{opsText(row.operationIds, opName)}</div>}
                                </>
                            )}
                        </td>
                        <td className="py-1.5 pr-3 align-top">
                            {m.label}
                            {m.note && <div className="text-xs text-muted">{text(m.note)}</div>}
                        </td>
                        <td className={`py-1.5 pr-3 align-top ${m.status === 'to_compute' ? 'text-warn-fg' : 'text-muted'}`}>
                            {metricStatusLabel[m.status]}
                        </td>
                        <td className="py-1.5 text-right align-top tabular-nums">
                            <MetricValue m={m} text={text} />
                        </td>
                    </tr>
                );
            })}
        </>
    );
}

function MetricValue({ m, text }: { m: Metric; text: (t: string) => string }) {
    return (
        <>
            {formatValue(m.value, m.unit)}
            {m.formula && <Tip text={text(m.formula)} />}
        </>
    );
}

function FullRow({ label, strong, children }: { label: string; strong?: boolean; children: ReactNode }) {
    return (
        <tr className={`border-t ${strong ? 'border-line-strong font-semibold' : 'border-line'}`}>
            <td className="py-1.5 pr-3 font-medium">{label}</td>
            <td className="py-1.5" colSpan={3}>
                {children}
            </td>
        </tr>
    );
}

const barOrder: Stage[] = ['acquisition', 'retention', 'development', 'reactivation', 'unclear'];

function StructureBar({ shareBp, stageLabel }: { shareBp: Partial<Record<Stage, number>>; stageLabel: (s: Stage) => string }) {
    const parts = barOrder.filter((s) => (shareBp[s] ?? 0) > 0).map((s) => ({ stage: s, bp: shareBp[s] ?? 0 }));
    const name = (s: Stage) => (s === 'acquisition' ? 'Новые' : s === 'unclear' ? 'Не разнесено' : stageLabel(s));
    return (
        <div className="mt-4">
            <p className="mb-1 text-sm text-muted">Структура выручки</p>
            <div className="flex h-4 w-full overflow-hidden rounded bg-raised" role="img" aria-label="Структура выручки">
                {parts.map((p) => (
                    <div key={p.stage} className={stageColor[p.stage]} style={{ width: `${p.bp / 100}%` }} title={`${name(p.stage)} ${percent(p.bp)}`} />
                ))}
            </div>
            <div className="mt-1 flex flex-wrap gap-x-4 text-sm">
                {parts.map((p) => (
                    <span key={p.stage} className="flex items-center gap-1">
                        <span className={`inline-block h-2.5 w-2.5 rounded-sm ${stageColor[p.stage]}`} />
                        {name(p.stage)} {percent(p.bp)}
                    </span>
                ))}
            </div>
        </div>
    );
}

function List({ items, empty }: { items: string[]; empty: string }) {
    if (items.length === 0) return <p className="text-sm text-muted">{empty}</p>;
    return (
        <ul className="list-disc space-y-1 pl-5 text-sm">
            {items.map((t, i) => (
                <li key={i}>{t}</li>
            ))}
        </ul>
    );
}
