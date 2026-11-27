// Мелкие общие элементы интерфейса.
import type { ButtonHTMLAttributes, ReactNode } from 'react';

export function Section({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-lg border border-line bg-surface p-5 shadow-sm shadow-black/20">
            <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="text-lg font-semibold">{title}</h2>
                {aside}
            </div>
            {children}
        </section>
    );
}

type Variant = 'primary' | 'secondary' | 'ghost';

const variants: Record<Variant, string> = {
    primary: 'bg-accent text-on-accent hover:bg-accent-hover',
    secondary: 'border border-line-strong bg-surface text-fg-soft hover:bg-raised',
    ghost: 'text-muted hover:text-fg underline-offset-2 hover:underline',
};

export function Button({ variant = 'secondary', className = '', ...rest }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant }) {
    return (
        <button
            type="button"
            className={`rounded-md px-3 py-1.5 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-50 ${variants[variant]} ${className}`}
            {...rest}
        />
    );
}

/** ⓘ с формулой: нативный title + всплывающая подсказка по наведению и фокусу. */
export function Tip({ text }: { text: string }) {
    return (
        <span className="group relative inline-block align-baseline">
            <button type="button" className="ml-0.5 cursor-help text-muted hover:text-fg" title={text} aria-label={text}>
                ⓘ
            </button>
            <span
                role="tooltip"
                className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden w-max max-w-xs -translate-x-1/2 rounded border border-line-strong bg-tooltip px-2 py-1 text-xs text-fg shadow-lg group-focus-within:block group-hover:block"
            >
                {text}
            </span>
        </span>
    );
}

type Tone = 'yellow' | 'red' | 'blue' | 'gray';

const tones: Record<Tone, string> = {
    yellow: 'border-warn-line bg-warn-bg text-warn-fg',
    red: 'border-danger-line bg-danger-bg text-danger-fg',
    blue: 'border-info-line bg-info-bg text-info-fg',
    gray: 'border-line bg-raised text-fg-soft',
};

export function Plaque({ tone, children }: { tone: Tone; children: ReactNode }) {
    return <div className={`rounded-md border px-3 py-2 text-sm ${tones[tone]}`}>{children}</div>;
}

export function Badge({ tone = 'gray', children }: { tone?: Tone | 'green'; children: ReactNode }) {
    const cls = tone === 'green' ? 'bg-ok-bg text-ok-fg' : tones[tone];
    return <span className={`inline-block rounded-full border border-transparent px-2 py-0.5 text-xs font-medium whitespace-nowrap ${cls}`}>{children}</span>;
}

export function FieldError({ message }: { message?: string }) {
    if (!message) return null;
    return <p className="mt-1 text-xs text-danger-fg">{message}</p>;
}

export function Spinner({ show }: { show: boolean }) {
    if (!show) return null;
    return (
        <span className="inline-flex items-center gap-1 text-sm text-muted" role="status">
            <span className="h-3 w-3 animate-spin rounded-full border-2 border-line-strong border-t-fg" />
            Загрузка…
        </span>
    );
}

/** Цвета этапов: одинаковые в баре структуры и в легенде. */
export const stageColor: Record<string, string> = {
    acquisition: 'bg-info-bg0',
    retention: 'bg-emerald-500',
    development: 'bg-violet-500',
    reactivation: 'bg-warn-bg0',
    unclear: 'bg-gray-500',
};
