#!/bin/sh
# ---------------------------------------------------------------------------
# Nobat — start script for the Vercel demo container.
#
# A Vercel function instance keeps its files only while it runs and shares
# them with no other instance, so every instance starts its own demo: copy the
# empty schema baked into the image, seed it with dates relative to today,
# then hand the process over to FrankenPHP.
# ---------------------------------------------------------------------------
set -e

cp /app/database/schema.sqlite "$DB_DATABASE"

if [ -z "${APP_KEY:-}" ]; then
    # Instances must share one key, or a visitor routed to another instance
    # is signed out. Set APP_KEY in the Vercel project (docs/DEPLOYMENT.md).
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    echo "APP_KEY is not set: this instance generated its own" >&2
fi

# Vercel exposes the deployment host without a scheme. Production links use
# the project's production domain, previews their own deployment URL.
if [ -z "${APP_URL:-}" ]; then
    if [ "${VERCEL_ENV:-}" = "production" ] && [ -n "${VERCEL_PROJECT_PRODUCTION_URL:-}" ]; then
        export APP_URL="https://${VERCEL_PROJECT_PRODUCTION_URL}"
    elif [ -n "${VERCEL_URL:-}" ]; then
        export APP_URL="https://${VERCEL_URL}"
    fi
fi

php artisan db:seed --force --no-interaction >&2

exec frankenphp run --config /etc/frankenphp/Caddyfile
