# PWA — installable web application (Phase 1, rebranded + fixed 2026-12-04)

## What is implemented
- `public/manifest.webmanifest`: name "Insights Editor", short name
  "Insights", `display: standalone`, `orientation: portrait`,
  `theme_color` `#0a0a0a`, `background_color` `#000000` (black + red
  neon brand), `start_url: /dashboard`, `scope: /`, icons 192×192 and
  512×512 in both `any` and `maskable` purposes, generated from the
  user's logo (`public/app-icons/logo.png` — see below).
- `public/sw.js` (CACHE `insight-studio-v4`): install/activate/fetch.
  App-shell caching (offline page, CSS, JS, icons, manifest); static
  assets cache-first; pages network-first with offline fallback to
  `/offline`. No analytics data is cached. Install caches each shell
  entry individually — one failed entry can never fail the whole
  install (see "Root cause" below).
- Dashboard "Install Insights Editor" card: "Add to your home screen
  for the app experience". `public/assets/js/app.js` registers the
  service worker, listens for `beforeinstallprompt` (shows the Install
  button and triggers the browser prompt), `appinstalled`, and
  `(display-mode: standalone)` (shows "Installed" state).
- `views/offline.php`: offline fallback page.
- Layout links the manifest, sets `theme-color` (dark `#0a0a0a`),
  favicon (`/favicon.ico`, `/app-icons/favicon.png`) and Apple touch
  icon (`/app-icons/apple-touch-icon.png`, 180×180).
- Login/setup/key-created/offline brand mark uses the logo
  (`/app-icons/icon-192.png`).

## Brand / logo
- Logo source (user-sent, 2026-12-04): `public/app-icons/logo.png`
  (square, black background, red/purple/cyan neon, TikTok + Instagram
  marks, growth chart, "Insights" + "Editor" pill). Derived files in
  the same directory: `icon-192.png`, `icon-512.png` (purpose `any`),
  `icon-maskable-192.png`, `icon-maskable-512.png` (purpose
  `maskable`, logo at 80% centred on black = maskable safe zone),
  `apple-touch-icon.png` (180×180), `favicon.png` (48×48);
  `public/favicon.ico` (multi-size 16/32/48).
- **When the user sends a new logo:** replace `public/app-icons/logo.png`
  and re-run `/tmp/gen-icons.py` (regenerates all derived sizes from
  the new source), then update the manifest only if the name changes.
  Do NOT put icons back under `public/icons/` — see root cause below.

## Root cause — install broken on the live site (2026-12-04)
- The user proved on his phone (Chrome → "Install and create
  shortcut"): "This app cannot be installed."
- Live probe: `/manifest.webmanifest` 200 (correct MIME),
  `/sw.js` 200 — but **every `/icons/*.png` returned 404**, while
  `/assets/*` served fine and `/icons/` returned 403 (directory
  exists). The files were in the repo AND in the deployed image.
- Cause: **Apache's built-in `/icons/` Alias** (Debian default,
  `/usr/share/apache2/icons/`) hijacks every `/icons/*` request
  before `.htaccess`/the front controller ever sees it, so Apache
  looked for the icons in `/usr/share/apache2/icons/` and 404'd.
- Second defect, same incident: the SW used `caches.addAll(SHELL)`,
  which fails the WHOLE install if any single entry 404s — so on the
  live site the service worker could never activate either. Chrome
  therefore saw no icons AND no service worker: not installable.
- Fix: icons moved to `public/app-icons/` (no Apache alias for that
  path); SW install caches entries individually; CACHE bumped v2→v3
  so phones drop the old worker. Verified locally with headless
  Chromium + CDP `Page.getInstallabilityErrors` (zero errors in a
  non-incognito profile; `beforeinstallprompt` listener armed) — see
  PROGRESS.md "PWA fix" entry.

## Test results (2026-12-04, local)
- Manifest parses as JSON and has all required fields (checked with
  Python `json.load`): name "Insights Editor", short_name "Insights",
  display standalone, orientation portrait, theme/background
  `#0a0a0a`/`#000000`, start_url `/dashboard`, scope `/`, 4 icons.
- Icons verified with `getimagesize`: 192×192 and 512×512, both
  purposes, real PNGs at the declared sizes.
- HTTP smoke test: manifest served 200 with
  `application/manifest+json`; `sw.js` served 200
  `application/javascript`; `/offline` served 200; 512 icon + favicon
  served 200.
- `app.js` contains service-worker registration,
  `beforeinstallprompt`, `appinstalled`, and standalone detection.
- Dashboard contains the Install card and button (smoke test checks
  the dashboard renders; the button is hidden until the browser fires
  `beforeinstallprompt`).

## NOT verified (needs a real device/browser)
- The actual install prompt tap, Add to Home Screen on a phone, and
  standalone launch with splash screen. The user's phone will confirm
  after the deploy.

## Round 22 — shell staleness (2026-12-04)
- Loop test 21 re-reported the already-fixed round-21 bugs (curve
  table not sorting on add, preview labels lagging one render) — but
  the live `app.js` fetched with curl (no service worker involved)
  was byte-identical to the repo's round-21 file (same md5) and DID
  contain the fixes (`focusin` → `flushPendingSorts`,
  `refreshPreviews()` in the editor focusout handler). The loop-test
  browser was running the CACHED round-20 `app.js`: round 21 changed
  `app.js` but left the SW cache name at v3, and Chrome checks for a
  new worker at most once every 24h on its own — so the old worker
  kept serving the old shell.
- Fix, two layers: (1) CACHE bumped v3→v4, so the new worker is
  found as soon as Chrome checks; (2) `app.js` now calls
  `registration.update()` right after registering, which bypasses
  Chrome's 24h soft-update throttle — the new worker installs,
  `skipWaiting` + `clients.claim` take over, and the NEXT navigation
  serves the fresh shell. There is deliberately NO forced reload on
  `controllerchange`: a reload mid-edit would lose unsaved Editor Mode
  work.
- RULE (pinned by the `pwa: shell hashes` check in
  `tests/run_tests.php`): any change to `public/assets/js/app.js` or
  `public/assets/css/app.css` MUST bump the CACHE version in
  `public/sw.js` AND record the new md5 hashes in the test — the
  check fails the moment the shell changes without the bump, so this
  staleness can never recur silently. (The old note about \"wait /
  reload once and retry\" no longer applies once v4 + `update()` are
  live: the update is picked up on the next page load.)
