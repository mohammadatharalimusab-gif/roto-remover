#!/bin/sh
set -e
mkdir -p web/database web/storage/app/public web/storage/framework/cache web/storage/framework/sessions web/storage/framework/views web/bootstrap/cache
touch web/database/database.sqlite
python3 ai/service.py &
cd web
php artisan migrate --force || true
exec php artisan serve --host=0.0.0.0 --port=${PORT:-10000}
