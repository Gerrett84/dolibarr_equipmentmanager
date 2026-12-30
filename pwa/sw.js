/**
 * Service Worker for Offline PWA
 */

// Module version of these files - shown and compared in the PWA settings (App > Version).
// Keep in sync with modEquipmentManager::$version on every release.
const APP_VERSION = '6.3.10';
const CACHE_NAME = 'equipmentmanager-pwa-v101';
const STATIC_CACHE = 'equipmentmanager-static-v97';

// Files to cache for offline use
const STATIC_FILES = [
    './',
    './index.php',
    './settings.php',
    './app.js',
    './db.js',
    './install.js',
    './update.js',
    './manifest.json.php'
];

// Install event - cache static files
self.addEventListener('install', (event) => {
    // console.log('[SW] Installing...');

    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then(cache => {
                // console.log('[SW] Caching static files');
                return cache.addAll(STATIC_FILES);
            })
            .then(() => self.skipWaiting())
    );
});

// Activate event - clean old caches
self.addEventListener('activate', (event) => {
    // console.log('[SW] Activating...');

    event.waitUntil(
        caches.keys()
            .then(keys => {
                return Promise.all(
                    keys.filter(key => key !== CACHE_NAME && key !== STATIC_CACHE)
                        .map(key => caches.delete(key))
                );
            })
            .then(() => self.clients.claim())
    );
});

// Fetch event - network first with cache fallback
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    // Skip non-GET requests
    if (event.request.method !== 'GET') {
        return;
    }

    // Skip external requests
    if (url.origin !== location.origin) {
        return;
    }

    // The service worker script is read by the update check - never answer it from a cache
    if (url.pathname.endsWith('/sw.js')) {
        return;
    }

    // Dynamic PDF endpoints - always network, never cache
    if (url.pathname.includes('pdf_preview.php') ||
        url.pathname.includes('pdf_proxy.php') ||
        url.pathname.includes('acceptance_protocol.php') ||
        url.pathname.includes('completion_notice.php')) {
        return;
    }

    // API requests - network only (we use IndexedDB for offline data)
    if (url.pathname.includes('/api/')) {
        event.respondWith(
            fetch(event.request)
                .catch(() => {
                    return new Response(
                        JSON.stringify({ error: 'Offline', offline: true }),
                        { headers: { 'Content-Type': 'application/json' } }
                    );
                })
        );
        return;
    }

    // Install metadata (app name, icons) must show backend changes immediately: network first,
    // the cached copy is only the offline fallback
    if (url.pathname.endsWith('manifest.json.php') || url.pathname.endsWith('icon.php')) {
        event.respondWith(
            fetch(event.request, { cache: 'no-store' })
                .then(response => {
                    if (response.ok) {
                        const clone = response.clone();
                        caches.open(STATIC_CACHE).then(cache => cache.put(event.request, clone));
                    }
                    return response;
                })
                .catch(() => caches.match(event.request))
        );
        return;
    }

    // Static files - cache first, then network
    if (url.pathname.includes('/pwa/') ||
        url.pathname.includes('.js') ||
        url.pathname.includes('.css') ||
        url.pathname.includes('.png') ||
        url.pathname.includes('.jpg')) {

        event.respondWith(
            caches.match(event.request)
                .then(cached => {
                    if (cached) {
                        // Return cached, but also update cache in background
                        fetch(event.request)
                            .then(response => {
                                if (response.ok) {
                                    caches.open(STATIC_CACHE)
                                        .then(cache => cache.put(event.request, response));
                                }
                            })
                            .catch(() => {});
                        return cached;
                    }

                    return fetch(event.request)
                        .then(response => {
                            if (response.ok) {
                                const clone = response.clone();
                                caches.open(STATIC_CACHE)
                                    .then(cache => cache.put(event.request, clone));
                            }
                            return response;
                        });
                })
        );
        return;
    }

    // PHP pages - network first with cache fallback
    event.respondWith(
        fetch(event.request)
            .then(response => {
                if (response.ok) {
                    const clone = response.clone();
                    caches.open(CACHE_NAME)
                        .then(cache => cache.put(event.request, clone));
                }
                return response;
            })
            .catch(() => {
                return caches.match(event.request)
                    .then(cached => {
                        if (cached) return cached;

                        // Return offline page for HTML requests
                        return new Response(
                            '<html><body><h1>Offline</h1><p>Bitte verbinden Sie sich mit dem Internet.</p></body></html>',
                            { headers: { 'Content-Type': 'text/html' } }
                        );
                    });
            })
    );
});

// Background sync event
self.addEventListener('sync', (event) => {
    // console.log('[SW] Sync event:', event.tag);

    if (event.tag === 'sync-changes') {
        event.waitUntil(syncChanges());
    }
});

// Sync changes when back online
async function syncChanges() {
    // This will be handled by the main app
    // Just notify all clients
    const clients = await self.clients.matchAll();
    clients.forEach(client => {
        client.postMessage({ type: 'SYNC_READY' });
    });
}

// Message handler
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
    if (event.data && event.data.type === 'GET_VERSION' && event.ports && event.ports[0]) {
        event.ports[0].postMessage({ version: APP_VERSION, cache: CACHE_NAME, static: STATIC_CACHE });
    }
});
