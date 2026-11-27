// SPEC §5.0 (v1.3): простой режим по шагам. Развёрнут только текущий шаг, пройденные сворачиваются в строку.
// Отметки «пройдено» для шагов 1 и 3 хранятся в localStorage; шаг 2 завершён по props (все операции подтверждены).
import { createContext, useContext, useState, type ReactNode } from 'react';
import type { FlowProps } from '../types';

export type StepId = 1 | 2 | 3 | 4;

export const STEPS_STORAGE_KEY = 'smirnovtech.steps';

/**
 * Шаг 2 завершён, когда все операции подтверждены (confirmed или overridden).
 * Временная версия: при слиянии подключается признак из секции операций (W6).
 */
export function operationsDone(props: FlowProps): boolean {
    return props.operations.length > 0 && props.operations.every((o) => o.status === 'confirmed' || o.status === 'overridden');
}

export function operationsConfirmedCount(props: FlowProps): number {
    return props.operations.filter((o) => o.status === 'confirmed' || o.status === 'overridden').length;
}

type Passed = Partial<Record<StepId, boolean>>;

function readStored(): Passed {
    try {
        const raw = typeof window !== 'undefined' ? window.localStorage.getItem(STEPS_STORAGE_KEY) : null;
        const parsed: unknown = raw ? JSON.parse(raw) : {};
        return parsed && typeof parsed === 'object' ? (parsed as Passed) : {};
    } catch {
        return {};
    }
}

function writeStored(passed: Passed | null) {
    try {
        if (passed === null) window.localStorage.removeItem(STEPS_STORAGE_KEY);
        else window.localStorage.setItem(STEPS_STORAGE_KEY, JSON.stringify(passed));
    } catch {
        // localStorage недоступен — шаги просто не запомнятся
    }
}

interface StepsContextValue {
    /** Шаги 1 и 3, отмеченные кнопкой [Дальше]. */
    passed: Passed;
    pass: (step: StepId) => void;
    /** Шаги, раскрытые нажатием на свёрнутую строку (не хранится). */
    opened: Partial<Record<StepId, boolean>>;
    toggle: (step: StepId) => void;
    reset: () => void;
}

const StepsContext = createContext<StepsContextValue>({
    passed: {},
    pass: () => {},
    opened: {},
    toggle: () => {},
    reset: () => {},
});

/** `initial` — только для статического рендера/проверок. */
export function StepsProvider({ initial, children }: { initial?: Passed; children: ReactNode }) {
    const [passed, setPassed] = useState<Passed>(() => initial ?? readStored());
    const [opened, setOpened] = useState<Partial<Record<StepId, boolean>>>({});

    const pass = (step: StepId) => {
        const next = { ...passed, [step]: true };
        setPassed(next);
        setOpened((o) => ({ ...o, [step]: false }));
        writeStored(next);
    };

    const toggle = (step: StepId) => setOpened((o) => ({ ...o, [step]: !o[step] }));

    const reset = () => {
        setPassed({});
        setOpened({});
        writeStored(null);
    };

    return <StepsContext.Provider value={{ passed, pass, opened, toggle, reset }}>{children}</StepsContext.Provider>;
}

export function useSteps(): StepsContextValue {
    return useContext(StepsContext);
}

/** Какие шаги пройдены и какой текущий (первый непройденный; шаг 4 — последний). */
export function stepProgress(passed: Passed, props: FlowProps): { done: Record<StepId, boolean>; current: StepId } {
    const done: Record<StepId, boolean> = {
        1: !!passed[1],
        2: operationsDone(props),
        3: !!passed[3],
        4: false,
    };
    const current = ([1, 2, 3, 4] as StepId[]).find((s) => !done[s]) ?? 4;
    return { done, current };
}
