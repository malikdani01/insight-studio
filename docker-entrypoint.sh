#!/bin/bash
# Insight Studio — Render entrypoint.
# Apache must listen on Render's $PORT (default 80 locally), then run
# migrations so a fresh container always has a usable database.
set -e

PORT="${PORT:-80}"
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html
# Step 3 (backup/restore): if the container's disk was wiped (every
# Render Free deploy/restart), restore the database + uploads from the
# private backup repo BEFORE migrations run. Never blocks boot — a
# failed or unconfigured restore just prints a line and continues.
php bin/restore.php || true
php bin/migrate.php

# The DB file is created by migrate.php running as root, but Apache runs
# as www-data — without this, SQLite is read-only and /setup + /login
# fail with "attempt to write a readonly database".
mkdir -p storage/uploads
chown -R www-data:www-data storage
chmod 775 storage storage/uploads
[ -f storage/app.sqlite ] && chmod 664 storage/app.sqlite

# fix54: warm the feed + profile videos in the background after every
# boot — a deploy wipes storage/profile-videos/, so without this the
# reels show "Loading video…" until each video re-downloads on
# demand. Runs as www-data (so the files it downloads are readable
# by Apache and the download route can keep writing into the same
# directory); detached, never blocks boot; the worker exits at once
# if another warm-up is already running.
( su www-data -s /bin/bash -c 'cd /var/www/html && php bin/feed-warmup.php >> storage/feed-warmup.log 2>&1' || true ) &

# fix352: restart/deploy par adhoori fetch khud resume ho — naye
# container mein har 'running' job ka worker mar chuka hota hai.
# Detached, boot block nahi karta; bounded attempts ke andar job
# requeue + worker spawn ho jata hai, user ko dobara try nahi karna.
( su www-data -s /bin/bash -c 'cd /var/www/html && php bin/fetch-resume.php >> storage/fetch-jobs.log 2>&1' || true ) &

exec "$@"
