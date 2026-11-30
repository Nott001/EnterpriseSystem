# PHP 8.4 FPM for local development and CI (ADR 006).
FROM php:8.4-fpm-alpine@sha256:c0e41e0c856bf97b2e749f40a804031ce938d0d496c4c7d91ad416d993172826

# GD (JPEG, PNG, WebP) re-encodes uploaded images (VAL-05, ADR 027).
RUN apk add --no-cache icu-libs libzip libpng libjpeg-turbo libwebp \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev linux-headers libpng-dev libjpeg-turbo-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl opcache zip bcmath pcntl gd \
 && pecl install pcov \
 && docker-php-ext-enable pcov \
 && apk del .build-deps

COPY --from=composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-erp.ini
COPY opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /var/www/backend
