// Bump this version whenever a precached asset changes.
const CACHE_NAME = 'assocmap-public-v10';
const APP_URL = new URL('./', self.location.href);
const OFFLINE_URL = new URL('offline.html', APP_URL).href;
const PUBLIC_ASSETS = [
    'offline.html',
    'css/pwa-offline.css',
    'css/pwa-ui.css',
    'js/pwa-offline.js',
    'images/offline/admin-fixing.png',
    'images/offline/settings-icon.png',
    'manifest.webmanifest',
    'pwa-icons/icon-192.png',
].map((path) => new URL(path, APP_URL).href);

async function cachePublicAsset(cache, url) {
    const response = await fetch(url, { cache: 'reload', credentials: 'omit', redirect: 'error' });
    if (!response.ok || response.redirected) throw new Error('Public asset unavailable.');
    await cache.put(url, response);
}

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);
        await Promise.all(PUBLIC_ASSETS.map((url) => cachePublicAsset(cache, url)));
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        const obsolete = names.filter((name) => /^assocmap(?:[-_:]|$)/i.test(name) && name !== CACHE_NAME);
        await Promise.all(obsolete.map((name) => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') event.waitUntil(self.skipWaiting());
});

async function offlineResponse() {
    const cache = await caches.open(CACHE_NAME);
    const offline = await cache.match(OFFLINE_URL);
    const body = offline
        ? (await offline.text()).replace('<head>', `<head><base href="${APP_URL.href}">`)
        : 'You’re offline. Reconnect to continue.';
    return new Response(body, {
        status: 503,
        headers: {
            'Content-Type': offline ? 'text/html; charset=utf-8' : 'text/plain; charset=utf-8',
            'Cache-Control': 'no-store',
        },
    });
}

async function networkOnly(request) {
    try {
        return await fetch(request, {
            cache: 'no-store',
            referrer: request.referrer,
            referrerPolicy: request.referrerPolicy,
        });
    } catch {
        if (request.mode === 'navigate') return offlineResponse();
        return Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (new URL(request.url).origin !== APP_URL.origin) return;

    if (request.method !== 'GET') {
        event.respondWith(networkOnly(request));
        return;
    }

    if (PUBLIC_ASSETS.includes(request.url)) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);
            return (await cache.match(request)) || fetch(request, { cache: 'no-store' });
        })());
        return;
    }

    event.respondWith(networkOnly(request));
});
