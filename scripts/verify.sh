#!/usr/bin/env sh
set -eu

docker compose config --quiet
docker compose build --pull
docker compose up -d

cleanup() {
    docker compose down --remove-orphans
}
trap cleanup EXIT INT TERM

attempt=0
until curl --silent --show-error --fail http://127.0.0.1:${APP_PORT:-8080}/up >/dev/null; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 60 ]; then
        docker compose ps
        docker compose logs --tail=200
        exit 1
    fi
    sleep 2
done

docker compose exec -T app composer quality
docker compose exec -T app php artisan migrate:fresh --seed --force

printf '%s\n' 'Verification completed successfully.'
