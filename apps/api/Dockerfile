# syntax=docker/dockerfile:1
FROM php:8.5-fpm-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip libfcgi-bin \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip pcntl bcmath \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

WORKDIR /var/www/html

FROM php-base AS build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database/migrations ./database/migrations
COPY database/seeders/DatabaseSeeder.php database/seeders/RolesAndPermissionsSeeder.php database/seeders/AnimeListStatusSeeder.php database/seeders/AnimeVideoLookupsSeeder.php database/seeders/CharacterQuoteSeeder.php database/seeders/ChallengeSeeder.php ./database/seeders/
COPY resources ./resources
COPY routes ./routes
COPY public ./public
COPY artisan cacert.pem ./
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && php artisan package:discover --no-interaction \
    && composer check-platform-reqs --no-dev

FROM php-base AS runtime
COPY --from=build /var/www/html /var/www/html
COPY docker/php.ini /usr/local/etc/php/conf.d/99-favespace.ini
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zz-favespace.conf
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/favespace-entrypoint
RUN sed -i '/^user =/d; /^group =/d' /usr/local/etc/php-fpm.d/www.conf \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["favespace-entrypoint"]
CMD ["php-fpm", "-F"]

FROM nginxinc/nginx-unprivileged:1.28-alpine AS http
COPY docker/nginx.conf /etc/nginx/nginx.conf
USER nginx
EXPOSE 8080
ENTRYPOINT ["nginx"]
CMD ["-g", "daemon off;"]

FROM postgres:17-alpine AS database
COPY --chmod=755 docker/init-database.sh /docker-entrypoint-initdb.d/10-favespace.sh
