#!/bin/sh
set -eu
umask 0027

php -r '$key = getenv("APP_KEY") ?: ""; if (!str_starts_with($key, "base64:") || strlen(base64_decode(substr($key, 7), true) ?: "") !== 32) { fwrite(STDERR, "Set a stable, valid APP_KEY in the staging environment.\n"); exit(1); }'
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan config:cache --no-interaction
exec "$@"
