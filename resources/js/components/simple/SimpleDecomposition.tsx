// SPEC §5.0 v1.7/v1.8, шаг 3 «Декомпозиция» в простом режиме, в виде simpleModeView из config (v1.8 п. 4).
// Строки этапов «этап · выручка · доля» (Новые / Удержание / Развитие; Возврат — если его выручка > 0),
// полоса структуры и определения этапов (v1.8 п. 3). Блоков «Что сделать / посчитать дальше» нет (v1.8 п. 1),
// таблица метрик со статусами — только в режиме разработчика.
import { percent } from '../../lib/format';
import { methodologyDiffLine, short, simpleShownStages, simpleStageName } from '../../lib/simple';
import type { FlowProps, Stage } from '../../types';
import { stageColor } from '../ui';

export default function SimpleDecomposition({ props }: { props: FlowProps }) {
    // Вид простого режима — из config, даже пока POST /view ещё в пути.
    const d = props.decomposition[props.simpleModeView];
    const shown = simpleShownStages(d);
    // Цифры по правилу задания — одной строкой, что меняет методология. Без расхождения строки нет.
    const diffLine = props.simpleModeView === 'task' ? methodologyDiffLine(props.policyDiff) : null;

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

            <dl className="mt-5 space-y-1.5 text-sm text-fg-soft">
                {shown.map((s) => (
                    <div key={s}>
                        <dt className="inline font-semibold text-fg">{simpleStageName[s]}</dt> — <dd className="inline">{props.stageDefinitions[s]}</dd>
                    </div>
                ))}
            </dl>

            {diffLine && <p className="mt-3 text-sm text-fg-soft">{diffLine}</p>}
        </div>
    );
}

const order: Stage[] = ['acquisition', 'retention', 'development', 'reactivation', 'unclear'];

function StructureBar({ shareBp }: { shareBp: Partial<Record<Stage, number>> }) {
    const parts = order.filter((s) => (shareBp[s] ?? 0) > 0).map((s) => ({ stage: s, bp: shareBp[s] ?? 0 }));
    return (
        <div className="mt-6">
            <p className="mb-1 text-sm text-muted">Из чего состоит выручка</p>
            <div className="flex h-5 w-full overflow-hidden rounded bg-raised" role="img" aria-label="Структура выручки">
                {parts.map((p) => (
                    <div
                        key={p.stage}
                        className={stageColor[p.stage]}
                        style={{ width: `${p.bp / 100}%` }}
                        title={`${simpleStageName[p.stage]} ${percent(p.bp)}`}
                    />
                ))}
            </div>
            <div className="mt-1.5 flex flex-wrap gap-x-4 text-sm">
                {parts.map((p) => (
                    <span key={p.stage} className="flex items-center gap-1">
                        <span className={`inline-block h-2.5 w-2.5 rounded-sm ${stageColor[p.stage]}`} />
                        {simpleStageName[p.stage]} {percent(p.bp)}
                    </span>
                ))}
            </div>
        </div>
    );
}
