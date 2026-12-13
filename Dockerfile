# Stella's Cuisine: container image for Vercel (container runtime, see vercel.json).
# Three stages keep the final image small: build CSS/JS, install PHP packages, then run on PHP + Apache.
# Secrets are NOT baked in: Vercel passes APP_KEY, DB_* etc. as environment variables at runtime.

# ---- 1) Front-end assets (Vite: Bootstrap, app.css, app.js, charts.js) ----
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---- 2) PHP packages (no dev tools such as PHPUnit) ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---- 3) Runtime: PHP 8.2 + Apache ----
FROM php:8.2-apache

# MySQL driver + opcache; Apache serves Laravel's public/ folder and reads its .htaccess (pretty URLs).
RUN docker-php-ext-install pdo_mysql opcache \
    && a2enmod rewrite \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build

RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

CMD ["start.sh"]
