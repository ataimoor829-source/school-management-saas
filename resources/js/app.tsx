import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import AppLayout from '@/layouts/app-layout';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type PageModule = { default: ComponentType<any> & { layout?: (page: ReactNode) => ReactNode } };

createInertiaApp({
    title: (title) => (title ? `${title} · School Ops` : 'School Ops'),
    resolve: (name) => {
        const pages = import.meta.glob<PageModule>('./pages/**/*.tsx', { eager: true });
        const page = pages[`./pages/${name}.tsx`];
        if (!page) throw new Error(`Page not found: ${name}`);
        // Every page uses the app shell unless it sets its own `Page.layout`.
        if (page.default.layout === undefined) {
            page.default.layout = (p: ReactNode) => <AppLayout>{p}</AppLayout>;
        }
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el!).render(<App {...props} />);
    },
    progress: { color: '#0F766E', delay: 150 },
});

// Offline support (roll call works without signal). Skipped in dev so Vite HMR isn't cached.
if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => undefined));
}
