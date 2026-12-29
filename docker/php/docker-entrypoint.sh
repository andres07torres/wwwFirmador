#!/bin/sh
set -e

mkdir -p var/cache var/log

if [ -d /var/www/public_build ]; then
    mkdir -p /var/www/html/public/build
    rm -rf /var/www/html/public/build/*
    cp -a /var/www/public_build/. /var/www/html/public/build/
fi

chown -R www-data:www-data var

php bin/console cache:clear --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

chown -R www-data:www-data var

exec "$@"
