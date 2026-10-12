---
change_id: history-sidebar-layout
title: Two-column history layout — folders on the left, cards on the right
status: archived
created: 2026-10-10
updated: 2026-10-12
archived_at: 2026-10-12T09:39:47Z
---

## Notes

Opened directly via `/10x-plan` (no separate `/10x-new`/`/10x-research` pass —
the planning conversation itself covered the grounding research would
otherwise do: reading the current accordion-based `analyses/index.tsx`, the
app's existing sidebar primitive and layout, and the `group-clips-by-match`
archive's rationale for the current `Collapsible` choice).

Not traced to a roadmap item — `context/foundation/roadmap.md` has no
Change ID matching `history-sidebar-layout` (checked at planning time; left
untouched per the skill's forward-only, best-effort sync rule).

Builds on top of `resources/js/pages/analyses/index.tsx` in its current,
partially-uncommitted state (the sibling `manage-match-folders` change adds
`FolderMenu`/rename/delete to this same file and is still `status:
implementing`) — this plan relocates that existing menu, it does not design
it from scratch.
