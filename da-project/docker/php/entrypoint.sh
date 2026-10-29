#!/bin/sh
set -eu
cd /var/www/html
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs
# One-off maintenance commands must not rebuild caches or change permissions.
if [ "${APP_ENV:-}" = production ] && { [ "$1" = php-fpm ] || [ "${3:-}" = schedule:work ]; }; then
    php /opt/homcuts/preflight.php
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
fi
exec "$@"
