# Setup — local development

Requirements: PHP 8.3+ with pdo_sqlite, curl, gd (icons only), mbstring.
No Composer, no Node build, no external PHP packages.

```bash
cd insight-studio
cp .env.example .env
php bin/migrate.php
php -S localhost:8000 -t public public/index.php
```

1. Open http://localhost:8000/setup — create the owner account
   (display name, email, passkey min 8 chars). This page disappears
   once any user exists. There is no default passkey.
2. Sign in at http://localhost:8000/login.
3. Optional demo data: Create → "Load demo dataset", or `php bin/seed.php`.

## Environment (.env)
- `DB_PATH` — SQLite file, default `storage/app.sqlite`.
- `APIFY_API_KEY`, `APIFY_ACTOR_ID` — optional. Leave blank and TikTok
  link fetch reports "not configured" instead of inventing data.
- `APP_URL`, `APP_TIMEZONE` — display / session defaults.

## Production database
Run `migrations/mysql_schema.sql` against MySQL/MariaDB and point the
app at it by editing `src/Database.php` to use the MySQL DSN from
environment variables (see docs/deployment.md). The SQLite schema and
the MySQL schema define the same tables and columns.
