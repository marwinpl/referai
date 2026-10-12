# Two-Column History Layout — Plan Brief

> Full plan: `context/changes/history-sidebar-layout/plan.md`

## What & Why

Today's history page shows every match folder as an expanded accordion
section, all at once. This plan switches it to a master-detail layout:
folders as a clickable list on the left, and the clip cards of just the
selected folder on the right — closer to how the user actually wants to
browse one match at a time.

## Starting Point

`resources/js/pages/analyses/index.tsx` renders one shadcn `Collapsible`
per folder (all expanded by default) plus a trailing "Bez folderu" group,
each containing its clip cards. That component was picked in an earlier
change mainly because it already existed unused in the codebase, not for a
deliberate UX reason. The app already has one sidebar (the primary nav,
`AppSidebar`) — this plan adds a second, independent folder list inside the
page content, not a replacement.

## Desired End State

A left-hand folder list — "Bez folderu" always first, the rest by recency —
each with its clip count and its rename/delete menu. The folder with the
truly most recent clip is selected by default; its cards render on the
right. Clicking another folder swaps the cards instantly and updates
`?folder=` in the URL, so the view survives a refresh or a shared link. On
narrow screens the same list becomes a horizontal scrollable chip row above
the cards.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) |
| --- | --- | --- |
| Default folder on load | The folder with the truly most recent clip | Matches the ordering the backend already computes — zero new logic, something useful shows immediately |
| URL persistence | `?folder=` query param via `history.replaceState`, no reload | Survives a refresh and is shareable, at the cost of a bit more client code than plain React state |
| Folder list order | "Bez folderu" always pinned first, rest by recency | Frontend-only re-ordering — the backend test already confirms it deliberately never pins this, so we don't touch it |
| Mobile layout | Horizontal scrollable chip row above the cards | Both panels stay reachable without an extra tap; reuses one responsive list instead of two markups |
| `⋮` rename/delete placement | Directly on each folder's list entry | No change to today's reachability — don't require selecting a folder first just to rename it |
| Scope split | Everything in one phase | The whole change lives in one file with no cross-cutting dependencies — splitting it would only add checkpoints |

(All decisions made in this planning session — no upstream frame/research doc.)

## Scope

**In scope:** rewriting `analyses/index.tsx`'s render body — folder list,
selection state + URL sync, responsive layout, moving the existing card
markup and `FolderMenu` into the new structure.

**Out of scope:** any backend/API change, server-side persistence of the
selection, a general query-string routing layer, drag-and-drop folder
reordering, changes to the clip card's own fields, redesigning `FolderMenu`
itself, touching the primary app navigation sidebar.

## Architecture / Approach

One frontend-only phase, one file. Two concerns are kept deliberately
separate in the implementation: the *display order* of the left list
("Bez folderu" pinned first) and the *default selection* (true recency,
unaffected by the pin) — computed from the same `groups` prop but never
from the same reordered array, so pinning never silently changes what's
selected by default.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Two-Column History Layout | Folder list + selection + URL sync + responsive layout + relocated cards/menu | A stale `?folder=` after a folder is deleted must fall back cleanly, not render blank |

**Prerequisites:** none — no backend dependency; builds on the current
on-disk file, including the still-uncommitted `manage-match-folders`
`FolderMenu` work.
**Estimated effort:** ~1 session, one phase, one file.

## Open Risks & Assumptions

- No Vitest/RTL harness exists in this codebase for client-side React state;
  the core click → cards swap → URL update flow is covered by a new Dusk
  test instead (added during plan review — it's also the regression test
  for a folder-key type bug the review caught), the rest stays manual.
- Builds on top of `manage-match-folders`'s uncommitted `FolderMenu` code —
  if that change's own shape changes before this one lands, this plan's
  "relocate the existing menu" step may need a small adjustment.

## Success Criteria (Summary)

- A player can see one match's clips without the other folders' cards
  cluttering the screen, and can get back to the same folder after a
  refresh or a shared link.
- Renaming or deleting a folder behaves exactly as it does today, just
  reachable from the new list instead of the old accordion header.
