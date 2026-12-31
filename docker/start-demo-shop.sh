#!/bin/sh
# Prepares the demo shop the first time, then serves it on port 8000.
set -e

if [ ! -f .env ]; then
    cp .env.example .env
fi

# The lock file does not know what a newer EyeBeam needs.
if [ -f composer.lock ] && [ ../composer.json -nt composer.lock ]; then
    composer update ktoyoshima/eyebeam --with-all-dependencies --no-interaction
    touch composer.lock
else
    composer install --no-interaction
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate
fi

php ../docker/allow-simulation-databases.php
php artisan migrate --seed --force

exec php artisan serve --host=0.0.0.0 --port=8000
