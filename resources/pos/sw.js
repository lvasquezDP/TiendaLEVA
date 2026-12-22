// Service worker del POS (/pos/). Cachea el shell y los assets versionados de
// Vite para permitir abrir el POS sin red. Los datos de negocio viven en IndexedDB.

const CACHE_VERSION = 'v3';
const CACHE_NAME = `tiendaleva-pos-shell-${CACHE_VERSION}`;
const SHELL_URL = '/pos';
const PRECACHE_URLS = [SHELL_URL, '/pos/manifest.webmanifest', '/pos/icon.svg'];

async function precacheShell() {
    const cache = await caches.open(CACHE_NAME);

    await Promise.all(
        ['/pos/manifest.webmanifest', '/pos/icon.svg'].map((url) =>
            cache.add(url).catch(() => undefined),
        ),
    );

    try {
        const response = await fetch(SHELL_URL, { cache: 'reload' });

        if (!response.ok) {
            return;
        }

        const html = await response.clone().text();

        await cache.put(SHELL_URL, response);

        // Extrae los assets versionados de Vite referenciados por el HTML para
        // que la primera carga ya quede disponible sin red.
        const assets = Array.from(new Set(html.match(/\/build\/[^"'\s<>]+/g) ?? []));

        await Promise.all(
            assets.map((url) => cache.add(url).catch(() => undefined)),
        );
    } catch {
        // Sin red durante la instalación: se reintentará en la próxima navegación.
    }
}

self.addEventListener('install', (event) => {
    event.waitUntil(precacheShell().catch(() => undefined));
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

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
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
                        if (response.ok) {
                            const copy = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                        }
                        return response;
                    }),
            ),
        );
        return;
    }

    if (PRECACHE_URLS.includes(url.pathname)) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ??
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                        }
                        return response;
                    }),
            ),
        );
    }
});
