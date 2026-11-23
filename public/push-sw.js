self.addEventListener('push', (event) => {
    const data = event.data?.json() ?? {};
    event.waitUntil(self.registration.showNotification(data.title ?? 'H2O', {
        icon: '/app-icon-192.png',
        data: { path: data.path ?? '/app' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.path ?? '/app', self.location.origin);
    if (url.origin !== self.location.origin) return;
    event.waitUntil(self.clients.openWindow(url.href));
});
