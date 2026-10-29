#!/bin/sh
set -eu
cd /var/www/html
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage
# Public uploads must be readable by the separate Nginx image.
chmod 755 storage storage/app storage/app/public
