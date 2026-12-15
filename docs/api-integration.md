# TikTok data connectivity — verified status

## Official TikTok API: NOT configured, placeholder only
No official TikTok developer app, OAuth client, token or endpoint is
configured in this build, and **no official TikTok API endpoint is
invented or claimed anywhere in the code**. To use official access you
would need, in your own TikTok developer account: a registered app,
approval for the relevant scopes, and OAuth for the creator account
whose analytics you want. Private creator analytics (retention,
traffic sources, demographics) are only available to the account owner
through official channels. This app does not bypass platform access
controls and does not scrape private data.

## Apify TikTok link fetch: implemented, untested without credentials
- Implemented in `src/ApifyClient.php` against the documented Apify
  API (`api.apify.com`, actor run + dataset items). It is **untested**
  because no Apify API key or actor ID was supplied.
- When no key is set anywhere, the Create page shows "not configured"
  and the fetch button is disabled.
- A successful fetch maps **public fields only**: title, author,
  thumbnail, duration, posted date, views, likes, comments, shares,
  saves. Retention, traffic, gender/age/locations and likes-timing are
  not provided by a public link fetch and show as Not available.

## Setting the Apify key — two ways (form first, env vars permanent)
1. **Admin Panel form (easiest):** sign in as owner/admin → Admin
   Panel → **Apify settings** (`/admin/apify`). Paste the API key
   (`APIFY_API_KEY`) and the Actor ID (`APIFY_ACTOR_ID`, default
   `socialscrapers/tiktok-scraper`). The key field is a password input;
   leaving it blank keeps the saved key; a Clear button removes it.
   The saved key is shown only as its last 4 characters (`••••XXXX`)
   — never in full, never in logs or the audit trail (the audit entry
   `apify.settings.update` records only that settings were updated).
2. **Environment variables (permanent):** `APIFY_API_KEY` /
   `APIFY_ACTOR_ID` in `.env` locally, or in Render → service →
   Environment. Resolution order is: **form (settings table) first,
   then env vars, then the default actor**.
- **Ephemeral-database warning:** a key saved in the form lives in
  this app's database. On Render Free the SQLite database is wiped on
  every redeploy/restart, so the form key disappears and link fetch
  goes back to "not configured" until the key is re-entered or set as
  an env var. Env vars are the permanent store.

## Gemini — Generate AI / Generate Graphs (division of labour)
- **Apify ONLY fetches public data from a TikTok link** (title, views, likes, comments, shares, saves, duration, posted date).
- **Gemini does the AI work:** when the form is filled partly and the user clicks **Generate AI**, Gemini (`gemini-2.5-flash`, `POST https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent`, `x-goog-api-key` header) builds starter curves for the empty tables (retention, likes timing, views over time by interpolating between entered points) and the derived total play time (views × avg watch). **Generate Graphs** builds only the graphs/curves from the entered info — no other field is filled.
- **Gemini never** fetches TikTok data, and never invents traffic sources, gender, age, locations, search queries or top words — those stay empty/hidden unless the user entered them. Gemini's reply is validated with the same rules as Editor Mode (pct 0–100, times within duration); a bad/invalid reply or an HTTP failure falls back to the local starter formulas (`BoardService::starterRetention` / `starterLikes`) and says so in the flash message + audit log. Everything Gemini fills is labelled "AI starter data — verify in Editor Mode, never TikTok-verified" and stays fully editable.
- **Setting the Gemini key — two ways (form first, env vars permanent):** Admin Panel → **Gemini settings** (`/admin/gemini`), one field `GEMINI_API_KEY` (password input, shown only as `••••XXXX`, blank keeps the saved key, Clear button removes it; audit `gemini.settings.update` never records the value); or `GEMINI_API_KEY` as an environment variable. Resolution order: **form (settings table) first, then env var**. Without a key anywhere, both buttons use the local starter formulas. Same ephemeral-database warning as Apify: a form-saved key is wiped on every Render Free redeploy/restart; env vars are the permanent store.

## CSV import / manual entry (the working Phase 1 paths)
- CSV: your own TikTok Studio export, template in
  `docs/csv-template.csv`, mapping in `docs/csv.md`. Preview before
  saving; invalid rows produce per-row errors.
- Manual entry: your own records, labelled "Manual entry — your own
  record, not verified by TikTok".

## Sign-in keys (not WebAuthn)
Sign-in is by access key only (see `src/AccessKeys.php`, `src/Auth.php`):
an owner/admin creates a key per person in the Admin Panel; the key is
shown once and only its SHA-256 hash + prefix are stored. A WebAuthn
upgrade would replace the key check with a server-side WebAuthn
ceremony; it is not implemented because it needs a WebAuthn library
and HTTPS origin testing.


## fix217 maximum public scraping + free caps
Profile fetch runs socialscrapers (25 videos), Clockworks Profile Scraper
(25 videos + subtitles), Clockworks Comments Scraper (top 10 videos x 10
comments), Novi user-info, and TikWM. Video fetch runs both video actors
plus 20 comments. Hashtags, mentions, music, subtitles, comment samples
and top words are stored; Studio/Overview/Viewers/Content/Followers
auto-fill from public video rows where derivable. Every Apify run sends
`maxTotalChargeUsd`; a local monthly ledger caps estimated spend at
`APIFY_MONTHLY_CAP_USD` (default $4.50, hard maximum $4.90) under the
$5 free allowance. Owner-only analytics remain Temporary/editor data.
