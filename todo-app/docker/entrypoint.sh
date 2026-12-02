#!/bin/sh
set -e

# Optional: run database migrations on start (used by docker compose).
# In Kubernetes an initContainer does this instead.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  until php artisan migrate --force; do
    echo "Database not ready yet - retrying in 3s..."
    sleep 3
  done
fi

# Bake the environment (ConfigMap/Secret/env_file values) into Laravel's caches.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
