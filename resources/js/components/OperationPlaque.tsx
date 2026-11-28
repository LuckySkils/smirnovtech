// SPEC §5.3a: плашка заполненного слота над чатом. Свёрнута — одна строка; нажатие разворачивает описание и разбор.
import { useState } from 'react';
import { money } from '../lib/format';
import { useMode } from '../lib/mode';
import { mechanic, simpleStageName } from '../lib/simple';
import { usePost } from '../lib/usePost';
import type { FlowProps, Operation } from '../types';
import OperationCard, { statusTone } from './OperationCard';
import { Badge, Button, Plaque, Spinner } from './ui';

type Labels = FlowProps['labels'];

/** «Операция 2» из seed.title / id — без служебного opN. */
function opNumber(op: Operation): string {
    return op.seed.id.replace(/^op/, '');
}

export default function OperationPlaque({ op, props }: { op: Operation; props: FlowProps }) {
    const { labels, view, simpleModeView } = props;
    const errors = props.errors ?? {};
    const { isSimple } = useMode();
    const { busy, post } = usePost();
    const [open, setOpen] = useState(false);

    const c = op.classification;
    const facts = op.overrideFacts ?? c?.facts ?? null;
    // Простой режим — вид simpleModeView из config (SPEC §5.0 v1.8 п. 4), dev — выбранный вид.
    const shownView = isSimple ? simpleModeView : view;
    const stage = c ? (shownView === 'task' ? c.taskStage : c.methodologyStage) : null;
    const done = op.status === 'confirmed' || op.status === 'overridden';

    const clear = () => {
        if (window.confirm(`Удалить описание операции ${opNumber(op)}? Её выручка вернётся в «Не разнесено».`)) {
            post(`/operations/${op.seed.id}/clear`);
        }
    };

    return (
        <article className={`rounded-lg border ${done ? 'border-ok-fg/40' : 'border-line'} bg-surface`}>
            <div className="flex items-center gap-2 px-3 py-2">
                <button
                    type="button"
                    onClick={() => setOpen(!open)}
                    aria-expanded={open}
                    className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 text-left hover:text-fg"
                >
                    <span className="text-muted" aria-hidden>
                        {open ? '▾' : '▸'}
                    </span>
                    <span className="font-semibold">Операция {opNumber(op)}</span>
                    <span>· {money(op.seed.amount, false)}</span>
                    {stage && facts && (
                        <span className="text-fg-soft">
                            · {isSimple ? simpleStageName[stage] : labels.stage[stage]}
                            {isSimple
                                ? mechanic(op, labels) && <> · {mechanic(op, labels)}</>
                                : <> · {labels.purchaseKind[facts.purchaseKind]}</>}
                        </span>
                    )}
                </button>
                <Spinner show={busy} />
                {isSimple ? (
                    done ? (
                        <span className="text-ok-fg" title="Подтверждено" aria-label="Подтверждено">
                            ✓
                        </span>
                    ) : (
                        <Badge tone={statusTone[op.status]}>{op.status === 'proposed' ? 'Ждёт подтверждения' : labels.operationStatus[op.status]}</Badge>
                    )
                ) : (
                    <Badge tone={statusTone[op.status]}>{labels.operationStatus[op.status]}</Badge>
                )}
                <button
                    type="button"
                    onClick={clear}
                    disabled={busy}
                    className="rounded px-1.5 text-muted hover:bg-raised hover:text-fg"
                    aria-label={`Удалить описание операции ${opNumber(op)}`}
                    title="Удалить описание"
                >
                    ×
                </button>
            </div>

            {open && (
                <div className="border-t border-line px-3 pt-1 pb-3">
                    {isSimple ? (
                        <SimpleDetails op={op} labels={labels} view={simpleModeView} busy={busy} post={post} />
                    ) : (
                        <OperationCard op={op} labels={labels} errors={errors} embedded />
                    )}
                </div>
            )}
        </article>
    );
}

/** Простой режим: текст описания, фраза кода про этап + что купили (SPEC v1.6 п. 3) и [Подтвердить]. Пояснение модели — только в dev. */
function SimpleDetails({ op, labels, view, busy, post }: { op: Operation; labels: Labels; view: FlowProps['simpleModeView']; busy: boolean; post: (url: string) => void }) {
    const c = op.classification;
    const what = mechanic(op, labels);
    const reason = c ? (view === 'task' ? (c.taskReason ?? simpleStageName[c.taskStage]) : (c.methodologyReason ?? simpleStageName[c.methodologyStage])) : null;
    const why = reason ? `${reason}${what ? ` · ${what}` : ''}` : null;
    const base = `/operations/${op.seed.id}`;

    return (
        <div className="space-y-2 text-sm">
            <blockquote className="mt-2 border-l-2 border-line-strong pl-3 text-fg-soft">«{op.userText}»</blockquote>
            {op.status === 'error' ? (
                <>
                    <Plaque tone="red">Не получилось разобрать. Попробуйте ещё раз или опишите операцию другими словами.</Plaque>
                    <Button variant="primary" disabled={busy} onClick={() => post(`${base}/classify`)}>
                        Попробовать ещё раз
                    </Button>
                </>
            ) : (
                <>
                    {why && <p>{why}</p>}
                    {op.status === 'needs_clarification' && <p className="text-muted">Ответьте на вопрос в чате ниже.</p>}
                    {op.status === 'proposed' && (
                        <Button variant="primary" disabled={busy} onClick={() => post(`${base}/confirm`)}>
                            Подтвердить
                        </Button>
                    )}
                </>
            )}
        </div>
    );
}
