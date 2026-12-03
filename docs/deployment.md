# Production deployment checklist

## Render (Docker, free plan) — recommended for testing
1. Push this repo to GitHub (see README / render.yaml).
2. In Render: New → Web Service → build from the GitHub repo
   (or use the `render.yaml` blueprint). Runtime: Docker, plan: Free.
3. Env vars (set in Render dashboard; `APIFY_*` optional, leave unset
   if unused): `APP_ENV=production`, `APP_TIMEZONE=Asia/Karachi`,
   `DB_PATH=/var/www/html/storage/app.sqlite`. `APP_URL` is NOT set —
   config.php falls back to Render's `RENDER_EXTERNAL_URL`.
4. The container runs `php bin/migrate.php` on boot, then Apache on
   `$PORT` with document root `public/`. Health check: `/login`.
5. After first deploy, open `<live-url>/setup` and create the owner
   account (one-time), then sign in at `/login`.
6. **SQLite caveat (Render Free): the database file lives on the
   container's ephemeral disk — data (boards, users, uploads) resets
   on redeploy/restart.** For the live test, re-create the owner via
   `/setup` after each deploy. Persistent storage needs a Render disk
   (paid) or a hosted MySQL/Postgres + a Database.php DSN change
   (MySQL schema is in `migrations/mysql_schema.sql`).

## Generic PHP hosting

1. PHP 8.3+ on shared/free PHP hosting; document root = `public/`.
2. Copy `.env.example` to `.env`; set `APP_ENV=production`,
   `APP_URL=https://your-domain`, `APP_TIMEZONE`.
3. Run `migrations/mysql_schema.sql` on MySQL/MariaDB; configure the
   PDO DSN from environment variables (edit `src/Database.php` —
   SQLite is local-dev only).
4. Serve over HTTPS (required for PWA install + service worker).
   Set the session cookie `secure` flag in `src/Auth.php` to `true`
   behind HTTPS.
5. `storage/` must be writable by the web server; `storage/uploads/`
   must not execute PHP (deny via web-server config).
6. Run `php bin/migrate.php` equivalent for MySQL, then create the
   owner via the web `/setup` page (one-time) or `php bin/create-owner.php`.
7. Optional Apify: set `APIFY_API_KEY` / `APIFY_ACTOR_ID` in `.env`
   only. Never commit `.env`.
8. Verify: login, dashboard counts, create a board, archive search,
   CSV import preview, passkey rotation, sign-out, PWA manifest +
   service worker (see docs/pwa.md).
9. Back up the database file / MySQL dumps regularly; uploads live in
   `storage/uploads/`.
