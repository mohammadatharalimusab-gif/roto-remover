#!/bin/sh
npx prisma migrate deploy || true
set -e
python3 ai/service.py &
cd web
mkdir -p storage/app/roto storage/framework/cache storage/framework/sessions storage/framework/views database
touch database/database.sqlite
php artisan migrate --force || true
# Multiple workers so progress polling answers while uploads run.
PHP_CLI_SERVER_WORKERS=${PHP_CLI_SERVER_WORKERS:-4} exec php artisan serve --host=0.0.0.0 --port=${PORT:-10000}
