#!/usr/bin/env bash
# PostToolUse (Write|Edit): lint the PHP file the agent just edited.
# Report-only (no --fix): auto-fixing here would rewrite the file the agent
# just wrote, and its next Edit on the same file would fail with "file
# modified since read" and cost a re-read.
# Exit 2 + stderr is the only combination Claude sees.
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
export NO_COLOR=1 FORCE_COLOR=0

FILE=$(jq -r '.tool_input.file_path // empty' 2>/dev/null)

# Only files Pint covers (this repo's lint gate — test-plan.md §5).
case "$FILE" in
  *.php) ;;
  *) exit 0 ;;
esac
[ -f "$FILE" ] || exit 0

if ! OUTPUT=$(vendor/bin/pint --test "$FILE" 2>&1); then
  echo "Pint found style issues in $FILE:" >&2
  echo "$OUTPUT" >&2
  exit 2
fi
exit 0
