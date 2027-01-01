import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Keeps list filters in the URL. Text inputs are debounced so typing a name
 * doesn't fire a request per keystroke on slow connections.
 */
export function useFilters<T extends Record<string, string | number | null | undefined>>(initial: T, delay = 300) {
    const [filters, setFilters] = useState<T>(initial);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const id = setTimeout(() => {
            const query = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== undefined));
            router.get(window.location.pathname, query, { preserveState: true, preserveScroll: true, replace: true });
        }, delay);
        return () => clearTimeout(id);
    }, [filters]);

    return [filters, (patch: Partial<T>) => setFilters((f) => ({ ...f, ...patch }))] as const;
}
