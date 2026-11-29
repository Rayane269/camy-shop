# ---- Étape 1 : compilation du CSS/JS de l'espace caisse (Tailwind + Vite)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY app ./app
RUN npm run build

# ---- Étape 2 : image de production : PHP 8.3 + serveur web FrankenPHP
FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions pdo_pgsql pgsql intl zip gd bcmath opcache pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV SERVER_NAME=:80 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    TZ=Indian/Comoro

WORKDIR /app

# Dépendances d'abord (cache Docker), puis le code
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":80"]
