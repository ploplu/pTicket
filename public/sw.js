/*
 * Service worker for the installable web app. Deliberately minimal:
 * pages and API responses are never cached (they hold private ticket data
 * and are per user); only the public stylesheet/script and the offline page
 * are kept, so the app can show "no connection" instead of a browser error.
 */
const CACHE = 'helpdesk-v1';
const OFFLINE = '/offline.html';
const STATIC = ['/css/app.css', '/js/app.js', OFFLINE];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET' || new URL(request.url).origin !== self.location.origin) {
        return;
    }

    // Pages: always from the network; the offline page when there is none.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
        return;
    }

    // The few static files: network first (stays current after an update), cache when offline.
    const path = new URL(request.url).pathname;
    if (STATIC.includes(path)) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE).then((cache) => cache.put(path, copy));
                    }
                    return response;
                })
                .catch(() => caches.match(path))
        );
    }
});
