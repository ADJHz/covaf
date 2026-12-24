# syntax=docker/dockerfile:1

FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction

FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN if [ -f package-lock.json ]; then npm ci --ignore-scripts; else npm install --ignore-scripts; fi
COPY --from=composer /app /app
RUN npm run build

FROM php:8.5-fpm AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libzip-dev \
        sqlite3 \
        libsqlite3-dev \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        mbstring \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        opcache \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/laravel.ini

RUN sed -i \
        -e 's/^user = www-data/user = laravel/' \
        -e 's/^group = www-data/group = laravel/' \
        /usr/local/etc/php-fpm.d/www.conf

RUN groupadd --gid 1000 laravel \
    && useradd --uid 1000 --gid laravel --create-home laravel

WORKDIR /var/www/html

COPY --from=composer --chown=laravel:laravel /app/vendor ./vendor
COPY --chown=laravel:laravel . .
COPY --from=assets --chown=laravel:laravel /app/public/build ./public/build

COPY docker/entrypoint.sh /usr/local/bin/laravel-entrypoint
RUN chmod 0755 /usr/local/bin/laravel-entrypoint \
    && mkdir -p storage/framework/cache storage/framework/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R laravel:laravel storage bootstrap/cache database public/build \
    && touch database/database.sqlite \
    && chown laravel:laravel database/database.sqlite

USER laravel

ENTRYPOINT ["laravel-entrypoint"]
CMD ["php-fpm", "-F"]

