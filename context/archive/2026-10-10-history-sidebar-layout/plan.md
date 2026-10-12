# Two-Column History Layout Implementation Plan

## Overview

Replace the current "all folders expanded as accordions" history view with a
master-detail layout: a clickable folder list on the left (a horizontal chip
row on narrow screens), and the selected folder's clip cards on the right.
Purely a frontend restructuring of one page — no backend, model, or route
changes.

## Current State Analysis

`resources/js/pages/analyses/index.tsx` renders one shadcn `Collapsible` per
folder group (plus a trailing "Bez folderu" group), all expanded by default,
each containing its clip cards stacked vertically (`resources/js/pages/analyses/index.tsx:239-351`
in the file's current on-disk state). The `Collapsible` choice itself wasn't
a deliberate UX decision — the archived `group-clips-by-match` plan-brief
records it was picked because the component already existed unused in the
inventory and matched FR-006's literal "grouped" wording
(`context/archive/2026-10-06-group-clips-by-match/plan-brief.md:34`).

### Key Discoveries:

- The app already has **one** sidebar: `AppSidebar` (`resources/js/components/app-sidebar.tsx`),
  the primary nav (Dashboard/Repository/Docs), rendered by `AppSidebarLayout`
  (`resources/js/layouts/app/app-sidebar-layout.tsx:12`) — the default layout
  for every authenticated page per `resources/js/app.tsx:23`. The new folder
  list is a **second**, independent list nested inside this page's content
  area, not a replacement.
- The shadcn `Sidebar` primitive (`resources/js/components/ui/sidebar.tsx`,
  719 lines) is built around one global `SidebarProvider` and is already
  consumed by `AppSidebar`. Nesting a second `SidebarProvider` inside the
  page content to back the folder list would be unusual and risky for no
  real benefit here — the folder list itself is simple (name, count, one
  menu). This plan uses a plain Tailwind flex layout instead, not a second
  `Sidebar` instance.
- `BrowseVerdictHistoryTest::test_unassigned_group_sorts_by_its_own_newest_clip_not_pinned_to_an_end`
  (`tests/Feature/Analyses/BrowseVerdictHistoryTest.php:143-162`) confirms
  the backend's `groups` prop order is pure recency — "Bez folderu" is
  deliberately **not** pinned anywhere by the backend; it was asserted
  first in that test only because its clip happens to be the newest. This
  plan's requirement to always show "Bez folderu" at the top of the visual
  list is therefore a **frontend-only re-ordering** for display, layered on
  top of the backend's existing recency order — it does not touch this test
  or the backend's sort.
- The `groups` prop already arrives in one Inertia response with no
  pagination (`app/Http/Controllers/AnalysisController.php:102-131` —
  confirmed during an earlier change's planning, unaffected by this one) —
  switching the selected folder client-side needs no new request.
- `FolderMenu` (rename/delete via a `⋮` dropdown + two Dialogs,
  `resources/js/pages/analyses/index.tsx:100-219`) is part of the sibling
  `manage-match-folders` change, still uncommitted on disk
  (`context/changes/manage-match-folders/change.md` — `status: implementing`).
  This plan builds on the file's current on-disk content, relocating that
  existing menu into the new list rather than redesigning it.
- The delete and rename `Form`s in `FolderMenu` use
  `options={{ preserveScroll: true }}` with no `preserveState` — an Inertia
  visit from either one remounts the page component fresh. This matters for
  Critical Implementation Details below.

## Desired End State

Opening the history page shows a left-hand folder list — "Bez folderu"
always first, the rest ordered by recency, each with its clip count and its
`⋮` rename/delete menu — and the clip cards of one selected folder on the
right. The folder with the most recently active clip overall is selected by
default. Clicking another folder swaps the cards instantly, no reload, and
updates `?folder=` in the URL so the same view survives a refresh or a
pasted link. On narrow screens the same list becomes a horizontally
scrollable row of chips above the cards.

**Verification:** `composer test` passes unchanged (confirms the backend
contract didn't move), `npm run check` and `npm run types:check` pass, plus
the manual walkthrough in Phase 1's Success Criteria.

## What We're NOT Doing

- Not changing `AnalysisController::index()`, its props shape, or its
  group/sort order — confirmed unnecessary per the Key Discoveries above.
- Not touching the primary app navigation sidebar (`AppSidebar`) — this is
  a second, independent list inside the page content.
- Not persisting the selected folder server-side (e.g. "last viewed
  folder" per user) — the `?folder=` URL parameter is the only persistence.
- Not building a general query-string routing layer — plain
  `URLSearchParams`/`history.replaceState`, scoped to this one page.
- Not adding drag-and-drop or manual reordering of folders — the list order
  is always derived (pinned "Bez folderu" + recency), never user-sortable.
- Not changing the clip card's own fields or markup — only where that
  existing JSX is rendered from (out of the per-folder accordion, into the
  single selected-folder panel).
- Not redesigning `FolderMenu` (rename/delete) itself — only relocating it
  into the new list item.

## Implementation Approach

A single frontend-only phase. Everything needed — display order, default
selection, URL sync, responsive list, and the right-hand card panel — lives
in one file (`resources/js/pages/analyses/index.tsx`) with no cross-cutting
dependencies, so splitting it into multiple phases would only add
checkpoints without reducing risk.

## Phase 1: Two-Column History Layout

### Overview

Rewrite `analyses/index.tsx`'s render body: derive a display-ordered and a
recency-ordered view of `groups`, track the selected folder in state synced
to `?folder=` in the URL, render the folder list responsively (chip row on
mobile, vertical list on desktop), and render the selected group's existing
card markup on the right instead of inside a `Collapsible`.

### Changes Required:

#### 1. Derive display order and default selection

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Separate "which folder is selected by default" (true recency,
matches today's backend order) from "where folders appear in the list"
("Bez folderu" always first) — the two must not be computed from the same
reordered array, or pinning silently changes the default selection too.

**Contract**: Two pure functions (or equivalent inline derivations) over the
`groups` prop, each keyed by a helper that **always returns a string** —
`String(group.folder?.id ?? 'unassigned')`, not the raw
`group.folder?.id ?? 'unassigned'` the current `key={...}` on line 242
uses. That raw expression types as `number | 'unassigned'`
(`folder: { id: number; ... }` per `index.tsx:51`), and
`URLSearchParams.get('folder')` always returns a `string | null` — without
the explicit `String(...)` coercion, a URL-restored selection would never
match a real folder's numeric key (plan review F1), only the already-string
`'unassigned'` sentinel. Use this same string-returning helper everywhere a
key is produced or compared: the URL value, the initial-state lookup,
`.find()`, and the `onClick` handlers.
- a `displayGroups` ordering: "Bez folderu" first, then the remaining
  groups in the order the backend already sent them (no re-sort beyond the
  pin);
- a `defaultFolderKey`: the key (string, per above) of `groups[0]` from the
  **original, unmodified** prop array (the backend's recency order),
  independent of `displayGroups`.

#### 2. Selected-folder state synced to the URL

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: The selected folder lives in component state for instant
switching, initialized from `?folder=` on first render when present and
valid, falling back to `defaultFolderKey` otherwise; each selection updates
the URL without a reload or an Inertia visit.

**Contract**:
- Initial state reads `new URLSearchParams(window.location.search).get('folder')`;
  if that value matches no key in `displayGroups`, use `defaultFolderKey`
  instead (covers a hand-edited URL and a folder deleted since the link was
  shared).
- Selecting a folder updates the state and calls
  `window.history.replaceState(null, '', ...)` with `folder` set to the new
  key in the query string, in the same handler — no separate `useEffect`
  needed for this. Deliberately `replaceState`, not `pushState`: clicking
  through several folders leaves no browser-history trail, so the back
  button exits the page entirely rather than stepping back through folder
  picks (plan review F3).
- The selected group for rendering is `displayGroups.find(g => key(g) === selectedFolderKey)`.

#### 3. Responsive folder list

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: One list, not two parallel markups for mobile vs. desktop —
Tailwind responsive utilities flip its axis and width at the `md:`
breakpoint, the same way the rest of this codebase conditions layout.

**Contract**: Each item shows the folder's name (or "Bez folderu"), its
existing `(N)` analysis count, a selected/active visual state, and — for
real folders only, matching today's `{group.folder && ...}` guard — the
relocated `FolderMenu`. Base (mobile) classes lay the list out as a
horizontally scrollable row; `md:` classes switch it to a vertical column
with a fixed width, matching the page's existing responsive conventions
(no new breakpoint scheme). Folder items are `<button>`s with an
`onClick` that updates the selection (not `Link`s — nothing navigates).
The page's outer container also widens from `max-w-2xl` to `max-w-4xl`
(noted during impl-review, F1) — the single-column accordion's width no
longer fits a two-column layout.

#### 4. Right-hand card panel

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Render the selected group's clip cards using the exact card
markup that exists today inside `CollapsibleContent`
(`resources/js/pages/analyses/index.tsx:263-347`) — status badge,
`outcomeCopy()`, confidence + low-confidence badge, reasoning, law
reference — just moved out of the per-folder accordion into a single panel
for the one selected group. `Collapsible`/`CollapsibleContent`/
`CollapsibleTrigger` and the `ChevronDown` import are no longer used and
are removed.

#### 5. New Dusk test for the core interaction

**File**: `tests/Browser/HistoryFolderSelectionTest.php` (new)

**Intent**: Protect the riskiest new logic (folder selection + URL sync —
plan review F1 found a live key-type bug there) with a real regression
test, reusing the same Dusk/browser-test infrastructure
`tests/Browser/UploadVerdictFlowTest.php` already proves works in this
repo, rather than leaving this phase's new interactivity with zero
automated coverage.

**Contract**: One browser test, seeded with at least two folders (plus
their analyses) for one user: clicking a non-default folder in the left
list shows that folder's cards and hides the previous selection's; the
browser's URL reflects `?folder=` for the newly selected folder. This
covers the core flow end-to-end; the remaining Manual Verification items
below (mobile chip row, rename/delete interplay, invalid `?folder=`
fallback) stay manual.

### Critical Implementation Details

**State survives a rename, resets cleanly on delete.** `FolderMenu`'s
rename and delete `Form`s both omit `preserveState` (`index.tsx:146,194`),
so a successful submit remounts the page component fresh — the new
`selectedFolderKey` state naturally re-initializes from the (post-action)
`groups` prop and the current URL on that remount. Do not add
`preserveState: true` to either `Form` to "smooth over" the remount — doing
so would keep the old React state alive referencing a folder id that may no
longer exist after a delete, which is exactly the stale-selection case the
URL-validation fallback in Changes Required #2 is already built to catch
only on a *fresh* mount.

### Success Criteria:

#### Automated Verification:

- `composer test` passes unchanged — confirms the backend contract didn't move.
- The new `tests/Browser/HistoryFolderSelectionTest.php` Dusk test passes, covering the core click → cards swap → URL update flow.
- `npm run check` passes on the touched file.
- `npm run types:check` compiles with no new errors.

#### Manual Verification:

- With multiple folders, "Bez folderu" appears first in the left list
  regardless of its own recency; the folder actually selected by default is
  whichever has the truly most recent clip (which may or may not be "Bez
  folderu").
- Clicking a different folder swaps the right-hand cards instantly, with no
  page reload or flicker, and the URL's `?folder=` updates to match.
- Reloading the page with `?folder=<id>` already in the URL opens directly
  to that folder selected.
- An invalid or stale `?folder=` value (edited by hand, or pointing at a
  since-deleted folder) falls back to the default selection instead of a
  blank or broken panel.
- Renaming a folder via `⋮` updates its name in the list without losing the
  current selection; deleting the currently-selected folder falls back to
  the default selection afterward.
- On a narrow (mobile-width) viewport, the folder list renders as a
  horizontally scrollable row above the cards, and every folder stays
  reachable by scrolling.
- The `⋮` rename/delete menu is reachable directly from each folder's list
  entry without first selecting that folder.

---

## Testing Strategy

### Unit Tests:

- None added — no Vitest/RTL harness exists in this codebase for
  client-side React state; the core interaction is covered by the new
  Dusk test instead (see Integration Tests), the rest by the manual
  walkthrough.

### Integration Tests:

- New `tests/Browser/HistoryFolderSelectionTest.php` (Changes Required #5)
  covers the core click → cards swap → URL update flow end-to-end in a
  real browser — this is also the regression test for the key-type bug
  plan review F1 found.
- Existing `BrowseVerdictHistoryTest` suite must keep passing unmodified —
  it's the guardrail that this phase never touches the backend props shape
  or order.

### Manual Testing Steps:

1. All seven items under Phase 1's Manual Verification above.

## Migration Notes

None — no schema, data, or API shape changes. Existing `Analysis`/
`MatchFolder` rows and the `analyses.index` response are untouched.

## References

- `resources/js/pages/analyses/index.tsx` — the one file this plan changes.
- `resources/js/components/app-sidebar.tsx`, `resources/js/layouts/app/app-sidebar-layout.tsx:12` — the existing primary-nav sidebar this plan does not touch or reuse directly.
- `app/Http/Controllers/AnalysisController.php:102-131` — `index()`, confirmed unchanged.
- `tests/Feature/Analyses/BrowseVerdictHistoryTest.php:143-162` — the test confirming the backend never pins "Bez folderu".
- `context/archive/2026-10-06-group-clips-by-match/plan-brief.md:34` — why `Collapsible` was originally chosen (reuse, not UX intent).
- `context/changes/manage-match-folders/change.md` — the sibling, still-uncommitted change this plan's `FolderMenu` relocation builds on.

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Two-Column History Layout

#### Automated

- [x] 1.1 composer test passes unchanged — b7ef1a0
- [x] 1.2 New HistoryFolderSelectionTest Dusk test passes (click → cards swap → URL update) — b7ef1a0
- [x] 1.3 npm run check passes on touched file — b7ef1a0
- [x] 1.4 npm run types:check compiles with no new errors — b7ef1a0

#### Manual

- [x] 1.5 "Bez folderu" always first in the list; default selection is the truly most-recent folder — b7ef1a0
- [x] 1.6 Clicking a folder swaps cards instantly with no reload; URL's ?folder= updates — b7ef1a0
- [x] 1.7 Reloading with ?folder=<id> in the URL opens directly to that folder — b7ef1a0
- [x] 1.8 Invalid/stale ?folder= value falls back to the default selection — b7ef1a0
- [x] 1.9 Rename preserves selection; deleting the selected folder falls back to the default — b7ef1a0
- [x] 1.10 Mobile viewport shows a horizontally scrollable chip row; every folder reachable — b7ef1a0
- [x] 1.11 ⋮ rename/delete menu reachable from the list without selecting the folder first — b7ef1a0
