#!/bin/sh
# Quantum AI Platform — web service entrypoint (Render).
#
# Responsibilities:
#   1. Render injects the port to listen on via the PORT env var (it is
#      NOT always 80/10000 — never hardcode it). Template it into nginx.conf.
#   2. Ensure the storage/ directory tree exists and is writable, whether
#      or not a persistent disk is mounted there.
#   3. Run pending database migrations idempotently on every boot. This
#      is the Free-plan-compatible alternative to Render's paid-only
#      preDeployCommand (see render.yaml and DEPLOYMENT.md) and is safe to
#      repeat on every restart because MigrationRunner tracks what has
#      already been applied.
#   4. Hand off to supervisord, which runs php-fpm and nginx in the
#      foreground (PID 1 stays supervisord so Render's SIGTERM on deploy/
#      scale-down reaches both child processes for a clean shutdown).
set -e

: "${PORT:=10000}"

echo "[start-web] Rendering nginx config for PORT=${PORT}"
envsubst '${PORT}' < /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

echo "[start-web] Ensuring storage directories exist"
mkdir -p storage/uploads storage/backups storage/logs storage/cache storage/temp
chown -R www-data:www-data storage 2>/dev/null || true
chmod -R 775 storage 2>/dev/null || true

echo "[start-web] Running database migrations"
if php bin/migrate.php; then
    echo "[start-web] Migrations complete"
else
    echo "[start-web] WARNING: migrations failed — starting anyway so /api/v1/health can report the database error instead of the deploy hanging silently." >&2
fi

echo "[start-web] Starting php-fpm + nginx via supervisord"
exec /usr/bin/supervisord -c /etc/supervisord.conf
