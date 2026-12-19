#!/bin/sh
set -e
python3 ai/service.py &
cd web
# Force our php.ini (200M uploads) for this process AND the php -S child
# that `artisan serve` spawns (env is inherited). Without this, PHP's
# default post_max_size=8M silently drops phone-video uploads and the
# client gets an HTML warning page with HTTP 200 instead of JSON.
export PHPRC="$(pwd)/php.ini"
mkdir -p storage/app/roto storage/framework/cache storage/framework/sessions storage/framework/views database
touch database/database.sqlite
php artisan migrate --force || true
# Serve directly with php -S and explicit -d limits: `artisan serve`
# spawns a child that does NOT inherit PHPRC/-d flags, so uploads over
# PHP's default 8M post_max_size were dropped with an HTML 200 warning.
# Multiple workers so progress polling answers while uploads run.
PHP_CLI_SERVER_WORKERS=${PHP_CLI_SERVER_WORKERS:-4} exec php \
  -d upload_max_filesize=200M -d post_max_size=210M -d memory_limit=512M \
  -d max_execution_time=300 -d max_input_time=300 \
  -d display_errors=Off -d log_errors=On \
  -S 0.0.0.0:${PORT:-10000} -t public server.php
