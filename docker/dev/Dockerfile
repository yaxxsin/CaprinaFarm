# Image dev untuk `php spark serve` (bukan image production; lihat prd.md → Layanan Docker Compose).
FROM php:8.4-cli-alpine
RUN apk add --no-cache icu-libs libpq icu-dev postgresql-dev \
 && docker-php-ext-install intl pgsql \
 && apk del icu-dev postgresql-dev
WORKDIR /app
EXPOSE 8080
CMD ["php", "spark", "serve", "--host", "0.0.0.0", "--port", "8080"]
