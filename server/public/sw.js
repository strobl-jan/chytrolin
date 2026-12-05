/*
 * Service worker – drží „shell“ aplikace offline a poslední odpovědi API.
 * Registruje se jako /sw.js?v=<verze>; nová verze = nová cache.
 *
 * Strategie:
 *  - soubory aplikace (HTML, CSS, JS, ikony): z cache, aktualizace s novou verzí
 *  - GET /api/*: nejdřív síť (timeout 8 s), při chybě poslední uložená odpověď
 *    s hlavičkou X-Chytrolin-Offline: 1 (aplikace pak ukáže banner „Bez internetu“)
 */
const VERSION = new URL(self.location).searchParams.get('v') || 'dev';
const SHELL_CACHE = 'chytrolin-shell-' + VERSION;
const API_CACHE = 'chytrolin-api';
const API_TIMEOUT_MS = 8000;

const SHELL_FILES = [
  '/',
  '/assets/css/app.css',
  '/assets/js/app.js',
  '/assets/js/api.js',
  '/assets/js/ui.js',
  '/assets/js/icons.js',
  '/assets/js/bridge.js',
  '/assets/js/kiosk.js',
  '/assets/js/assistant.js',
  '/assets/js/voice/wake.js',
  '/assets/js/voice/matcher.js',
  '/assets/js/voice/recorder.js',
  '/assets/js/voice/distractors.js',
  '/assets/js/voice/mic-worklet.js',
  '/assets/fonts/inter-latin.woff2',
  '/assets/fonts/inter-latin-ext.woff2',
  '/assets/js/player.js',
  '/assets/js/sidebar.js',
  '/assets/js/alerts.js',
  '/assets/js/avatar.js',
  '/assets/js/idle.js',
  '/assets/js/reminders.js',
  '/assets/js/speech.js',
  '/assets/js/sound.js',
  '/assets/js/modules/home.js',
  '/assets/js/modules/weather.js',
  '/assets/js/modules/calendar.js',
  '/assets/js/modules/event-form.js',
  '/assets/js/modules/recipes.js',
  '/assets/js/modules/recipe.js',
  '/assets/js/modules/cooking.js',
  '/assets/js/modules/screensaver.js',
  '/assets/js/modules/news.js',
  '/assets/js/modules/ideas.js',
  '/assets/js/modules/radar.js',
  '/assets/js/modules/radio.js',
  '/assets/js/modules/videos.js',
  '/assets/js/modules/family.js',
  '/assets/js/messages.js',
  '/assets/js/reply.js',
  '/assets/js/morning.js',
  '/assets/js/modules/shopping.js',
];

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(SHELL_CACHE);
    // cache: 'reload' → obejít HTTP cache prohlížeče, ať máme opravdu novou verzi
    await Promise.all(SHELL_FILES.map(async (url) => {
      try {
        const res = await fetch(new Request(url, { cache: 'reload', credentials: 'same-origin' }));
        if (res.ok) await cache.put(url, res);
      } catch (e) { /* offline při instalaci – zkusíme příště */ }
    }));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys
      .filter((k) => k.startsWith('chytrolin-shell-') && k !== SHELL_CACHE)
      .map((k) => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== self.location.origin) return;
  if (url.pathname.startsWith('/admin/')) return; // admin offline nepotřebujeme

  if (url.pathname.startsWith('/api/')) {
    if (url.pathname === '/api/version.php') return; // vždy jen ze sítě
    if (['/api/recipe_photo.php', '/api/photo.php', '/api/radar_img.php', '/api/background.php', '/api/library_file.php', '/api/message_audio.php'].includes(url.pathname)) return; // obrázky řeší HTTP cache
    event.respondWith(apiNetworkFirst(req));
    return;
  }

  if (req.mode === 'navigate') {
    event.respondWith(navigateNetworkFirst(req));
    return;
  }

  // Soubory aplikace: cache podle cesty (bez ?v=), jinak síť
  event.respondWith((async () => {
    // Stránka nové verze (?v=jiná) nesmí dostat soubory staré verze z cache
    const v = url.searchParams.get('v');
    if (v && v !== VERSION) return fetch(req);
    const cache = await caches.open(SHELL_CACHE);
    const hit = await cache.match(url.pathname);
    if (hit) return hit;
    return fetch(req);
  })());
});

async function navigateNetworkFirst(req) {
  try {
    const res = await fetchWithTimeout(req, API_TIMEOUT_MS);
    if (res.ok) {
      const cache = await caches.open(SHELL_CACHE);
      cache.put('/', res.clone());
    }
    return res;
  } catch (e) {
    const cache = await caches.open(SHELL_CACHE);
    return (await cache.match('/')) || new Response('Bez internetu', { status: 503 });
  }
}

async function apiNetworkFirst(req) {
  const cache = await caches.open(API_CACHE);
  try {
    const res = await fetchWithTimeout(req, API_TIMEOUT_MS);
    if (res.ok) cache.put(req, res.clone());
    return res;
  } catch (e) {
    const hit = await cache.match(req);
    if (!hit) {
      return new Response(JSON.stringify({ error: 'Bez internetu' }), {
        status: 503,
        headers: { 'Content-Type': 'application/json', 'X-Chytrolin-Offline': '1' },
      });
    }
    const headers = new Headers(hit.headers);
    headers.set('X-Chytrolin-Offline', '1');
    return new Response(await hit.blob(), { status: 200, headers });
  }
}

function fetchWithTimeout(req, ms) {
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), ms);
  return fetch(req, { signal: ctrl.signal }).finally(() => clearTimeout(timer));
}
