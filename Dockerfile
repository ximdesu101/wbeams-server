# syntax=docker/dockerfile:1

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
FROM php:8.3-cli-bookworm AS assets
WORKDIR /app

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ctype curl dom fileinfo filter gd mbstring openssl pcre pdo pdo_mysql pdo_sqlite redis session tokenizer xml zip bcmath intl

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip curl ca-certificates gnupg \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

COPY package.json package-lock.json ./
RUN npm ci

COPY --from=vendor /app/vendor ./vendor
COPY . .

# Minimal env for artisan/package discovery during Vite build
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && cp .env.example .env \
    && php artisan key:generate --force --ansi \
    && APP_ENV=production DB_CONNECTION=sqlite DB_DATABASE=:memory: SESSION_DRIVER=array CACHE_STORE=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=log MAIL_MAILER=log php artisan package:discover --ansi \
    && npm run build \
    && rm -f .env

# --- Production runtime ---
FROM php:8.3-cli-bookworm AS runtime
WORKDIR /app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_STACK=single \
    PORT=8080

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions ctype curl dom fileinfo filter gd mbstring openssl pcre pdo pdo_mysql redis session tokenizer xml zip bcmath intl pcntl

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates \
    && rm -rf /var/lib/apt/lists/*

COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY . .

RUN mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 8080

# Default web command. For queue worker, override in Railway service start command:
# php artisan queue:work --tries=3 --timeout=90 --sleep=3 --max-time=3600
CMD ["sh", "-c", "php artisan package:discover --ansi && php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=${PORT:-8080}"]
