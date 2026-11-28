import { Head, router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import DecompositionSection from '../components/DecompositionSection';
import Header from '../components/Header';
import OperationsSection from '../components/OperationsSection';
import PointA from '../components/PointA';
import ScenarioSection from '../components/ScenarioSection';
import SimpleDecomposition from '../components/simple/SimpleDecomposition';
import SimplePointA from '../components/simple/SimplePointA';
import SimpleScenario from '../components/simple/SimpleScenario';
import { NextButton, Step } from '../components/simple/Step';
import { percent } from '../lib/format';
import { ModeProvider, useMode } from '../lib/mode';
import { short, simpleStageName } from '../lib/simple';
import { operationsConfirmedCount, stepProgress, StepsProvider, useSteps, type StepId } from '../lib/steps';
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
            <StepsProvider>
                <FlowPage raw={raw} />
            </StepsProvider>
        </ModeProvider>
    );
}

function FlowPage({ raw }: { raw: Partial<FlowProps> }) {
    const { data, mock } = pickProps(raw);
    const { isSimple } = useMode();
    useSimpleModeView(isSimple, data.view, data.simpleModeView, mock !== null);
    // key: после пересчёта или смены вида форма сценария берёт свежий вход с сервера
    const scenarioKey = `${data.scenario.base}-${JSON.stringify(data.scenario.input)}-${mock ?? ''}`;

    if (isSimple) {
        return (
            <>
                <Head title="Декомпозиция выручки" />
                <main className="mx-auto max-w-5xl space-y-4 px-4 py-6 text-fg">
                    <Header baseline={data.baseline} />
                    <SimpleSteps data={data} scenarioKey={scenarioKey} />
                </main>
            </>
        );
    }

    return (
        <>
            <Head title="Декомпозиция выручки" />
            <main className="mx-auto max-w-5xl space-y-6 px-4 py-6 text-fg">
                {mock && !isSimple && <MockBanner current={mock} />}
                <Header baseline={data.baseline} />
                <PointA baseline={data.baseline} operationsCount={data.operations.length} />
                <OperationsSection props={data} />
                <DecompositionSection props={data} />
                <ScenarioSection key={scenarioKey} props={data} />
            </main>
        </>
    );
}

/**
 * SPEC §5.0 v1.8 п. 4: простой режим целиком в виде simpleModeView из config (по умолчанию task).
 * При переходе в простой режим (или загрузке в нём), если текущий вид другой, — один POST /view {view: simpleModeView}.
 * Повтор — только после нового перехода в простой режим, без петли.
 */
function useSimpleModeView(isSimple: boolean, view: FlowProps['view'], simpleModeView: FlowProps['simpleModeView'], isMock: boolean) {
    const sent = useRef(false);
    useEffect(() => {
        if (!isSimple) {
            sent.current = false;
            return;
        }
        if (isMock || view === simpleModeView || sent.current) return;
        sent.current = true;
        router.post('/view', { view: simpleModeView }, { preserveScroll: true });
    }, [isSimple, view, simpleModeView, isMock]);
}

/**
 * SPEC §5.0 v1.3: простой режим по шагам. Развёрнут текущий шаг (первый непройденный)
 * и шаги, раскрытые нажатием на свёрнутую строку.
 */
function SimpleSteps({ data, scenarioKey }: { data: FlowProps; scenarioKey: string }) {
    const { passed, pass, opened, toggle } = useSteps();
    const { done, current } = stepProgress(passed, data);
    const expanded = (s: StepId) => s === current || !!opened[s];
    // Нажатие на текущий шаг ничего не сворачивает: он развёрнут всегда.
    const onToggle = (s: StepId) => () => s !== current && toggle(s);

    const d = data.decomposition[data.simpleModeView];
    const shareSummary = (['acquisition', 'retention', 'development', 'reactivation', 'unclear'] as const)
        .filter((s) => (d.shareBp[s] ?? 0) > 0)
        .map((s) => `${simpleStageName[s].toLowerCase()} ${percent(d.shareBp[s] ?? 0)}`)
        .join(', ');

    return (
        <>
            <Step n={1} title="Точка А" expanded={expanded(1)} done={done[1]} onToggle={onToggle(1)}
                summary={`выручка ${short(data.baseline.revenue)}, прибыль ${short(data.baseline.profit)}`}>
                <SimplePointA props={data} />
                {!done[1] && <NextButton onClick={() => pass(1)} />}
            </Step>
            <Step n={2} title="Операции" expanded={expanded(2)} done={done[2]} onToggle={onToggle(2)}
                summary={`${operationsConfirmedCount(data)} из ${data.operations.length}`}>
                <OperationsSection props={data} />
            </Step>
            <Step n={3} title="Декомпозиция" expanded={expanded(3)} done={done[3]} onToggle={onToggle(3)} summary={shareSummary}>
                <SimpleDecomposition props={data} />
                {!done[3] && <NextButton onClick={() => pass(3)} />}
            </Step>
            <Step n={4} title="Сценарий" expanded={expanded(4)} done={false} onToggle={onToggle(4)} summary="">
                <SimpleScenario key={scenarioKey} props={data} />
            </Step>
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
