# Manage Match Folders Implementation Plan

## Overview

Let a player rename a match folder or delete it, from the history page
where folders are already visible. Fulfills roadmap slice S-04
(`context/foundation/roadmap.md`) and PRD US-02, FR-007 ("edytować nazwę
folderu meczu"), FR-008 ("usunąć folder meczu; klipy ... pozostają w
historii, tracąc tylko przypisanie do folderu").

## Current State Analysis

`MatchFolder` (`app/Models/MatchFolder.php`) already exists from S-03 —
`#[Fillable(['user_id', 'name'])]`, `user()`, `analyses()`, and
`scopeOwnedBy()` mirroring `Analysis::scopeOwnedBy()`. Critically,
`analyses.match_folder_id` already has `nullOnDelete()`
(`database/migrations/2026_10_06_120100_add_match_folder_id_to_analyses_table.php:15`),
wired up deliberately during S-03 specifically so that deleting a
`MatchFolder` row is already safe at the DB level — FR-008's "clips
survive, lose only their folder assignment" is true today even before this
plan adds any UI for it.

There is no `MatchFolderController`, no `MatchFolderPolicy`, and no
rename/delete routes — `routes/web.php` only has the `analyses.*` routes.
`resources/js/pages/analyses/index.tsx` renders each folder as a
`Collapsible` section (one per folder, plus "Bez folderu") with no actions
beyond expand/collapse.

This app has an established, reusable destructive-action pattern already:
`resources/js/components/delete-user.tsx` — a shadcn `Dialog` triggered by
a `variant="destructive"` `Button`, with `DialogTitle`/`DialogDescription`
spelling out the consequence, and an Inertia `<Form>` submitting on
confirm against a `DELETE` route (`ProfileController.destroy`,
`routes/settings.php:16`). `AnalysisPolicy` (`app/Policies/AnalysisPolicy.php`)
is the established ownership-check pattern for single-resource mutation
routes: `Gate::forUser($request->user())->allows(<ability>, <model>)`
wrapped in the controller's own `abort_unless(..., 404)` — never
`$this->authorize()`, since this app's product decision is that a
stranger's resource 404s instead of 403ing, so as not to reveal it exists.

### Key Discoveries:

- `database/migrations/2026_10_06_120100_add_match_folder_id_to_analyses_table.php:15` —
  `nullOnDelete()` already does FR-008's hard part. This plan's `destroy()`
  action is a thin, policy-checked wrapper around `$matchFolder->delete()`.
- `app/Policies/AnalysisPolicy.php:22-25` — the ownership check's exact
  shape (`$user->id === $model->user_id`) and its docblock's rationale for
  404-not-403. `MatchFolderPolicy` gets `update()`/`delete()` methods with
  an identical body, named per Laravel's standard policy-method
  convention (this app doesn't use `$this->authorize()`/`authorizeResource()`
  automatic resolution anywhere, so the method names are conventional
  labels, not magic-resolved).
- `app/Http/Requests/StoreAnalysisRequest.php:37-57` — the project's
  pattern for a validation check that can't be expressed as a declarative
  `Rule` (content-sniffing there; case-insensitive duplicate-name lookup
  here) is a `withValidator()` closure, not a custom Rule class.
  `AnalysisController::resolveMatchFolderId()`
  (`app/Http/Controllers/AnalysisController.php:183-204`) already has the
  exact `whereRaw('LOWER(name) = ?', [Str::lower($name)])` lookup shape to
  reuse for the rename duplicate check, scoped additionally to exclude the
  folder being renamed.
- `resources/js/components/delete-user.tsx` — the complete Dialog +
  Inertia-`<Form>`-against-a-`DELETE`-route pattern to mirror for the
  "Usuń folder" confirmation, including its `DialogDescription` doing the
  job FR-008's own Socratic note asks for (telling the player plainly that
  clips aren't deleted).
- `resources/js/pages/analyses/index.tsx:101` — the `CollapsibleTrigger`
  currently wraps the folder header's *entire* clickable area (name +
  count + chevron). Adding a dropdown-menu button inside that same header
  needs to NOT also toggle the collapsible on click — see Critical
  Implementation Details.
- `routes/settings.php:12,16` — `profile.update` is `PATCH`, `profile.destroy`
  is `DELETE`, and `delete-user.tsx` already proves Wayfinder's generated
  `Controller.action.form()` helper works against a `DELETE` route in this
  app's exact `<Form>` usage pattern. The new `match-folders.update`/
  `match-folders.destroy` routes follow the same verbs.

## Desired End State

On the history page, each real folder's section header has a small ⋮
menu (not on "Bez folderu") with two items: "Zmień nazwę" opens a Dialog
with the current name pre-filled in a text field and a Save button;
"Usuń folder" opens a Dialog confirming that the folder's clips will stay
in the history, losing only their folder assignment, with a destructive
Save button. Renaming to a name that collides (case-insensitively) with
another of the player's own folders is rejected with a validation error,
not merged. A second player's folders can never be renamed or deleted by
the first player.

**Verification:** `composer test` is green including new tests; on
`/analyses`, renaming a folder updates its header text and the duplicate-name
case shows a validation error without changing anything; deleting a folder
removes its section and its clips reappear under "Bez folderu" with no
clips lost.

## What We're NOT Doing

- Merging two folders when a rename collides with an existing name — the
  rename is rejected instead (see Key Decisions in the brief for why this
  differs from S-03's create-time auto-reuse).
- Moving a clip between folders, or reassigning a deleted folder's clips to
  a different folder — out of scope per `shape-notes.md`'s existing
  "folder assignment only at upload time" decision; a deleted folder's
  clips land in "Bez folderu" same as any other unassigned clip, nothing
  new here.
- A "type the folder name to confirm" high-friction delete flow (as some
  apps use for destructive actions) — this is a low-stakes delete (clips
  survive) proportionate to a single Dialog confirm, matching
  `delete-user.tsx`'s own confirm-and-submit pattern without requiring
  re-entry of anything.
- Exposing rename/delete from the upload form's folder picker
  (`create.tsx`) — the history page is the only place folders are
  currently browsable with their clip counts, and that's the one PRD scope
  US-02 names ("gracz może edytować nazwę folderu i usunąć folder").
- A dedicated `MatchFolderPolicy` unit test beyond the one already-proven
  idiom — follows `AnalysisPolicyTest.php`'s exact style, not a new pattern.

## Implementation Approach

Add `MatchFolderController::update()`/`destroy()`, each gated by a new
`MatchFolderPolicy` consulted the same way `AnalysisPolicy` already is
(`abort_unless(Gate::forUser(...)->allows(...), 404)`). `destroy()` is a
thin wrapper — `nullOnDelete()` already handles the clips-survive
guarantee. `update()` validates the new name via a new
`UpdateMatchFolderRequest`, rejecting a case-insensitive collision with
another of the player's own folders. The frontend adds a `DropdownMenu`
to each folder's header in `index.tsx`, each item opening a `Dialog` built
from the same primitives `delete-user.tsx` already uses.

## Critical Implementation Details

- **The new dropdown-menu trigger must not also toggle the `Collapsible`.**
  `index.tsx`'s `CollapsibleTrigger` currently wraps the folder header's
  full width (name, count, chevron). The new ⋮ button sits inside that
  same header but must stop its click from bubbling into the
  `CollapsibleTrigger`'s own click handler (e.g. `onClick={(e) =>
  e.stopPropagation()}` on the dropdown trigger, or restructuring so the ⋮
  button is a sibling outside `CollapsibleTrigger` rather than a child of
  it) — otherwise opening the menu also collapses/expands the section.

## Phase 1: Backend — rename & delete endpoints

### Overview

Add the two mutation endpoints, their ownership policy, and the rename
validation (including the case-insensitive duplicate-name rejection).

### Changes Required:

#### 1. `MatchFolderPolicy`

**File**: `app/Policies/MatchFolderPolicy.php`

**Intent**: The single source of truth for "this folder belongs to this
user," for the two new single-resource mutation routes — mirrors
`AnalysisPolicy`'s role and its 404-not-403 rationale exactly.

**Contract**: `update(User $user, MatchFolder $matchFolder): bool` and
`delete(User $user, MatchFolder $matchFolder): bool`, each
`return $user->id === $matchFolder->user_id;` — same body as
`AnalysisPolicy::view()`, two conventionally-named methods instead of one
custom verb since Laravel's standard policy vocabulary already has
`update`/`delete`.

#### 2. `UpdateMatchFolderRequest`

**File**: `app/Http/Requests/UpdateMatchFolderRequest.php`

**Intent**: Validate the new name; reject (don't merge) a case-insensitive
collision with another of the requesting user's own folders.

**Contract**: `rules()` returns `['name' => ['required', 'string', 'max:255']]`
(same shape as S-03's `new_match_folder_name` rule). `withValidator()`
adds a closure check: if a folder owned by the requesting user has
`LOWER(name) = LOWER($name)` and its `id` is NOT the route-bound
`matchFolder`'s id, add a `name` error ("Masz już folder o tej nazwie.
Wybierz inną nazwę.").

#### 3. `MatchFolderController`

**File**: `app/Http/Controllers/MatchFolderController.php`

**Intent**: `update()` renames; `destroy()` deletes (clips survive via the
existing FK cascade). Both gated the same way `AnalysisController`'s
existing actions already are.

**Contract**: `update(UpdateMatchFolderRequest $request, MatchFolder $matchFolder): RedirectResponse` —
`abort_unless(Gate::forUser($request->user())->allows('update', $matchFolder), 404)`,
then `$matchFolder->update(['name' => $request->validated('name')])`,
`to_route('analyses.index')`. `destroy(Request $request, MatchFolder $matchFolder): RedirectResponse` —
same ownership check against the `delete` ability, then
`$matchFolder->delete()`, `to_route('analyses.index')`.

#### 4. Routes

**File**: `routes/web.php`

**Intent**: Two new authenticated routes, following the same verbs as the
existing `profile.update`/`profile.destroy` precedent.

**Contract**: Inside the existing `['auth', 'verified']` group:
`Route::patch('match-folders/{matchFolder}', [MatchFolderController::class, 'update'])->name('match-folders.update');`
`Route::delete('match-folders/{matchFolder}', [MatchFolderController::class, 'destroy'])->name('match-folders.destroy');`

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including new tests below
- A new Feature test asserts renaming another user's folder is rejected
  (404), and the folder's name is unchanged
- A new Feature test asserts deleting another user's folder is rejected
  (404), and the folder still exists
- A new Feature test asserts renaming a folder to match (case-insensitive)
  another of the same user's existing folders is rejected (422), and
  neither folder's name changed
- A new Feature test asserts a successful rename persists the new name
- A new Feature test asserts deleting a folder removes the row but leaves
  its analyses' `match_folder_id` set to `null` (not deleted, not
  reassigned)
- A new unit test (mirroring `AnalysisPolicyTest.php`'s style) asserts
  `MatchFolderPolicy::update()`/`delete()` return true for the owner and
  false for a non-owner
- `vendor/bin/pint` reports no changes needed on touched files

---

## Phase 2: Frontend — rename/delete UI on the history page

### Overview

Add a ⋮ dropdown menu to each real folder's header, with "Zmień nazwę" and
"Usuń folder" items opening Dialogs built from the same primitives
`delete-user.tsx` already uses.

### Changes Required:

#### 1. Rename/delete menu on each folder header

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Give every real-folder group (never the `folder: null` "Bez
folderu" group) a ⋮ menu with "Zmień nazwę" and "Usuń folder" actions.

**Contract**: Import `DropdownMenu`/`DropdownMenuTrigger`/`DropdownMenuContent`/`DropdownMenuItem`
from `@/components/ui/dropdown-menu`, `Dialog`/`DialogTrigger`/`DialogContent`/`DialogTitle`/`DialogDescription`/`DialogFooter`/`DialogClose`
from `@/components/ui/dialog`, and `MatchFolderController` from
`@/actions/App/Http/Controllers/MatchFolderController`. Render the ⋮
trigger as a sibling alongside the existing `ChevronDown` inside the
folder header — see Critical Implementation Details for why it must not
sit inside `CollapsibleTrigger`'s own click target. "Zmień nazwę" opens a
Dialog with an `<Input>` pre-filled with `group.folder.name`, submitted via
`<Form {...MatchFolderController.update.form(group.folder.id)}>`
(`PATCH`), showing `errors.name` inline (the duplicate-name rejection from
Phase 1 surfaces here). "Usuń folder" opens a Dialog whose
`DialogDescription` states plainly that the folder's clips stay in the
history and only lose their folder assignment, submitted via
`<Form {...MatchFolderController.destroy.form(group.folder.id)}>`
(`DELETE`) with a `variant="destructive"` submit button — same structure as
`delete-user.tsx`'s `DialogFooter` (Cancel via `DialogClose` + destructive
submit).

### Success Criteria:

#### Automated Verification:

- `composer test` passes (no backend change, but confirms no regression)
- `npm run types:check` completes with no TypeScript errors in the touched
  file

#### Manual Verification:

- Renaming a folder via the ⋮ menu updates its header text on the history
  page
- Attempting to rename a folder to a name matching another of the same
  player's folders shows the validation error and changes nothing
- Deleting a folder via the ⋮ menu removes its section, and its clips
  appear under "Bez folderu" immediately afterward
- Opening the ⋮ menu does not expand/collapse the folder's section
- "Bez folderu" has no ⋮ menu
- A second test account's folders are not reachable or visible to rename
  or delete

---

## Testing Strategy

### Unit Tests:

- `MatchFolderPolicy::update()`/`delete()` — owner true, non-owner false
  (mirrors `AnalysisPolicyTest.php`).

### Integration Tests:

- Phase 1: ownership rejection (rename + delete), duplicate-name rejection
  on rename, successful rename, clips-survive-deletion.

### Manual Testing Steps:

1. Rename a folder to a brand-new name — header updates, clips unchanged.
2. Try renaming it to match another existing folder's name (any casing) —
   validation error shown, nothing changes.
3. Delete a folder with clips in it — section disappears, those clips
   reappear under "Bez folderu".
4. Confirm the ⋮ menu's click doesn't also toggle the section open/closed.
5. As a second account, confirm the first account's folders can't be
   renamed or deleted (no UI access, and a direct request 404s).

## Migration Notes

None — no schema change. `nullOnDelete()` already exists from S-03.

## References

- Roadmap slice: `context/foundation/roadmap.md` (S-04)
- PRD: `context/foundation/prd.md` (US-02, FR-007, FR-008)
- Prior slice (folder data model + `nullOnDelete` prep): `context/archive/2026-10-06-group-clips-by-match/plan.md`
- Ownership convention: `app/Policies/AnalysisPolicy.php`
- Destructive-confirmation precedent: `resources/js/components/delete-user.tsx`

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Backend — rename & delete endpoints

#### Automated

- [x] 1.1 `composer test` passes, including new tests below — ac2607b
- [x] 1.2 Renaming another user's folder is rejected (404), name unchanged — ac2607b
- [x] 1.3 Deleting another user's folder is rejected (404), folder still exists — ac2607b
- [x] 1.4 Renaming to match another of the same user's folder names (case-insensitive) is rejected (422) — ac2607b
- [x] 1.5 A successful rename persists the new name — ac2607b
- [x] 1.6 Deleting a folder leaves its analyses' match_folder_id null, not deleted/reassigned — ac2607b
- [x] 1.7 MatchFolderPolicy::update()/delete() return true for owner, false for non-owner — ac2607b
- [x] 1.8 `vendor/bin/pint` reports no changes needed on touched files — ac2607b

### Phase 2: Frontend — rename/delete UI on the history page

#### Automated

- [x] 2.1 `composer test` passes (no regression) — 608fc8c
- [x] 2.2 Type-check completes with no errors in the touched file — 608fc8c

#### Manual

> Note: `history-sidebar-layout` (a later, separate change) replaced the
> accordion UI this phase's criteria were written against with a
> two-column master-detail layout, and in doing so relocated the
> `FolderMenu` component (dropdown + rename/delete Dialogs) this phase was
> meant to deliver into `index.tsx` under its own commit (`b7ef1a0`), not
> under any commit of this change. 2.3 and 2.6 are re-read below against
> that current structure rather than the original accordion wording;
> their underlying intent (name updates propagate, the ⋮ click doesn't
> steal a click meant for folder selection) is unchanged.

- [x] 2.3 Renaming a folder via the ⋮ menu updates its name in the left-hand folder list — 608fc8c
- [x] 2.4 Renaming to a colliding name shows the validation error and changes nothing — 608fc8c
- [x] 2.5 Deleting a folder removes its entry from the left-hand list; its clips appear under "Bez folderu" — 608fc8c
- [x] 2.6 Opening the ⋮ menu does not select/switch the folder (the ⋮ button and the select button are independent) — 608fc8c
- [x] 2.7 "Bez folderu" has no ⋮ menu — 608fc8c
- [x] 2.8 A second test account's folders are not reachable to rename or delete — 608fc8c
