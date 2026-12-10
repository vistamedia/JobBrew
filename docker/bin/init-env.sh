#!/usr/bin/env bash
#
# Creates .env from .env.example on the first "make up" and fills every secret
# with a random value. Does nothing when .env already exists.
set -euo pipefail

cd "$(dirname "$0")/../.."

if [ -f .env ]; then
    exit 0
fi

cp .env.example .env

set_value() {
    # Replaces the whole "KEY=..." line; values are hexadecimal or base64, safe for sed.
    local key="$1" value="$2"
    sed -i.bak "s|^${key}=.*|${key}=${value}|" .env
}

set_value APP_KEY "base64:$(openssl rand -base64 32)"

for key in DB_PASSWORD DB_ROOT_PASSWORD N8N_ENCRYPTION_KEY N8N_API_TOKEN N8N_WEBHOOK_SECRET; do
    set_value "${key}" "$(openssl rand -hex 32)"
done

rm -f .env.bak

echo ".env créé à partir de .env.example, avec des secrets aléatoires."
