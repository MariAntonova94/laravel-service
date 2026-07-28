#!/usr/bin/env sh
set -eu

PROJECT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
ENV_FILE="$PROJECT_DIR/.env"
EXAMPLE_FILE="$PROJECT_DIR/.env.example"

if [ ! -f "$EXAMPLE_FILE" ]; then
    echo "Missing $EXAMPLE_FILE" >&2
    exit 1
fi

if [ -f "$ENV_FILE" ] && [ "${1:-}" != "--force" ]; then
    echo ".env already exists. Use --force to replace it." >&2
    exit 1
fi

cp "$EXAMPLE_FILE" "$ENV_FILE"

APP_KEY="base64:$(openssl rand -base64 32 | tr -d '\n')"
DB_PASSWORD=$(openssl rand -hex 24)
REDIS_PASSWORD=$(openssl rand -hex 24)

awk -v app_key="$APP_KEY" -v db_password="$DB_PASSWORD" -v redis_password="$REDIS_PASSWORD" '
    /^APP_KEY=/ { print "APP_KEY=" app_key; next }
    /^DB_PASSWORD=/ { print "DB_PASSWORD=" db_password; next }
    /^REDIS_PASSWORD=/ { print "REDIS_PASSWORD=" redis_password; next }
    { print }
' "$ENV_FILE" > "$ENV_FILE.tmp"
mv "$ENV_FILE.tmp" "$ENV_FILE"

chmod 600 "$ENV_FILE" 2>/dev/null || true
printf '%s\n' "Created secure local environment: $ENV_FILE"
