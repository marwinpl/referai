# Group Clips by Match Implementation Plan

## Overview

Let a player pick an existing match folder or create a new one while
uploading a clip, and rebuild the history page so it shows clips grouped by
match folder instead of one flat list. Fulfills roadmap slice S-03
(`context/foundation/roadmap.md`) and PRD US-02, FR-005 ("tworzyć folder ...
podczas wgrywania klipu") and FR-006 ("przeglądać historię ... pogrupowaną
według folderów meczów").

## Current State Analysis

`AnalysisController` (`app/Http/Controllers/AnalysisController.php`) has
`create`/`store`/`index`/`show`/`status`/`clip`/`retry`. There is no folder
concept anywhere in the schema, model, or UI today — `analyses` has no
foreign key to anything but `user_id`. `index()` (`AnalysisController.php:93-104`)
fetches the user's own analyses with `Analysis::scopeOwnedBy()`
(`app/Models/Analysis.php:55-58`), orders newest-first, and returns a flat
Laravel paginator (`paginate(15)`) that `analyses/index.tsx` renders as cards
plus classic page-number links (`index.tsx:162-192`). `create()`
(`AnalysisController.php:26-29`) passes no props at all — `create.tsx` is a
single-file-input form with no other fields.

Two shadcn components this plan needs are already in the component
inventory and currently unused anywhere in the app:
`resources/js/components/ui/select.tsx` (wraps `@radix-ui/react-select`) and
`resources/js/components/ui/collapsible.tsx` (wraps
`@radix-ui/react-collapsible`).

`context/foundation/test-plan.md` (Risk #2, Risk Response Guidance row #2)
explicitly names this change by number as the place where a new
ownership-sensitive endpoint must repeat the project's manual
`where('user_id', ...)` / `abort_unless(Gate::...->allows(...), 404)` pattern
correctly — there is no automatic mechanism, only convention, and it calls
out S-03/S-04 by name as the next place this can go wrong.

### Key Discoveries:

- `database/migrations/2026_09_23_120000_create_analyses_table.php` — the
  table's existing `string` columns (`verdict`, `cannot_assess_reason`, …)
  are the project's convention for short text fields; `match_folders.name`
  follows the same pattern (not `text`).
- `app/Models/Analysis.php:10` — fillable fields are declared via the
  `#[Fillable([...])]` attribute, not a `protected $fillable` property;
  `match_folder_id` is added to this list, and `MatchFolder` gets the same
  attribute style.
- `app/Models/Analysis.php:55-58` — `scopeOwnedBy()` is the single source of
  truth for "this row belongs to this user," consulted by `index()`'s query.
  `MatchFolder` needs the identical scope, consulted both when listing a
  user's folders for the upload form and when validating a submitted
  `match_folder_id` actually belongs to the requesting user.
- `app/Http/Requests/StoreAnalysisRequest.php:34-54` — the project's existing
  pattern for a validation rule that can't be expressed declaratively
  (content-sniffing the uploaded file) is a `withValidator()` closure, not a
  custom Rule class. The new folder-name reuse-or-create logic follows the
  same "resolve in the request/controller, not a Rule" shape.
- `tests/Feature/Analyses/UploadClipTest.php` — `fakeVideoFile()` is the
  existing helper for a real-enough MP4 fixture; new upload tests in Phase 1
  reuse it rather than inventing another fixture.
- `tests/Feature/Analyses/BrowseVerdictHistoryTest.php:62-84` —
  `test_results_are_paginated_at_fifteen_per_page` asserts the exact
  behavior Phase 2 removes. This is an intentional, planned behavior change
  (flat pagination → full-fetch grouping), not a regression to avoid: the
  test gets rewritten to assert grouping instead, per this project's own
  rule that a changed business behavior updates the test, never the other
  way around.

## Desired End State

A player uploading a clip sees a folder picker: a dropdown of their existing
match folders, a "no folder" default, and a "+ Nowy folder" option that
reveals a text field for a brand-new match name. A player visiting
`/analyses` sees their clips grouped into collapsible sections — one per
match folder plus a trailing "Bez folderu" section for unassigned clips —
ordered by whichever group's most recent clip is newest, each clip card
unchanged from today's rendering. A second player's folders and clips never
appear in either view.

**Verification:** `composer test` is green including the new/rewritten
Feature tests; visiting `/analyses/create` shows the folder picker and
successfully creates or reuses a folder on submit; visiting `/analyses`
shows grouped, collapsible sections with no page-number links.

## What We're NOT Doing

- Renaming or deleting a match folder (FR-007/FR-008 — that's S-04,
  `manage-match-folders`).
- Moving an already-uploaded clip into or out of a folder after the fact —
  `shape-notes.md` already settled that folder assignment only happens at
  upload time for this MVP.
- A searchable/autocomplete combobox for the folder picker — no such
  component exists in this app yet, and a plain `Select` + conditional text
  field covers the same two actions (pick / create) the PRD describes.
- A per-folder cap, "load more," or sub-pagination inside a group — the
  PRD's own `target_scale: data_volume: small` means this isn't a problem
  this MVP needs to solve yet.
- A dedicated `MatchFolderPolicy` class — ownership is enforced the same way
  `Analysis` already enforces list-level ownership: a scoped query
  (`scopeOwnedBy`) and a scoped `exists` validation rule, not a Gate.

## Implementation Approach

Add `match_folders` (per-user, named) and a nullable `analyses.match_folder_id`
FK with `nullOnDelete()` — not because this slice deletes folders, but
because setting the correct cascade behavior now means FR-008's "deleting a
folder doesn't delete its clips" is already true at the data layer before
S-04 ever builds the delete button. `StoreAnalysisRequest`/`store()` resolve
a submitted folder choice (existing id, scoped to the user; or a new name,
reused case-insensitively if it already exists) before creating the
`Analysis` row. `index()` is rewritten from a flat paginator into a grouped,
ordered structure the frontend renders as collapsible sections.

## Critical Implementation Details

- **Radix `Select` needs its `name` prop to submit natively.** Inertia's
  `<Form>` wrapper (used by `create.tsx` today) serializes a native
  `HTMLFormElement` — a `Select` built on `@radix-ui/react-select` renders a
  hidden native `<select>` for exactly this reason, but only when the `Root`
  is given a `name` (e.g. `<Select name="match_folder_id" ...>`). Without it,
  the chosen folder never reaches the server. The conditional "new folder
  name" field is a plain `<Input name="new_match_folder_name">`, so the
  request carries at most one of the two.
- **`Collection::groupBy()` casts a `null` key to `''`, not `null`.**
  Grouping analyses by `match_folder_id` in `index()` must group by an
  explicit sentinel (e.g. `fn ($a) => $a->match_folder_id ?? 'unassigned'`)
  and translate that sentinel back to `'folder' => null` when building the
  response — grouping directly on the raw nullable column silently works by
  accident on most drivers but is not a contract to rely on.
- **Exact-duplicate-name race is an accepted gap, not solved here.** The
  "reuse on case-insensitive match" lookup-then-create in `store()` is not
  wrapped in a transaction or backed by a case-folded unique index. Two
  simultaneous uploads from the same user creating the same brand-new folder
  name could theoretically race into two rows with identical names. Given
  this project's low QPS and single-user-per-request nature (PRD
  `target_scale: qps: low`), this is accepted the same way this codebase has
  already accepted other low-likelihood edges (e.g. `upload-clip-get-verdict`
  E13) rather than adding transaction/index complexity for it.

## Phase 1: Backend — folder data model & upload resolution

### Overview

Introduce `match_folders`, wire the FK onto `analyses`, and make `store()`
resolve a submitted folder choice (existing, scoped to the user; or
new, reused case-insensitively) before creating the row. `create()` passes
the user's folders so the frontend (Phase 3) has something to render.

### Changes Required:

#### 1. `match_folders` table

**File**: `database/migrations/2026_10_06_120000_create_match_folders_table.php`

**Intent**: A per-user, named container a clip can optionally belong to.

**Contract**: `id`, `user_id` (`foreignId()->constrained()->cascadeOnDelete()`,
matching `analyses.user_id`'s convention), `name` (`string`, matching the
project's short-text-field convention), `timestamps()`. Index
`['user_id', 'name']` to support the case-insensitive lookup in `store()`.

#### 2. `match_folder_id` on `analyses`

**File**: `database/migrations/2026_10_06_120100_add_match_folder_id_to_analyses_table.php`

**Intent**: Links a clip to the folder it was uploaded into, or to nothing.

**Contract**: `foreignId('match_folder_id')->nullable()->after('user_id')->constrained('match_folders')->nullOnDelete()`.
`nullOnDelete()` is deliberate now even though no delete UI exists yet — see
Implementation Approach.

#### 3. `MatchFolder` model

**File**: `app/Models/MatchFolder.php`

**Intent**: Mirrors `Analysis`'s existing conventions exactly — same
`#[Fillable]` attribute style, same ownership-scope pattern.

**Contract**: `#[Fillable(['user_id', 'name'])]`; `user(): BelongsTo`;
`analyses(): HasMany`; `scopeOwnedBy(Builder $query, User $user): Builder`
identical in shape to `Analysis::scopeOwnedBy()` (`app/Models/Analysis.php:55-58`).

#### 4. `Analysis` model gains the relation

**File**: `app/Models/Analysis.php`

**Intent**: Add `match_folder_id` to the fillable list and expose the
relation for eager-loading in Phase 2's grouping query.

**Contract**: `match_folder_id` added to the `#[Fillable]` array;
`matchFolder(): BelongsTo`.

#### 5. Folder resolution on upload

**File**: `app/Http/Requests/StoreAnalysisRequest.php`, `app/Http/Controllers/AnalysisController.php`

**Intent**: Accept an optional existing-folder choice or an optional new
folder name; validate the existing choice actually belongs to the requesting
user (this is the ownership-sensitive path `test-plan.md` Risk #2 names);
resolve a new name to an existing folder on a case-insensitive match before
creating one.

**Contract**: `StoreAnalysisRequest::rules()` gains `match_folder_id` =>
`['nullable', 'integer', Rule::exists('match_folders', 'id')->where('user_id', fn () => $this->user()->id)]`
and `new_match_folder_name` => `['nullable', 'string', 'max:255']` (trimmed
non-empty is enforced the same way `clip` already is — via the rule, not a
custom message). `AnalysisController::store()` resolves the final
`match_folder_id` (new-name lookup-or-create takes precedence over an
existing-id selection — the frontend only ever sends one, per the Radix
`Select`/`Input` name split above) before `Analysis::create()`.

#### 6. Upload form gets the user's folders

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: `create()` needs the requesting user's own folders to populate
the picker.

**Contract**: `create()` passes a `matchFolders` prop:
`MatchFolder::query()->ownedBy($request->user())->orderBy('name')->get(['id', 'name'])`.

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including new tests below
- A new Feature test asserts a `match_folder_id` belonging to another user
  is rejected (422), not silently accepted
- A new Feature test asserts uploading with a brand-new folder name creates
  exactly one `match_folders` row and attaches the analysis to it
- A new Feature test asserts uploading with a name matching an existing
  folder (same casing, and a different casing) reuses that folder — no
  second row is created
- A new Feature test asserts uploading with neither field leaves
  `match_folder_id` null, unchanged from today's behavior
- `vendor/bin/pint` reports no changes needed on touched files

#### Manual Verification:

- Uploading a clip with no folder chosen still works exactly as before

---

## Phase 2: Backend — grouped history endpoint

### Overview

Rewrite `index()` to return every one of the user's analyses grouped by
folder (plus an "unassigned" group), each group ordered so the group whose
newest clip is most recent appears first.

### Changes Required:

#### 1. Grouped, ordered history query

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: Replace the flat `paginate(15)` with a full fetch (see "What
We're NOT Doing" — no cap, matches the PRD's small expected data volume),
grouped by folder and ordered by each group's most recent clip.

**Contract**: `index()` now returns a `groups` prop shaped
`Array<{ folder: {id: number, name: string} | null, analyses: AnalysisListItem[] }>`,
newest-group-activity first. Build it by fetching
`Analysis::ownedBy($user)->with('matchFolder')->latest()->get()`, grouping
with the `null`-key sentinel from Critical Implementation Details, computing
each group's `max(created_at)` for the sort, then dropping that sort key
before serializing (it's an ordering aid, not a response field). The
existing `serializeListItem()` (`AnalysisController.php:192-203`) is reused
unchanged per analysis.

#### 2. Rewrite the pagination assertion

**File**: `tests/Feature/Analyses/BrowseVerdictHistoryTest.php`

**Intent**: `test_results_are_paginated_at_fifteen_per_page` tests behavior
this phase deliberately removes. Per this project's own convention (a
changed business behavior updates the test, never the assertion to match a
bug), replace it with an assertion on the new grouped shape; update the
other three tests' `->where('analyses.data...')` paths to the new `groups`
shape.

**Contract**: New/updated assertions read `groups.<n>.analyses` instead of
`analyses.data`; add a case with clips split across two folders plus an
unassigned clip, asserting group count, group order (most-recent-activity
first), and that each group contains only its own clips.

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including the rewritten
  `BrowseVerdictHistoryTest.php`
- A test asserts a stranger's analyses and folders never appear in any
  group (ownership regression lock, per `test-plan.md` Risk #2)
- A test asserts group ordering: a folder whose most recent clip is newer
  than another folder's most recent clip sorts first, even if the other
  folder itself is older
- A test asserts the "Bez folderu" group (folder: null) appears and is
  ordered purely by its own newest clip, not pinned to either end
- `vendor/bin/pint` reports no changes needed on touched files

#### Manual Verification:

- Visiting `/analyses` with a mix of foldered and unfoldered clips shows the
  expected grouping and order by eye

---

## Phase 3: Frontend — folder picker & grouped history UI

### Overview

Add the folder picker to the upload form and rebuild the history page
around collapsible per-folder sections.

### Changes Required:

#### 1. Folder picker on the upload form

**File**: `resources/js/pages/analyses/create.tsx`

**Intent**: Let the player pick an existing folder, pick "no folder"
(today's default, unchanged), or reveal a text field to create a new one.

**Contract**: New props `matchFolders: { id: number; name: string }[]`. A
`Select name="match_folder_id"` (see Critical Implementation Details for why
`name` is required) with items: a "Bez folderu" default (empty value), one
item per `matchFolders` entry (value = folder id), and a "+ Nowy folder"
sentinel item. Selecting the sentinel conditionally renders
`<Input name="new_match_folder_name">`; selecting anything else hides it and
clears its local state so a stale value can't be submitted alongside a
chosen existing folder.

#### 2. Grouped, collapsible history page

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Replace the flat card list + page-number nav
(`index.tsx:100-194`) with one `Collapsible` per group, each defaulting to
open (today's flat list already shows everything, so collapsed-by-default
would be a visible regression).

**Contract**: Component now takes
`groups: { folder: { id: number; name: string } | null; analyses: AnalysisListItem[] }[]`
instead of `analyses: { data, links }`. Each group renders a
`CollapsibleTrigger` showing the folder name (or "Bez folderu") and its
clip count, and a `CollapsibleContent` containing the same `Card` list markup
`index.tsx:103-153` already uses per analysis — that per-card rendering is
unchanged, only its container changes. The pagination `<nav>` block
(`index.tsx:156-192`) and the `PaginationLink` type are removed entirely.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (Inertia component assertions from Phase 1/2 still
  resolve against the now-existing `.tsx` files)
- `npm run build` (or the project's existing type-check step) completes with
  no TypeScript errors in the two touched files

#### Manual Verification:

- Uploading a clip with "+ Nowy folder" and a fresh name creates a folder
  and the clip appears under it on the history page
- Uploading a clip while selecting an existing folder from the dropdown adds
  the clip to that folder's group, not a new one
- The history page shows one collapsible section per folder plus a "Bez
  folderu" section, each expandable/collapsible, with no page-number links
  anywhere on the page
- A second test account's folders and clips never appear

---

## Testing Strategy

### Unit Tests:

- None beyond what Feature tests already exercise — `MatchFolder::scopeOwnedBy()`
  has no branching logic of its own to unit-test in isolation, consistent
  with `Analysis::scopeOwnedBy()` not having one either.

### Integration Tests:

- Phase 1: folder ownership rejection, create-vs-reuse-on-duplicate-name,
  no-folder-still-works.
- Phase 2: grouping shape, group ordering by most-recent-activity,
  ownership isolation across groups.

### Manual Testing Steps:

1. Upload a clip with no folder — unchanged behavior, lands in "Bez
   folderu".
2. Upload a clip creating a new folder "Liga środowa" — history shows a new
   collapsible group with that name containing the clip.
3. Upload a second clip, selecting "Liga środowa" from the dropdown — it
   joins the same group, no duplicate group appears.
4. Upload a third clip typing "liga środowa" (different casing) as a "new"
   folder — it joins the same existing group rather than creating a second
   one.
5. As a second account, confirm none of the first account's folders or
   clips are visible anywhere.

## Performance Considerations

`index()` now fetches every one of a user's analyses in one query instead of
15 at a time. Per the PRD's `target_scale: data_volume: small`, this is not
expected to matter; revisit if a player's total analysis count grows large
enough to make the single fetch or the client-side render noticeably slow.

## Migration Notes

No backfill needed — `match_folder_id` is nullable and every existing
`analyses` row simply has it default to `null` (same as "Bez folderu" for a
newly uploaded clip with no folder chosen).

## References

- Roadmap slice: `context/foundation/roadmap.md` (S-03)
- PRD: `context/foundation/prd.md` (US-02, FR-005, FR-006)
- Prior slice (upload flow this extends): `context/archive/2026-09-23-upload-clip-get-verdict/plan.md`
- Prior slice (history list this restructures): `context/archive/2026-10-05-browse-verdict-history/plan.md`
- Named risk this change must not regress: `context/foundation/test-plan.md` (Risk #2, Risk Response Guidance row #2)
- Ownership convention: `app/Policies/AnalysisPolicy.php`, `app/Models/Analysis.php:55-58`

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Backend — folder data model & upload resolution

#### Automated

- [x] 1.1 `composer test` passes, including new tests below — 8bf9676
- [x] 1.2 Foreign `match_folder_id` is rejected (422), not silently accepted — 8bf9676
- [x] 1.3 New folder name creates exactly one `match_folders` row and attaches the analysis — 8bf9676
- [x] 1.4 Matching name (same and different casing) reuses the existing folder, no second row — 8bf9676
- [x] 1.5 No folder chosen leaves `match_folder_id` null, unchanged from today — 8bf9676
- [x] 1.6 `vendor/bin/pint` reports no changes needed on touched files — 8bf9676

#### Manual

- [x] 1.7 Uploading a clip with no folder chosen still works exactly as before — 8bf9676

### Phase 2: Backend — grouped history endpoint

#### Automated

- [x] 2.1 `composer test` passes, including the rewritten `BrowseVerdictHistoryTest.php` — e6a33ce
- [x] 2.2 A stranger's analyses and folders never appear in any group — e6a33ce
- [x] 2.3 Group ordering follows most-recent-activity, not folder age — e6a33ce
- [x] 2.4 The "Bez folderu" group appears and orders purely by its own newest clip — e6a33ce
- [x] 2.5 `vendor/bin/pint` reports no changes needed on touched files — e6a33ce

#### Manual

- [x] 2.6 Visiting `/analyses` with mixed foldered/unfoldered clips shows the expected grouping and order — e6a33ce

### Phase 3: Frontend — folder picker & grouped history UI

#### Automated

- [x] 3.1 `composer test` passes (Inertia component assertions resolve against the now-existing `.tsx` files) — 9ab2f72
- [x] 3.2 Type-check completes with no errors in the two touched files — 9ab2f72

#### Manual

- [x] 3.3 Creating a new folder via "+ Nowy folder" works end to end and the clip appears under it — 9ab2f72
- [x] 3.4 Selecting an existing folder from the dropdown adds the clip to that folder's group — 9ab2f72
- [x] 3.5 The history page shows collapsible sections per folder plus "Bez folderu", with no page-number links — 9ab2f72
- [x] 3.6 A second test account's folders and clips never appear — 9ab2f72
