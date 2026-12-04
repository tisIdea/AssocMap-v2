// Provides the offline fallback without caching private pages.
const CACHE_PREFIX = 'assocmap-offline-';
const CACHE_NAME = `${CACHE_PREFIX}v1`;
const OFFLINE_FILES = ['/offline.html', '/css/pwa-offline.css', '/icons/icon-192.png'];

self.addEventListener('install', event => {
    // Precache only the public files needed to explain that the online app is unavailable.
    event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(OFFLINE_FILES)));
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names
            .filter(name => name.startsWith(CACHE_PREFIX) && name !== CACHE_NAME)
            .map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', event => {
    // An update waits until the user chooses to reload, protecting unfinished forms.
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET' || event.request.mode !== 'navigate') return;

    // Always fetch real pages online. Never store authenticated HTML, API data, or uploads.
    event.respondWith(fetch(event.request).catch(async () => {
        return (await caches.match('/offline.html')) || Response.error();
    }));
});
