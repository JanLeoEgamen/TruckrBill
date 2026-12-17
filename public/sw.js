/*
 * The service worker of the installed app (registered by resources/js/ui/pwa.js).
 *
 * It does two things and nothing else:
 *   1. /build/* (the hashed CSS and JS, which never change under one name) are kept after the first visit and
 *      served from the device, so the app opens fast on a weak signal;
 *   2. a page that cannot be reached shows /offline instead of the browser's dinosaur.
 *
 * What it must NOT do: keep a page, a table feed or any reply of the app. Those hold a company's trips and
 * bills and change all the time, and a phone may be shared. So every other request goes straight to the network
 * (it is not even handled here), and only the offline page and the built assets are ever stored.
 *
 * Plain JavaScript on purpose (no Vite, no library): it is one file at the root so that its scope is the whole
 * site. Change VERSION when this file's behaviour or /offline changes; the browser installs the new worker by
 * itself, because it compares this file byte for byte.
 */
const VERSION = 'v2';
const SHELL = 'truckrbill-shell-' + VERSION;
const ASSETS = 'truckrbill-assets-' + VERSION;
const OFFLINE = '/offline';

self.addEventListener('install', (event) => {
    // `reload`: take the page from the server, not from the browser's own cache.
    event.waitUntil(
        caches.open(SHELL)
            .then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' })))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((names) => Promise.all(names
                .filter((name) => name.startsWith('truckrbill-') && name !== SHELL && name !== ASSETS)
                .map((name) => caches.delete(name))))
            // Ask for a page while this worker is still starting, so opening the app does not wait for both in turn.
            .then(() => self.registration.navigationPreload?.enable())
            .then(() => self.clients.claim())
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

    // A full page load: the network, or the offline page when there is none. A reply that is an error page
    // (500, 406 ...) is still the server's answer and is shown as it is.
    if (request.mode === 'navigate') {
        event.respondWith(
            Promise.resolve(event.preloadResponse)
                .then((preloaded) => preloaded || fetch(request))
                .catch(() => caches.match(OFFLINE).then((page) => page || Response.error()))
        );

        return;
    }

    // A built asset: its name carries a hash of its content, so a stored copy is never out of date.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.open(ASSETS).then((cache) => cache.match(request).then((hit) => {
                if (hit) {
                    return hit;
                }

                return fetch(request).then((reply) => {
                    if (reply.ok) {
                        cache.put(request, reply.clone());
                    }

                    return reply;
                });
            }))
        );
    }
});
