// SPEC §5.0 v1.7, шаг 3 «Декомпозиция» в простом режиме: только по правилу задания (task). Три строки этапов
// «этап · выручка · доля», полоса структуры и два блока: «Что сделать дальше» и «Что посчитать дальше».
// Таблицы метрик со статусами здесь нет совсем — она только в режиме разработчика.
import { percent } from '../../lib/format';
import { short, simpleStageName, stageActions, toComputeNext } from '../../lib/simple';
import type { FlowProps, Stage } from '../../types';
import { stageColor } from '../ui';
import { StructureBar } from './SimplePointA';

const shown: Stage[] = ['acquisition', 'retention', 'development'];

export default function SimpleDecomposition({ props }: { props: FlowProps }) {
    // Простой режим — всегда вид task (SPEC v1.4), даже пока POST /view task ещё в пути.
    const d = props.decomposition.task;
    const todo = stageActions(props);
    const compute = toComputeNext(props);

    return (
        <div>
            <ul className="divide-y divide-line border-y border-line">
                {shown.map((s) => (
                    <li key={s} className="flex flex-wrap items-baseline gap-x-3 py-2">
                        <span className="flex w-32 items-center gap-1.5 font-medium">
                            <span className={`inline-block h-2.5 w-2.5 rounded-sm ${stageColor[s]}`} />
                            {simpleStageName[s]}
                        </span>
                        <span className="w-20 tabular-nums">{short(d.rows.find((r) => r.stage === s)?.revenue ?? 0)}</span>
                        <span className="w-12 text-muted tabular-nums">{percent(d.shareBp[s] ?? 0)}</span>
                    </li>
                ))}
            </ul>

            <StructureBar shareBp={{ ...d.shareBp, unclear: d.unallocated > 0 ? (d.shareBp.unclear ?? 0) : 0 }} />

            <Block title="Что сделать дальше" items={todo} />
            <Block title="Что посчитать дальше" items={compute} />
        </div>
    );
}

function Block({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) return null;
    return (
        <div className="mt-5">
            <h3 className="mb-1 font-semibold">{title}</h3>
            <ul className="list-disc space-y-1 pl-5 text-sm text-fg-soft">
                {items.map((t) => (
                    <li key={t}>{t}</li>
                ))}
            </ul>
        </div>
    );
}
