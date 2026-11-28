// SPEC §5.3a: окно чата операций — лента сообщений и поле ввода.
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { humanizeOpIds, useMode } from '../lib/mode';
import { usePost } from '../lib/usePost';
import type { ChatMessage, FlowProps, Operation } from '../types';
import { Button, FieldError, Spinner } from './ui';

const bubble: Record<ChatMessage['kind'], string> = {
    text: 'border-line bg-raised',
    info: 'border-line bg-surface',
    analysis: 'border-info-line bg-info-bg text-info-fg',
    question: 'border-warn-line bg-warn-bg text-warn-fg',
    warning: 'border-danger-line bg-danger-bg text-danger-fg',
};

export default function OperationChat({ props }: { props: FlowProps }) {
    const { chat, operations, slotsFree } = props;
    const errors = props.errors ?? {};
    const { busy, post } = usePost();
    const { isSimple } = useMode();
    const [text, setText] = useState('');
    const feed = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (feed.current) feed.current.scrollTop = feed.current.scrollHeight;
    }, [chat.length]);

    const byId = new Map(operations.map((o) => [o.seed.id, o]));
    // Кнопки показываются только у последнего разбора/вопроса операции и только пока они актуальны.
    const lastOf = (kind: ChatMessage['kind'], opId: string | null) =>
        [...chat].reverse().find((m) => m.kind === kind && m.operationId === opId)?.id;

    const send = () => {
        const value = text.trim();
        if (value === '' || busy) return;
        post('/operations/message', { text: value }, () => setText(''));
    };

    const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            send();
        }
    };

    const show = (t: string) => (isSimple ? humanizeOpIds(t) : t);

    return (
        <div className="rounded-lg border border-line bg-canvas/40">
            <div ref={feed} className="max-h-[28rem] space-y-2 overflow-y-auto p-3" aria-live="polite">
                {chat.length === 0 && (
                    <p className="text-sm text-muted">
                        Опишите своими словами одну операцию из задания и её сумму. Например: «Клиенты продлевают годовое обслуживание, за год
                        вышло 2 млн».
                    </p>
                )}
                {chat.map((m) => (
                    <div key={m.id} className={`flex ${m.role === 'user' ? 'justify-end' : 'justify-start'}`}>
                        <div className={`max-w-[85%] space-y-2 rounded-lg border px-3 py-2 text-sm whitespace-pre-wrap ${bubble[m.kind]}`}>
                            <p>{show(isSimple && m.simpleText ? m.simpleText : m.text)}</p>
                            {m.kind === 'analysis' && m.operationId && m.id === lastOf('analysis', m.operationId) && (
                                <ConfirmAction op={byId.get(m.operationId)} busy={busy} onConfirm={(id) => post(`/operations/${id}/confirm`)} />
                            )}
                            {m.kind === 'question' && m.question && m.id === lastOf('question', m.operationId) && (
                                <QuestionActions message={m} ops={byId} slotsFree={slotsFree} busy={busy} post={post} />
                            )}
                        </div>
                    </div>
                ))}
            </div>
            <div className="border-t border-line p-3">
                <div className="flex items-end gap-2">
                    <textarea
                        className="min-h-[2.5rem] flex-1 resize-y rounded-md border border-line-strong bg-raised p-2 text-sm text-fg"
                        rows={2}
                        placeholder="Например: 1 млн — клиенты продлили годовое обслуживание"
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        onKeyDown={onKey}
                        aria-label="Сообщение"
                    />
                    <Button variant="primary" disabled={busy || text.trim() === ''} onClick={send}>
                        Отправить
                    </Button>
                </div>
                <FieldError message={errors.text} />
                <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <span className="text-xs text-muted">Enter — отправить, Shift+Enter — новая строка</span>
                    <div className="flex items-center gap-2">
                        <Spinner show={busy} />
                        {slotsFree.length > 0 && (
                            <Button disabled={busy} onClick={() => post('/operations/example')}>
                                Вставить пример из задания
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

function ConfirmAction({ op, busy, onConfirm }: { op?: Operation; busy: boolean; onConfirm: (id: string) => void }) {
    if (!op || op.userText === null) return null;
    if (op.status === 'confirmed' || op.status === 'overridden') return <p className="text-ok-fg">✓ Подтверждено</p>;
    if (op.status !== 'proposed') return null;
    return (
        <Button variant="primary" disabled={busy} onClick={() => onConfirm(op.seed.id)}>
            Подтвердить
        </Button>
    );
}

function QuestionActions({
    message,
    ops,
    slotsFree,
    busy,
    post,
}: {
    message: ChatMessage;
    ops: Map<string, Operation>;
    slotsFree: string[];
    busy: boolean;
    post: (url: string, body?: Record<string, string>) => void;
}) {
    const q = message.question!;

    // Выбор слота: кнопки-кандидаты, пока все кандидаты свободны.
    if (q.candidates) {
        if (!q.candidates.every((id) => slotsFree.includes(id)) || q.sourceText === null) return null;
        return (
            <div className="flex flex-col items-start gap-2">
                {q.candidates.map((id, i) => (
                    <Button key={id} disabled={busy} className="text-left" onClick={() => post('/operations/message', { text: q.sourceText!, operation_id: id })}>
                        {q.options[i] ?? id}
                    </Button>
                ))}
            </div>
        );
    }

    // Вопрос модели: варианты, пока операция ждёт уточнения.
    const op = message.operationId ? ops.get(message.operationId) : undefined;
    if (!op || op.status !== 'needs_clarification') return null;
    return (
        <div className="flex flex-wrap gap-2">
            {q.options.map((o) => (
                <Button key={o} disabled={busy} onClick={() => post('/operations/message', { text: o, operation_id: op.seed.id })}>
                    {o}
                </Button>
            ))}
        </div>
    );
}
