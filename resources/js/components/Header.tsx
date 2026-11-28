// §5.1 Шапка.
import { money } from '../lib/format';
import { modeLabel, useMode, type Mode } from '../lib/mode';
import { short } from '../lib/simple';
import { useSteps } from '../lib/steps';
import { usePost } from '../lib/usePost';
import type { Baseline } from '../types';
import { Button, Spinner } from './ui';

export default function Header({ baseline }: { baseline: Baseline }) {
    const { busy, post } = usePost();
    const { isSimple } = useMode();
    const steps = useSteps();
    const gap = baseline.targetProfit - baseline.profit;

    const reset = () => {
        if (!window.confirm('Сбросить разбор операций и сценарий к исходному состоянию?')) return;
        steps.reset();
        post('/reset');
    };

    const controls = (
        <div className="flex flex-wrap items-center gap-3">
            <Spinner show={busy} />
            <ModeSwitch />
            <Button onClick={reset} disabled={busy}>
                Сбросить
            </Button>
        </div>
    );

    // SPEC §5.0 v1.3: в простом режиме шапка — одна строка.
    if (isSimple) {
        const gapText = gap > 0 ? `Не хватает ${short(gap)}` : 'Цель уже достигнута';
        return (
            <header className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-xl font-semibold">
                    Цель — {short(baseline.targetProfit)} прибыли. Сейчас {short(baseline.profit)}. {gapText}
                </h1>
                {controls}
            </header>
        );
    }

    return (
        <header className="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 className="text-2xl font-semibold">
                    Декомпозиция выручки <span className="font-normal text-muted">· Компания: {baseline.company}</span>
                </h1>
                <p className="mt-1 text-fg-soft">
                    Цель: прибыль <b>{money(baseline.targetProfit)}</b> · Сейчас: <b>{money(baseline.profit)}</b> · Разрыв:{' '}
                    <b>{money(gap)}</b>
                </p>
            </div>
            {controls}
        </header>
    );
}

/** SPEC §5.0: переключатель режима отображения, выбор хранится в localStorage. */
function ModeSwitch() {
    const { mode, setMode } = useMode();
    return (
        <div role="radiogroup" aria-label="Режим" className="inline-flex rounded-md border border-line-strong bg-raised p-0.5 text-sm">
            {(['simple', 'dev'] as Mode[]).map((m) => (
                <button
                    key={m}
                    type="button"
                    role="radio"
                    aria-checked={mode === m}
                    onClick={() => setMode(m)}
                    className={`rounded px-2.5 py-1 font-medium ${mode === m ? 'bg-accent text-on-accent' : 'text-fg-soft hover:text-fg'}`}
                >
                    {modeLabel[m]}
                </button>
            ))}
        </div>
    );
}
