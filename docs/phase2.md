# Phase 2 — Video analysis board detail — BUILT 2026-12-03 (tested)

## What was built
The board detail page (`/boards/{id}`) is a full video-analysis screen
with tabs **Inspiration / Overview / Viewers / Engagement**, in the same
information order as the reference TikTok Studio video analysis. The
board page itself is a **light page** (per the 124s reference screen
recording the user sent); the rest of Insight Studio stays dark. Branding
is Insight Studio throughout — no TikTok logo, and the board is never
presented as an official TikTok record: every board shows its source
label and last-updated date.

Reference material used (information hierarchy only, never a counterfeit
copy):
- 65s screen recording of real TikTok Studio Video analysis (1.4M views
  video) — section order, metrics, retention, traffic, demographics.
- 124s screen recording of the user's own Insight Studio (dark shell,
  archive of 169 boards, Create form, and the light board page with
  Editor Mode) — the main reference for the board + editor behaviour.
- Test data from the second video (stored in the test suite, rendered
  from the database, never hardcoded in the view): Board 01 (25.70s,
  posted 29 Nov 2026, 5,010 views, 7 likes, 0 comments, 27 shares,
  42 saves, total play 1d:5h:13m, avg watch 21s, watched full 0%, new
  followers 2, total viewers 4,820 +928 vs 1d ago) and two further boards
  (27.07s / 19.00s) — see `tests/run_tests.php`.

## Sections (all rendered from stored series/metrics only)
- **Overview**: Key metrics cards (views, total play time, avg watch,
  watched full %, new followers, total viewers), views-over-time SVG
  area chart, Retention rate (video preview + scrubbable curve with a
  slider that changes timestamp + % and moves the video), Traffic
  sources bars, Search queries, Promote note, "View data for other
  posts", eligibility notice banner (only when the stored source
  provides one).
- **Viewers**: Total viewers + delta, Viewer types bars (New/Returning,
  Followers/Non-followers), Gender donut + list + "Other" popup
  ("Others refer to viewers whose genders weren't accessible."), Age
  bars, Locations list with city drill-down toggle (e.g. United States
  → Austin, Sauk Rapids, …) when stored data provides it.
- **Engagement**: Top words (or the "Top word insights are not ready
  yet" state), Likes timing curve with scrubbing. There is no Shares
  curve — real TikTok Studio has no Shares graph (Round 33).
- **Inspiration**: notes/description, period, source, video link.
- Missing data anywhere shows **"Not available from this data source"**
  — never guessed, never auto-generated.

## Editor Mode — the core feature (exact spec from the reference video)
- **Top button**: in view mode the top-right button reads **"TikTok
  Studio"** (the reference button). It only OPENS Editor Mode — it does
  not claim the board is an official TikTok record. In Editor Mode the
  same spot becomes a **red Save button**; after Save the page returns
  to view mode and the button reads "TikTok Studio" again. Leaving
  without Save discards edits (nothing is saved until Save is clicked).
- **Everything is editable — nothing is locked** (fetch-correction
  workflow): title, thumbnail ("Tap to upload" — manual upload/replace),
  posted date, metrics-updated date, video duration, headline counts
  (views/likes/comments/shares/saves), key metrics, views-over-time
  points, retention text + curve, traffic sources, search queries,
  viewer types, gender, age rows, location rows + city drill-down, top
  words, likes timing + "most liked at", eligibility notice, custom
  text. The user keeps their real TikTok Studio open on one phone and
  Insight Studio Editor Mode on the other, copies the real numbers
  across, and Saves — the board becomes a complete real-data record.
- **Human formats accepted**: the editor accepts values the way TikTok
  Studio shows them — `5k`, `1.4M`, `21s`, `1d:5h:13m`, `16h:35m:8s`,
  `0%`, `0:07` — parsed server-side (`parse_human()` /
  `parse_mmss()` in `src/Helpers.php`). An unparseable value is a
  validation error, never silently guessed.
- **Charts in the editor**: data points become blue draggable dots
  (drag reshapes the curve and updates the table); **double-tap the
  chart to add a point, double-tap a dot to delete**; "Data points"
  table with label + value per point and delete ✕ per row, "+ Add
  point"; Age/Locations rows have a red ✕ on the left, label + value
  inputs, a blue bar under each row, and a black "+ Add row" button;
  Top words has a blue "+" button. **Auto graph** builds a starter
  curve from the values the user entered (average-watched % for
  retention, most-liked time for likes) — fully draggable afterwards.
- **Validation on Save**: percentage group totals must be ~100%
  (gender, age, traffic, locations; viewer-type pairs), retention /
  likes / shares % 0–100, times within the video duration, dates valid,
  quantities ≥ 0. On failure nothing is saved and the errors are shown
  above the form with the entered values preserved.
- **Permissions**: only owner/admin/editor can open Editor Mode or save
  (`Auth::requireRole`, server-side — hiding the button is never
  authorization). Viewer POST to `/boards/{id}/analysis` returns 403
  and changes nothing (tested over HTTP).
- **Provenance — the honesty rule**: every saved value is labelled.
  A value that **fills a missing field** is labelled *"Manual entry —
  from user's own TikTok Studio record"*. A value that **overrides a
  stored (e.g. fetched) value** is labelled *"Manual entry — corrected
  from user's own TikTok Studio record"* (`corrected` provenance in
  `field_sources`). Fetched values keep the "Fetched from TikTok" label
  until changed. No manually entered or corrected value is ever called
  "TikTok-verified". The audit log (`board.analysis.update`) records
  who, when, and the old → new value for every changed field
  (e.g. `metrics.views: 6000 → 5000`).
- **CSRF** on the analysis POST; **one transaction** (all-or-nothing);
  saving identical values is a no-op (no audit row).

## Data sources (unchanged from Phase 1)
1. **CSV import** from the user's own TikTok Studio export — the ONLY
   way to get the full detailed fields (retention, traffic,
   demographics, search queries, likes timing). See `docs/csv.md`.
2. **TikTok link fetch via Apify** — public fields only; the rest shows
   Not available.
3. **Manual entry** — the user's own records, labelled as such.
4. **Demo dataset** — labelled DEMO DATA, including a full-analysis
   demo board (1.4M views video) for previewing every section.

## Files changed (Phase 2)
- `views/boards/show.php` — board detail + Editor Mode (light page).
- `public/index.php` — board route (`?tab=`, `?mode=edit`), POST
  `/boards/{id}/analysis`, CSV confirm passes Phase 2 fields.
- `src/BoardService.php` — `validateAnalysis()` /
  `updateAnalysis()` (normalisation, per-field corrected/manual
  provenance, old→new audit), `create()` extra fields.
- `src/Helpers.php` — `parse_human()`, `parse_mmss()`,
  `provenance_label()` (`corrected`), `fmt_mmss()`.
- `src/Chart.php` — `pctCurve()` (retention/likes/shares),
  `donut()` (gender); dots carry `data-t`/`data-pct` for dragging.
- `src/Database.php` + `migrations/schema.sql` +
  `migrations/mysql_schema.sql` — new tables (`retention_points`,
  `engagement_series`, `search_queries`, `location_children`,
  `board_notices`, `field_sources` incl. `corrected` source) and
  columns (`board_metrics.total_viewers*`, `analytics_boards.
  metrics_updated_on`, `analytics_boards.custom_text`). Existing
  SQLite databases get the `field_sources` CHECK rebuilt by
  `migrate()`; existing MySQL needs:
  `ALTER TABLE field_sources MODIFY source
   ENUM('fetched','manual','corrected','csv','demo') NOT NULL;`
- `public/assets/js/app.js` — scrub sliders (interpolated % + video
  currentTime), draggable dots, double-tap add/delete, table↔chart
  sync, Auto graph, same-name field sync, location drill-down.
- `public/assets/css/app.css` — light board theme, tabs, headline
  counts, notice banner, donut/bars, scrub slider, editor rows
  (red ✕, blue bars, black + Add row), red Save button.
- `docs/csv.md`, `docs/csv-template.csv` — Phase 2 columns.
- `tests/run_tests.php`, `tests/smoke.sh` — see below.

## Tests (2026-12-03)
- `php tests/run_tests.php` — **89 passed, 0 failed.** Covers:
  human-format parsing, Board 01/02/03 fixtures from the reference
  video, editor save (human formats), fetch-correction (fetched 6000
  → corrected 5000, provenance `corrected`, audit has old + new),
  filling a missing field (`manual`), identical save is a no-op,
  validation rejections (bad % totals, retention > 100%, retention
  beyond duration, bad date) with nothing saved, graph point
  add/delete/change, CSV Phase 2 columns, `pctCurve`/`donut` SVG.
- `bash tests/smoke.sh` — **27 passed, 0 failed.** Covers over HTTP:
  board detail loads, "TikTok Studio" button, Not available state,
  editor opens (Save + Data points), editor save via HTTP, manual
  thumbnail upload, demo full board (retention/traffic/viewers/city
  drill-down/likes), viewer analysis POST → 403 with board unchanged.
- `php -l` clean on all touched PHP files; no warnings in the smoke
  server log.

## Honest limits
- A public TikTok link alone **cannot** fetch retention, traffic
  sources, demographics, search queries or likes timing — those need
  the owner's TikTok Studio CSV export (or the official API). The
  board shows them as Not available until the owner fills them in
  Editor Mode or imports the CSV.
- No browser binary exists in this VM, so chart dragging, scrubbing,
  double-tap add/delete and the PWA install tap were verified by code
  + server tests only — not by a real browser or phone. The JS drag
  logic is exercised only through its table-sync paths in tests; a
  real-device check is still needed before any pixel-perfect claim.
- The "TikTok Studio" top button is an edit-mode toggle only; the
  board keeps its Insight Studio branding, source labels and the
  "not an official TikTok record" note.

## What remains
- **Admin Panel** — still pending, after Phase 2 is tested (owner/
  admin area: members/passkeys, all boards, Apify settings, totals).
- Team access UI (invite/roles) — still pending.
- Real-device verification: chart drag/scrub on a phone, PWA install
  tap, responsive screenshots at 320/390/768/1280px.
