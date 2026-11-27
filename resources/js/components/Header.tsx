// §5.1 Шапка.
import { money } from '../lib/format';
import { usePost } from '../lib/usePost';
import type { Baseline } from '../types';
import { Button, Spinner } from './ui';

export default function Header({ baseline }: { baseline: Baseline }) {
    const { busy, post } = usePost();
    const gap = baseline.targetProfit - baseline.profit;

    const reset = () => {
        if (window.confirm('Сбросить разбор операций и сценарий к исходному состоянию?')) post('/reset');
    };

    return (
        <header className="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 className="text-2xl font-semibold">
                    Декомпозиция выручки <span className="font-normal text-gray-500">· Компания: {baseline.company}</span>
                </h1>
                <p className="mt-1 text-gray-700">
                    Цель: прибыль <b>{money(baseline.targetProfit)}</b> · Сейчас: <b>{money(baseline.profit)}</b> · Разрыв:{' '}
                    <b>{money(gap)}</b>
                </p>
            </div>
            <div className="flex items-center gap-3">
                <Spinner show={busy} />
                <Button onClick={reset} disabled={busy}>
                    Сбросить
                </Button>
            </div>
        </header>
    );
}
