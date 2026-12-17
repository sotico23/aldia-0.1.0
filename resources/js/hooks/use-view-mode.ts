import { usePage } from '@inertiajs/react';
import { useState } from 'react';

type ViewMode = 'table' | 'cards';

function readViewMode(key: string, fallback: ViewMode): ViewMode {
    try {
        const stored = window.localStorage.getItem(key);

        return stored === 'table' || stored === 'cards' ? stored : fallback;
    } catch {
        return fallback;
    }
}

export function useViewMode(fallback: ViewMode = 'table') {
    const { component, props } = usePage();
    const key = `redcliente:view-mode:${props.auth?.user?.id ?? 'guest'}:${component}`;
    const [selection, setSelection] = useState(() => ({
        key,
        mode: readViewMode(key, fallback),
    }));
    const mode = selection.key === key ? selection.mode : readViewMode(key, fallback);

    function setViewMode(nextMode: ViewMode) {
        setSelection({ key, mode: nextMode });

        try {
            window.localStorage.setItem(key, nextMode);
        } catch {
            // The selector still works when browser storage is unavailable.
        }
    }

    return [mode, setViewMode] as const;
}
