/*
 * Service worker de ST Pro (docs/modulos/ordenes-de-trabajo.md 9).
 *
 * Solo guarda recursos estáticos que no son privados: los assets con hash de
 * /build/assets/ (inmutables), los íconos de la app y las fuentes. Todo lo
 * demás (páginas, respuestas de Inertia, JSON, PDF, la página pública) va a la
 * red y nunca se guarda. Si una navegación falla por falta de red, muestra
 * offline.html.
 */
const VERSION = 'stpro-v1';
const STATIC_CACHE = `${VERSION}-static`;
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.add(OFFLINE_URL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => !key.startsWith(VERSION)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

function isCacheable(url) {
    return (
        url.pathname.startsWith('/build/assets/') ||
        /^\/pwa\/icon-\d+\.png$/.test(url.pathname) ||
        url.hostname === 'fonts.bunny.net' ||
        /\.(woff2?|ttf)$/.test(url.pathname)
    );
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (isCacheable(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) =>
                cache.match(request).then(
                    (hit) =>
                        hit ||
                        fetch(request).then((response) => {
                            if (response.ok) {
                                cache.put(request, response.clone());
                            }

                            return response;
                        }),
                ),
            ),
        );

        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
    }
});
