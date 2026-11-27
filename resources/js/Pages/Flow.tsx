import { Head } from '@inertiajs/react';
import DecompositionSection from '../components/DecompositionSection';
import Header from '../components/Header';
import OperationsSection from '../components/OperationsSection';
import PointA from '../components/PointA';
import ScenarioSection from '../components/ScenarioSection';
import { ModeProvider, useMode } from '../lib/mode';
import { mocks } from '../mocks';
import type { FlowProps } from '../types';

/**
 * Пока бэкенд отдаёт Flow без props, страница рисуется на моке.
 * В dev-сборке мок можно выбрать явно: ?mock=a|b|c|d (см. resources/js/mocks/index.ts).
 */
function pickProps(props: Partial<FlowProps>): { data: FlowProps; mock: string | null } {
    const requested = import.meta.env.DEV ? new URLSearchParams(window.location.search).get('mock') : null;
    if (requested && mocks[requested]) {
        return { data: { ...mocks[requested], errors: { ...mocks[requested].errors, ...props.errors } }, mock: requested };
    }
    if (!props.baseline) return { data: { ...mocks.a, errors: props.errors ?? {} }, mock: 'a' };
    return { data: props as FlowProps, mock: null };
}

export default function Flow(raw: Partial<FlowProps>) {
    return (
        <ModeProvider>
            <FlowPage raw={raw} />
        </ModeProvider>
    );
}

function FlowPage({ raw }: { raw: Partial<FlowProps> }) {
    const { data, mock } = pickProps(raw);
    const { isSimple } = useMode();

    return (
        <>
            <Head title="Декомпозиция выручки" />
            <main className="mx-auto max-w-5xl space-y-6 px-4 py-6 text-fg">
                {mock && !isSimple && <MockBanner current={mock} />}
                <Header baseline={data.baseline} />
                <PointA baseline={data.baseline} operationsCount={data.operations.length} />
                <OperationsSection props={data} />
                <DecompositionSection props={data} />
                {/* key: после пересчёта или смены вида форма берёт свежий вход с сервера */}
                <ScenarioSection key={`${data.scenario.base}-${JSON.stringify(data.scenario.input)}-${mock ?? ''}`} props={data} />
            </main>
        </>
    );
}

function MockBanner({ current }: { current: string }) {
    return (
        <div className="rounded-md border border-dashed border-line-strong bg-raised px-3 py-2 text-sm text-muted">
            Демо-данные (мок «{current}»): бэкенд пока не отдаёт props. Действия отправляют запросы на сервер, мок не меняется.
            {import.meta.env.DEV && (
                <span className="ml-2">
                    Мок:
                    {Object.keys(mocks).map((k) => (
                        <a key={k} href={`?mock=${k}`} className={`mx-1 underline ${k === current ? 'font-semibold text-fg' : ''}`}>
                            {k}
                        </a>
                    ))}
                </span>
            )}
        </div>
    );
}
