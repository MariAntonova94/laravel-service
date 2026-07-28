FROM php:8.5-fpm-alpine3.24 AS app

RUN apk add --no-cache \
        bash \
        icu-dev \
        libpq-dev \
        libzip-dev \
        oniguruma-dev \
        sqlite-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pdo_sqlite \
        zip

COPY --from=composer:2.10.2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY --chown=www-data:www-data composer.* ./

USER www-data

RUN composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        --no-scripts

USER root

COPY --chown=www-data:www-data . .
COPY docker/php/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf

RUN mkdir -p \
        storage/app/private/reports \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

RUN composer dump-autoload --optimize

FROM nginx:stable-alpine3.24 AS web

COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --chown=nginx:nginx public /var/www/html/public

USER nginx
