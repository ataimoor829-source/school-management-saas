import clsx, { type ClassValue } from 'clsx';

export function cn(...classes: ClassValue[]): string {
    return clsx(classes);
}

/** The current school slug, read from the /s/{slug}/... URL. */
export function schoolSlug(): string {
    return window.location.pathname.match(/^\/s\/([^/]+)/)?.[1] ?? '';
}

/** Tenant URL: u('families/12') -> "/s/al-noor/families/12". */
export function u(path = ''): string {
    const clean = path.replace(/^\/+/, '');
    return `/s/${schoolSlug()}${clean ? `/${clean}` : ''}`;
}

/** Query string from an object, dropping empty values. */
export function qs(params: Record<string, string | number | boolean | null | undefined>): string {
    const search = new URLSearchParams();
    Object.entries(params).forEach(([k, v]) => {
        if (v !== null && v !== undefined && v !== '' && v !== false) search.set(k, String(v));
    });
    const s = search.toString();
    return s ? `?${s}` : '';
}

export async function copyText(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        const area = document.createElement('textarea');
        area.value = text;
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        return ok;
    }
}

export function uuid(): string {
    return crypto.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
}
