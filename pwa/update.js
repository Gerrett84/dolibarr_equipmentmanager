/* Version check and app update shared by the PWA pages (start page hint, settings > App & Version).
 * The server version is read from a fresh copy of sw.js (APP_VERSION + cache names),
 * the running version from the page itself and from the active service worker. */
(function () {
    // Version of the running service worker: null = none, {} = older worker without version info
    async function running() {
        if (!('serviceWorker' in navigator)) return null;
        const reg = await navigator.serviceWorker.getRegistration();
        const sw = reg && (reg.active || reg.waiting || reg.installing);
        if (!sw) return null;
        return new Promise(resolve => {
            const ch = new MessageChannel();
            const timer = setTimeout(() => resolve({}), 1500);
            ch.port1.onmessage = (e) => { clearTimeout(timer); resolve(e.data || {}); };
            sw.postMessage({ type: 'GET_VERSION' }, [ch.port2]);
        });
    }

    async function appCaches() {
        if (!('caches' in window)) return [];
        return (await caches.keys()).filter(k => k.indexOf('equipmentmanager-') === 0);
    }

    async function server() {
        try {
            const res = await fetch('sw.js?check=' + Date.now(), { cache: 'no-store' });
            if (!res.ok) return null;
            const text = await res.text();
            const pick = (name) => (text.match(new RegExp(name + "\\s*=\\s*'([^']+)'")) || [])[1] || null;
            const info = { version: pick('APP_VERSION'), cache: pick('CACHE_NAME'), static: pick('STATIC_CACHE') };
            return info.version ? info : null;
        } catch (e) {
            return null;
        }
    }

    // pageVersion: module version the current page was rendered with.
    // current: true / false, or null when the server could not be reached
    async function check(pageVersion) {
        const [local, names, srv] = await Promise.all([running(), appCaches(), server()]);
        let current = null;
        if (srv) {
            const swCurrent = !local || (local.version === srv.version && local.cache === srv.cache && local.static === srv.static);
            current = pageVersion === srv.version && swCurrent;
        }
        return { local: local, caches: names, server: srv, current: current, secure: !!window.isSecureContext };
    }

    // Reload the app with fresh files. Offline data (IndexedDB) is not touched.
    // Returns false (and changes nothing) when the server is not reachable.
    async function apply() {
        if (!(await server())) return false;
        try {
            const names = await appCaches();
            await Promise.all(names.map(n => caches.delete(n)));
            const reg = 'serviceWorker' in navigator ? await navigator.serviceWorker.getRegistration() : null;
            if (reg) {
                await reg.update();
                const sw = reg.installing || reg.waiting;
                if (sw) {
                    sw.postMessage({ type: 'SKIP_WAITING' });
                    await new Promise(resolve => {
                        const timer = setTimeout(resolve, 5000);
                        sw.addEventListener('statechange', () => {
                            if (sw.state === 'activated') { clearTimeout(timer); resolve(); }
                        });
                    });
                }
            }
        } catch (e) {
            console.error('Update error:', e);
        }
        window.location.replace('index.php?_=' + Date.now());
        return true;
    }

    window.emUpdate = { check: check, apply: apply };
})();
