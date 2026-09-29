# Guardrail & Ownership Regression Lock Implementation Plan

## Overview

Lock the two risks named in `context/foundation/test-plan.md` §3 Phase 1 with deterministic backend tests (unit + integration, per the frozen test-type scope for this phase):

- **Risk #1** — a verdict must never render to a player without non-empty `reasoning`. This holds today only as a single point of truth (`GeminiClient::buildResult()`); nothing downstream re-verifies it.
- **Risk #2** — every endpoint touching an `Analysis` (today's 4, and future ones from the roadmap) must 404 a non-owner, without relying on a hand-copied check per action.

## Current State Analysis

- **Risk #1**: `GeminiClient::buildResult()` (`app/Services/Gemini/GeminiClient.php:322-344`) throws `GeminiInvalidResponseException` rather than construct a `foul`/`no_foul` result with empty `reasoning`; `cannot_assess` gets a fallback string if empty. `AnalyzeClip::applyResult()` (`app/Jobs/AnalyzeClip.php:76-88`) then trusts the DTO unconditionally. The DB schema, `Analysis` model, and `AnalysisController::serialize()` add no independent check. `resources/js/pages/analyses/show.tsx:143-159` renders the verdict label unconditionally and wraps the reasoning paragraph in a bare `{analysis.reasoning && (...)}` with **no fallback** — unlike the `cannot_assess` branch, which has one. No test exists at the controller/props layer for either risk; no JS/TS test runner exists in this repo at all.
- **Risk #2**: `app/Policies/AnalysisPolicy.php` does not exist. It was built during `upload-clip-get-verdict`, deliberately never wired (`$this->authorize()` throws `403` by default; the product decision is `404`, to not reveal a stranger's analysis exists — E15), then deleted as dead code in that change's impl-review (finding F5: "Usunąć `AnalysisPolicy` albo podłączyć ją przez `Gate`/`authorize()` zamiast duplikować logikę"). Today the only check is `abort_unless($analysis->user_id === $request->user()->id, 404)`, copy-pasted 4× in `AnalysisController` (`show`, `status`, `clip`, `retry`). Existing tests (`UploadClipTest.php:55-80`, `RetryAnalysisTest.php:99-117`) cover all 4 actions but assert only `assertNotFound()` — no body/shape, no DB-state-untouched check.
- Laravel 13's policy auto-discovery (`App\Models\Analysis` → `App\Policies\AnalysisPolicy`) needs no explicit registration — confirmed `bootstrap/providers.php` lists only `AppServiceProvider`/`FortifyServiceProvider`, no `AuthServiceProvider` exists or is needed.

## Desired End State

- `AnalysisPolicy::view()` is the single place the ownership rule is expressed; all 4 controller actions consult it (not a re-typed condition), while still returning `404` for a non-owner exactly as today.
- The existing cross-user tests assert response shape and (for `retry`) that a rejected write leaves the row untouched — not just the status code.
- A new controller/props-layer test proves `reasoning` is non-empty in the serialized output for both `succeeded` and `cannot_assess`, produced via the real job pipeline (`Http::fake`), not by asserting on the DTO alone.
- A new test documents (does not fix) what `show`/`status` currently do if `reasoning` is empty despite `status = succeeded` — the one state `GeminiClient` structurally cannot produce today, but nothing downstream prevents if that invariant is ever bypassed.
- `test-plan.md` §6.4's open centralization question is resolved and recorded; §6.6 gets this phase's lesson.

### Key Discoveries:

- `app/Http/Controllers/AnalysisController.php:90,103,115,129` — the 4 identical `abort_unless` lines to replace.
- `routes/web.php:12-21` — route-model binding is unscoped; the controller check is the only protection.
- `app/Jobs/AnalyzeClip.php:76-88` (`applyResult`) — where a `succeeded`/`cannot_assess` `Analysis` row is actually written; the real pipeline to drive for the Risk #1 props test (matches the pattern in `AnalyzeClipJobTest.php`).
- `tests/Feature/Analyses/RetryAnalysisTest.php:99-117` uses `Analysis::forceCreate(...)` to seed non-`#[Fillable]` columns (`error_code`, `reasoning`, etc.) — the same technique the Risk #1 bypass-state test needs.
- `tests/Unit/Services/Gemini/GeminiClientTest.php` is a `tests/Unit/*` test that never touches the DB — the same shape fits `AnalysisPolicy` (its `view()` method only compares in-memory model properties; no `RefreshDatabase` needed).

## What We're NOT Doing

- Not fixing `resources/js/pages/analyses/show.tsx`'s missing reasoning-fallback UI. Decision: lock the current backend behavior with tests; the frontend gap is a known, accepted risk until JS/TS test tooling exists to verify a fix (see `test-plan.md` §3 Phase 2/§7 scope).
- Not adding JS/TS test tooling or any component/e2e test — out of scope for this phase (`test-plan.md` §3 Phase 1 is `unit + integration` only; e2e is Phase 2).
- Not building ownership scaffolding for roadmap items S-02/S-03/S-04 (all `status: proposed`, not yet planned) — `AnalysisPolicy::view()` covers today's single-resource-by-ID shape; a list-scoping policy for S-02 is a decision for whenever that slice is actually planned.
- Not adding a global `AuthorizationException` → `404` exception-handler override. Rejected specifically because it would silently change behavior for every future policy in the app, repeating the wider-blast-radius mistake the original plan-review (F6) already ruled out once.

## Implementation Approach

Two independent risk tracks (ownership, guardrail), each ending in its own regression tests, followed by a small documentation-only phase that syncs `test-plan.md`. Ownership goes first because it is a refactor of existing, already-covered behavior (lower risk of surprise); the guardrail work is purely additive (new tests, no production code change) and can follow independently.

## Phase 1: Ownership centralization

### Overview

Resurrect `AnalysisPolicy` as the single source of truth for the ownership rule, wire it into all 4 controller actions while preserving the existing `404` (not `403`) behavior, and strengthen the existing cross-user tests.

### Changes Required:

#### 1. Ownership policy

**File**: `app/Policies/AnalysisPolicy.php`

**Intent**: Express the ownership rule once, as a policy method, so it's no longer re-typed as an inline condition in 4 places.

**Contract**: `view(User $user, Analysis $analysis): bool` returns `$user->id === $analysis->user_id`. No provider registration needed (Laravel 13 auto-discovers by the `Analysis` → `AnalysisPolicy` naming convention).

#### 2. Controller wiring

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: Replace each of the 4 identical `abort_unless($analysis->user_id === $request->user()->id, 404)` lines with a call that delegates the *rule* to the policy, while keeping the *response code* decision local — `$this->authorize()` would throw and default to `403`, which contradicts the existing E15 decision (a stranger must see `404`, not learn the resource exists).

**Contract**: Each of `show()`, `status()`, `clip()`, `retry()` becomes:
```php
abort_unless(Gate::forUser($request->user())->allows('view', $analysis), 404);
```
(`use Illuminate\Support\Facades\Gate;` added to the controller's imports.) `retry()` keeps its separate `abort_unless($analysis->isRetryable(), 403, ...)` immediately after, unchanged.

#### 3. Direct policy test

**File**: `tests/Unit/Policies/AnalysisPolicyTest.php` (new)

**Intent**: Prove the rule in isolation, independent of HTTP/routing. No `RefreshDatabase` needed — construct in-memory `User`/`Analysis` instances (same no-DB shape as `tests/Unit/Services/Gemini/GeminiClientTest.php`), setting `id`/`user_id` directly rather than persisting.

**Contract**: `test_owner_can_view_their_own_analysis` (true) and `test_non_owner_cannot_view_another_users_analysis` (false), both calling `(new AnalysisPolicy)->view(...)` directly.

#### 4. Extend existing cross-user tests

**File**: `tests/Feature/Analyses/UploadClipTest.php`

**Intent**: `test_another_users_analysis_is_not_found_on_show_status_and_clip` currently asserts only `assertNotFound()` for `show`/`status`/`clip`. Add a response-shape assertion (`assertJsonStructure` is not applicable to `show`'s Inertia response or a 404 body — assert instead that the 404 response carries no leaked `analysis` data, e.g. via `assertInertia` absence or a plain body-content check appropriate to each response type) so a future regression that changes the check's *code* but not its *effect* (e.g. a `403` with a body accidentally including the resource) is still caught.

**Contract**: Same test method, same 3 sub-assertions, each gaining one additional assertion on the response body/content-type rather than a bare status code.

**File**: `tests/Feature/Analyses/RetryAnalysisTest.php`

**Intent**: `test_another_users_analysis_cannot_be_retried` asserts `assertNotFound()` but never confirms the rejected request left the row untouched — unlike the two sibling `retry`-forbidden tests in the same file, which already assert `$analysis->refresh()->status` is unchanged.

**Contract**: Same test method, add `$analysis->refresh()` + assertions that `status`/`error_code` are unchanged from the `forceCreate`d seed values, matching the pattern already used two tests above it in the same file (`test_retry_is_forbidden_for_a_non_retryable_failure`).

### Success Criteria:

#### Automated Verification:

- `composer test` passes (full suite, including the new/extended tests)
- `vendor/bin/pint` passes with no diffs on changed files
- `tests/Unit/Policies/AnalysisPolicyTest.php` passes both cases (owner true, non-owner false)
- Extended `UploadClipTest::test_another_users_analysis_is_not_found_on_show_status_and_clip` passes with the added body/content assertions
- Extended `RetryAnalysisTest::test_another_users_analysis_cannot_be_retried` passes with the added untouched-row assertions

#### Manual Verification:

- None — this phase is fully covered by automated checks.

---

## Phase 2: Guardrail regression lock

### Overview

Add controller/props-layer coverage proving the guardrail (Phase 1's Risk #1) holds beyond the `GeminiClient` DTO boundary, plus a test that honestly documents current behavior if that boundary is ever bypassed downstream (the "single point of truth, no defense in depth" gap research identified). No production code changes in this phase — see "What We're NOT Doing."

### Changes Required:

#### 1. Props-layer guardrail test (legitimate paths)

**File**: `tests/Feature/Analyses/AnalyzeClipJobTest.php` or a new `tests/Feature/Analyses/AnalysisShowTest.php` — new file preferred, since this asserts controller/props output, not job/model state, which is a distinct concern from the existing job test.

**Intent**: Drive the real pipeline (`AnalyzeClip::dispatch` with `Http::fake`, matching the existing `AnalyzeClipJobTest::pendingAnalysis()`/`Http::fake` pattern) through to a `succeeded` and a `cannot_assess` outcome, then hit `analyses.show` and `analyses.status` and assert the serialized `reasoning` is present and non-empty in both — proving the invariant survives serialization, not just persistence.

**Contract**: Two test methods (one per status), each asserting via `assertInertia()` (for `show`) and JSON body (for `status`) that `reasoning` is a non-empty string.

#### 2. Bypass-state test (documents the undefended gap)

**File**: same file as above.

**Intent**: `GeminiClient` cannot produce a `succeeded` `Analysis` with empty `reasoning` — that's exactly why this state has to be constructed directly, the same way `RetryAnalysisTest.php` already seeds non-`#[Fillable]` columns via `Analysis::forceCreate(...)`. This is not asserting a guarantee; it is asserting **what the controller actually does today** when the one existing safeguard is bypassed, so a future change to this behavior — in either direction — shows up as a diff here instead of going silently unnoticed.

**Contract**: `test_show_currently_passes_through_an_empty_reasoning_if_the_invariant_is_bypassed` (name states the fact, not a guarantee) — `Analysis::forceCreate([..., 'status' => Analysis::STATUS_SUCCEEDED, 'verdict' => 'foul', 'reasoning' => ''])`, hit `analyses.show`, assert the current pass-through value. Include a comment linking to this plan and to the known frontend gap (`resources/js/pages/analyses/show.tsx:150-152`) so a reader understands why the assertion isn't "reasoning is never empty."

### Success Criteria:

#### Automated Verification:

- `composer test` passes (full suite)
- New props-layer tests pass for both `succeeded` and `cannot_assess`
- New bypass-state test passes, documenting current pass-through behavior

#### Manual Verification:

- None — this phase is fully covered by automated checks.

---

## Phase 3: Cookbook + test-plan sync

### Overview

Record this phase's decisions in `context/foundation/test-plan.md` so future contributors (and future roadmap slices) don't re-litigate them, and close out `change.md`.

### Changes Required:

#### 1. Resolve the open centralization question

**File**: `context/foundation/test-plan.md`

**Intent**: §6.4 currently ends with "Open question for §3 Phase 1: whether to centralize this pattern instead of repeating it per action." Replace it with the decision made and why, so a reader planning S-02/S-03/S-04 knows to reuse `AnalysisPolicy` + `Gate::forUser(...)->allows(...)` rather than re-copying `abort_unless`.

**Contract**: Update §6.4's "Pattern" and "Reference test" lines to point at `AnalysisPolicy`/`AnalysisPolicyTest.php`; remove the now-resolved open question.

#### 2. Per-rollout-phase notes

**File**: `context/foundation/test-plan.md`

**Intent**: §6.6 is empty, reserved for 2-3 lines per completed phase. Add this phase's lesson: the Policy was rebuilt differently from the first attempt — wired via `Gate::forUser(...)->allows(...)` + local `abort_unless(..., 404)` specifically to avoid Laravel's default `403` on `$this->authorize()`, and the frontend fallback-UI gap for Risk #1 was identified but deliberately left unfixed (locked by a test, not closed) pending JS/TS test tooling.

**Contract**: 2-3 lines appended under §6.6, dated.

#### 3. Close out change.md

**File**: `context/changes/testing-guardrail-ownership-lock/change.md`

**Intent**: Record what shipped and the two deliberate non-fixes (frontend gap, no S-02+ scaffolding) so the archive trail matches the pattern in `upload-clip-get-verdict/change.md`.

**Contract**: Update `## Notes` (or add a `## Resolution` section matching the sibling change's convention) once Phases 1-2 land; `updated:` frontmatter bumped.

### Success Criteria:

#### Automated Verification:

- None — this phase is documentation only.

#### Manual Verification:

- `test-plan.md` §6.4 reads as a resolved decision, not an open question
- `test-plan.md` §6.6 has this phase's 2-3 line entry
- `change.md` reflects the final state

---

## Testing Strategy

### Unit Tests:

- `AnalysisPolicy::view()` — owner true / non-owner false, no DB.

### Integration Tests:

- Ownership: cross-user 404 on all 4 actions (existing, extended with shape/DB-state assertions).
- Guardrail: real pipeline → non-empty `reasoning` in props for `succeeded`/`cannot_assess`; bypass-state test documenting current behavior when the invariant is forced.

### Manual Testing Steps:

None required — every success criterion in this plan is automated.

## References

- Related research: `context/changes/testing-guardrail-ownership-lock/research.md`
- Rollout strategy: `context/foundation/test-plan.md` §2 (Risk #1, #2), §3 Phase 1, §6.4
- Prior decision reversed here: `context/changes/upload-clip-get-verdict/plan.md:92-96`, `context/changes/upload-clip-get-verdict/reviews/impl-review.md:95-103` (finding F5)
- Pattern reference (forceCreate for non-Fillable columns): `tests/Feature/Analyses/RetryAnalysisTest.php:25-37`
- Pattern reference (real pipeline via Http::fake): `tests/Feature/Analyses/AnalyzeClipJobTest.php:38-78`

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Ownership centralization

#### Automated

- [x] 1.1 `composer test` passes (full suite, including the new/extended tests) — 40528e2
- [x] 1.2 `vendor/bin/pint` passes with no diffs on changed files — 40528e2
- [x] 1.3 `tests/Unit/Policies/AnalysisPolicyTest.php` passes both cases (owner true, non-owner false) — 40528e2
- [x] 1.4 Extended `UploadClipTest::test_another_users_analysis_is_not_found_on_show_status_and_clip` passes with the added body/content assertions — 40528e2
- [x] 1.5 Extended `RetryAnalysisTest::test_another_users_analysis_cannot_be_retried` passes with the added untouched-row assertions — 40528e2

### Phase 2: Guardrail regression lock

#### Automated

- [x] 2.1 `composer test` passes (full suite) — 6c8bc5f
- [x] 2.2 New props-layer tests pass for both `succeeded` and `cannot_assess` — 6c8bc5f
- [x] 2.3 New bypass-state test passes, documenting current pass-through behavior — 6c8bc5f

### Phase 3: Cookbook + test-plan sync

#### Manual

- [x] 3.1 `test-plan.md` §6.4 reads as a resolved decision, not an open question — dbed246
- [x] 3.2 `test-plan.md` §6.6 has this phase's 2-3 line entry — dbed246
- [x] 3.3 `change.md` reflects the final state — dbed246
