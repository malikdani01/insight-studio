#!/bin/bash
# Insight Studio — Render entrypoint.
# Apache must listen on Render's $PORT (default 80 locally), then run
# migrations so a fresh container always has a usable database.
set -e

PORT="${PORT:-80}"
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html
php bin/migrate.php

exec "$@"
