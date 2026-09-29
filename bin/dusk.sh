#!/usr/bin/env bash
set -euo pipefail

[ -f .env.dusk.local ] || cp .env.dusk.local.example .env.dusk.local

cp .env .env.backup
cp .env.dusk.local .env

cleanup() {
    kill "$SERVE_PID" "$QUEUE_PID" 2>/dev/null || true
    # php artisan dusk restores .env from .env.backup itself (and deletes it)
    # whenever it finds the two files already identical, which is always true
    # here since we already swapped .env before starting it. Only restore here
    # if that backup is still around, e.g. because dusk never ran.
    [ -f .env.backup ] && mv .env.backup .env || true
}
trap cleanup EXIT

php artisan migrate:fresh --force

php artisan serve --quiet &
SERVE_PID=$!
php artisan queue:work --sleep=1 --tries=1 --quiet &
QUEUE_PID=$!

sleep 1

php artisan dusk
