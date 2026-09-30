#!/bin/sh
set -eu

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

current_lock_hash="$(sha256sum composer.lock)"
installed_lock_hash=""

if [ -f vendor/.composer-lock-hash ]; then
    installed_lock_hash="$(cat vendor/.composer-lock-hash)"
fi

if [ ! -f vendor/autoload.php ] || [ "$current_lock_hash" != "$installed_lock_hash" ]; then
    composer install --no-interaction --no-progress --prefer-dist
    printf '%s\n' "$current_lock_hash" > vendor/.composer-lock-hash
fi

if [ -z "${APP_KEY:-}" ] && grep -q '^APP_KEY=$' .env; then
    php artisan key:generate --force --no-interaction
fi

mkdir -p \
    bootstrap/cache \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/cache/mpdf \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs

chown -R www-data:www-data bootstrap/cache storage
chmod -R ug+rwX bootstrap/cache storage

exec "$@"
