const CACHE_NAME = 'skj-staff-shell-v2';
self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll([
    './manifest.webmanifest', './public/assets/images/pwa-192.png', './public/assets/images/pwa-512.png'
  ])));
  self.skipWaiting();
});
self.addEventListener('activate', (event) => {
  event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))));
  self.clients.claim();
});
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (_) {}
  const badgeUpdate = (async () => {
    let count = Number(data.badgeCount);
    try {
      const response = await fetch(new URL('chat/queue?filter=active', self.registration.scope), {
        credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' }
      });
      if (response.ok && !response.redirected) {
        const latest = await response.json();
        if (Number.isFinite(Number(latest.stats?.unread))) count = Number(latest.stats.unread);
      }
    } catch (_) { /* Use the count delivered with the push when offline. */ }
    if (!Number.isFinite(count) || count < 0) return;
    try {
      if (count > 0 && 'setAppBadge' in self.navigator) await self.navigator.setAppBadge(count);
      else if (count === 0 && 'clearAppBadge' in self.navigator) await self.navigator.clearAppBadge();
    } catch (_) { /* Badge support varies by device. */ }
  })();
  event.waitUntil(Promise.all([badgeUpdate, self.registration.showNotification(data.title || 'ข้อความใหม่จาก SKJ Live Chat', {
    body: data.body || 'มีข้อความใหม่จากผู้ติดต่อ',
    icon: './public/assets/images/pwa-192.png',
    badge: './public/assets/images/pwa-192.png',
    data: { url: data.url || './chat/desk' },
    tag: 'skj-incoming-chat',
    renotify: true
  })]));
});
self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET' || new URL(event.request.url).origin !== self.location.origin) return;
  if (event.request.mode === 'navigate') return;
  event.respondWith(fetch(event.request).catch(() => caches.match(event.request)));
});
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
    const target = new URL(event.notification.data.url || './chat/desk', self.registration.scope).href;
    for (const client of clients) if ('focus' in client) { client.navigate(target); return client.focus(); }
    return self.clients.openWindow(target);
  }));
});
