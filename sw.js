/**
 * GrowthBoost PWA service worker.
 *
 * Sits at the app root so the default scope covers the whole app
 * (e.g. /GrowthBoost/). Strategy:
 *
 *  - Precache: app-shell CSS/JS, icons, offline fallback page.
 *  - Navigations (HTML): network-first, fall back to the offline page.
 *    Authenticated HTML is deliberately NOT cached (privacy on shared devices;
 *    dynamic data would be stale anyway).
 *  - Static assets (css/js/fonts/images): cache-first with background refresh.
 *  - Never touches non-GET, cross-origin, or admin/user POST traffic.
 */

const VERSION = 'gb-pwa-v1';
const PRECACHE = `gb-precache-${VERSION}`;
const RUNTIME = `gb-runtime-${VERSION}`;

const OFFLINE_URL = './pwa/offline';

const PRECACHE_URLS = [
    OFFLINE_URL,
    './assets/global/css/bootstrap.min.css',
    './assets/global/css/bootstrap-icons.min.css',
    './assets/frontend/css/root.css',
    './assets/frontend/css/common.css',
    './assets/frontend/css/custom.css',
    './assets/frontend/css/dashboard.css',
    './assets/frontend/css/gbapp.css',
    './assets/frontend/css/pwa.css',
    './assets/frontend/js/gbapp.js',
    './assets/frontend/js/pwa.js',
    './public/pwa/icons/icon-192.png',
    './public/pwa/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(PRECACHE)
            .then((cache) => Promise.allSettled(
                PRECACHE_URLS.map((url) => fetch(url, { cache: 'reload' }).then((res) => {
                    if (res && res.ok) {
                        return cache.put(url, res);
                    }
                    return Promise.resolve();
                }).catch(() => null))
            ))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key !== PRECACHE && key !== RUNTIME)
                    .map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

function isStaticAsset(url) {
    return /\.(?:css|js|woff2?|ttf|png|jpg|jpeg|gif|svg|webp|ico)$/i.test(url.pathname);
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // SPA navigations: network first, offline page as fallback.
    if (request.mode === 'navigate' || request.headers.get('accept')?.includes('text/html')) {
        event.respondWith(
            fetch(request)
                .then((response) => response)
                .catch(() => caches.match(OFFLINE_URL).then((cached) => cached || new Response(
                    '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Offline</title></head>' +
                    '<body><p>You are offline.</p></body></html>',
                    { headers: { 'Content-Type': 'text/html; charset=UTF-8' } }
                )))
        );
        return;
    }

    // Static assets: cache first, refresh in background.
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.open(RUNTIME).then(async (cache) => {
                const cached = await cache.match(request, { ignoreSearch: true });
                const network = fetch(request).then((response) => {
                    if (response && response.ok) {
                        cache.put(request, response.clone());
                    }
                    return response;
                }).catch(() => cached);

                return cached || network;
            })
        );
    }
});
