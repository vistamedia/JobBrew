#!/usr/bin/env bash
#
# Entrypoint shared by the app, queue and scheduler containers.
# Only the "app" role prepares the application (decision 0011); the queue and
# scheduler containers start once "app" reports healthy.
set -euo pipefail

READY_FILE=/tmp/jobbrew-ready
ROLE="${CONTAINER_ROLE:-app}"

log() {
    echo "[jobbrew:${ROLE}] $*"
}

prepare_app() {
    rm -f "${READY_FILE}"

    if [ ! -f .env ]; then
        log "Missing .env file. Run 'make up' on the host: it creates .env from .env.example."
        exit 1
    fi

    log "Installing Composer dependencies (no-op when up to date)..."
    composer install --no-interaction --no-progress --prefer-dist

    # npm ci wipes node_modules, so only run it when package-lock.json changed.
    local lock_hash
    lock_hash="$(sha256sum package-lock.json | cut -d' ' -f1)"
    if [ ! -f node_modules/.jobbrew-lock-hash ] || [ "$(cat node_modules/.jobbrew-lock-hash)" != "${lock_hash}" ]; then
        log "Installing npm dependencies..."
        npm ci --no-audit --no-fund
        echo "${lock_hash}" > node_modules/.jobbrew-lock-hash
    fi

    if ! grep -qE '^APP_KEY=.+' .env; then
        php artisan key:generate --force --no-interaction
    fi

    mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

    php artisan migrate --force --no-interaction
    php artisan filament:assets --no-interaction

    touch "${READY_FILE}"
    log "Application ready."
}

if [ "${ROLE}" = "app" ]; then
    prepare_app
fi

# Catch-up at the start of the scheduler (decision 0048): a run at once when the
# last successful run is older than 2 hours. In the background, so the scheduler
# starts right away; it keeps trying for 10 minutes while n8n starts.
if [ "${ROLE}" = "scheduler" ] && [ "${JOBBREW_CATCH_UP:-1}" = "1" ]; then
    (sleep 20; php artisan runs:catch-up --wait=600 || true) &
fi

exec "$@"
