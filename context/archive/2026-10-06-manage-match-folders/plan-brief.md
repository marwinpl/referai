# Manage Match Folders — Plan Brief

> Full plan: `context/changes/manage-match-folders/plan.md`

## What & Why

Players can group clips into match folders (S-03) but can't fix a typo in
a folder's name or get rid of one they no longer need. This adds rename
and delete — roadmap slice S-04, PRD US-02/FR-007/FR-008 — completing the
match-folder feature set.

## Starting Point

`MatchFolder` already exists with ownership scoping (`scopeOwnedBy()`),
and `analyses.match_folder_id` already has `nullOnDelete()` — deliberately
set up during S-03 so deleting a folder would already be safe at the DB
level. There's no controller, policy, or route for mutating a folder yet.
`index.tsx` renders folders as collapsible sections with no actions beyond
expand/collapse. This app already has one reusable destructive-confirm
pattern (`delete-user.tsx`) to mirror.

## Desired End State

Each real folder's header on `/analyses` gets a ⋮ menu: "Zmień nazwę"
opens a Dialog to rename it; "Usuń folder" opens a Dialog confirming its
clips will stay in the history, unassigned, then deletes it. A second
player's folders can never be renamed or deleted. "Bez folderu" has no
menu — it isn't a real folder.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
| --- | --- | --- | --- |
| Trigger UI | ⋮ dropdown menu per folder header, opening Dialogs | One compact trigger per row; delete confirmation reuses this app's only existing destructive-action pattern verbatim | Plan |
| Rename duplicate names | Reject with a validation error, never merge | A rename button shouldn't have a side effect as big as silently combining two folders' clip histories | Plan |
| Delete confirmation | Single Dialog confirm, no typed confirmation | Low-stakes delete (clips survive) — proportionate to `delete-user.tsx`'s own confirm-and-submit pattern | Plan |
| Delete mechanics | Thin wrapper over `$matchFolder->delete()` | `nullOnDelete()` already handles "clips survive" at the DB level, set up during S-03 for exactly this | Plan |
| Ownership | New `MatchFolderPolicy` (`update`/`delete`), 404 not 403 | Mirrors `AnalysisPolicy`'s existing single-resource mutation pattern exactly | Plan |
| Scope | History page only, not the upload form's folder picker | The history page is the only place folders are browsable with clip counts — the PRD scope US-02 names | Plan |

## Scope

**In scope:** `MatchFolderController` (`update`/`destroy`), `MatchFolderPolicy`,
`UpdateMatchFolderRequest`, 2 routes, ⋮ menu + rename/delete Dialogs on
`index.tsx`, Feature + unit test coverage.

**Out of scope:** merging folders on a rename collision, moving a clip
between folders, a typed-confirmation delete flow, exposing rename/delete
from the upload form.

## Architecture / Approach

`MatchFolderController::update()`/`destroy()`, each gated by
`MatchFolderPolicy` the same way `AnalysisController`'s existing actions
already gate against `AnalysisPolicy`. `destroy()` only needs the existing
FK cascade to do the real work. `update()` validates via a new
`UpdateMatchFolderRequest`, rejecting a case-insensitive name collision
with another of the player's own folders. The frontend adds a
`DropdownMenu` to each folder header in `index.tsx`, wired to two Dialogs
built from `delete-user.tsx`'s existing primitives.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Backend — rename & delete endpoints | `MatchFolderController`, `MatchFolderPolicy`, `UpdateMatchFolderRequest`, routes | A foreign folder id slipping through unvalidated on either action — mirrors the exact risk this project already named for S-03 |
| 2. Frontend — rename/delete UI | ⋮ menu + rename/delete Dialogs on `index.tsx` | The new ⋮ trigger sits inside the existing `CollapsibleTrigger`'s click area and must not also toggle the section |

**Prerequisites:** S-03 (`group-clips-by-match`, archived) — this plan
builds directly on its `MatchFolder` model and `nullOnDelete()` FK.
**Estimated effort:** ~1 session across the 2 phases — small scope, no new
schema, strong precedent for every piece.

## Open Risks & Assumptions

- Assumes a single Dialog confirm (no typed confirmation) is sufficient
  friction for folder deletion, given clips survive it — revisit if
  players report accidental deletions.
- Assumes rejecting a rename-into-collision (rather than merging) is the
  right call — no PRD line directly addresses this edge case; flagged
  during planning as a judgment call you explicitly confirmed.

## Success Criteria (Summary)

- A player can rename any of their own match folders, and the new name
  shows immediately on the history page.
- A player can delete any of their own match folders; its clips remain in
  the history, now unassigned, never deleted.
- A player never sees or can affect another player's folders in either
  action.
