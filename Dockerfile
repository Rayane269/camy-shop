# ---- Étape 1 : dépendances PHP (le thème Filament en a besoin pour compiler le CSS)
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

# ---- Étape 2 : compilation du CSS/JS (espace caisse + thème du back-office)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY --from=vendor /app/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources
COPY app ./app
RUN npm run build

# ---- Étape 3 : image de production : PHP 8.3 + serveur web FrankenPHP
FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions pdo_pgsql pgsql intl zip gd bcmath opcache pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV SERVER_NAME=:80 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    TZ=Indian/Comoro

WORKDIR /app

# Code, dépendances PHP (étape 1) et CSS/JS compilés (étape 2)
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":80"]
