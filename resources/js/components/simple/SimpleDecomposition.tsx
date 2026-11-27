// SPEC §5.0 v1.4, шаг 3 «Декомпозиция» в простом режиме: только по правилу задания (task), без вкладок вида
// и фразы о разнице; одна строка на этап, «Что сделать дальше»; полная таблица — под «Подробнее».
import { count, percent } from '../../lib/format';
import { nextSteps, plural, retentionMetric, short, simpleStageName } from '../../lib/simple';
import type { FlowProps, StageRow } from '../../types';
import DecompositionSection from '../DecompositionSection';
import { stageColor } from '../ui';

/**
 * Главная метрика этапа или null, если она ещё «нужно посчитать».
 * SPEC v1.5: у удержания без количества — «2 операции · число продлений нужно посчитать» (opIds — операции из задания).
 */
function mainMetric(row: StageRow, opIds: Set<string>): string | null {
    if (row.stage === 'retention' && (!row.units || !row.avgCheck)) return retentionMetric(row.operationIds.filter((id) => opIds.has(id)).length);
    if (!row.units || !row.avgCheck) return null;
    if (row.stage === 'acquisition') return `${count(row.units)} ${plural(row.units, ['клиент', 'клиента', 'клиентов'])} × ${short(row.avgCheck)}`;
    if (row.stage === 'development') return `${count(row.units)} ${plural(row.units, ['покупка', 'покупки', 'покупок'])} × ${short(row.avgCheck)}`;
    return `${count(row.units)} × ${short(row.avgCheck)}`;
}

export default function SimpleDecomposition({ props }: { props: FlowProps }) {
    // Простой режим — всегда вид task (SPEC v1.4), даже пока POST /view task ещё в пути.
    const d = props.decomposition.task;
    const rows = d.rows.filter((r) => r.stage !== 'unclear' && (r.stage !== 'reactivation' || r.revenue > 0));
    const todo = nextSteps(props);
    const opIds = new Set(props.operations.map((o) => o.seed.id));

    return (
        <div>
            <ul className="divide-y divide-line border-y border-line">
                {rows.map((r) => (
                    <StageLine key={r.stage} stageClass={stageColor[r.stage]} name={simpleStageName[r.stage]} revenue={r.revenue} shareBp={d.shareBp[r.stage] ?? 0} metric={mainMetric(r, opIds)} />
                ))}
                {d.unallocated > 0 && (
                    <StageLine stageClass={stageColor.unclear} name="Не разобрано" revenue={d.unallocated} shareBp={d.shareBp.unclear ?? 0} metric={null} />
                )}
            </ul>

            {todo.length > 0 && (
                <div className="mt-5">
                    <h3 className="mb-1 font-semibold">Что сделать дальше</h3>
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
