/* Lance ao Vivo service worker: goal alerts (Web Push) only. */

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) =>
    event.waitUntil(self.clients.claim()),
);

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = {
            title: 'Lance ao Vivo',
            body: event.data ? event.data.text() : '',
        };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Lance ao Vivo', {
            body: data.body || '',
            icon: data.icon || '/icon-192.png',
            badge: '/icon-192.png',
            tag: data.tag,
            renotify: true,
            data: { url: data.url || '/' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(
        event.notification.data?.url || '/',
        self.location.origin,
    ).href;

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find((w) => w.url === url);
                return open ? open.focus() : self.clients.openWindow(url);
            }),
    );
});
