#!/bin/sh
set -eu

PORT="${PORT:-8080}"
export PORT

envsubst '$PORT' < /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

php-fpm -D

exec nginx -g 'daemon off;'
