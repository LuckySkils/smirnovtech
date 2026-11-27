// SPEC §5.0 v1.3, шаг 1 «Точка А» в простом режиме: три крупные цифры и полоса структуры выручки.
import { percent } from '../../lib/format';
import { short, simpleStageName } from '../../lib/simple';
import type { FlowProps, Stage } from '../../types';
import { stageColor } from '../ui';

export default function SimplePointA({ props }: { props: FlowProps }) {
    const b = props.baseline;
    return (
        <div>
            <dl className="grid grid-cols-3 gap-4">
                <BigNumber label="Выручка" value={short(b.revenue)} />
                <BigNumber label="Прибыль" value={short(b.profit)} />
                <BigNumber label="Рентабельность" value={percent(b.marginBp)} />
            </dl>
            <StructureBar shareBp={props.decomposition[props.view].shareBp} />
        </div>
    );
}

function BigNumber({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-sm text-muted">{label}</dt>
            <dd className="text-3xl font-semibold tabular-nums">{value}</dd>
        </div>
    );
}

const order: Stage[] = ['acquisition', 'retention', 'development', 'reactivation', 'unclear'];

export function StructureBar({ shareBp }: { shareBp: Partial<Record<Stage, number>> }) {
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
