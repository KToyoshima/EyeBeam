#!/bin/sh
# Prepares the demo shop the first time, then serves it on port 8000.
set -e

if [ ! -f .env ]; then
    cp .env.example .env
fi

composer install --no-interaction

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate
fi

php ../docker/allow-simulation-databases.php
php artisan migrate --seed --force

exec php artisan serve --host=0.0.0.0 --port=8000
