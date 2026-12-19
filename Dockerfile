FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 python3-pip ffmpeg git unzip libzip-dev libpng-dev libonig-dev libxml2-dev \
 && docker-php-ext-install zip gd mbstring xml bcmath \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# Phone videos easily exceed PHP defaults (upload 2M / post 8M); without this
# PHP silently drops the POST and Laravel returns HTML, breaking JSON parsing.
RUN printf 'upload_max_filesize=200M\npost_max_size=210M\nmemory_limit=512M\nmax_execution_time=300\ndisplay_errors=Off\nlog_errors=On\n' \
    > /usr/local/etc/php/conf.d/uploads.ini
WORKDIR /app
COPY ai/requirements.txt ai/requirements.txt
RUN pip3 install --break-system-packages --no-cache-dir -r ai/requirements.txt
COPY web/composer.json web/composer.lock* web/
RUN cd web && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts || composer update --no-dev --optimize-autoloader --no-interaction --no-scripts
COPY . .
RUN cd web && php artisan package:discover --ansi || true; cp -n .env.example .env; php artisan key:generate --force || true; \
    mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache; \
    chmod -R 777 storage bootstrap/cache
EXPOSE 10000
CMD ["sh","start.sh"]
