#!/bin/sh
set -e

echo "Esperando a PostgreSQL en ${DB_HOST}:${DB_PORT}..."
until pg_isready -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -q; do
  sleep 1
done

php artisan migrate --force
php artisan storage:link 2>/dev/null || true
php artisan config:clear >/dev/null

# Varios workers para que el servidor embebido atienda peticiones en paralelo
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
