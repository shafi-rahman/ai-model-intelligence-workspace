#!/bin/sh
# Boot: cache framework config with the runtime env present, then exec the
# container command (web server, queue worker, or reverb). Migrations are a
# separate release step — NEVER run here (would race across replicas).
set -e

# Only cache for the HTTP server; workers/reverb inherit the same image but
# caching once (in any container) is harmless and idempotent per-container.
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan view:cache || true

exec "$@"
