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

## Apify TikTok link fetch: placeholder, untested without credentials
- Implemented in `src/ApifyClient.php` against the documented Apify
  API (`api.apify.com`, actor run + dataset items). It is **untested**
  because no Apify API key or actor ID was supplied.
- When `APIFY_API_KEY` / `APIFY_ACTOR_ID` are blank, the Create page
  shows "not configured" and the fetch button is disabled.
- A successful fetch maps **public fields only**: title, author,
  thumbnail, duration, posted date, views, likes, comments, shares,
  saves. Retention, traffic, gender/age/locations and likes-timing are
  not provided by a public link fetch and show as Not available.
- Configure in `.env` only; keys are never stored in the database and
  never shown in the UI.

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
