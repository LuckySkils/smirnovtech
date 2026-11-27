// §5.3 Секция 2 — Разбор операций.
import { count, money } from '../lib/format';
import { useMode } from '../lib/mode';
import type { FlowProps } from '../types';
import OperationCard from './OperationCard';
import { Badge, Section } from './ui';

export default function OperationsSection({ props }: { props: FlowProps }) {
    const { baseline: b, operations, labels, rulebook } = props;
    const errors = props.errors ?? {};
    const { isSimple } = useMode();

    return (
        <Section title="2. Разбор операций">
            <p className="mb-3 text-sm text-muted">
                AI извлекает из описания факты (кто клиент, какая механика покупки), этап определяют правила в коде. Суммы и количество
                зафиксированы.
            </p>
            <div className="space-y-4">
                <article className="rounded-lg border border-dashed border-line-strong bg-raised p-4">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 className="font-semibold">
                            Развитие из CRM · {count(b.crmDevCount)} × {money(b.crmDevAvg)} = {money(b.crmDevRevenue)}
                        </h3>
                        <Badge>отмечено менеджерами</Badge>
                    </div>
                    <p className="mt-1 text-sm text-muted">Не редактируется: в обоих видах это развитие.</p>
                </article>

                {operations.map((op) => (
                    <OperationCard key={op.seed.id} op={op} labels={labels} errors={errors} />
                ))}
            </div>

            {!isSimple && (
                <details className="mt-4 text-sm">
                    <summary className="cursor-pointer text-muted">Правила разнесения (R1–R{rulebook.length})</summary>
                    <ul className="mt-2 space-y-1">
                        {rulebook.map((r) => (
                            <li key={r.id}>
                                <b>{r.id}</b> — {r.text}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </Section>
    );
}
