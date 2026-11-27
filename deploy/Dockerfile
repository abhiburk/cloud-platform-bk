# Cloud Platform — staging/production images. NOT used for local development (Herd + DBngin; see README.md).
# Build from the repository root:
#   docker build -f deploy/Dockerfile --target app -t cloud-platform-app:<version> .
#   docker build -f deploy/Dockerfile --target web -t cloud-platform-web:<version> .

ARG PHP_VERSION=8.4

# 1. Backend PHP dependencies (no dev packages), optimised autoloader.
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader --ignore-platform-req=ext-*
COPY backend/ .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts

# 2. Customer Portal build (static files).
FROM node:22-alpine AS portal
WORKDIR /portal
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ .
RUN npm run build-only

# 3. PHP runtime: PHP-FPM, Horizon worker, scheduler and release jobs all use this image.
FROM php:${PHP_VERSION}-fpm-alpine AS app

RUN apk add --no-cache icu-libs libpq fcgi \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl bcmath pcntl posix opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY deploy/php/php.ini /usr/local/etc/php/conf.d/zz-cloud-platform.ini
COPY deploy/php/www.conf /usr/local/etc/php-fpm.d/zz-cloud-platform.conf
COPY --chmod=0755 deploy/php/entrypoint.sh /usr/local/bin/cloud-platform-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html

RUN rm -rf tests .env .env.* phpunit.xml \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
# Filament's static assets (normally published by composer's post-autoload-dump).
RUN APP_KEY=base64:$(head -c 32 /dev/urandom | base64) php artisan filament:assets --no-interaction

ENTRYPOINT ["cloud-platform-entrypoint"]
CMD ["php-fpm"]

# 4. Web: Caddy serves the portal and backend static files, and passes PHP routes to `app`.
FROM caddy:2-alpine AS web
COPY deploy/caddy/Caddyfile /etc/caddy/Caddyfile
COPY --from=app /var/www/html/public /srv/backend/public
COPY --from=portal /portal/dist /srv/portal
