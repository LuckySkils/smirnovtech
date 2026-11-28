// SPEC §5.0 v1.3: шаг простого режима. Развёрнутый — карточка; свёрнутый — одна строка (✓ для пройденного).
import type { ReactNode } from 'react';
import { Button } from '../ui';

export function Step({
    n,
    title,
    expanded,
    done,
    summary,
    onToggle,
    children,
}: {
    n: number;
    title: string;
    expanded: boolean;
    done: boolean;
    /** Строка для свёрнутого пройденного шага: «выручка 18 млн, прибыль 4,5 млн». */
    summary: string;
    onToggle: () => void;
    children: ReactNode;
}) {
    if (!expanded) {
        return (
            <button
                type="button"
                onClick={onToggle}
                aria-expanded={false}
                title={done && summary ? `${title}: ${summary}` : title}
                className={`flex w-full items-baseline gap-2 rounded-lg border border-line px-5 py-3 text-left hover:bg-raised ${done ? 'bg-surface' : 'bg-surface/50 text-muted'}`}
            >
                <span className={`shrink-0 ${done ? 'text-ok-fg' : 'text-muted'}`} aria-hidden>
                    {done ? '✓' : `${n}.`}
                </span>
                {/* Одна строка: заголовок не переносится, хвост обрезается многоточием (SPEC v1.8). */}
                <span className="min-w-0 flex-1 truncate" data-testid="step-line">
                    <span className="font-semibold">{title}</span>
                    {done && summary && <span className="text-fg-soft">: {summary}</span>}
                </span>
            </button>
        );
    }

    return (
        <section className="rounded-lg border border-line bg-surface p-5 shadow-sm shadow-black/20" aria-label={title}>
            <button type="button" onClick={onToggle} aria-expanded className="mb-4 flex items-baseline gap-2 text-left">
                <span className={done ? 'text-ok-fg' : 'text-muted'} aria-hidden>
                    {done ? '✓' : `${n}.`}
                </span>
                <h2 className="text-lg font-semibold">{title}</h2>
            </button>
            {children}
        </section>
    );
}

export function NextButton({ onClick }: { onClick: () => void }) {
    return (
        <div className="mt-5 flex justify-end">
            <Button variant="primary" onClick={onClick} className="px-5 py-2 text-base">
                Дальше
            </Button>
        </div>
    );
}
