# syntax=docker/dockerfile:1
# force-rebuild: 2

# --- Composer dependencies ---
FROM composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts \
    --ignore-platform-reqs

# --- Frontend build (needs PHP + vendor for Wayfinder/Vite plugins) ---
FROM php:8.4-cli-bookworm AS assets
WORKDIR /app

# Build-safe defaults for any artisan command spawned during build (package:discover, Wayfinder, etc.)
ENV APP_ENV=production \
    APP_DEBUG=false \
    DB_CONNECTION=sqlite \
    DB_DATABASE=:memory: \
    SESSION_DRIVER=array \
    CACHE_STORE=array \
    QUEUE_CONNECTION=sync \
    BROADCAST_CONNECTION=log \
    MAIL_MAILER=log \
    LOG_CHANNEL=stack \
    LOG_STACK=single \
    LOG_LEVEL=warning

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ctype curl dom fileinfo filter gd mbstring openssl pcre pdo pdo_mysql pdo_sqlite session tokenizer xml zip bcmath intl

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip curl ca-certificates gnupg \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

COPY package.json package-lock.json ./
RUN npm ci

COPY --from=vendor /app/vendor ./vendor
COPY . .

# Minimal .env for artisan during Vite/Wayfinder build; DB defaults are also set via ENV above.
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && cp .env.example .env \
    && php -r '$p=".env"; $e=file_get_contents($p); foreach(["DB_CONNECTION"=>"sqlite","DB_DATABASE"=>":memory:","SESSION_DRIVER"=>"array","CACHE_STORE"=>"array","QUEUE_CONNECTION"=>"sync","BROADCAST_CONNECTION"=>"log","MAIL_MAILER"=>"log"] as $k=>$v){ $e=preg_replace("/^".preg_quote($k,"/")."=.*/m", $k."=".$v, $e, -1, $c); if(!$c){ $e.=PHP_EOL.$k."=".$v; } } file_put_contents($p,$e);' \
    && php artisan key:generate --force --ansi \
    && php -d display_errors=1 artisan package:discover --ansi \
    && php artisan view:cache --ansi \
    && npm run build \
    && rm -f .env

# --- Production runtime ---
FROM php:8.4-fpm-bookworm AS runtime
WORKDIR /app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_STACK=single \
    PORT=8080

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ctype curl dom fileinfo filter gd mbstring openssl pcre pdo pdo_mysql session tokenizer xml zip bcmath intl pcntl opcache

# phpredis: build without phpser (phpser breaks on PHP 8.4 with "Cannot find php_phpser_api.h")
RUN set -eux; \
    pecl download redis; \
    tar -xzf redis-*.tgz; \
    cd redis-*; \
    phpize; \
    ./configure --enable-redis-phpser=no --enable-redis-igbinary=no --enable-redis-lzf=no --enable-redis-zstd=no --enable-redis-msgpack=no --enable-redis-lz4=no; \
    make -j"$(nproc)"; \
    make install; \
    docker-php-ext-enable redis; \
    cd ..; \
    rm -rf redis-* redis-*.tgz

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates nginx gettext-base \
    && rm -rf /var/lib/apt/lists/* \
    && printf '[www]\nclear_env = no\npm = dynamic\npm.max_children = 20\npm.start_servers = 5\npm.min_spare_servers = 3\npm.max_spare_servers = 10\npm.max_requests = 500\n' > /usr/local/etc/php-fpm.d/zz-env.conf \
    && printf 'opcache.enable=1\nopcache.memory_consumption=128\nopcache.interned_strings_buffer=16\nopcache.max_accelerated_files=20000\nopcache.validate_timestamps=0\n' > /usr/local/etc/php/conf.d/zz-opcache.ini

COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY . .
COPY --from=assets /app/storage/framework/views ./storage/framework/views

COPY docker/nginx.conf /etc/nginx/nginx.conf.template
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8080

# Default web command. For queue worker, override in Railway service start command:
# php artisan queue:work --tries=3 --timeout=90 --sleep=3 --max-time=3600
CMD ["/usr/local/bin/entrypoint.sh"]
