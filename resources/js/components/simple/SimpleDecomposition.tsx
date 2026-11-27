// SPEC §5.0 v1.3, шаг 3 «Декомпозиция» в простом режиме: вкладки вида, одна фраза о разнице,
// одна строка на этап, «Что посчитать дальше»; полная таблица — под «Подробнее».
import { count, percent } from '../../lib/format';
import { nextSteps, plural, policyDiffPhrase, short, simpleStageName } from '../../lib/simple';
import { operationsDone } from '../../lib/steps';
import { usePost } from '../../lib/usePost';
import type { FlowProps, Policy, StageRow } from '../../types';
import DecompositionSection from '../DecompositionSection';
import { Spinner, stageColor } from '../ui';

const tabLabel: Record<Policy, string> = {
    task: 'Как считается сейчас',
    methodology: 'Как рекомендует методология',
};

/** Главная метрика этапа или null, если она ещё «нужно посчитать». */
function mainMetric(row: StageRow): string | null {
    if (!row.units || !row.avgCheck) return null;
    if (row.stage === 'acquisition') return `${count(row.units)} ${plural(row.units, ['клиент', 'клиента', 'клиентов'])} × ${short(row.avgCheck)}`;
    if (row.stage === 'development') return `${count(row.units)} ${plural(row.units, ['покупка', 'покупки', 'покупок'])} × ${short(row.avgCheck)}`;
    return `${count(row.units)} × ${short(row.avgCheck)}`;
}

export default function SimpleDecomposition({ props }: { props: FlowProps }) {
    const { busy, post } = usePost();
    const view = props.view;
    const d = props.decomposition[view];
    const rows = d.rows.filter((r) => r.stage !== 'unclear' && (r.stage !== 'reactivation' || r.revenue > 0));
    const todo = nextSteps(props, view);

    return (
        <div>
            <div className="flex flex-wrap items-center gap-3">
                <div role="tablist" aria-label="Способ разнесения" className="inline-flex rounded-md border border-line-strong bg-raised p-0.5 text-sm">
                    {(['task', 'methodology'] as Policy[]).map((v) => (
                        <button
                            key={v}
                            type="button"
                            role="tab"
                            aria-selected={view === v}
                            disabled={busy}
                            onClick={() => view !== v && post('/view', { view: v })}
                            className={`rounded px-3 py-1.5 font-medium ${view === v ? 'bg-accent text-on-accent' : 'text-fg-soft hover:text-fg'}`}
                        >
                            {tabLabel[v]}
                        </button>
                    ))}
                </div>
                <Spinner show={busy} />
            </div>

            <p className="mt-3 text-fg-soft">{policyDiffPhrase(props, operationsDone(props))}</p>

            <ul className="mt-4 divide-y divide-line border-y border-line">
                {rows.map((r) => (
                    <StageLine key={r.stage} stageClass={stageColor[r.stage]} name={simpleStageName[r.stage]} revenue={r.revenue} shareBp={d.shareBp[r.stage] ?? 0} metric={mainMetric(r)} />
                ))}
                {d.unallocated > 0 && (
                    <StageLine stageClass={stageColor.unclear} name="Не разобрано" revenue={d.unallocated} shareBp={d.shareBp.unclear ?? 0} metric={null} />
                )}
            </ul>

            {todo.length > 0 && (
                <div className="mt-5">
                    <h3 className="mb-1 font-semibold">Что посчитать дальше</h3>
                    <ul className="list-disc space-y-1 pl-5 text-sm text-fg-soft">
                        {todo.map((t) => (
                            <li key={t}>{t}</li>
                        ))}
                    </ul>
                </div>
            )}

            <details className="mt-5">
                <summary className="cursor-pointer text-sm text-muted hover:text-fg">Подробнее</summary>
                <div className="mt-3">
                    <DecompositionSection props={props} tableOnly />
                </div>
            </details>
        </div>
    );
}

function StageLine({ stageClass, name, revenue, shareBp, metric }: { stageClass: string; name: string; revenue: number; shareBp: number; metric: string | null }) {
    return (
        <li className="flex flex-wrap items-baseline gap-x-3 py-2">
            <span className="flex w-32 items-center gap-1.5 font-medium">
                <span className={`inline-block h-2.5 w-2.5 rounded-sm ${stageClass}`} />
                {name}
            </span>
            <span className="w-20 tabular-nums">{short(revenue)}</span>
            <span className="w-12 text-muted tabular-nums">{percent(shareBp)}</span>
            {metric && <span className="text-fg-soft">{metric}</span>}
        </li>
    );
}
