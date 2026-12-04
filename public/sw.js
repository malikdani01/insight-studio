// Insights Editor — service worker (Phase 1 PWA).
// App-shell caching + offline fallback. Authenticated pages are
// network-first so the user never sees a stale signed-in page; static
// assets are cache-first. No analytics data is cached.
// Round 19: CACHE v2 — the board CSS/JS changed (sticky header +
// tabs, fluid auto-fit, duration badge, grouped cities), so the old
// v1 shell must be dropped; otherwise a phone keeps the pre-round-19
// stylesheet from its cache.
// PWA fix (2026-12-04): CACHE v3 — two changes. (1) Icons moved from
// the old "icons" directory to "app-icons": Apache's built-in icons
// Alias (Debian default, pointing at the system apache2 icons dir)
// hijacks every request under that old path on Render, so the manifest
// icons 404'd live and Chrome refused to install ("This app cannot be
// installed"), even though the files were in the repo and in the image.
// (2) Install is now resilient: the old caches.addAll() fails the
// WHOLE install if any single entry 404s, which used to leave the
// phone with no active service worker at all. Each shell entry is now
// cached individually and a failed entry is skipped (logged), so one
// missing file can never kill the worker.
const CACHE = 'insight-studio-v3';
const SHELL = [
  '/offline',
  '/assets/css/app.css',
  '/assets/js/app.js',
  '/app-icons/icon-192.png',
  '/app-icons/icon-512.png',
  '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE)
      .then((c) =>
        Promise.all(
          SHELL.map((url) =>
            c.add(url).catch((err) => console.warn('[sw] shell cache skipped', url, err))
          )
        )
      )
      .then(() => self.skipWaiting())
  );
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
  if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/app-icons/') || url.pathname === '/manifest.webmanifest') {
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
