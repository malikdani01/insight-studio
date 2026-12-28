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
// Round 22 (2026-12-04): CACHE v4 — the shell (app.js/app.css) MUST
// be re-cached on EVERY deploy that touches it. Round 21 changed
// app.js but left the cache name at v3, so the loop-test browser kept
// serving the CACHED round-20 app.js from the old worker (Chrome
// checks for a new worker at most once/24h on its own) and loop test
// 21 re-reported the already-fixed bugs as still failing. RULE: any
// change to public/assets/js/app.js or public/assets/css/app.css MUST
// bump this version AND update the recorded shell hashes in
// tests/run_tests.php (the 'pwa: shell hashes' check fails otherwise).
// The app also calls registration.update() on boot (see app.js),
// which bypasses Chrome's 24h soft-update throttle, so the new worker
// is found promptly; it takes over on the NEXT navigation (no forced
// reload — a reload mid-edit would lose unsaved Editor Mode work).
// Round 23 (2026-12-04): CACHE v5 — app.js changed again (in-page
// confirm dialog, form Generate gate, remove-review-media), so the
// version + hashes bump together per the rule above.
// Section matching 1 (2026-12-04): CACHE v6 — app.js gained the
// Catmull-Rom pctCurve smoothing + viewBox-height math, and app.css
// gained the header / Key metrics / Retention matching rules.
// Round 25 (2026-12-04): CACHE v7 — app.css only: Overview density
// (inter-card gaps 16px -> 8px, tabs bottom margin 16px -> 8px,
// board-page + no-chrome bottom padding 24px -> 0).
// Round 26 (2026-12-04): CACHE v8 — app.js gained the instant
// client-side tab/tile switcher (no navigation on tab taps) and
// app.css gained the no-tap-highlight rule; the board template now
// renders all four tabs in one page.
// Round 27 (2026-12-04): CACHE v9 — app.js changed (conditional
// delta preview, gender legend name/pct mirror, donut full-circle
// dasharray + #0374d8) and app.css changed (Viewers first-3-sections
// scoped matching). Bump + record hashes together, per the rule above.
// Round 28 (2026-12-04): app.css changed (Viewers Age card scoped
// matching) — v10 + new app.css hash; app.js unchanged.
// Round 29 (2026-12-04): app.js changed (bottom sheets now stack —
//   one layer per open sheet, no body overflow lock) and app.css
//   changed (Locations card scoped matching + sheet system: 0.50
//   backdrop, 10px corners, compact head, muted Others text, city
//   rows) — v11 + new hashes for both.
// Round 30 (2026-12-04): app.js changed (scrubber --fill: the played
//   part of the track fills black behind the thumb, both players)
//   and app.css changed (Engagement cards scoped matching: wide
//   8px cards, 12px descriptions, square Likes preview, thin Likes
//   slider, Engagement-only 158px bottom gap) and Chart.php changed
//   (dynamic pct-curve y-scale) — v12 + new hashes for both.
// Round 31 (2026-12-05): app.js changed (SHELL_VERSION marker +
// upload file-name feedback) and app.css changed (whole-row sheet
// tap targets + upload file-name line) — v13 + new hashes for both.
// Round 32 (2026-12-05): app.css only (tap highlight suppression
// went global: * instead of a/button/input/select/textarea, so the
// div row/sheet targets stop flashing light-blue on the user's
// phone) and app.js only (SHELL_VERSION v13 -> v14) — v14 + new
// hashes for both.
// Round 33 (2026-12-05): app.js only (Shares curve removed — every
// Shares-curve handler goes; real TikTok Studio has no Shares
// graph) — v15 + new app.js hash; app.css unchanged.
// Round 34 (2026-12-05): app.css only (editor-only tab headings —
// Overview / Viewers / Engagement markers above each section group
// in Editor Mode) and app.js only (SHELL_VERSION v15 -> v16) —
// v16 + new hashes for both.
// Round 35 (2026-12-05): app.js only (per-series inline charts in
// Editor Mode — the shared trend chart + pill switcher is gone, each
// series has its own Chart::area above its table; redrawChart/drag
// derive the kind from the svg's own data-trend and read geometry
// from the viewBox, fixing the old H=180 redraw that compressed the
// 640x336 chart into its top half on the first keystroke) — v17 +
// new app.js hash; app.css unchanged.
// Round 36 (2026-12-05): app.js + app.css (invisible hit circles
// around chart dots in Editor Mode — a finger cannot grab a 4.5-unit
// dot, so each dot gets a transparent grab circle with an adaptive
// radius; the visible dot is unchanged) — v18 + new hashes for both.
// Round 37 (2026-12-05): app.js + app.css (Creation Inspiration is
// the fixed six-post list from real TikTok — ranked rows with cropped
// thumbnails/avatars, black active pill, working pill switcher; the
// editor Inspiration sections + notes card are gone, and an editor
// Save preserves the stored inspiration rows + description) — v19 +
// new hashes for both.
// Round 39 (2026-12-05): app.css only (header — title clamp max 18px
// -> 17.3px + top 2px -> 1px; TikTok Studio pill icon 14px -> 17px
// with a 1.3x bigger star, gap 5px -> 1px, vertical padding 4px -> 5px)
// — v21 + new hash for app.css (app.js unchanged).
// Round 40 (2026-12-05): app.css only (nav tabs — link padding 11px
// -> 8px, container padding 3px -> 1px, so all four tabs fit without
// clipping at 360/393/412px) — v22 + new hash for app.css (app.js
// only the SHELL_VERSION bump).
// The asset URLs in layout.php now carry ?v=N matching this version,
// so a service-worker-cached old shell can never be served again
// after a deploy: the new URL is a different cache key, and the new
// worker precaches it. The PHP suite asserts layout ?v=, app.js
// SHELL_VERSION and this CACHE all agree.
// Round 45 (2026-12-05): app.js only (trendMax takes the kind — the
// views chart's axis max is the data max × 8/7, per-series charts keep
// the data max) + app.js SHELL_VERSION bump — v27 + new app.js hash;
// app.css unchanged.
// Round 46 (2026-12-05): app.js only (the drag scale is truly frozen
// at pointerdown — drag.max0 captured once, pointermove reuses it) +
// app.js SHELL_VERSION bump — v28 + new app.js hash; app.css unchanged.
// Round 47 (2026-12-05): app.js only ("+ Add point" prefills the new
// chart row so a dot appears on tap) + app.js SHELL_VERSION bump — v29
// + new app.js hash; app.css unchanged.
// Round 48 (2026-12-05): app.js + app.css (chevron 22px/600/black,
// chart right margins + 0 baseline labels) + app.js SHELL_VERSION
// bump — v30 + new app.js + app.css hashes.
// Round 50 (2026-12-05): app.js only (chart right margins shrink —
// area RM 78->55 + labels W-25->W-2, curve RM 70->68, so the plot +
// labels sit further right, as in real TikTok) + app.js
// SHELL_VERSION bump — v31 + new app.js hash; app.css unchanged.
// Round 51 (2026-12-05): app.css only (drill-down chevron weight
// 600->400 — R48's 600 overshot on stroke vs real TikTok) + app.js
// SHELL_VERSION bump — v32 + new app.css hash; app.js content unchanged.
// Round 58 (2026-12-05): app.css only (views chart -5px left margin
// so the first dot lands at ~5.7% of the card like real TikTok)
// + Chart.php (labels W-2 -> W-1 = 639, fill opacity .35 -> .20) —
// app.js content unchanged except the SHELL_VERSION bump.
// Round 59 (2026-12-05): app.js only ("Saved." toast auto-hides after
// ~1.2s + ?saved=1 stripped from the URL via replaceState, so a reload
// never re-shows it; app.css unchanged).
// Round 60 (2026-12-05): app.css only (info icon ⓘ panel-wide — base
// .bp-card-head gap 8px -> 3px + base .bp-info translateY(-1px), so every
// ⓘ matches real TikTok like the Key metrics one has since Round 42; the
// 12px ⓘ overrides for Total viewers / Viewer types / Locations are
// deleted, all ⓘ are 16px now) + app.js SHELL_VERSION bump — v39 + new
// app.css hash; app.js content unchanged except the version string.
// Round 61 (2026-12-05): app.css only ("View data for other posts"
   // card is one link to /boards with 3 stored random thumbnails, no
   // arrow; anchor reset + focus ring on the card, per-thumbnail links
   // gone) + app.js SHELL_VERSION bump — v40 + new app.css hash; app.js
   // content unchanged except the version string.
// Round 64 (2026-12-06): app.css only (drill-down chevrons 22px/400 ->
   // 20px/300, user phone-checked live v43: still a little too big +
   // too bold; layout.php Inter URL gains 300) + app.js SHELL_VERSION
   // bump — v44 + new app.css hash; app.js content unchanged except the
   // version string.
// Round 65 (2026-12-06): app.css only (Key metrics tiles numbers +
   // labels a little bolder, user phone-checked live v44, 09:37 pair:
   // .bp-km-val 650->700, .bp-km-label 600->650, .ed-tile 650->700 to
   // match; Key metrics heading stays 750; no font-URL change — 700 and
   // 650 already in the TikTok Sans URL) + app.js SHELL_VERSION bump —
   // v45 + new app.css hash; app.js content unchanged except the
   // version string.
// Round 66 (2026-12-06): app.css only (info icon .bp-info 16px->15px,
   // user phone-checked live v45: slightly too big at EVERY spot; a tiny
   // bit smaller, gap 3px + translateY(-1px) untouched) + app.js
   // SHELL_VERSION bump — v46 + new app.css hash; app.js content
   // unchanged except the version string.
// Round 70 (2026-12-06): app.css only ("Video analysis" title
   // .bp-title 600->650, user phone-checked live v46: slightly less bold
   // than real TikTok's) + app.js SHELL_VERSION bump — v47 + new app.css
   // hash; app.js content unchanged except the version string.
// s9corr (2026-12-07): app.css only (two-zone feed item, 5 tabs,
// inverting + button, vertical Inbox Create + Chat with contacts,
// row pitch 72, avatar 56) + app.js SHELL_VERSION bump — v67 + new
// hashes; app.js content unchanged except the version string.
// cmpdec7 (2026-12-07): app.css (360px tab row, player inline
// "…more", Studio Monetization/Inspiration/More Tools sections) +
// app.js SHELL_VERSION bump — v69 + new hashes.
// navfix (2026-12-07): nav icon viewBoxes hug the artwork, CSS sizes
// are the strip values (Home 18×19, Friends 21×17.5, Inbox 19×19.3,
// Profile 17.3×19.3), flex gap 3.2px + label line-height:1 (artwork-
// to-glyph gap ~4 CSS px) + app.js SHELL_VERSION bump — v73 + new hashes.
// fix26 (2026-12-07): Home + Friends + bottom nav — nav icon elements
// are the real strip artwork sizes, disc 34→37, rail right 8→3, white
// avatar ring removed, + badge 20px no black border, Inbox tail +
// Profile shoulders retraced, tab row 14.5px/gap 7/left 16, search
// 26px at right 12, Friends header (story avatar 26, title 17,
// search 26, no rail +), rail count line-height 16, bookmark/share
// PNGs refined, playback retries ×3 + aspect-ratio black band +
// feed dedupe + avatar onerror — v75 + new hashes.
// fix38 (2026-12-08): pool-only feeds, avatar up 4px, search tail,
// nav 22.5px + thinner strokes, share tail, stall guard — v79.
// fix39 (2026-12-08): FIX30 Profile page — supplied PNG header
// icons, title 31.5, badge pill, avatar 88/plus 25, stats 16/13,
// Studio button supplied 210x58 crop, repost icon, tabs switch —
// v80 + new hashes.
// fix40 (2026-12-08): profile tab-bar icons — exact real-strip
// artwork as CSS masks (grid/repost/lock/bookmark/heart + dropdown),
// row 34px, underline 40px — v81 + new hashes.
// fix41 (2026-12-08): profile vertical layout, correct scale 2.288 —
// avatar 97, plus 30, badge 28x19, stats 17.5/12, section tops exact —
// v82 + new hashes.
// fix42 (2026-12-08): header icons all 21.5px, Studio button =
// composite crop (118px), title 700/−1, name–user gap closed —
// v83 + new hashes.
// fix45 (2026-12-08): stats numbers weight 700 → 600 (user-flagged
// slightly too bold vs real — stems ~2.5 vs real ~2.4) —
// v84 + new hashes.
// fix47 (2026-12-08): bottom nav — icon-to-label gap 5px -> 1px,
// Create button 21px -> 28px, Friends/Profile icons 22.5 -> 24px,
// Inbox badge top -7px -> -4px —
// v85 + new hashes.
// fix51 (2026-12-08): Home lined comparison — top row down ~4.5px,
// tab font +1px (385-400px only), underline 38x3 -> 24x2px, search down/right,
// rail up ~5px + left ~5px, avatar margin-bottom 4 -> 14px, + badge bottom
// -8 -> -10px —
// v86 + new hashes (app.css only; app.js unchanged).
// fix57 (2026-12-08): PLAYER PORT — Home feed scroll system ported
// into the profile player (snap list + observer + autoplay) + FIX30
// layout residuals (back arrow shaft, rail avatar +4px, "···" top 23,
// stats grey #c6c6c6, scrubber 2px/4px, top black shade, music-row rule,
// disc-in-caption wrapper, insights trend-arrow icon) —
// v87 + new hashes (app.css + app.js SHELL_VERSION bump).
// fix60+fix61 (2026-12-09): player header — region flag REMOVED from the
// who-line (name · date only, even with region in data) + search pill
// REMOVED, magnifier icon only (Home feed's icon, 28x28, top-right) —
// v90 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix69 (2026-12-09): profile tab row + grid — the 2026-12-09 18:40
// split-screen shot proves the tab row + grid sat 4.5 CSS too low vs
// real (icon cy 275.94 vs 271.5, grid 296.25 vs 292.4); .pf-tabs
// margin-top 16 -> 11.5 moves the row + grid up to real's lines —
// v91 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix71 (2026-12-09): video-analysis data loss — .board-page a excludes
// .btn (the hint's blue "Open Editor Mode" button kept white text
// instead of blue-on-blue) — v92 + new hashes (app.css only;
// app.js SHELL_VERSION bump).
// fix70 (2026-12-09): profile player — stats ▶ text glyph → filled SVG
// (.pf-player-stat-play 13×15, real's size exactly) — v93 + new hashes
// (app.css only; app.js SHELL_VERSION bump).
// fix73 (2026-12-09): TikTok Studio — header grey + 26/27px icons,
// Posts/LIVE tabs, Analytics underline/cols/delta-blue, dummy cropped
// sections below Analytics, Start creating static — v94 + new hashes
// (app.css only; app.js SHELL_VERSION bump).
// fix74 (2026-12-09): Studio Analytics labels underline REMOVED (real
// has none — pixel scan found 0 dark pixels below the labels) — v95 +
// new hashes (app.css only; app.js SHELL_VERSION bump).
// fix75 (2026-12-09): Studio Analytics values 20px/800 -> 22px/700
// (real ink 15.74 CSS, stem 3.06; ours was 14.50 / 3.50) + chevron
// colour #8e8e93 -> #111 (real chevron ink median #0e0e0e) — v96 +
// new hashes (app.css only; app.js SHELL_VERSION bump).
// fix76 (2026-12-09): board tabs un-blue — .bp-tabs a scoped to
// .board-page so the fix71 broad rule (0,2,1) no longer overpowers the
// grey unselected tabs; selected tab unchanged — v97 + new hashes
// (app.css only; app.js SHELL_VERSION bump).
// fix79 (2026-12-09): Profile Analytics Overview rebuilt in HTML/CSS
// (header 56px + centred title + 28px back arrow; tiles ~92px; chart
// viewBox 560x320; traffic label 14px; search-queries tighter) — v99
// + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix80 (2026-12-10): Overview exact-match round — back arrow redrawn
// (shaft arrow), tab underline up 2px, pills 12px/10px (Custom peeks),
// tiles up 3px, chart labels 17px + plot R/T/B, info icons next to
// headings, traffic pitch 50.3, cards -2px bottom pad, Want -5px +
// SVG chevron — v100 + new hashes (app.css only; app.js
// SHELL_VERSION bump).
// fix81 (2026-12-10): Overview headings + font audit — title 17/600,
// h2s 17/600, date 13/400, traffic labels 14/400, traffic % 14/650,
// Search body 13/400, Want h3 15/600 + spacing re-fit to the real ink
// tops (true TikTok Sans baseline) — v101 + new hashes (app.css only;
// app.js SHELL_VERSION bump).
// fix83 (2026-12-10): headings a little bolder — title/h2s 17/600 -> 17/650,
// Want h3 15/600 -> 15/700 (user: fix81 looked too light on his phone;
// S=8 canvas stems: 650 = 2.5/2.5/1.63/2.5 vs real 2.62/2.62/1.75/2.62,
// Want 700 = 1.63 vs real 1.75; only loaded weights used — 675 snaps
// exactly to 700 under the app's single-weight @font-face setup) —
// v102 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix84 (2026-12-10): Profile Analytics delta icon is the real shafted
// arrow SVG (was a triangle) + parenthetical grey #a0a4a8 (was whole
// delta blue) + down grey #a0a4a8 (was #8e8e93/#c7c7c7) — merged as
// v103 (v102 already live from fix83) + new hashes (analytics.php +
// app.css only; app.js SHELL_VERSION bump).
// fix82 (2026-12-10): Home page fonts only — off-tabs 14.5/600 at 393,
// who-name 16/700, caption 15/400 (lh 19px), @/# tags 14/600 — merged as
// v104 (v102 already live from fix83, v103 from fix84) + new hashes
// (app.css + _item.php; app.js SHELL_VERSION bump).
// fix85 (2026-12-10): chart colours — gridlines #eee -> #cccccc
// (measured real), dash gap 2.5 -> 2.1, traffic track #ededed ->
// #e1e1e1 — merged as v105 (v104 already live from fix82) + new
// hashes (app.css only; app.js SHELL_VERSION bump).
// fix87 (2026-12-10): Profile page fonts only — counts 17.5 -> 17px/600,
// badge letter-spacing 0, plus glyph 23 -> 27px, sticky name 700 ls -1
// — v106 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix86 (2026-12-10): heading boldness one minimum step up (user-
// approved preview) — title + Overview h2s 650 -> 700, Want h3
// 700 -> 750 — merged as v107 (v106 already taken by fix87) + new
// hashes (app.css only; app.js SHELL_VERSION bump).
// fix91 (2026-12-10): Profile exact-match micro-adjustments vs real
// 96028 — v108 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix90 (2026-12-10): Profile plus disc/glyph centred + three-lines
// icon 21.5 -> 17.5px (user-approved preview) — merged as v109 (v108
// already taken by fix91) + new hashes (app.css only; app.js bump).
// fix89 (2026-12-10): Home/Friends share icon is the cropped real
// TikTok icon (rail-share-real.png, user-approved preview) — v110
// + new hashes (app.css + _item.php + new asset; app.js bump).
// fix93 (2026-12-10): Profile Video Player font audit (who 16px,
// caption 14.5/19, more grey 500, stats ls/colour, insights 14/500).
// fix94 (2026-12-10): player exact same-to-same (icons/layout/crop
// stats share; app.css + show.php + new asset) — merged as v111
// (v110 already taken by fix89) + new hashes (app.js bump).
// fix95 (2026-12-10): player positions status-bar-adjusted vs real
// 96079 (who/caption/scrubber/pill/disc rows) — v112 + new hashes
// (app.css only; app.js SHELL_VERSION bump).
// fix96 (2026-12-10): no loading indicator anywhere + instant
// playback — merged as v113 (v112 already taken by fix95) + new
// hashes (app.js only the SHELL_VERSION bump).
// fix97 (2026-12-10): More insights pill exact real 127x44.6 —
// v114 + new hashes (app.css only; app.js SHELL_VERSION bump).
// fix98 (2026-12-10): TikTok Studio exact same-to-same — v115 +
// new hashes (app.css only; app.js SHELL_VERSION bump).
// fix99 (2026-12-10): Studio residuals closed (labels/49/seams/LIVE
// + re-audit) — v116 + new hashes (app.css only; app.js bump).
// fix100 (2026-12-10): Profile Analytics Overview full exact
// same-to-same — v117 + new hashes (app.css only; app.js bump).
// fix101 (2026-12-10): Overview recording system (per-metric axis,
// rewards shift/note, skeleton) — v119 + new hashes (fix102).
// fix104 (2026-12-10): board Chart labels editor section + traffic
// auto-distribute REMOVED (type % = fill that % only) — v121.
// fix105: Overview chart labels all 6 graphs — v122.
// fix123 (2026-12-11): tabs auto-scroll centred - v140 (analytics.php inline JS; app.js SHELL_VERSION bump).
// fix136: back white grid/fade glitch khatam, entrance animations off - v153.
// fix138: board load sirf pehli dafa per video, tabs instant, skeleton full cover - v155.
// fix147: content i/chips/date gap - v163.
// fix149: Home Tap-to-load pill khatam, instant local-first - v165.
// fix150: Home tabs Samsung A32 narrow overlap fix - v166.
// fix151: TikTok Video Link tab/fetch delegated SPA-proof - v167.
// fix152: SPA retry, full-nav fallback khatam, loading line hamesha hide.
// fix153: PTR scope Profile ek-dafa sync, Home/Friends shuffle, baqi nahi - v169.
// fix156: progress bars blue/grey shape size real exact sab sections - v172.
// fix157: info icon real crop sab jagah - v173.
// fix158: Gender/Age/Locations chips shape/size/gap real exact - v174.
// fix159: Gender section original revert donut/labels - v175.
// fix160: progress bar height minimum 11 shape same - v176.
// fix161: Followers skeleton real open/tab/range - v177.
// fix162: Viewers skeleton real, Content instant - v178.
// fix163: range pills instant - v179 (app.css same; bump).
// fix163: range pills loading nahi instant - v179.
// fix164: Gender donut 15.5px upar green lines - v180.
// fix165: Locations green lines alignment rows See more - v181.
// fix166: range change loading pills clean + Age rows align - v182.
// fix168: Locations sheet modal top neeche divider rows - v183.
// fix169: Cities sheet top neeche divider rows align - v184.
// fix170: info icon har jagah same size dummy - v185.
// fix171: Locations X position size gap color + sheet top white khatam - v186.
// fix172: sheet bottom gap real barabar - v187.
// fix175: splash Home loading dots Studio jaisay - v190.
// fix176: exact nayi splash purani khatam fit har screen - v191.
// fix177: loading line full hide sab pages splash - v192.
// fix178: nayi splash khatam purani wapas - v193.
// fix179: splash logo size har mobile fit real jaisa - v194.
// fix183: Studio slide khatam seedha open loading - v197.
// fix185: Inbox dummy crop exact fit avatar working - v198.
// fix190: app icon logo mamuli minimum chota splash lock - v201.
// fix192: app icon logo aur mamuli minimum chota splash lock - v202.
// fix193: info icon i centre dot har jagah Overview Viewers Followers board - v203.
// fix194: editor save permanent har jagah - har POST par cached data
// pages purge + analytics exact match (ignoreSearch sirf Home) - v204.
// fix196: full verified editor audit + player-edit stale CSRF retry
// + board details saved token.
// fix197: background audio band back navigation + thumbnail instant
// play pause button show na ho - v207.
// fix198: full control admin panel + inbox search admin login - v208.
// fix199: admin har page har section har tab full control + page map - v209.
// fix201: key metrics date save permanent har tab range - v212.
// fix205: Most active times exact real viewers followers - v215.
// fix206: most active hours days lined comparison exact - v216.
// fix208: days right gap axis numbers exact - v218.
// fix212: graph editor reference screenshot overlay auto-trace exact - v222.
// fix213: profile pull refresh preserve studio analytics edits - v223.
// fix214: profile sync preserve actually profile73 reset bug - v224.
// fix215: navigation pause par play overlay show na ho - v225.
// fix218: comments sheet slide up video shrink top tap video slide down - v228.
// fix217: max Apify public scraping + free-cap budget guard - v227.
// fix216: loading line root khatam + instant navigation - v227.
// fix219: exact graph axis, 2.6K/2.2K, 0h play, Processing/-% , empty persist - v229.
// fix223: trend-note untick passthrough - v233.
// fix224: analytics thumbnail fixed portrait box cover crop - v234.
// fix226: likes subheading gap time labels exact - v236.
// fix228: delta full keyboard plus minus - v238.
// fix229: delta circle minimum up align - v239.
// fix230: delta text/heading/number + skeleton slide 1s - v240.
// fix231: back slide + loading line root (insights resolver SPA) - v241.
// fix232: profile editor auto-reopen root - v242.
// fix233: More insights 404 root - resolver/board cache-first nahi - v243.
// fix234: skeleton overlap self-contained + delta minimum - v244.
// fix235: A32 For You default + editor Save CSRF retry - v245.
// fix236: skeleton opaque overlay no slide overlap - v246.
// fix237: Likes progress line left graph barabar - v247.
// fix238: access key restore + fresh-empty DB backup restore - v248.
// fix239: home friends inbox always ready - v249.
// fix240: instant stored + loading line har route se khatam - v250.
// fix241: loading mein Key metrics/Updated lines hide, white blank - v251.
// fix244: empty Home/Friends HTML cache kabhi serve/store nahi - v254.
// fix259: blank music disc replace heal - v268.
// fix261: splash device variants, app icon locked - v271.
// fix262: Followers loading exact crop-fit 1s - v271.
// fix263: Viewers loading crop-fit dono sections 1s - v271.
// fix265: player bottom views one-decimal K - v271.
// fix266: video analysis thumbnail duration 27.00s two decimals - v272.
// fix267: status-bar theme-color destination paint ke baad - v273.
// fix269: data-theme bhi swap END par, status page ke saath - v275.
// fix272: daily bundle due from 06:00 until 15 done (missed window/state loss retries) - v278.
// fix273: player status dark/light page visible honay par, stale saved color khatam - v279.
// fix274: daily15 pool 95 European + any-video candidate + materialize file + state backup - v280.
// fix275: daily15 reuse/fetch sirf naye accounts, kal walay fallback only + new/overlap diagnostics - v281.
// fix276: last labelled date axis par hamesha, stale x_end override khatam - v282.
// fix328: admin sidebar/bottomnav (fix326) + splash reverse purana
// setup (fix327, fix320 c91e507) combine - v338.
// fix325: top loading line bilkul khatam - POST purge ke baad Home
// re-warm (app open cache-hit instant), editor fresh prerender - v330.
// fix334: manifest handler zinda (.htaccess rewrite) + SW manifest
// network-first + splash icon URLs ?v=340 - reinstall par purana
// cached bara splash nahi, pehle wala exact (Samsung chota /
// Redmi variant) fresh aayega - v339.
// fix333: splash icon URLs versioned - reinstall par Chrome
// purana bara cached icon nahi uthayega, artwork purana byte-identical
// (Samsung default chota dbc85bb5, Redmi bara f749fe4c) - v338.
// fix335: fresh PWA identity (manifest id/start_url app=v340) + naye
// icon filenames (purana artwork byte-identical copies) - Chrome
// cached manifest/icon wala purana app nahi, bilkul naya app samjhega,
// splash pehle wala exact fresh aayega - v340.
const CACHE = 'insight-studio-v360'; // fix355 har app open Home/Friends order shuffle, pehli videos repeat nahi (identity app=v344 + v344 icons waisay hi)
const VIDEO_CACHE = 'insight-studio-videos-v1'; // fix128: shell updates se alag, permanent
const MEDIA_CACHE = 'insight-studio-media-v1'; // fix137: avatar/thumbs shell update par delete nahi
const SHELL = [
  '/offline',
  '/assets/css/app.css?v=360',
  '/assets/js/app.js?v=360',
  '/app-icons/icon-launcher-192-v344.png',
  '/app-icons/icon-splash-512-v344.png',
  '/app-icons/icon-launcher-320-v344.png',
  '/app-icons/icon-maskable-320.png',
  '/assets/img/rail-heart.png',
  '/assets/img/rail-comment.png',
  '/assets/img/rail-bookmark.png?v=360',
  '/assets/img/rail-share-real.png',
  '/app-icons/splash.jpg',
  '/assets/img/pf-edit.png?v=360',
  '/assets/img/pf-calendar.png?v=360',
  '/assets/img/pf-add-friends.png?v=360',
  '/assets/img/pf-menu.png?v=360',
  '/assets/img/pf-menu-drawer-real.jpg',
  '/assets/img/pf-player-sendto-real.jpg',
  '/assets/img/pf-studio-btn2.png?v=360',
  '/assets/img/pa-info-real-v3.png',
  '/assets/img/inbox-head-real.jpg',
  '/assets/img/inbox-list-real.jpg',
  '/assets/img/pf-tab-grid.png',
  '/assets/img/pf-tab-lock.png',
  '/assets/img/pf-tab-repost.png',
  '/assets/img/pf-tab-bookmark.png',
  '/assets/img/pf-tab-heart.png',
  '/assets/img/pf-tab-drop.png',
  '/assets/img/rail-threedot.png',
  '/assets/img/stats-share-real.png',
  '/assets/img/studio-below-analytics.jpg',
  '/assets/img/studio-inspiration-rest.jpg',
  '/assets/img/studio-tools-activities.jpg',
  '/assets/img/studio-academy.jpg',
];

// fix244: Home/Friends empty-state HTML poisoned cache hai. Server
// heal ho jane ke baad bhi SWR wahi empty page pehle dikha deta tha
// (background update agli open ke liye), user ko videos nazar hi
// nahi aate thay. Empty feed kabhi cache/store/serve nahi - fresh
// network copy hi jawab hai; offline par hi purani copy fallback.
function fx244IsEmptyFeed(pathname, html) {
  if (pathname !== '/home' && pathname !== '/friends') return false;
  return html.indexOf('No videos in your feed yet.') !== -1 ||
    html.indexOf('No videos from your friends yet.') !== -1;
}
async function fx244ResponseIsEmptyFeed(pathname, res) {
  if (pathname !== '/home' && pathname !== '/friends') return false;
  try { return fx244IsEmptyFeed(pathname, await res.clone().text()); } catch (e) { return false; }
}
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
      // fix177: skipWaiting/clients.claim NAHI - naya worker open page
      // ko takeover karke controllerchange reload (Chrome loading
      // line) lata tha. Naya shell aglay app open par khud lagega.
      .then(async () => {
        // fix177: app open par Home HTML cache se instant - splash par
        // loading line ka mauqa nahi. Login redirect wala response
        // kabhi cache nahi (redirected check).
        // fix216: Friends/Inbox/Dashboard bhi precache (sequential,
        // server hammer nahi) - pehli tap bhi cache se instant.
        const c = await caches.open(CACHE);
        // fix343: precache parallel - sequential 5 pages SW install ko
        // seconds rok dete thay, naya shell dair se ready hota tha.
        // Har page ke guards (redirect/empty-feed) bilkul waisay hi.
        await Promise.all(['/home?tab=foryou', '/friends', '/inbox', '/dashboard', '/search'].map(async (path) => { // fix240 search precache; fix245 plain /home precache nahi sirf For You
          try {
            const res = await fetch(path, { credentials: 'same-origin' });
            const wantPath = path.split('?')[0]; // fix244 /home?tab=foryou ka pathname /home hai, pehle precache kabhi store hi nahi hota tha
            if (res.ok && !res.redirected && new URL(res.url).pathname === wantPath &&
                !(await fx244ResponseIsEmptyFeed(wantPath, res))) await c.put(path, res);
          } catch (e) {}
        }));
      })
  );
});

self.addEventListener('activate', (event) => {
  // fix182: navigation preload - cold open par network pehle se
  // shuru, Chrome header/loading line ka mauqa kam.
  if (self.registration.navigationPreload) {
    event.waitUntil(self.registration.navigationPreload.enable().catch(() => {}));
  }
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE && k !== VIDEO_CACHE && k !== MEDIA_CACHE).map((k) => caches.delete(k)))
    ) // fix177: clients.claim nahi - open page reload/line kabhi nahi
  );
});

async function rangedVideoResponse(req, full) {
  const range = req.headers.get('range');
  if (!range) return full;
  const m = /^bytes=(\d*)-(\d*)$/.exec(range.trim());
  if (!m || (m[1] === '' && m[2] === '')) return full;
  // fix137: blob slice - poora file memory mein copy nahi, pehla
  // frame foran (arrayBuffer bade video par delay karta tha).
  const blob = await full.blob();
  const size = blob.size;
  let start, end;
  if (m[1] === '') { start = Math.max(0, size - Number(m[2])); end = size - 1; }
  else { start = Number(m[1]); end = m[2] === '' ? size - 1 : Math.min(Number(m[2]), size - 1); }
  if (start > end || start >= size) return new Response(null, { status: 416, headers: { 'Content-Range': 'bytes */' + size } });
  return new Response(blob.slice(start, end + 1), { status: 206, headers: {
    'Content-Type': full.headers.get('content-type') || 'video/mp4',
    'Content-Range': 'bytes ' + start + '-' + end + '/' + size,
    'Accept-Ranges': 'bytes', 'Content-Length': String(end - start + 1),
    'Cache-Control': 'public, max-age=31536000, immutable'
  }});
}
async function permanentVideo(req, event) {
  const cache = await caches.open(VIDEO_CACHE);
  const hit = await cache.match(req.url);
  if (hit) return rangedVideoResponse(req, hit);
  // fix129: cache miss par full download ka wait NAHI - original
  // request (Range ke saath) foran stream, taake video instant play
  // ho. Permanent copy background mein alag se cache hoti hai.
  const res = await fetch(req);
  if (res.ok && event) {
    event.waitUntil((async () => {
      try {
        // fix137: background full-download stream se compete na kare
        await new Promise((r) => setTimeout(r, 8000));
        const full = await fetch(req.url, { credentials: 'same-origin' });
        if (full.ok) await cache.put(req.url, full);
      } catch (e) {}
    })());
  }
  return res;
}
self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data.type !== 'SYNC_PERMANENT_VIDEOS' || !Array.isArray(data.urls)) return;
  const wanted = data.urls.filter((u) => typeof u === 'string' && u.startsWith('/storage/profile-videos/'))
    .map((u) => new URL(u, self.location.origin).href);
  event.waitUntil((async () => {
    const cache = await caches.open(VIDEO_CACHE);
    const keep = new Set(wanted);
    // fix257: prune sirf COMPLETE bundle par (weekly/new profile).
    // Server list incomplete ho (files abhi warm ho rahi hon) to
    // phone par stored videos kabhi delete nahi — reopen par wahi
    // cache se instant play, reload nahi.
    if (data.complete === true) {
      for (const req of await cache.keys()) if (!keep.has(req.url)) await cache.delete(req);
    }
    for (const url of wanted) { // sequential: phone/server par burst nahi
      if (await cache.match(url)) continue;
      try { const res = await fetch(url, { credentials: 'same-origin' }); if (res.ok) await cache.put(url, res); } catch (e) {}
    }
  })());
});

// fix194: editor save permanent - koi bhi POST (Editor Save, player
// edit, profile/studio/analytics/board save, sync) cached data pages
// ko purge kar deta hai. Pehle Save ke redirect par SWR purani cached
// page foran dikha deta tha - numbers save ho kar bhi purane lagte
// thay (user 2026-12-14: editor 49/25, view 45/28). Purge POST ke
// server round-trip ke dauran ho jata hai, redirect GET cache-miss
// par fresh network se aata hai aur wahi fresh copy cache hoti hai.
let fx265DataGen = 0;
let fx325WarmAt = 0; // fix325 Home re-warm throttle // fix265: pre-save background copy save ke baad cache nahi hogi
async function fx194PurgeDataPages() {
  try {
    const cache = await caches.open(CACHE);
    for (const req of await cache.keys()) {
      const u = new URL(req.url);
      // fix216: har cached HTML page purge (shell assets/offline
      // rehte hain) - Save ke baad koi purani page wapas nahi.
      if (!u.pathname.startsWith('/assets/') && !u.pathname.startsWith('/app-icons/') &&
          u.pathname !== '/manifest.webmanifest' && u.pathname !== '/offline' &&
          !u.pathname.startsWith('/favicon')) {
        await cache.delete(req);
      }
    }
  } catch (e) {}
}
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (req.method !== 'GET') {
    fx265DataGen++;
    // fix325: purge ke baad Home cache khali reh jata tha - agli
    // app open cache-miss network wait + Chrome top loading line.
    // Purge ke baad Home dobara warm (throttle 60s, delay 4s taake
    // POST ke redirect/swap se compete na kare) - app open hamesha
    // cache-hit instant, line ka mauqa hi nahi. Empty-feed/redirect
    // copy kabhi store nahi (fix244 guard barqarar).
    event.waitUntil(fx194PurgeDataPages().then(async () => {
      const now = Date.now();
      if (now - fx325WarmAt < 60000) return;
      fx325WarmAt = now;
      await new Promise((r) => setTimeout(r, 4000));
      try {
        const res = await fetch('/home?tab=foryou', { credentials: 'same-origin' });
        if (res.ok && !res.redirected && new URL(res.url).pathname === '/home' &&
            !(await fx244ResponseIsEmptyFeed('/home', res))) {
          const c = await caches.open(CACHE);
          await c.put('/home?tab=foryou', res);
        }
      } catch (e) {}
    }));
    return;
  }

  if (url.pathname.startsWith('/storage/profile-videos/')) {
    event.respondWith(permanentVideo(req, event).catch(() => fetch(req)));
    return;
  }
  // fix135: profile avatar/thumbnails cache-first - har visit par
  // network wait se grey avatar + black tiles aate thay.
  if (url.pathname.startsWith('/storage/uploads/')) {
    event.respondWith(
      caches.open(MEDIA_CACHE).then((c) => c.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res.ok) c.put(req, res.clone());
        return res;
      })))
    );
    return;
  }
  // fix334: manifest NETWORK-FIRST. Pehle cache-first tha: WebAPK
  // uninstall Chrome origin ka SW/cache nahi mitata, reinstall par
  // purana cached manifest (bara splash icon) hi milta tha. Ab har
  // dafa fresh manifest, offline par hi cached fallback.
  if (url.pathname === '/manifest.webmanifest') {
    event.respondWith(
      fetch(req).then((res) => {
        if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
        return res;
      }).catch(() => caches.match(req))
    );
    return;
  }
  // Static assets: cache-first.
  if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/app-icons/')) {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
        return res;
      }))
    );
    return;
  }

  // fix132: instant navigation — main pages cache se foran
  // (stale-while-revalidate background update), taake Home->
  // Friends/Inbox/Profile par loading line/wait na aaye. Edit/
  // analytics fresh network-first rehte hain.
  // fix195: Save ke baad wala unique saved token - cached purani page
  // KABHI nahi, hamesha fresh network; fresh copy clean URL par cache
  // taake agli normal navigation bhi naye numbers dikhaye.
  if (url.searchParams.has('saved') && (req.mode === 'navigate' || req.headers.get('x-spa') === '1')) {
    event.respondWith(fetch(req).then(async (res) => {
      if (res.ok && !res.redirected) {
        const clean = new URL(url.href); clean.searchParams.delete('saved');
        if (await fx244ResponseIsEmptyFeed(clean.pathname, res)) return res; // fix244 empty feed store nahi
        // fix232: editor URL ki copy cache mein kabhi nahi.
        if (!clean.search.includes('mode=edit')) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(clean.href, copy)).catch(() => {});
        }
      }
      return res;
    }).catch(() => caches.match(req).then((hit) => hit || caches.match('/offline'))));
    return;
  }
  // fix216: har app page cache-first SWR (dashboard/search/boards/
  // admin/settings/team/chat bhi) - cache hit par navigation
  // network ka wait hi nahi karti, Chrome loading line ka mauqa
  // khatam. Editor (mode=edit) fresh network-first rehta hai taake
  // stale editor Save purane numbers wapas na likhe; login/setup/
  // logout/api bhi network-first.
  // fix233: More insights resolver + board page cache-first NAHI -
  // stale cached copy purane board/profile par 404 deti thi. Dono
  // network-first (neeche), offline par cached fallback barqarar.
  var instantPage = (req.mode === 'navigate' || req.headers.get('x-spa') === '1') && !url.search.includes('mode=edit') &&
    !/^\/profiles\/\d+\/videos\/\d+\/insights$/.test(url.pathname) && !/^\/boards\/\d+$/.test(url.pathname) &&
    url.pathname !== '/profile' && !/^\/profiles\/\d+(\/studio|\/analytics)?$/.test(url.pathname) && // fix275 partner save restart/back par stale SWR nahi // fix252 profile resolver network-first, stale redirect kabhi nahi
    !/^\/(login|setup|logout|offline|api|assets|app-icons|storage)(\/|$)/.test(url.pathname) &&
    url.pathname !== '/manifest.webmanifest' && url.pathname !== '/sw.js';
  if (instantPage) {
    event.respondWith((async () => {
      const cache = await caches.open(CACHE);
      // fix182: exact miss par bhi cached Home foran - cold open
      // navigation network par atke to Chrome header + loading line
      // dikhata hai (user recording 15:51). Query wala start_url bhi
      // ignoreSearch se cached page le leta hai.
      // fix194: exact URL match - ignoreSearch analytics ke tab/range
      // variants ko ek dusre ki cached page de deta tha (Overview ki
      // copy Viewers par). ignoreSearch sirf /home cold-open ke liye.
      let hit = await cache.match(req);
      // fix235: plain /home (app open / bottom-nav) hamesha For You -
      // ignoreSearch cached /home?tab=stem utha kar STEM selected
      // dikha deta tha (Samsung A32). Fallback sirf For You copy.
      if (!hit && url.pathname === '/home' && !url.search) {
        hit = await cache.match('/home?tab=foryou'); // fix245 plain /home fallback sirf For You copy, STEM kabhi nahi
      }
      const hitEmpty = hit ? await fx244ResponseIsEmptyFeed(url.pathname, hit) : false;
      if (hitEmpty) await cache.delete(req).catch(() => {});
      // fix343: fresh hit (20s se kam purana, Date header se) par
      // background revalidation NAHI. Pehle har cache-hit tap ke
      // peeche ek full network fetch chalti thi jo server/bandwidth
      // par agli tap wali request se compete karti thi. 20s se purana
      // hit pehle jaisa SWR revalidate karega; data zyada se zyada
      // 20s purana, SPA background refresh apni jagah barqarar.
      if (hit && !hitEmpty) {
        const dateHdr = hit.headers.get('date');
        const ageMs = dateHdr ? Date.now() - Date.parse(dateHdr) : NaN;
        if (ageMs >= 0 && ageMs < 60000) return hit; // fix344: 20s->60s, har tap ke peeche full revalidation agli tap se compete karti thi; SPA refresh bhi 60s hai
      }
      const fx265Gen = fx265DataGen;
      const net = (event.preloadResponse ? event.preloadResponse.then((r) => r || fetch(req)) : fetch(req)).then(async (res) => {
        if (fx265Gen === fx265DataGen && res.ok && !res.redirected && !(await fx244ResponseIsEmptyFeed(url.pathname, res))) await cache.put(req, res.clone());
        return res;
      }).catch(() => hit || cache.match('/offline'));
      if (hit) {
        // fix244: cached empty Home/Friends stale poison hai - usay
        // serve karne ke bajaye fresh network jawab ka wait karo.
        if (hitEmpty) return net;
        event.waitUntil(net.catch(() => {})); return hit;
      }
      return net;
    })());
    return;
  }
  // Pages: network-first, offline fallback.
  const fx275Gen = fx265DataGen;
  event.respondWith(
    fetch(req).then(async (res) => {
      // fix232: Editor Mode page cache mein kabhi store nahi - Save
      // ke baad cached editor copy clean Profile par resurrect ho
      // kar editor khud khol deti thi. Editor hamesha fresh network.
      if (fx275Gen === fx265DataGen && res.ok && !res.redirected && !url.search.includes('mode=edit') && (req.mode === 'navigate' || req.destination === 'document') &&
          !(await fx244ResponseIsEmptyFeed(url.pathname, res))) {
        const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy));
      }
      return res;
    }).catch(() => caches.match(req).then((hit) => hit || caches.match('/offline')))
  );
});
