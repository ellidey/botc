FROM php:8.4-fpm-alpine

RUN apk add --no-cache git unzip postgresql-dev oniguruma-dev libxml2-dev \
    && i=0 \
    && until [ "$i" -ge 5 ]; do \
        docker-php-ext-install mbstring xml bcmath pcntl pdo_pgsql pgsql && break; \
        i=$((i + 1)); \
        echo "Retrying docker-php-ext-install ($i/5)"; \
        sleep 3; \
      done \
    && [ "$i" -lt 5 ]

RUN { \
    echo "opcache.enable=1"; \
    echo "opcache.enable_cli=1"; \
    echo "opcache.validate_timestamps=1"; \
    echo "opcache.revalidate_freq=1"; \
    echo "realpath_cache_size=4096K"; \
    echo "realpath_cache_ttl=600"; \
} > /usr/local/etc/php/conf.d/zz-performance.ini

RUN { \
    echo "upload_max_filesize=20M"; \
    echo "post_max_size=20M"; \
    echo "max_file_uploads=20"; \
} > /usr/local/etc/php/conf.d/zz-upload.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

EXPOSE 9000 8080
