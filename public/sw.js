// Insight Studio — service worker (Phase 1 PWA).
// App-shell caching + offline fallback. Authenticated pages are
// network-first so the user never sees a stale signed-in page; static
// assets are cache-first. No analytics data is cached.
// Round 19: CACHE v2 — the board CSS/JS changed (sticky header +
// tabs, fluid auto-fit, duration badge, grouped cities), so the old
// v1 shell must be dropped; otherwise a phone keeps the pre-round-19
// stylesheet from its cache.
const CACHE = 'insight-studio-v2';
const SHELL = [
  '/offline',
  '/assets/css/app.css',
  '/assets/js/app.js',
  '/icons/icon-192.png',
  '/icons/icon-512.png',
  '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Static assets: cache-first.
  if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/icons/') || url.pathname === '/manifest.webmanifest') {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        const copy = res.clone();
        caches.open(CACHE).then((c) => c.put(req, copy));
        return res;
      }))
    );
    return;
  }

  // Pages: network-first, offline fallback.
  event.respondWith(
    fetch(req).then((res) => {
      if (res.ok && (req.mode === 'navigate' || req.destination === 'document')) {
        const copy = res.clone();
        caches.open(CACHE).then((c) => c.put(req, copy));
      }
      return res;
    }).catch(() => caches.match(req).then((hit) => hit || caches.match('/offline')))
  );
});
