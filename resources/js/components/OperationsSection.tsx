// §5.3 / §5.3a Секция 2 — Операции: плашки заполненных слотов над чатом и окно чата.
import { count, money } from '../lib/format';
import { useMode } from '../lib/mode';
import { short } from '../lib/simple';
import type { FlowProps } from '../types';
import OperationChat from './OperationChat';
import OperationPlaque from './OperationPlaque';
import { Badge, Section } from './ui';

/** [«2 млн», «1 млн», «1 млн»] → «2 млн, 1 млн и 1 млн». */
function joinRu(items: string[]): string {
    return items.length < 2 ? items.join('') : `${items.slice(0, -1).join(', ')} и ${items[items.length - 1]}`;
}

export default function OperationsSection({ props }: { props: FlowProps }) {
    const { isSimple } = useMode();
    const occupied = props.operations.filter((o) => o.userText !== null);
    const free = props.operations.filter((o) => o.userText === null);

    const body = (
        <div className="space-y-3">
            {occupied.length > 0 && (
                <div className="space-y-2">
                    {occupied.map((op) => (
                        <OperationPlaque key={op.seed.id} op={op} props={props} />
                    ))}
                </div>
            )}
            {free.length > 0 && (
                <p className="text-sm text-muted">
                    Осталось описать: {free.length === 1 ? 'операцию' : 'операции'} на {joinRu(free.map((o) => short(o.seed.amount)))}
                </p>
            )}
            <OperationChat props={props} />
        </div>
    );

    // Простой режим: заголовок даёт шаг (Step), без пояснений про модель, без карточки CRM и правил.
    if (isSimple) return body;

    const { baseline: b, rulebook } = props;
    return (
        <Section title="2. Разбор операций">
            <p className="mb-3 text-sm text-muted">
                Опишите операции в чате. Сумму из текста берёт код, слот выбирается по сумме (при одинаковых суммах — LLM по смыслу). AI
                извлекает факты (кто клиент, какая механика покупки), этап определяют правила в коде. Суммы и количество зафиксированы.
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
                {body}
            </div>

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
        </Section>
    );
}
