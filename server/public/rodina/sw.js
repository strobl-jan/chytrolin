// Service worker rodinné appky: instalace appky, otevření i při výpadku sítě (poslední verze stránky)
// a upozornění do mobilu (Web Push). API se nikdy necachuje.
const CACHE = 'rodina-v2';
const SHELL = ['/rodina/', '/rodina/app.css', '/rodina/app.js', '/assets/js/ui.js', '/assets/js/icons.js'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).catch(() => {}));
  self.skipWaiting();
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))));
  self.clients.claim();
});
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
  // Vždy nejdřív síť (ať je appka aktuální), při výpadku poslední uložená verze
  e.respondWith(fetch(e.request).then((res) => {
    if (res.ok && (e.request.mode === 'navigate' || SHELL.includes(url.pathname))) {
      const copy = res.clone();
      caches.open(CACHE).then((c) => c.put(e.request.mode === 'navigate' ? '/rodina/' : url.pathname, copy));
    }
    return res;
  }).catch(() => caches.match(e.request.mode === 'navigate' ? '/rodina/' : url.pathname, { ignoreSearch: true })));
});

// Upozornění ze serveru: {title, body, url, tag}
self.addEventListener('push', (e) => {
  let data = {};
  try { data = e.data ? e.data.json() : {}; } catch (err) { data = { body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(data.title || 'Tablet pro mámu', {
    body: data.body || '',
    tag: data.tag || undefined,
    icon: '/rodina/icon-192.png',
    badge: '/rodina/icon-192.png',
    data: { url: data.url || '/rodina/' },
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL(e.notification.data?.url || '/rodina/', self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) {
      if (c.url.startsWith(self.location.origin + '/rodina/')) { c.navigate?.(url); return c.focus(); }
    }
    return self.clients.openWindow(url);
  }));
});
