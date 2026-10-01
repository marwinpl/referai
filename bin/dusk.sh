#!/usr/bin/env bash
set -euo pipefail

[ -f .env.dusk.local ] || cp .env.dusk.local.example .env.dusk.local

# Guard against clobbering a real .env.backup left behind by a run that
# never got to restore it (e.g. kill -9, OOM, a CI hard-timeout skips both
# Dusk's own teardown and the cleanup trap below). Without this check, a
# second run here would blindly `cp .env .env.backup`, overwriting the real
# backup with a copy of the already-swapped .env — losing the real config
# for good, since both files are gitignored.
if [ -f .env.backup ] || cmp -s .env .env.dusk.local; then
    echo "bin/dusk.sh: .env looks already swapped from a previous run that didn't clean up" >&2
    echo "(found .env.backup, and/or .env already matches .env.dusk.local)." >&2
    echo "Restore it yourself before re-running, e.g.: mv .env.backup .env" >&2
    exit 1
fi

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
