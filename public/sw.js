const CACHE_NAME = 'fiducia-africa-static-v2';
const PRECACHE_URLS = [
    '/offline.html',
    '/favicon.png',
    '/images/logo.png',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];
const STATIC_PATH_PREFIXES = ['/build/assets/', '/images/', '/icons/'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('fiducia-africa-') && key !== CACHE_NAME)
                    .map((key) => caches.delete(key)),
            ))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match('/offline.html')),
        );
        return;
    }

    if (STATIC_PATH_PREFIXES.some((prefix) => url.pathname.startsWith(prefix)) || url.pathname === '/favicon.png') {
        const update = fetch(request).then((response) => {
            if (response.ok && response.type === 'basic') {
                return caches.open(CACHE_NAME).then((cache) => cache.put(request, response.clone())).then(() => response);
            }
            return response;
        });
        event.waitUntil(update.then(() => undefined).catch(() => undefined));
        event.respondWith(
            caches.open(CACHE_NAME).then(async (cache) => {
                const cached = await cache.match(request);
                return cached || update;
            }),
        );
    }
});
