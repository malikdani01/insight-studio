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

exec "$@"
