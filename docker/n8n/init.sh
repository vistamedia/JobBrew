#!/bin/sh
#
# Prepares n8n before it starts (decision 0050), then starts it.
#
# 1. Internal credentials, built from .env: the Bearer token n8n sends to
#    Laravel, and the secret header Laravel sends to the n8n webhooks.
#    Imported again whenever one of the two secrets changes.
# 2. The "Gmail (JobBrew)" credential, created once and empty: Emmanuel fills
#    in the Google client and signs in from the n8n editor. Never overwritten.
# 3. The notification credentials (decision 0061), created once: "SMTP
#    (JobBrew)", pointing at Mailpit, and "Telegram (JobBrew)", empty.
# 4. The workflows of n8n/workflows/, imported at first start and whenever
#    their files change (edits made in the n8n editor are then replaced).
#
# Secrets only pass through a temporary file of the container, deleted at once.
set -eu

STATE=/home/node/.n8n/jobbrew
WORKFLOWS=/workflows
mkdir -p "${STATE}"
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT INT TERM

log() {
    echo "[jobbrew:n8n] $*"
}

# n8n 3 creates its data encryption key at its first start, and the import
# commands refuse to run before it exists: on a new volume, start n8n once, on
# another port so the health check of the container does not see it (not 5679,
# the port of its task broker).
# /healthz answers before n8n has created all its keys: wait for the end of its
# start ("Editor is now accessible"), at most 60 seconds more.
if [ ! -f "${STATE}/seeded" ]; then
    log "First start: starting n8n once to create its encryption key..."
    N8N_PORT=5690 n8n start > "${TMP}/first-start.log" 2>&1 &
    first_pid=$!
    seeded=0
    healthy_since=""

    for tick in $(seq 1 150); do
        if [ -z "${healthy_since}" ] && wget -qO /dev/null http://127.0.0.1:5690/healthz 2>/dev/null; then
            healthy_since="${tick}"
        fi

        if [ -n "${healthy_since}" ] && { grep -q "Editor is now accessible" "${TMP}/first-start.log" || [ $((tick - healthy_since)) -ge 30 ]; }; then
            seeded=1
            break
        fi

        if ! kill -0 "${first_pid}" 2>/dev/null; then
            break
        fi

        sleep 2
    done

    kill "${first_pid}" 2>/dev/null || true
    wait "${first_pid}" 2>/dev/null || true

    if [ "${seeded}" != "1" ]; then
        log "n8n did not start; its log follows."
        cat "${TMP}/first-start.log"
        exit 1
    fi

    date > "${STATE}/seeded"
fi

if [ -z "${JOBBREW_API_TOKEN:-}" ] || [ -z "${JOBBREW_WEBHOOK_SECRET:-}" ]; then
    log "N8N_API_TOKEN or N8N_WEBHOOK_SECRET is empty in .env: run 'make up' to create them."
else
    internal_hash="$(printf '%s|%s' "${JOBBREW_API_TOKEN}" "${JOBBREW_WEBHOOK_SECRET}" | sha256sum | cut -d' ' -f1)"

    if [ "$(cat "${STATE}/internal-credentials" 2>/dev/null || true)" != "${internal_hash}" ]; then
        node -e '
            const credentials = [
                { id: "JobBrewApiToken1", name: "API JobBrew (Laravel)", type: "httpBearerAuth", data: { token: process.env.JOBBREW_API_TOKEN } },
                { id: "JobBrewWebhook01", name: "Secret des webhooks JobBrew", type: "httpHeaderAuth", data: { name: "X-JobBrew-Secret", value: process.env.JOBBREW_WEBHOOK_SECRET } },
            ];
            process.stdout.write(JSON.stringify(credentials));
        ' > "${TMP}/internal.json"
        if ! n8n import:credentials --input="${TMP}/internal.json"; then
            # No encryption key yet: start n8n once more at the next start of the container.
            rm -f "${STATE}/seeded"
            log "Credentials not imported: n8n will be prepared again at the next start."
            exit 1
        fi
        rm -f "${TMP}/internal.json"
        echo "${internal_hash}" > "${STATE}/internal-credentials"
        log "Internal credentials imported."
    fi
fi

if [ ! -f "${STATE}/gmail-credential" ]; then
    # Read and label only: gmail.modify is the narrowest Google scope that lets n8n add a label (decision 0051).
    printf '%s' '[{"id":"JobBrewGmail0001","name":"Gmail (JobBrew)","type":"gmailOAuth2","data":{"clientId":"","clientSecret":"","customScopes":true,"enabledScopes":"https://www.googleapis.com/auth/gmail.modify"}}]' > "${TMP}/gmail.json"
    n8n import:credentials --input="${TMP}/gmail.json"
    date > "${STATE}/gmail-credential"
    log "Empty \"Gmail (JobBrew)\" credential created: fill it in from the n8n editor."
fi

# Notification channels (decision 0061), created once and never overwritten:
# SMTP points at Mailpit until Emmanuel sets his own server in the n8n editor;
# Telegram waits for the token of his bot.
if [ ! -f "${STATE}/smtp-credential" ]; then
    printf '%s' '[{"id":"JobBrewSmtp00001","name":"SMTP (JobBrew)","type":"smtp","data":{"user":"","password":"","host":"mailpit","port":1025,"secure":false,"disableStartTls":true,"hostName":""}}]' > "${TMP}/smtp.json"
    n8n import:credentials --input="${TMP}/smtp.json"
    date > "${STATE}/smtp-credential"
    log "\"SMTP (JobBrew)\" credential created, pointing at Mailpit: set your own server from the n8n editor."
fi

if [ ! -f "${STATE}/telegram-credential" ]; then
    printf '%s' '[{"id":"JobBrewTelegram1","name":"Telegram (JobBrew)","type":"telegramApi","data":{"accessToken":"","baseUrl":"https://api.telegram.org"}}]' > "${TMP}/telegram.json"
    n8n import:credentials --input="${TMP}/telegram.json"
    date > "${STATE}/telegram-credential"
    log "Empty \"Telegram (JobBrew)\" credential created: paste the token of your bot from the n8n editor."
fi

if ls "${WORKFLOWS}"/*.json >/dev/null 2>&1; then
    workflows_hash="$(cat "${WORKFLOWS}"/*.json | sha256sum | cut -d' ' -f1)"

    if [ "$(cat "${STATE}/workflows" 2>/dev/null || true)" != "${workflows_hash}" ]; then
        # Imported workflows come in unpublished: publish those marked "active" in their file.
        n8n import:workflow --separate --input="${WORKFLOWS}"

        for id in $(node -e '
            const fs = require("fs");
            for (const file of fs.readdirSync(process.argv[1]).filter((name) => name.endsWith(".json"))) {
                const workflow = JSON.parse(fs.readFileSync(process.argv[1] + "/" + file, "utf8"));
                if (workflow.active === true) console.log(workflow.id);
            }
        ' "${WORKFLOWS}"); do
            n8n publish:workflow --id="${id}"
        done

        echo "${workflows_hash}" > "${STATE}/workflows"
        log "Workflows imported from n8n/workflows/."
    fi
fi

rm -rf "${TMP}"
trap - EXIT INT TERM

exec /docker-entrypoint.sh "$@"
