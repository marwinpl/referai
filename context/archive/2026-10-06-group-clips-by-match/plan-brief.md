# Group Clips by Match — Plan Brief

> Full plan: `context/changes/group-clips-by-match/plan.md`

## What & Why

Players can currently upload a clip and browse a flat history of their
analyses, but have no way to group clips from the same match together.
This adds match folders — pick an existing one or create a new one while
uploading, then see the history grouped by folder — roadmap slice S-03,
PRD US-02/FR-005/FR-006.

## Starting Point

`AnalysisController` has `create`/`store`/`index`/`show`/`status`/`clip`/
`retry`, with ownership enforced via `Analysis::scopeOwnedBy()` (list) or
`AnalysisPolicy::view()` (single row). There is no folder concept in the
schema, model, or UI. `index()` returns a flat `paginate(15)` list;
`create.tsx` is a single-file-input form. The shadcn `Select` and
`Collapsible` components exist in the app but are unused anywhere yet.

## Desired End State

A player uploading a clip picks an existing match folder, picks nothing (as
today), or creates a new one inline. The history page (`/analyses`) shows
one collapsible section per match folder plus a trailing "Bez folderu"
section, ordered by whichever group's most recent clip is newest. A second
player's folders and clips never appear.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
| --- | --- | --- | --- |
| History layout | Collapsible sections per folder (shadcn `Collapsible`) | Matches FR-006's literal "grouped" wording using a component already in the inventory | Plan |
| Folder picker UX | `Select` (existing folders + "+ Nowy folder") with a conditional text input | One field, unambiguous pick-vs-create, uses only existing shadcn components | Plan |
| Duplicate folder names | Auto-reuse on case-insensitive match | A player typing an existing match's name means "add to that match," not make a visual duplicate | Plan |
| Group/folder ordering | Most-recent-clip-activity first; "Bez folderu" sorts by its own activity | Surfaces the match the player is most likely mid-dispute about right now | Plan |
| Folder name validation | Required, 1–255 chars, trimmed | Matches this project's existing short-text-column convention | Plan |
| Group size cap | No cap — every clip shown per folder | PRD's own `target_scale: data_volume: small` means this isn't a real problem yet | Plan |
| `match_folder_id` delete cascade | `nullOnDelete()`, set now though no delete UI exists yet | Makes FR-008 ("deleting a folder keeps its clips") true at the data layer before S-04 needs it | Plan |
| Folder ownership | Scoped query (`scopeOwnedBy`) + scoped `exists` validation rule, no new Policy | Mirrors the existing `Analysis` list-ownership pattern instead of inventing a second mechanism | Plan |

## Scope

**In scope:** `match_folders` table + model, `analyses.match_folder_id` FK,
folder resolve-or-create on upload, `index()` rewritten to grouped/ordered
output, `create.tsx` folder picker, `index.tsx` collapsible groups, Feature
tests for ownership and reuse-on-duplicate-name.

**Out of scope:** renaming or deleting a folder (FR-007/FR-008 — S-04,
`manage-match-folders`), moving a clip between folders after upload, a
searchable/autocomplete folder combobox, per-folder caps/pagination, a
dedicated `MatchFolderPolicy`.

## Architecture / Approach

`match_folders` (per-user, named) gets a nullable FK from `analyses` with
`nullOnDelete()`. `StoreAnalysisRequest`/`store()` resolve a submitted
folder choice — an existing id (validated against the requesting user) or a
new name (reused case-insensitively if it already exists) — before creating
the `Analysis` row. `index()` fetches every one of the user's analyses,
groups them by folder (an explicit sentinel key, since Laravel's `groupBy`
turns a `null` key into `''`), and orders groups by each one's most recent
clip. The frontend renders that shape as one `Collapsible` per group.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Backend — folder data model & upload resolution | `match_folders` table/model, FK on `analyses`, resolve-or-create logic in `store()` | A foreign `match_folder_id` slipping through unvalidated — the exact risk `test-plan.md` names for this slice |
| 2. Backend — grouped history endpoint | `index()` rewritten to grouped/ordered output; `BrowseVerdictHistoryTest.php`'s pagination test rewritten | The `null`-key `groupBy` gotcha silently merging or dropping the "Bez folderu" group |
| 3. Frontend — folder picker & grouped history UI | `create.tsx` folder `Select`, `index.tsx` collapsible groups | Radix `Select` needs a `name` prop to submit natively — easy to miss and silently lose the folder choice |

**Prerequisites:** S-01 (`upload-clip-get-verdict`, archived) and S-02
(`browse-verdict-history`) are both done — this plan builds directly on
both.
**Estimated effort:** ~2 sessions across the 3 phases — a new table/FK plus
two page rewrites, but each phase is small and mirrors an existing pattern.

## Open Risks & Assumptions

- Assumes removing `index()`'s pagination entirely (full fetch, grouped) is
  acceptable given the PRD's `target_scale: data_volume: small` — revisit if
  a player's total clip count grows large enough to matter.
- Assumes the exact-duplicate-name creation race (two simultaneous uploads
  creating the same brand-new folder name) is an acceptable, low-likelihood
  gap given this project's low QPS — not solved with a transaction or a
  case-folded unique index in this plan.
- Assumes all collapsible groups default to expanded on first load, so
  nothing a player currently sees in the flat list becomes hidden by
  default.

## Success Criteria (Summary)

- A player can pick an existing folder or create a new one while uploading,
  and later see clips from the same match grouped together on the history
  page.
- A player never sees another player's folders or clips, in the picker or
  in the grouped history.
- Creating a "new" folder with a name that already exists (any casing)
  joins the existing group instead of making a visually identical
  duplicate.
