<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Two-Column History Layout

- **Plan**: context/changes/history-sidebar-layout/plan.md
- **Scope**: Full plan
- **Reviewed phases**: 1
- **Date**: 2026-10-12
- **Verdict**: APPROVED
- **Findings**: 0 critical, 1 warning, 3 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | PASS |
| Scope Discipline | WARNING |
| Safety & Quality | PASS |
| Architecture | PASS |
| Pattern Consistency | PASS |
| Success Criteria | PASS |

## Findings

### F1 — Unplanned container-width change, undocumented in the plan

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Scope Discipline
- **Location**: `resources/js/pages/analyses/index.tsx:275`
- **Detail**: The outer container widened from `max-w-2xl` to `max-w-4xl`
  (confirmed against the pre-change version via `git show b7ef1a0~1`).
  Sensible and necessary for the two-column layout to fit, but it's the
  only change in the diff with no trace anywhere in the plan — the plan's
  "Changes Required" never mentions page-width.
- **Fix**: Add one line to Phase 1's Changes Required #3 (Responsive
  folder list) noting the container widens from `max-w-2xl` to `max-w-4xl`
  to fit the two-column layout, so the plan accurately records what
  shipped.
- **Decision**: FIXED — one sentence added to Changes Required #3.

### F2 — No defensive handling for non-browser `window` access

- **Severity**: 👁 OBSERVATION
- **Dimension**: Safety & Quality
- **Location**: `resources/js/pages/analyses/index.tsx:241-253`
- **Detail**: Initial `selectedFolderKey` reads `window.location.search`
  directly inside the `useState` initializer. Safe today (Inertia/Vite is
  client-side-rendered only here, no SSR entry point exists per the
  domain distillation's own finding), but would throw if SSR were ever
  wired up without a guard.
- **Fix**: None needed now; worth a `typeof window !== 'undefined'` guard
  only if SSR is ever actually enabled for this app.
- **Decision**: ACCEPTED — no action; revisit only if SSR is ever enabled.

### F3 — Silent empty panel when `selectedGroup` is undefined

- **Severity**: 👁 OBSERVATION
- **Dimension**: Safety & Quality
- **Location**: `resources/js/pages/analyses/index.tsx:268-269, 332`
- **Detail**: `selectedGroup?.analyses.map(...)` renders an empty list
  with no explicit "nothing selected" state if `selectedGroup` is ever
  `undefined`. Matches this app's existing silent-degradation style
  elsewhere (e.g. `show.tsx`'s polling `.catch(() => {})`), and the
  fallback-to-default logic in Changes Required #2 should prevent this
  from being reachable in practice.
- **Fix**: None needed — consistent with existing conventions.
- **Decision**: ACCEPTED — matches existing app-wide convention.

### F4 — `history.replaceState` cost on every folder click

- **Severity**: 👁 OBSERVATION
- **Dimension**: Safety & Quality
- **Location**: `resources/js/pages/analyses/index.tsx:255-265`
- **Detail**: Each click re-parses `URLSearchParams` and calls
  `history.replaceState`. Trivial cost at this app's scale (small,
  per-user folder lists).
- **Fix**: None needed.
- **Decision**: ACCEPTED — negligible cost at this app's scale.

## Grounding

- `composer test` — re-run: 110 tests, 97 passed, 13 skipped, clean.
- Full Dusk suite (`bin/dusk.sh`) — re-run: 3/3 passed, including `HistoryFolderSelectionTest`.
- `npm run check` (scoped to `index.tsx`) — clean.
- `npm run types:check` — clean, no errors.
- All 11 Progress rows (4 automated + 7 manual) are `[x] — b7ef1a0`; every manual item has corresponding code backing it in the diff (not rubber-stamped).
- Diff scope confirmed: only `resources/js/pages/analyses/index.tsx` and the new `tests/Browser/HistoryFolderSelectionTest.php` are code; no PHP/migration file touched (data-safety N/A confirmed).
