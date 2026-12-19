#!/bin/sh
set -e
python3 ai/service.py &
cd web
exec php artisan serve --host=0.0.0.0 --port=${PORT:-10000}
