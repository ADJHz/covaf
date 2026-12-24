#!/bin/sh
set -eu

: "${APP_KEY:?APP_KEY is required in .env}"
: "${APP_ENV:?APP_ENV is required in .env}"
: "${APP_URL:?APP_URL is required in .env}"
: "${DB_CONNECTION:?DB_CONNECTION is required in .env}"

mkdir -p /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/app/public \
    /var/www/html/storage/app/private \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache \
    /var/www/html/database

if [ "$DB_CONNECTION" = "sqlite" ]; then
    touch /var/www/html/database/database.sqlite
fi

case "${CONTAINER_ROLE:-app}" in
    app)
        php artisan optimize
        php artisan migrate --force
        exec "$@"
        ;;
    worker|scheduler|reverb)
        php artisan optimize
        exec "$@"
        ;;
    *)
        exec "$@"
        ;;
esac

