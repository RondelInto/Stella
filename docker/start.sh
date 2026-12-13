#!/bin/sh
# Runs each time a Vercel container instance starts.
# Vercel tells the app which port to use in $PORT (default 80); Apache must listen on it or Vercel returns 502.
set -e

PORT="${PORT:-80}"
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Cache config, routes and views at start-up (not at build time: Vercel's environment variables exist only at runtime).
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

# Migrations are NOT run here: Vercel may start several instances at once.
# Run them once from a laptop against the hosted database instead (see the deployment steps).

exec apache2-foreground
