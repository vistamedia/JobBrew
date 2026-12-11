#!/usr/bin/env bash
#
# "make smoke": checks from the host that the running system answers on 127.0.0.1.
set -uo pipefail

cd "$(dirname "$0")/../.."

value() {
    local found
    found="$(grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2-)"
    echo "${found:-$2}"
}

WEB_PORT="$(value WEB_PORT 8460)"
N8N_PORT="$(value N8N_PORT 8461)"
MAILPIT_PORT="$(value MAILPIT_PORT 8462)"
failures=0

check() {
    local label="$1" url="$2" expected="$3" method="${4:-GET}" status
    status="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X "${method}" "${url}")"
    if [ "${status}" = "${expected}" ]; then
        echo "OK     ${label} (${url} → ${status})"
    else
        echo "ÉCHEC  ${label} (${url} → ${status}, attendu ${expected})"
        failures=$((failures + 1))
    fi
}

check "Laravel en bonne santé" "http://127.0.0.1:${WEB_PORT}/up" 200
check "Page de connexion Filament" "http://127.0.0.1:${WEB_PORT}/login" 200
check "Accès sans connexion redirigé" "http://127.0.0.1:${WEB_PORT}/" 302
check "n8n en bonne santé" "http://127.0.0.1:${N8N_PORT}/healthz" 200
# Without the secret header, an active webhook (run-now, notify) refuses (403); 404 means its workflow is not active.
check "Webhook run-now actif et protégé" "http://127.0.0.1:${N8N_PORT}/webhook/run-now" 403 POST
check "Webhook notify actif et protégé" "http://127.0.0.1:${N8N_PORT}/webhook/notify" 403 POST

if grep -qE '^COMPOSE_PROFILES=.*dev' .env 2>/dev/null; then
    check "Interface Mailpit" "http://127.0.0.1:${MAILPIT_PORT}/readyz" 200
fi

if version="$(docker compose exec -T queue claude --version 2>/dev/null)"; then
    echo "OK     CLI Claude Code dans « queue » (${version})"
else
    echo "ÉCHEC  CLI Claude Code introuvable dans « queue »"
    failures=$((failures + 1))
fi

for service in queue scheduler; do
    if [ "$(docker compose ps --status running --quiet "${service}" | wc -l | tr -d ' ')" = "1" ]; then
        echo "OK     Conteneur « ${service} » en marche"
    else
        echo "ÉCHEC  Conteneur « ${service} » arrêté"
        failures=$((failures + 1))
    fi
done

if [ "${failures}" -gt 0 ]; then
    echo "${failures} vérification(s) en échec."
    exit 1
fi

echo "Tout répond."
