// Cache only the public files needed for the offline notice.
const CACHE_PREFIX = 'assocmap-offline-';
// Increment this version whenever a cached fallback asset changes.
const CACHE_NAME = `${CACHE_PREFIX}v8`;

const OFFLINE_FILES = [
    '/offline.html',
    '/css/pwa-offline.css',
    '/css/pwa-ui.css',
    '/js/pwa-offline.js',
    '/js/pwa-register.js',
    '/icons/icon-192.png',
    '/images/offline/admin-fixing.png',
    '/images/offline/settings-icon.png',
];

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);
        // Never save a redirected or personalized response as a public asset.
        await Promise.all(OFFLINE_FILES.map(async path => {
            const response = await fetch(path, { credentials: 'omit', redirect: 'error', cache: 'reload' });
            if (!response.ok || response.redirected) throw new Error('Offline asset unavailable');
            await cache.put(path, response);
        }));
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();

        await Promise.all(
            names
                .filter(name => (name.startsWith(CACHE_PREFIX) || name.startsWith('assocmap-public-')) && name !== CACHE_NAME)
                .map(name => caches.delete(name))
        );

        await self.clients.claim();
    })());
});

self.addEventListener('message', event => {
    if (event.data?.type === 'SKIP_WAITING') {
        event.waitUntil(self.skipWaiting());
    }
});

self.addEventListener('fetch', event => {
    const request = event.request;

    if (request.url && new URL(request.url).origin !== self.location.origin) return;

    // Serve only the explicitly listed public offline assets from cache.
    if (request.method === 'GET' && request.url) {
        const path = new URL(request.url).pathname;

        if (OFFLINE_FILES.includes(path) && request.mode !== 'navigate') {
            event.respondWith(
                caches.open(CACHE_NAME).then(async cache => {
                    return (await cache.match(path)) || fetch(request);
                })
            );
            return;
        }
    }

    if (request.mode !== 'navigate') return;

    // Send navigation requests once; never save or replay a form submission.
    event.respondWith(
        fetch(request).catch(async () => {
            const fallback = await (await caches.open(CACHE_NAME)).match('/offline.html');
            if (!fallback) return Response.error();
            return new Response(await fallback.text(), {
                status: 503,
                headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
            });
        })
    );
});
