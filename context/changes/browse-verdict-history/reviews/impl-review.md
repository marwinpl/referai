<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Browse Own Verdict History Implementation Plan

- **Plan**: context/changes/browse-verdict-history/plan.md
- **Scope**: Full plan
- **Reviewed phases**: 1, 2
- **Date**: 2026-10-06
- **Verdict**: APPROVED
- **Findings**: 0 critical, 2 warnings, 1 observation

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | PASS |
| Scope Discipline | PASS |
| Safety & Quality | PASS |
| Architecture | WARNING |
| Pattern Consistency | WARNING |
| Success Criteria | PASS |

## Findings

### F1 — Ownership rule duplicated with no enforced link to AnalysisPolicy

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Architecture
- **Location**: app/Http/Controllers/AnalysisController.php:94-95 (vs app/Policies/AnalysisPolicy.php:17-20)
- **Detail**: `index()`'s inline `->where('user_id', $request->user()->id)` and `AnalysisPolicy::view()`'s `$user->id === $analysis->user_id` currently express the identical ownership rule — by design, per the plan (a list has no single model to `Gate::allows()` against). But there's no mechanical link between them: if `AnalysisPolicy::view()` ever grows a second clause (shared/team access, soft-delete exclusion, an admin bypass), `index()`'s inline `where` has no test or static check forcing a parallel update. The failure mode if this drifts is a user silently seeing another user's analysis in their history — high cost for a currently-low-likelihood event.
- **Fix A ⭐ Recommended**: Extract the predicate into a reusable scope, e.g. `Analysis::ownedBy(User $user)` (a local scope on the model), and call it from both `index()`'s query and (optionally) a future policy-based check.
  - Strength: One source of truth for "what counts as this user's analysis" — a future second clause only needs to change in one place, and the scope name documents intent at the call site.
  - Tradeoff: A new public method on `Analysis` to introduce and test, for a rule that today is one line.
  - Confidence: HIGH — this is the standard Eloquent pattern for exactly this kind of reusable predicate.
  - Blind spot: Doesn't fully close the gap — `AnalysisPolicy::view()` would still be a separate expression of the rule unless it's also rewritten to delegate to the scope, which is a slightly bigger change than this phase's scope.
- **Fix B**: Leave the inline `where`, add a one-line comment on both `index()` and `AnalysisPolicy::view()` cross-referencing each other ("keep this in sync with AnalysisPolicy::view()" / "keep this in sync with AnalysisController::index()").
  - Strength: Zero behavior change, near-zero risk, documents the coupling for the next person who touches either file.
  - Tradeoff: Still relies on a human reading the comment — no mechanical enforcement.
  - Confidence: MED — comments are better than nothing but have a known failure mode (comment rot).
  - Blind spot: None significant.
- **Decision**: FIXED via Fix A — `Analysis::scopeOwnedBy()` added, `index()` now calls `->ownedBy($request->user())`; cross-reference comment added to `AnalysisPolicy::view()` as well.

### F2 — AnalysisStatus/Verdict types duplicated a third time instead of using the repo's shared-types convention

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Pattern Consistency
- **Location**: resources/js/pages/analyses/index.tsx:11-18 (duplicates resources/js/pages/analyses/show.tsx:12-19)
- **Detail**: The repo has an established convention for shared domain types — `resources/js/types/{auth,navigation,ui}.ts`, barrel-exported via `resources/js/types/index.ts`. `AnalysisStatus`/`Verdict` are exactly that kind of shared vocabulary (now used identically by two sibling pages), but `index.tsx` re-declares them locally instead of extracting them, adding a third copy of the duplication (the type already existed once in `show.tsx`).
- **Fix**: Extract `AnalysisStatus`/`Verdict` into `resources/js/types/analysis.ts`, export via the barrel, and import from both `show.tsx` and `index.tsx`.
  - Strength: Matches the repo's own established pattern; the 5 status values only need updating in one place going forward.
  - Tradeoff: Touches a page (`show.tsx`) outside this phase's planned file list — small, mechanical, but worth a deliberate choice rather than doing it silently mid-review.
  - Confidence: HIGH — the barrel/types convention is already in active use for comparable cross-page types.
  - Blind spot: None significant.
- **Decision**: FIXED — extracted to `resources/js/types/analysis.ts`, re-exported via the barrel, imported from both `show.tsx` and `index.tsx`.

### F3 — `dangerouslySetInnerHTML` sink has no comment explaining why it's safe

- **Severity**: ⚪ OBSERVATION
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality
- **Location**: resources/js/pages/analyses/index.tsx:166-193
- **Detail**: Confirmed safe — the paginator `links` labels are either a page-number string from a loop bounded by `last_page`, or Laravel's fixed `pagination.previous`/`pagination.next` translation strings (never request-echoed text), so there's no XSS vector today. There's no comment at the sink saying *why* this is safe, so a future change that lets `paginate()`'s params flow from the request could silently invalidate that assumption without anyone noticing the raw-HTML sink needs re-checking.
- **Fix**: Add a one-line comment above the `dangerouslySetInnerHTML` usages noting the data source (Laravel's own paginator-generated labels, never request-derived) is what makes this safe.
- **Decision**: FIXED — comment added above the `<nav>` block.

## Agent evidence (for reference)

- **Plan drift**: no drift — all 6 planned Phase 1/2 items MATCH their contract; all "What We're NOT Doing" guardrails respected; no unplanned production files (only process files: `change.md`, `plan.md`, `plan-brief.md`, `roadmap.md`). Verification run: `php artisan test --filter=BrowseVerdictHistoryTest` → 4 passed, 56 assertions.
- **Safety & quality**: no CRITICAL/WARNING in Security, Performance, Reliability, or Data safety. Ownership check in `index()` verified sound (no request-derived values feed the `WHERE` clause). `dangerouslySetInnerHTML` traced to `vendor/laravel/framework/.../LengthAwarePaginator.php` and confirmed non-user-controlled.
- **Success criteria**: `composer test` (90 tests, 77 passed, 13 skipped, 0 failed), `vendor/bin/pint --test` (passed), `npx tsc --noEmit` (0 errors) — all re-verified during this review. Manual Progress items (1.4, 2.4-2.7) are checked `[x]`, confirmed by the user testing the whole slice live ("Działa!") rather than rubber-stamped.
