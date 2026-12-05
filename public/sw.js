/* El-Tarek Sales Portal Service Worker (Web Push + PWA Navigation)
 *
 * Intentionally registers NO `fetch` event listener so the browser natively handles
 * all HTTP requests (POST/PUT/DELETE, /sales/login, /sales/logout, /admin/*,
 * /livewire/*, and dynamic HTML navigations) without any risk of stale cache or
 * interrupted auth redirects.
 */

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    // Purge any legacy caches from previous deployments so stale/failed responses are never served
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.map((key) => caches.delete(key))))
            .catch(() => {})
            .then(() => self.clients.claim())
    );
});

self.addEventListener('push', (event) => {
    if (!event.data) {
        return;
    }

    let payload = {};
    try {
        payload = event.data.json();
    } catch (e) {
        payload = {
            title: 'تحديث جديد في قائمة الأسعار',
            body: event.data.text(),
        };
    }

    const title = payload.title || 'تحديث جديد - الطارق للسيارات';
    const data = Object.assign({ url: '/sales' }, payload.data || {});
    if (payload.url && !data.url) {
        data.url = payload.url;
    }

    const options = {
        body: payload.body || '',
        icon: payload.icon || '/images/icons/icon-192x192.png',
        badge: payload.badge || '/images/icons/icon-192x192.png',
        tag: payload.tag || 'eltarek-price-update',
        renotify: true,
        dir: payload.dir || 'rtl',
        lang: payload.lang || 'ar',
        vibrate: payload.vibrate || [120, 60, 120],
        data: data,
    };

    if (Array.isArray(payload.actions) && payload.actions.length > 0) {
        options.actions = payload.actions;
    }

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl = (event.notification.data && event.notification.data.url)
        ? event.notification.data.url
        : '/sales';
    const targetUrl = new URL(rawUrl, self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
            for (const client of windowClients) {
                if (client.url && client.url.startsWith(self.location.origin)) {
                    const focusPromise = typeof client.focus === 'function' ? client.focus() : Promise.resolve(client);
                    return focusPromise.then(() => {
                        if (typeof client.navigate === 'function') {
                            return client.navigate(targetUrl);
                        }
                        return self.clients.openWindow(targetUrl);
                    });
                }
            }

            if (typeof self.clients.openWindow === 'function') {
                return self.clients.openWindow(targetUrl);
            }

            return null;
        })
    );
});
