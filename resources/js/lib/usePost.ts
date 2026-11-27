import { router } from '@inertiajs/react';
import { useState } from 'react';

type Body = Record<string, string | number | boolean | null | (number | null)[]>;

/**
 * POST через Inertia с флагом загрузки. Бэкенд отвечает redirect на `/`,
 * страница получает свежие props (CONTRACTS §6).
 */
export function usePost() {
    const [busy, setBusy] = useState(false);

    const post = (url: string, body: Body = {}, onSuccess?: () => void) => {
        router.post(url, body, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => onSuccess?.(),
        });
    };

    return { busy, post };
}
