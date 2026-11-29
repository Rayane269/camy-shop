#!/bin/sh
set -e

# Attendre que PostgreSQL soit prêt
until php -r 'new PDO("pgsql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:5432).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' 2>/dev/null; do
  echo "En attente de la base de données..."
  sleep 2
done

php artisan migrate --force
php artisan db:seed --force          # idempotent : utilisateurs, dépôts, catégories
php artisan storage:link 2>/dev/null || true
php artisan filament:assets
php artisan optimize

exec "$@"
