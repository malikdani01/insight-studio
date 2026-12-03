# Insight Studio — Render deploy (Docker, php:8.3-apache).
# Document root is public/; SQLite lives in storage/ (ephemeral on Render
# Free — see docs/deployment.md). Migrations run on every boot.
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev \
    && docker-php-ext-install pdo_sqlite sqlite3 \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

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
    DB_PATH=/var/www/html/storage/app.sqlite

ENTRYPOINT ["insight-entrypoint.sh"]
CMD ["apache2-foreground"]
