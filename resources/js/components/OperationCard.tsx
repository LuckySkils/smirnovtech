// §5.3 Карточка операции со всеми состояниями.
import { useState } from 'react';
import { count, money } from '../lib/format';
import { useMode } from '../lib/mode';
import { usePost } from '../lib/usePost';
import type { ClientStatus, Facts, FlowProps, Operation, OperationStatus, PurchaseKind, Question } from '../types';
import { useViewLabel } from './DecompositionSection';
import { Badge, Button, FieldError, Plaque, Spinner } from './ui';

type Labels = FlowProps['labels'];

export const statusTone: Record<OperationStatus, 'gray' | 'yellow' | 'blue' | 'green' | 'red'> = {
    new: 'gray',
    needs_clarification: 'yellow',
    proposed: 'blue',
    confirmed: 'green',
    overridden: 'green',
    error: 'red',
};

interface Props {
    op: Operation;
    labels: Labels;
    errors: Record<string, string>;
    /** Внутри развёрнутой плашки (SPEC §5.3a): без своей шапки и рамки. */
    embedded?: boolean;
}

export default function OperationCard({ op, labels, errors, embedded = false }: Props) {
    const { busy, post } = usePost();
    const { isSimple } = useMode();
    const viewLabel = useViewLabel();
    const [describing, setDescribing] = useState(false);
    const [manual, setManual] = useState(false);

    const { seed, status, classification: c } = op;
    const base = `/operations/${seed.id}`;
    const facts: Facts | null = op.overrideFacts ?? c?.facts ?? null;
    const isError = status === 'error';
    const showResult = c && (status === 'proposed' || status === 'confirmed' || status === 'overridden' || status === 'needs_clarification');
    const canManual = !isSimple && (status !== 'new' || isError);
    // Номера правил (R1–R9) — только в режиме разработчика.
    const ruleIds = !isSimple && c ? c.ruleIds : [];

    return (
        <article className={embedded ? '' : 'rounded-lg border border-line p-4'}>
            {!embedded && (
            <header className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="font-semibold">
                    {seed.title} · {money(seed.amount)} ·{' '}
                    <span className="font-normal text-muted">кол-во: {seed.quantity === null ? 'неизвестно' : count(seed.quantity)}</span>
                </h3>
                <div className="flex items-center gap-2">
                    <Spinner show={busy} />
                    <Badge tone={statusTone[status]}>{labels.operationStatus[status]}</Badge>
                </div>
            </header>
            )}

            {/* Описание из чата заменяет текст задания (SPEC §5.3a). */}
            <blockquote className="mt-2 border-l-2 border-line-strong pl-3 text-fg-soft">«{op.userText ?? seed.originalText}»</blockquote>
            {embedded && <Spinner show={busy} />}

            {op.history.length > 0 && (
                <ul className="mt-2 space-y-1 text-sm text-muted">
                    {op.history.map((h, i) => (
                        <li key={i}>
                            {h.kind === 'description' ? 'Уточнение описания' : 'Ответ'}: «{h.text}»
                        </li>
                    ))}
                </ul>
            )}

            <div className="mt-3 space-y-3">
                {op.scopeMessage && <Plaque tone="blue">{op.scopeMessage}</Plaque>}

                {isError && !isSimple && (
                    <Plaque tone="red">
                        {op.error ?? 'Не удалось разобрать операцию.'} Доступен только ручной выбор.
                    </Plaque>
                )}

                {isError && isSimple && (
                    <div className="space-y-2">
                        <Plaque tone="red">Не получилось разобрать. Попробуйте ещё раз или опишите операцию другими словами.</Plaque>
                        <Button variant="primary" disabled={busy} onClick={() => post(`${base}/classify`)}>
                            Попробовать ещё раз
                        </Button>
                    </div>
                )}

                {(!isError || isSimple) && (
                    <DescribeBlock
                        open={describing}
                        setOpen={setDescribing}
                        busy={busy}
                        error={describing ? errors.description : undefined}
                        onSubmit={(description) => post(`${base}/classify`, { description }, () => setDescribing(false))}
                    />
                )}

                {status === 'new' && (
                    <Button variant="primary" disabled={busy} onClick={() => post(`${base}/classify`)}>
                        Разобрать
                    </Button>
                )}

                {status === 'needs_clarification' &&
                    c?.questions.map((q, i) => (
                        <QuestionBlock
                            key={`${q.about}-${i}`}
                            question={q}
                            busy={busy}
                            error={errors.answer}
                            onAnswer={(answer) => post(`${base}/answer`, { about: q.about, answer })}
                        />
                    ))}

                {showResult && facts && (
                    <div className="space-y-1 text-sm">
                        <p>
                            <span className="text-muted">Факты{op.overrideFacts ? ' (выбраны вручную)' : ''}:</span> клиент —{' '}
                            {labels.clientStatus[facts.clientStatus]} · покупка — {labels.purchaseKind[facts.purchaseKind]}
                            {facts.consumptionUnit && <> · юнит потребления — {facts.consumptionUnit}</>}
                        </p>
                        {c.summary && (
                            <p>
                                <span className="text-muted">Механика:</span> {c.summary}
                            </p>
                        )}
                        {/* SPEC v1.6 п. 3: фразы про этап собирает код (stage-reasons.json), не модель. */}
                        {c.taskReason && (
                            <p>
                                <span className="text-muted">Этап (task, код):</span> {c.taskReason}
                            </p>
                        )}
                        {c.methodologyReason && (
                            <p>
                                <span className="text-muted">Этап (methodology, код):</span> {c.methodologyReason}
                            </p>
                        )}
                        <p className="flex flex-wrap gap-x-6">
                            <span>
                                {viewLabel.task}: <b className="uppercase">{labels.stage[c.taskStage]}</b>
                            </span>
                            <span>
                                {viewLabel.methodology}: <b className="uppercase">{labels.stage[c.methodologyStage]}</b>
                                {ruleIds.length > 0 && <span className="text-muted"> ({ruleIds.join(', ')})</span>}
                            </span>
                        </p>
                        {c.rationale && (
                            <p>
                                <span className="text-muted">Почему:</span> {c.rationale}
                            </p>
                        )}
                        {op.overrideComment && (
                            <p>
                                <span className="text-muted">Комментарий к ручному выбору:</span> {op.overrideComment}
                            </p>
                        )}
                    </div>
                )}

                {c?.policyDiff && (
                    <Plaque tone="yellow">
                        {viewLabel.task} — {labels.stage[c.taskStage].toLowerCase()}, по методологии —{' '}
                        {labels.stage[c.methodologyStage].toLowerCase()}
                        {ruleIds.length > 0 && ` (${ruleIds.join(', ')})`}.
                        {c.methodologyStage === 'development' && ' В CRM такие покупки стоит заводить в воронку развития.'}
                    </Plaque>
                )}

                {c?.baselineConflict && <Plaque tone="red">Противоречит исходным данным: {c.baselineConflict}</Plaque>}

                {canManual && (
                    <div className="flex flex-wrap gap-2">
                        {status === 'proposed' && (
                            <Button variant="primary" disabled={busy} onClick={() => post(`${base}/confirm`)}>
                                Подтвердить
                            </Button>
                        )}
                        <Button disabled={busy} onClick={() => setManual(!manual)} aria-expanded={manual || isError}>
                            Выбрать вручную {manual || isError ? '▴' : '▾'}
                        </Button>
                    </div>
                )}

                {canManual && (manual || isError) && (
                    <ManualForm
                        labels={labels}
                        initial={facts}
                        busy={busy}
                        errors={errors}
                        onSubmit={(body) => post(`${base}/override`, body, () => setManual(false))}
                    />
                )}
            </div>

            {op.trace && !isSimple && (
                <details className="mt-3 text-sm">
                    <summary className="cursor-pointer text-muted">Что ушло в модель (попыток: {op.trace.attempts})</summary>
                    <div className="mt-2 space-y-2">
                        <p className="text-muted">Промпт</p>
                        <pre className="max-h-64 overflow-auto rounded bg-raised p-2 text-xs whitespace-pre-wrap">{op.trace.prompt}</pre>
                        <p className="text-muted">Ответ</p>
                        <pre className="max-h-64 overflow-auto rounded bg-raised p-2 text-xs whitespace-pre-wrap">{op.trace.response}</pre>
                    </div>
                </details>
            )}
        </article>
    );
}

function DescribeBlock(props: {
    open: boolean;
    setOpen: (v: boolean) => void;
    busy: boolean;
    error?: string;
    onSubmit: (text: string) => void;
}) {
    const [text, setText] = useState('');
    if (!props.open) {
        return (
            <Button variant="ghost" className="px-0" onClick={() => props.setOpen(true)}>
                ✎ Уточнить описание
            </Button>
        );
    }
    return (
        <div className="space-y-2">
            <textarea
                className="w-full rounded-md border border-line-strong bg-raised p-2 text-sm"
                rows={3}
                placeholder="Опишите своими словами, что это за покупки. Суммы и количество менять нельзя."
                value={text}
                onChange={(e) => setText(e.target.value)}
            />
            <FieldError message={props.error} />
            <div className="flex gap-2">
                <Button variant="primary" disabled={props.busy || text.trim() === ''} onClick={() => props.onSubmit(text.trim())}>
                    Разобрать заново
                </Button>
                <Button variant="ghost" onClick={() => props.setOpen(false)}>
                    Отмена
                </Button>
            </div>
        </div>
    );
}

function QuestionBlock({ question, busy, error, onAnswer }: { question: Question; busy: boolean; error?: string; onAnswer: (answer: string) => void }) {
    const [answer, setAnswer] = useState('');
    return (
        <div className="space-y-2 rounded-md border border-warn-line bg-warn-bg p-3">
            <p className="font-medium">{question.text}</p>
            <div className="flex flex-wrap gap-2">
                {question.options.map((o) => (
                    <Button key={o} className={answer === o ? 'ring-2 ring-accent' : ''} onClick={() => setAnswer(o)}>
                        {o}
                    </Button>
                ))}
            </div>
            <div className="flex flex-wrap gap-2">
                <input
                    className="min-w-0 flex-1 rounded-md border border-line-strong bg-surface px-2 py-1.5 text-sm"
                    placeholder="Свой ответ"
                    value={answer}
                    onChange={(e) => setAnswer(e.target.value)}
                />
                <Button variant="primary" disabled={busy || answer.trim() === ''} onClick={() => onAnswer(answer.trim())}>
                    Ответить
                </Button>
            </div>
            <FieldError message={error} />
        </div>
    );
}

function ManualForm(props: {
    labels: Labels;
    initial: Facts | null;
    busy: boolean;
    errors: Record<string, string>;
    onSubmit: (body: { client_status: ClientStatus; purchase_kind: PurchaseKind; comment: string }) => void;
}) {
    const { labels, errors } = props;
    const [clientStatus, setClientStatus] = useState<ClientStatus>(props.initial?.clientStatus ?? 'existing_active');
    const [purchaseKind, setPurchaseKind] = useState<PurchaseKind>(props.initial?.purchaseKind ?? 'other');
    const [comment, setComment] = useState('');
    const [touched, setTouched] = useState(false);
    const commentMissing = comment.trim() === '';

    const submit = () => {
        setTouched(true);
        if (!commentMissing) props.onSubmit({ client_status: clientStatus, purchase_kind: purchaseKind, comment: comment.trim() });
    };

    return (
        <div className="space-y-2 rounded-md border border-line bg-raised p-3 text-sm">
            <div className="flex flex-wrap gap-4">
                <label className="flex flex-col gap-1">
                    Клиент
                    <select className="rounded-md border border-line-strong bg-surface px-2 py-1" value={clientStatus} onChange={(e) => setClientStatus(e.target.value as ClientStatus)}>
                        {(Object.keys(labels.clientStatus) as ClientStatus[]).map((k) => (
                            <option key={k} value={k}>
                                {labels.clientStatus[k]}
                            </option>
                        ))}
                    </select>
                    <FieldError message={errors.client_status} />
                </label>
                <label className="flex flex-col gap-1">
                    Покупка
                    <select className="rounded-md border border-line-strong bg-surface px-2 py-1" value={purchaseKind} onChange={(e) => setPurchaseKind(e.target.value as PurchaseKind)}>
                        {(Object.keys(labels.purchaseKind) as PurchaseKind[]).map((k) => (
                            <option key={k} value={k}>
                                {labels.purchaseKind[k]}
                            </option>
                        ))}
                    </select>
                    <FieldError message={errors.purchase_kind} />
                </label>
            </div>
            <label className="flex flex-col gap-1">
                Комментарий (обязательно): почему выбрано так
                <textarea className="rounded-md border border-line-strong bg-surface p-2" rows={2} value={comment} onChange={(e) => setComment(e.target.value)} />
            </label>
            <FieldError message={touched && commentMissing ? 'Напишите комментарий к ручному выбору' : errors.comment} />
            <Button variant="primary" disabled={props.busy} onClick={submit}>
                Сохранить выбор
            </Button>
        </div>
    );
}
