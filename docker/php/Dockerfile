FROM php:8.4-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpq-dev \
    libicu-dev \
    libzip-dev \
    qpdf \
    ghostscript \
    poppler-utils \
    ocrmypdf \
    tesseract-ocr \
    tesseract-ocr-spa \
    imagemagick \
    && docker-php-ext-install pdo_pgsql intl zip opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
