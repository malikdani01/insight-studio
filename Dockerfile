# Insight Studio — Render deploy (Docker, php:8.3-apache).
# Document root is public/; SQLite lives in storage/ (ephemeral on Render
# Free — see docs/deployment.md). Migrations run on every boot.
FROM php:8.3-apache

# GD (Step 8-thumb, 2026-12-06): ThumbnailStore::storeBytes downscales
# covers to 800px and writes 240px grid variants with GD — but the
# image never carried the extension, so on live the GD-gated code
# silently skipped and full-size covers (up to 1.1 MB) were stored and
# served. GD with JPEG/WebP support is required from this deploy on.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev libjpeg-dev libpng-dev libwebp-dev curl ca-certificates python3 ffmpeg git \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_sqlite gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# yt-dlp (free TikTok video download, user-approved 2026-12-04):
# standalone binary, PINNED to the version proven against the live
# link (2026.11.23) with a SHA-256 check. It lives in the image so it
# survives container restarts (Render Free has no persistent disk).
# The binary is a zipapp with a `#!/usr/bin/env python3` shebang, so
# the image MUST also carry a Python interpreter — and it must be the
# FULL python3, not python3-minimal: minimal strips stdlib modules
# yt-dlp imports at startup (e.g. getpass), so yt-dlp crashed with
# exit 1 `ModuleNotFoundError: No module named 'getpass'` on the live
# fetch (round 12, live Render log 2026-12-04). No ffmpeg is needed
# for the DOWNLOAD (single combined mp4, no merge) — but ffmpeg IS
# needed for the hero thumbnail: round 22 extracts the video's TRUE
# first frame (t=0) with it, because TikTok's chosen cover is the ~1s
# captioned frame, not t=0 (ThumbnailStore::extractFirstFrame). A
# missing ffmpeg only degrades to the actor-cover fallback, never to
# an error. Missing python3 entirely = instant exit 127 and no video
# is ever attempted (round 11, live log 2026-12-04). If TikTok changes
# break extraction, bump the version + hash together.
RUN curl -fsSL -o /usr/local/bin/yt-dlp https://github.com/yt-dlp/yt-dlp/releases/download/2026.11.23/yt-dlp \
    && echo 'e8665ed64d6b9172773e812f891fb707a0cb1ee8d9ef4fc1acb00cabee4c5256  /usr/local/bin/yt-dlp' | sha256sum -c - \
    && chmod +x /usr/local/bin/yt-dlp

# Upload limits (thumbnails + optional video upload).
COPY docker/php.ini /usr/local/etc/php/conf.d/insight-studio.ini

COPY . /var/www/html

RUN sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && mkdir -p /var/www/html/storage/uploads \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 775 /var/www/html/storage

COPY docker-entrypoint.sh /usr/local/bin/insight-entrypoint.sh
RUN chmod +x /usr/local/bin/insight-entrypoint.sh

ENV APP_ENV=production \
    DB_PATH=/var/www/html/storage/app.sqlite \
    YT_DLP_PATH=/usr/local/bin/yt-dlp

ENTRYPOINT ["insight-entrypoint.sh"]
CMD ["apache2-foreground"]
