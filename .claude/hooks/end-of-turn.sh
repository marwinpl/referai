#!/usr/bin/env bash
# Stop: sweep everything this turn changed before the agent finishes, one retry.
# Gates from context/foundation/test-plan.md §5: lint (Pint), unit+integration
# (composer test), typecheck (tsc --noEmit). e2e (Dusk) is deliberately NOT
# here — minutes-scale (Chrome + server + worker + migrate), belongs in CI/
# pre-push, not a per-turn hook.
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
export NO_COLOR=1 FORCE_COLOR=0

INPUT=$(cat)

# Already sent back once by this hook: let it finish. The commit gate (and
# the deliberate-break-check ritual) catches the rest.
ACTIVE=$(printf '%s' "$INPUT" | jq -r '.stop_hook_active // false' 2>/dev/null)
if [ "$ACTIVE" = "true" ]; then
  exit 0
fi

# Changed and new files. Nothing changed (a Q&A turn): nothing to check.
CHANGED=$({ git diff --name-only HEAD; git ls-files -o --exclude-standard; } 2>/dev/null | sort -u)
[ -n "$CHANGED" ] || exit 0

# This also catches files rewritten through a shell command (cat > f <<EOF,
# sed -i), which never reach the per-edit hook above.
PHP_FILES=()
TS_FILES=()
while IFS= read -r f; do
  case "$f" in
    *.php) [ -f "$f" ] && PHP_FILES+=("$f") ;;
    *.ts|*.tsx) [ -f "$f" ] && TS_FILES+=("$f") ;;
  esac
done <<EOF
$CHANGED
EOF

REPORT=""

if [ "${#PHP_FILES[@]}" -gt 0 ]; then
  if ! OUT=$(vendor/bin/pint --test "${PHP_FILES[@]}" 2>&1); then
    REPORT="$REPORT
Pint found style issues in changed files:
$OUT
"
  fi

  # Whole suite, not related-tests-only: composer test runs in ~1-2s on this
  # repo (well under the "run it all" threshold), so it also catches a red
  # test in a module this turn only imported, not just the edited file.
  if ! OUT=$(composer test 2>&1); then
    REPORT="$REPORT
composer test fails:
$OUT
"
  fi
fi

if [ "${#TS_FILES[@]}" -gt 0 ]; then
  # Whole-project: tsc --noEmit doesn't cleanly scope to arbitrary files
  # while respecting tsconfig path resolution. Baseline confirmed green
  # (2026-09-29) — if this ever blocks on an untouched tree, scope it
  # (-p <tsconfig>) or filter to changed files before re-enabling.
  if ! OUT=$(npx tsc --noEmit --pretty false 2>&1); then
    REPORT="$REPORT
Typecheck fails:
$OUT
"
  fi
fi

if [ -n "$REPORT" ]; then
  echo "Fix these before you finish:$REPORT" >&2
  exit 2
fi
exit 0
