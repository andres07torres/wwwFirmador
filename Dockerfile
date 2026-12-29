FROM php:8.4-cli-alpine AS composer_builder

RUN apk add --no-cache git unzip icu-dev postgresql-dev libzip-dev freetype-dev libjpeg-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install intl pdo_pgsql pgsql zip gd

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

FROM node:22-alpine AS assets_builder

WORKDIR /app

COPY package.json package-lock.json vite.config.js ./
COPY --from=composer_builder /app/vendor ./vendor
COPY assets ./assets

RUN npm ci && npm run build

FROM php:8.4-fpm-alpine AS app_php

RUN apk add --no-cache icu-libs libpq libzip freetype libjpeg-turbo libpng \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev freetype-dev libjpeg-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) intl pdo_pgsql pgsql zip gd opcache \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && apk del .build-deps

WORKDIR /var/www/html

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

COPY --from=composer_builder /app/vendor ./vendor
COPY . .
COPY --from=assets_builder /app/public/build ./public/build
COPY --from=assets_builder /app/public/build /var/www/public_build

RUN mkdir -p var/cache var/log && chown -R www-data:www-data var

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["php-fpm"]
