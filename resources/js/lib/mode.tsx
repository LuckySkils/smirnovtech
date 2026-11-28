// SPEC §5.0: режим отображения «Простой» / «Для разработчика». Только отображение: на сервер и расчёты не влияет.
import { createContext, useContext, useState, type ReactNode } from 'react';

export type Mode = 'simple' | 'dev';

const STORAGE_KEY = 'smirnovtech.mode';

export const modeLabel: Record<Mode, string> = {
    simple: 'Простой',
    dev: 'Для разработчика',
};

function readStored(): Mode {
    try {
        return typeof window !== 'undefined' && window.localStorage.getItem(STORAGE_KEY) === 'dev' ? 'dev' : 'simple';
    } catch {
        return 'simple';
    }
}

interface ModeContextValue {
    mode: Mode;
    isSimple: boolean;
    setMode: (mode: Mode) => void;
}

const ModeContext = createContext<ModeContextValue>({ mode: 'simple', isSimple: true, setMode: () => {} });

/** `initial` — только для статического рендера/проверок; в браузере режим берётся из localStorage. */
export function ModeProvider({ initial, children }: { initial?: Mode; children: ReactNode }) {
    const [mode, setModeState] = useState<Mode>(() => initial ?? readStored());

    const setMode = (next: Mode) => {
        setModeState(next);
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // приватный режим браузера и т. п. — режим просто не запомнится
        }
    };

    return <ModeContext.Provider value={{ mode, isSimple: mode === 'simple', setMode }}>{children}</ModeContext.Provider>;
}

export function useMode(): ModeContextValue {
    return useContext(ModeContext);
}

/**
 * Простой режим: служебные id операций (op1, op2…) в текстах заменяются на «№1», «№2».
 * Тексты выводов приходят с сервера и содержат id как есть.
 */
export function humanizeOpIds(text: string): string {
    return text.replace(/\bop(\d+)\b/g, '№$1');
}
