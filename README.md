# Insight Studio — Phase 1 (User Panel) + Phase 2 (Video analysis)

Independent TikTok analytics workspace. Plain PHP 8.3 MVC, zero external
PHP dependencies, SQLite for local development, MySQL schema for
production. PWA (installable, offline fallback). Mobile-first responsive.

**Phase 2 is built (2026-12-03, tested):** board detail is a full
video-analysis screen (tabs Inspiration / Overview / Viewers /
Engagement) with Editor Mode — every field editable, fetched values
correctable, per-field manual/corrected provenance, old→new audit.
See [docs/phase2.md](docs/phase2.md). **Key-only login + Admin Panel
key management is built (2026-12-03, tested):** sign-in is by access
key only (no email login); owner/admin create keys per person in
Admin Panel → Access keys, Random (`IS-XXXX-XXXX-XXXX-XXXX`) or
Manual, shown once only. See PROGRESS.md. **Full manual Create form +
Generate AI starter is built (2026-12-03, tested):** `/boards/new` now
takes the whole TikTok Studio record in one form — retention/views-chart
points, traffic, search, gender, age, locations + cities, top words,
likes/shares timing, notice, custom text. **Generate analytics** saves
exactly what was entered; **Generate AI** fills only starter
retention/likes curves from the numbers already entered (never
demographics, traffic, search or views) — every starter point stays
editable in Editor Mode. Empty optional sections are hidden on the board
page instead of showing as empty. **Gemini integration is built
(2026-12-03, tested, not deployed):** Generate AI now asks Gemini
(`gemini-2.5-flash` via the Generative Language API) to build starter
curves from a partly-filled form, and a third button **Generate Graphs**
builds only the graphs/curves; without a Gemini key both fall back to
the local starter formulas. Gemini never fetches TikTok data and never
invents traffic, gender, age, locations, search queries or top words.
Key: Admin Panel → Gemini settings (`/admin/gemini`) or
`GEMINI_API_KEY` env var. See PROGRESS.md and
[docs/api-integration.md](docs/api-integration.md). See PROGRESS.md.

## Honesty rules (hard rules, do not remove)
- Never pretend to be official TikTok / TikTok Studio. No TikTok logo.
- Manual entry and CSV import are for the user's own records, always
  labelled with their source. Never claim manual/demo data was verified
  by TikTok.
- Missing data shows as "Not available from this data source" — never
  auto-generated from a country preset or guessed.
- No fake-proof feature for views, likes, comments, shares, saves or
  engagement. Country Preset / Viewer Split Overrides in the Create form
  only record values the user actually enters; blank means Not available.

## Quick start
```bash
cp .env.example .env        # fill in if you use Apify; otherwise leave blank
php bin/migrate.php
php -S localhost:8000 -t public public/index.php
# open http://localhost:8000/setup  — create the owner + owner access key (one-time, shown once)
# then sign in at http://localhost:8000/login with the access key only (no email)
# Admin Panel → Access keys (/admin/keys) creates keys for other people.
# Apify (TikTok link fetch): Admin Panel → Apify settings (/admin/apify),
# or APIFY_API_KEY / APIFY_ACTOR_ID env vars (the permanent store —
# a form-saved key is wiped when the Render Free database resets).
# Gemini (Generate AI / Generate Graphs): Admin Panel → Gemini settings (/admin/gemini),
# or GEMINI_API_KEY env var. Without a key, both buttons use the local starter formulas.
```
Demo dataset: Create page → "Load demo dataset" (labelled DEMO DATA),
or `php bin/seed.php`.

## Tests
```bash
php tests/run_tests.php     # unit / domain tests (temp DB)
bash tests/smoke.sh         # HTTP smoke test on :8123 (throwaway copy + DB)
php -l public/index.php     # lint any file the same way
```

## Structure
```
public/          front controller (index.php), assets, manifest, sw.js, icons
src/             Database, Auth, AccessKeys, Settings, Csrf, Helpers, Audit, BoardService,
                 CsvImport, Chart (SVG), ApifyClient, GeminiClient, Providers, View
views/           PHP templates (layout, auth, dashboard, boards, settings)
migrations/      schema.sql (SQLite), mysql_schema.sql (production)
bin/             migrate.php, seed.php, create-owner.php, make-icons.php
docs/            setup, deployment, api-integration, csv, team-roles,
                 schema, pwa, responsive, phase2
tests/           run_tests.php, smoke.sh
storage/         app.sqlite (created on migrate), uploads/
```

## Docs
- Setup: [docs/setup.md](docs/setup.md)
- Deployment: [docs/deployment.md](docs/deployment.md)
- TikTok / Apify integration (placeholder status): [docs/api-integration.md](docs/api-integration.md)
- CSV template + mapping: [docs/csv.md](docs/csv.md), [docs/csv-template.csv](docs/csv-template.csv)
- Team roles: [docs/team-roles.md](docs/team-roles.md)
- Schema / ER: [docs/schema.md](docs/schema.md)
- PWA: [docs/pwa.md](docs/pwa.md)
- Responsive / fitting: [docs/responsive.md](docs/responsive.md)
- Phase 2 video analysis + Editor Mode (built): [docs/phase2.md](docs/phase2.md)
