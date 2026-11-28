// SPEC §5.0 v1.8 п. 2, шаг 1 «Точка А» в простом режиме: только три крупные цифры — выручка, прибыль, рентабельность.
// Полоса структуры и строки этапов — только в шаге «Декомпозиция».
import { percent } from '../../lib/format';
import { short } from '../../lib/simple';
import type { FlowProps } from '../../types';

export default function SimplePointA({ props }: { props: FlowProps }) {
    const b = props.baseline;
    return (
        <dl className="grid grid-cols-3 gap-4">
            <BigNumber label="Выручка" value={short(b.revenue)} />
            <BigNumber label="Прибыль" value={short(b.profit)} />
            <BigNumber label="Рентабельность" value={percent(b.marginBp)} />
        </dl>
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
