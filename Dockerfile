FROM php:8.3-fpm-bookworm

ARG WWWGROUP=1000
ARG WWWUSER=1000
ARG COMPOSER_NO_DEV=0

ENV COMPOSER_ALLOW_SUPERUSER=1
ENV COMPOSER_HOME=/tmp/composer
ENV COMPOSER_NO_DEV=${COMPOSER_NO_DEV}

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        default-mysql-client \
        git \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

RUN groupmod -o -g "${WWWGROUP}" www-data \
    && usermod -o -u "${WWWUSER}" -g www-data www-data

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
    && sha256sum composer.lock > vendor/.composer-lock-hash

COPY . .

RUN composer dump-autoload --optimize --no-interaction \
    && mkdir -p \
        bootstrap/cache \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
    && chown -R "${WWWUSER}:${WWWGROUP}" bootstrap/cache storage

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-h2o.ini
COPY docker/php/entrypoint.sh /usr/local/bin/h2o-entrypoint

RUN chmod +x /usr/local/bin/h2o-entrypoint

ENTRYPOINT ["h2o-entrypoint"]
CMD ["php-fpm"]
