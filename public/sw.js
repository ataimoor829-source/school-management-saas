/*
 * School Ops service worker.
 * - Built assets (/build/*) and fonts: cache-first (file names are content-hashed).
 * - Pages that must open without signal (roll call): network-first, falling
 *   back to the last copy. Saving works offline through IndexedDB.
 * Everything else goes straight to the network.
 */
const VERSION = 'v1';
const ASSETS = `assets-${VERSION}`;
const PAGES = `pages-${VERSION}`;
const OFFLINE_PAGES = /^\/s\/[^/]+\/attendance\/?$/;

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => ![ASSETS, PAGES].includes(k)).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icon') || url.pathname === '/manifest.webmanifest') {
        event.respondWith(
            caches.open(ASSETS).then(async (cache) => {
                const hit = await cache.match(request);
                if (hit) return hit;
                const response = await fetch(request);
                if (response.ok) cache.put(request, response.clone());
                return response;
            }),
        );
        return;
    }

    const isInertia = request.headers.get('X-Inertia') === 'true';
    if (OFFLINE_PAGES.test(url.pathname) && (request.mode === 'navigate' || isInertia)) {
        // Cache full-page and Inertia (JSON) responses separately.
        const key = new Request(url.origin + url.pathname + (isInertia ? '?__inertia' : ''));
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok && !response.redirected) caches.open(PAGES).then((c) => c.put(key, response.clone()));
                    return response;
                })
                .catch(() => caches.open(PAGES).then((c) => c.match(key)).then((hit) => hit || Response.error())),
        );
    }
});
