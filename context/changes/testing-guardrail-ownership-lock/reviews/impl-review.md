<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Guardrail & Ownership Regression Lock

- **Plan**: context/changes/testing-guardrail-ownership-lock/plan.md
- **Scope**: Full plan
- **Reviewed phases**: 1, 2, 3
- **Date**: 2026-09-29
- **Verdict**: APPROVED
- **Findings**: 0 critical, 1 warning, 1 observation

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | PASS |
| Scope Discipline | PASS |
| Safety & Quality | WARNING |
| Architecture | PASS |
| Pattern Consistency | PASS |
| Success Criteria | PASS |

## Findings

### F1 — `RetryAnalysisTest` missing the `Cache::flush()` teardown its two siblings got

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality (reliability / test isolation)
- **Location**: `tests/Feature/Analyses/RetryAnalysisTest.php` (whole class — no `tearDown()` present)
- **Detail**: Phase 1 fixed a real pre-existing flaky test in `UploadClipTest.php` and Phase 2 applied the same fix to the new `AnalysisShowTest.php`: both dispatch `AnalyzeClip` (a route/job that hits the cache-backed `analyses-upload` rate limiter and, for the latter, `GeminiRateLimiter`'s global `gemini:daily` key), and both got a `Cache::flush()` teardown to stop `array`-driver cache state leaking across tests. `RetryAnalysisTest.php`'s `retry()` action dispatches `AnalyzeClip` through the exact same `throttle:analyses-upload` middleware (`routes/web.php:20`, identical to `analyses.store`) but received no such teardown, despite being touched in the same commit (40528e2) and despite `test-plan.md` §6.6 explicitly generalizing the rule to "any new Feature test that dispatches `AnalyzeClip`."
  Verified empirically (Agent 2): `RefreshDatabase` + in-memory SQLite resets `User` autoincrement IDs to `1` per test, so 3 of this file's 4 tests record an `analyses-upload` hit under user id `1`. It's harmless today only because `RetryAnalysisTest` happens to run immediately before `UploadClipTest` in PHPUnit's default declaration order, and `UploadClipTest`'s own per-test `tearDown()` flushes cache before its throttle-boundary test runs — an accidental, undocumented dependency on a sibling class's cleanup order, not an actual fix. Under a randomized run order (the same scenario that originally surfaced this bug class via Infection's forced `executionOrder="defects,random"`), or if this file grows a 5th test hitting the same user id, residual hits could push `UploadClipTest::test_uploads_are_throttled_per_user` over its cap before the expected request — the identical failure mode already fixed twice elsewhere in this diff.
- **Fix**: Add the same `Cache::flush()` teardown to `RetryAnalysisTest.php` (`use Illuminate\Support\Facades\Cache;` + `tearDown()` calling `Cache::flush(); parent::tearDown();`), matching `UploadClipTest.php`/`AnalysisShowTest.php` exactly.
- **Decision**: FIXED — `tearDown()` added, `composer test` (71/71) and `vendor/bin/pint` reverified green.

### F2 — Weak proxy assertion for the `clip()` 404 leak check

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Pattern Consistency
- **Location**: `tests/Feature/Analyses/UploadClipTest.php:109` (`test_another_users_analysis_is_not_found_on_show_status_and_clip`)
- **Detail**: `assertNotSame('video/mp4', $clipResponse->headers->get('Content-Type'))` is a fairly weak proxy for "the file wasn't leaked" — a 404 error page's `Content-Type` happening to equal `video/mp4` was never a plausible failure mode. It's paired with the real assertion (`assertNotFound()`), so this isn't a defect, just a soft additional check.
- **Fix**: Optional — no action needed; not worth blocking on.
- **Decision**: SKIPPED

## Verification notes (not findings)

- **Plan Adherence**: all 8 planned changes across Phases 1-3 verified MATCH by direct file read — `AnalysisPolicy.php`, `AnalysisController.php`'s 4-site `Gate::forUser(...)->allows(...)` swap, `AnalysisPolicyTest.php`, both extended cross-user tests, the new `AnalysisShowTest.php` (both legitimate-path tests + the bypass-state test), and both `test-plan.md` §6.4/§6.6 edits + `change.md`. No drift, no missing items, no undocumented scope creep.
- **404-vs-403 preservation** (the plan's central correctness claim): verified by reading Laravel's `Gate.php` source directly. `allows()` → `check()` → `inspect()`, which wraps `raw()` in try/catch and converts any thrown `AuthorizationException` into a denied `Response` rather than propagating — `allows()` can never throw, always returns `bool`. `$this->authorize()` is the one that throws (→ 403 via the default handler). Also traced the null-user edge case: `AnalysisPolicy::view(User $user, ...)`'s non-nullable parameter means `Gate::forUser(null)` short-circuits to a safe deny, not a `TypeError` — moot anyway since all 4 routes sit inside `auth`+`verified` middleware.
- **Bypass-state test specificity**: `test_show_currently_passes_through_an_empty_reasoning_if_the_invariant_is_bypassed` asserts both `status === STATUS_SUCCEEDED` and the literal `reasoning === ''` (equality, not a closure/type predicate) — specific enough to catch a regression in either direction (a fix that adds fallback text, or a change that nulls/strips the key). Not a vacuous or mirror assertion.
- **Success criteria reverified live**: `composer test` → 71 passed / 13 skipped, 0 failures (298 assertions). `vendor/bin/pint --test` → passed. Phase 3's manual items (3.1-3.3) were confirmed by the user before this review.

## Files reviewed

`app/Policies/AnalysisPolicy.php`, `app/Http/Controllers/AnalysisController.php`, `tests/Unit/Policies/AnalysisPolicyTest.php`, `tests/Feature/Analyses/AnalysisShowTest.php`, `tests/Feature/Analyses/UploadClipTest.php`, `tests/Feature/Analyses/RetryAnalysisTest.php`, `context/foundation/test-plan.md` (§6.4, §6.6), `context/changes/testing-guardrail-ownership-lock/change.md`. Cross-referenced against `tests/Feature/Analyses/AnalyzeClipJobTest.php`, `tests/Unit/Services/Gemini/GeminiClientTest.php`, `routes/web.php`, `app/Providers/AppServiceProvider.php`, `vendor/laravel/framework/src/Illuminate/Auth/Access/Gate.php`.
