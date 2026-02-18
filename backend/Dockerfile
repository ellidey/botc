FROM php:8.4-cli-alpine

RUN apk add --no-cache git unzip postgresql-dev oniguruma-dev libxml2-dev \
    && docker-php-ext-install mbstring xml bcmath pcntl pdo_pgsql pgsql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

EXPOSE 8000
