// Service worker rodinné appky: jen aby šla appka nainstalovat a otevřít i při výpadku sítě
// (ukáže poslední verzi stránky). API se nikdy necachuje. Později sem přibydou notifikace (Web Push).
const CACHE = 'rodina-v1';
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
