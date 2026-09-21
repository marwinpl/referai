#!/bin/bash
#
# Custom Railway/Railpack start script for refer-ai.
#
# Based on the upstream Railpack PHP provider script (railpackVersion pinned
# in railway.json, so this only needs to track deliberate upgrades):
# https://github.com/railwayapp/railpack/blob/main/core/providers/php/start-container.sh
#
# Diverges from upstream to work around two open Railpack issues (see
# context/changes/deployment/deployment-plan.md, "Zweryfikowane ustalenia" #3-4):
#   - #555: `optimize:clear` on every boot wipes CACHE_STORE=database, which
#     resets rate-limiter counters (login throttling) on every deploy.
#   - #719: migrations can run against a stale `config:cache` from the image
#     build step.
# It also adds: a writable /data volume for SQLite + clips, a pre-migration
# snapshot hook, and the same-container queue worker + scheduler the user
# chose over a separate worker service.

set -e

if [ "$IS_LARAVEL" = "true" ]; then
  # 1. Make sure the mounted volume has the directories this app needs and
  #    that the app can write to them. The exact user Railpack's PHP image
  #    runs as isn't confirmed yet (see deployment-plan.md Faza 2) — this
  #    chown targets whoever owns the app directory, which should be the
  #    intended runtime user. Verify empirically on first deploy.
  mkdir -p /data/videos /data/backups
  if [ "$(id -u)" = "0" ]; then
    APP_UID="$(stat -c '%u' . 2>/dev/null || id -u)"
    APP_GID="$(stat -c '%g' . 2>/dev/null || id -g)"
    chown -R "$APP_UID:$APP_GID" /data || true
  fi

  # 2. Snapshot the SQLite DB before touching it, if one already exists and
  #    the snapshot command has been implemented (Faza 6 — not yet built,
  #    so this is a no-op until then).
  if [ -f /data/database.sqlite ] && php artisan app:db-snapshot --help >/dev/null 2>&1; then
    php artisan app:db-snapshot || echo "db-snapshot failed, continuing boot"
  fi

  # 3. Fix #719: clear the stale config cache before migrating.
  php artisan config:clear

  if [ "$RAILPACK_SKIP_MIGRATIONS" != "true" ]; then
    echo "Running migrations ..."
    php artisan migrate --force
  fi

  # 4. Fix #555: do NOT run optimize:clear here — it wipes the database
  #    cache store on every boot. Just rebuild the caches.
  php artisan storage:link || true
  php artisan optimize

  # 5. Queue worker + scheduler in the same container (user decision,
  #    see deployment-plan.md "Decyzje użytkownika"). A crashed worker is
  #    restarted; jobs abandoned mid-deploy are caught by the reaper (Faza 5).
  (
    while true; do
      php artisan queue:work --max-time=3600 --timeout=90 || true
      sleep 1
    done
  ) &
  php artisan schedule:work &

  echo "Starting Laravel server ..."
fi

# 6. Foreground process: FrankenPHP server (same invocation as upstream).
exec docker-php-entrypoint --config /Caddyfile --adapter caddyfile 2>&1
