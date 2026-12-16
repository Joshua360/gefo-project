#!/bin/sh
set -eu

port="${PORT:-8080}"
case "$port" in
    ''|*[!0-9]*) echo "Invalid PORT: expected an integer" >&2; exit 1 ;;
esac
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo "Invalid PORT: expected a value from 1 to 65535" >&2
    exit 1
fi

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is required. Generate one and set it in the runtime environment." >&2
    exit 1
fi

# Supports container platforms that assign their own PORT.
sed -i "s/^Listen 80$/Listen $port/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:$port>/" /etc/apache2/sites-available/000-default.conf

# Named volumes are initially empty. Recreate Laravel's writable directories.
mkdir -p bootstrap/cache \
    storage/app/private storage/app/public \
    storage/framework/cache/data storage/framework/sessions \
    storage/framework/testing storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Public media is stored outside public/ and exposed via this symlink.
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    ln -s ../storage/app/public public/storage
fi

# Never deploy cached build-time config or stale compiled views.
php artisan config:clear
php artisan view:clear

# Local convenience; set to false for cloud deployments and migrate separately.
if [ "${RUN_MIGRATIONS:-false}" = 'true' ]; then
    php artisan migrate --force
fi

if [ "${APP_ENV:-production}" = 'production' ]; then
    php artisan config:cache
fi

exec "$@"
