#!/bin/sh
# Container start-up on Fly.io: prepare the volume, migrate, then run the queue worker and web server.
set -e

if [ "$(id -u)" = "0" ]; then
    mkdir -p /persist/app/public /persist/app/private
    [ -f /persist/database.sqlite ] || touch /persist/database.sqlite
    chown -R www-data:www-data /persist
    exec setpriv --reuid=www-data --regid=www-data --init-groups "$0"
fi

export HOME=/tmp

# Migrations run here because a release command cannot reach the SQLite volume.
php artisan migrate --force
php artisan optimize

while true; do
    php artisan queue:work --tries=3 --max-time=3600 || true
    sleep 5
done &

exec frankenphp php-server --root /app/public --listen :8080
