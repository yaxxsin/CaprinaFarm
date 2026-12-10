# Image production (B6). Dua target dari satu file:
#   app = PHP-FPM (non-root) + kode, web = Nginx + isi public/.
# Build: docker compose -f compose.production.yaml build

# vendor tanpa paket dev, diunduh dari Packagist (vendor/ tidak ikut git, jadi tidak ada di server hasil clone)
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --optimize-autoloader --ignore-platform-req=ext-intl

FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache icu-libs libpq icu-dev postgresql-dev \
 && docker-php-ext-install intl pgsql opcache \
 && apk del icu-dev postgresql-dev
COPY docker/prod/php.ini /usr/local/etc/php/conf.d/caprina.ini
COPY docker/prod/fpm.conf /usr/local/etc/php-fpm.d/zz-caprina.conf
WORKDIR /app
COPY spark composer.json ./
COPY app app
COPY public/index.php public/index.php
COPY --from=vendor /app/vendor vendor
RUN mkdir -p writable/cache writable/logs writable/session writable/uploads writable/debugbar \
 && chown -R www-data:www-data writable
USER www-data
EXPOSE 9000

FROM nginx:alpine AS web
COPY docker/prod/nginx/caprina.inc docker/prod/nginx/headers.inc /etc/nginx/
COPY docker/prod/nginx/http.conf.template /etc/nginx/templates-http/default.conf.template
COPY docker/prod/nginx/https.conf.template /etc/nginx/templates-https/default.conf.template
COPY docker/prod/nginx/30-reload.sh /docker-entrypoint.d/
COPY public /app/public
