# syntax=docker/dockerfile:1
FROM php:8.4-fpm-bookworm AS php-base
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       ca-certificates curl unzip libfcgi-bin libicu-dev libxml2-dev libonig-dev libzip-dev libsqlite3-dev \
    && docker-php-ext-install -j2 bcmath dom intl mbstring pcntl pdo_mysql pdo_sqlite zip opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
COPY docker/php/homcuts.ini /usr/local/etc/php/conf.d/zz-homcuts.ini
COPY docker/php/zz-homcuts.conf /usr/local/etc/php-fpm.d/zz-homcuts.conf

FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY barbershop-laravel/composer.json barbershop-laravel/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader

FROM vendor AS vendor-test
RUN composer install --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader

FROM node:22-alpine AS assets
WORKDIR /app
COPY barbershop-laravel/package.json barbershop-laravel/package-lock.json ./
RUN npm ci
COPY barbershop-laravel/resources ./resources
COPY barbershop-laravel/public ./public
COPY barbershop-laravel/vite.config.js ./vite.config.js
RUN npm run build && rm -f public/hot

FROM php-base AS runtime
WORKDIR /var/www/html
COPY docker/php/preflight.php /opt/homcuts/preflight.php
COPY docker/php/entrypoint.sh /usr/local/bin/homcuts-entrypoint
RUN chmod 755 /usr/local/bin/homcuts-entrypoint
COPY --chown=www-data:www-data barbershop-laravel ./
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && rm -rf public/storage \
    && ln -s /var/www/html/storage/app/public public/storage \
    && rm -f public/hot \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod 755 storage storage/app storage/app/public
USER www-data
ENTRYPOINT ["/usr/local/bin/homcuts-entrypoint"]
EXPOSE 9000
CMD ["php-fpm", "-F"]
STOPSIGNAL SIGQUIT

FROM runtime AS testing
USER root
COPY --from=vendor-test --chown=www-data:www-data /app/vendor ./vendor
RUN php artisan package:discover --ansi && chown -R www-data:www-data bootstrap/cache
USER www-data
CMD ["php", "vendor/bin/phpunit", "--testdox", "--do-not-cache-result"]

FROM nginx:stable-alpine AS nginx
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /app/public /var/www/html/public
RUN rm -rf /var/www/html/public/storage \
    && mkdir -p /var/www/html/storage/app/public \
    && ln -s /var/www/html/storage/app/public /var/www/html/public/storage
EXPOSE 80

FROM runtime AS app
