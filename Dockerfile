# syntax=docker/dockerfile:1
# GEF Integrated Platform - Laravel 13, Filament 5, PostgreSQL
# The build context is the Laravel repository root.
FROM php:8.4-apache-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates curl git unzip \
        libicu-dev libpq-dev libzip-dev libonig-dev \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath exif gd intl mbstring opcache pdo_pgsql pgsql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html

FROM php-base AS dependencies
COPY composer.json composer.lock ./
# No Laravel post-install scripts until the application files are present.
RUN composer install --no-dev --no-interaction --prefer-dist \
    --no-progress --no-scripts --optimize-autoloader

FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Tailwind's app.css scans Laravel vendor pagination templates.
COPY --from=dependencies /var/www/html/vendor ./vendor
RUN npm run build

FROM php-base AS runtime
ENV APP_ENV=production \
    APP_DEBUG=false \
    PORT=8080 \
    RUN_MIGRATIONS=false

COPY . .
COPY --from=dependencies /var/www/html/vendor ./vendor
COPY --from=frontend /build/public/build ./public/build
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/gef.ini
COPY docker/entrypoint.sh /usr/local/bin/gef-entrypoint

RUN chmod 0755 /usr/local/bin/gef-entrypoint \
    && mkdir -p \
        bootstrap/cache \
        storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/testing storage/framework/views \
        storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache \
    && composer dump-autoload --no-dev --no-scripts --optimize \
    && php artisan package:discover --ansi

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-8080}/up" > /dev/null || exit 1
ENTRYPOINT ["gef-entrypoint"]
CMD ["apache2-foreground"]
