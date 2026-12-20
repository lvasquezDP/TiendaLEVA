// Service worker base del POS (/pos/). Cachea el shell y los assets de build
// para que la app abra sin red. Las ventas offline y el outbox llegan en la
// Tanda 4A; por ahora este archivo solo cubre navegación y assets estáticos.

const CACHE_NAME = 'tiendaleva-pos-shell-v1';
const SHELL_URL = '/pos';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            .then((cache) => cache.add(SHELL_URL))
            .catch(() => undefined)
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key.startsWith('tiendaleva-pos-shell-') && key !== CACHE_NAME)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // La API siempre va a red; los datos viven en IndexedDB.
    if (url.pathname.startsWith('/api/')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(SHELL_URL, copy));
                    return response;
                })
                .catch(() => caches.match(SHELL_URL).then((cached) => cached ?? Response.error())),
        );
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ??
                    fetch(request).then((response) => {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                        return response;
                    }),
            ),
        );
    }
});
