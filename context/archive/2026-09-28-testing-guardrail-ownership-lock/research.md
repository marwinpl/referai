---
date: 2026-09-28T14:48:00+02:00
researcher: Claude (Sonnet 5)
git_commit: 20e0f6141fb18e02022d7aa4bc082c58ce91f0ba
branch: lesson-scope-closeout
repository: 10xdevs
topic: "Rollout Phase 1 (test-plan.md): guardrail (verdict without reasoning) and ownership-check centralization"
tags: [research, codebase, analyses, gemini, ownership, guardrail, testing]
status: complete
last_updated: 2026-09-28
last_updated_by: Claude (Sonnet 5)
---

# Research: Guardrail & ownership regression lock (test-plan.md §3 Phase 1)

**Date**: 2026-09-28T14:48:00+02:00
**Researcher**: Claude (Sonnet 5)
**Git Commit**: 20e0f6141fb18e02022d7aa4bc082c58ce91f0ba
**Branch**: lesson-scope-closeout
**Repository**: 10xdevs

## Research Question

Ground `context/foundation/test-plan.md` §3 Phase 1 ("Guardrail & ownership regression lock") before planning tests for its two risks:

- **Risk #1**: verdykt renderuje się graczowi bez tekstu uzasadnienia (PRD guardrail: "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo 'faul'/'nie faul' bez wyjaśnienia").
- **Risk #2**: nowy endpoint (przyszłe S-02/S-03/S-04) nie powtarza ręcznego ownership-checku i przecieka zasób innego gracza, bo wzorzec nie jest scentralizowany w policy.

For each risk: verify or correct the response guidance in `test-plan.md` §2, locate the real failure path, quote existing test coverage, and flag anything the test-plan got wrong.

## Summary

**Risk #1 (guardrail)**: holds today, but as a single point of truth with no defense in depth. `GeminiClient::buildResult()` (`app/Services/Gemini/GeminiClient.php:322-344`) structurally forbids constructing a `foul`/`no_foul` `GeminiVerdictResult` with empty `reasoning` — it throws `GeminiInvalidResponseException` instead, which the job routes to `failed`, never `succeeded`. `AnalyzeClip::applyResult()` (`app/Jobs/AnalyzeClip.php:76-88`) then blindly trusts that DTO with no independent check. Nothing downstream re-verifies the invariant: the `analyses` table's `reasoning`/`verdict` columns are nullable at the schema level (`database/migrations/2026_09_23_120000_create_analyses_table.php:22-23`), `AnalysisController::serialize()` (`app/Http/Controllers/AnalysisController.php:151-163`) pipes the DB column straight to the frontend with no validation, and `resources/js/pages/analyses/show.tsx:143-159` renders the verdict label unconditionally while wrapping the reasoning paragraph in a bare truthy check (`{analysis.reasoning && (...)}`) with **no fallback UI** — a missing reasoning silently disappears next to a rendered "Faul"/"Brak faulu" label. Existing automated tests cover only the `GeminiClient` DTO boundary and the `Analysis`-model/DB layer for the happy path; zero test touches the controller's serialized props or the React rendering logic, and there is no JS/TS test runner configured at all in this repo.

**Risk #2 (ownership)**: the test-plan's premise needs a correction. `app/Policies/AnalysisPolicy.php` **does not exist** — it was created in the original `upload-clip-get-verdict` plan, never wired to anything, then **deliberately deleted as dead code** during that change's impl-review (finding F5, `context/changes/upload-clip-get-verdict/reviews/impl-review.md:95-103`, landed per `context/changes/upload-clip-get-verdict/change.md:18`). The only ownership check anywhere in the application is the literal `abort_unless($analysis->user_id === $request->user()->id, 404);`, copy-pasted identically four times in `app/Http/Controllers/AnalysisController.php` (lines 90, 103, 115, 129 — `show`, `status`, `clip`, `retry`). No policy, no `Gate::`, no `@can`/`can:` middleware, no `AuthServiceProvider`, no base-controller helper, no trait, and no scoped route-model-binding exists anywhere in `app/` today (confirmed by repo-wide grep). Test coverage for this ownership check exists and is real (`UploadClipTest.php:55-80` covers `show`/`status`/`clip`; `RetryAnalysisTest.php:99-117` covers `retry`; both assert `404` only, no body/shape/DB-state assertion), but it is duplicated boilerplate per test file rather than shared. Roadmap S-02 (history list), S-03/S-04 (match folders, both `proposed`) will each need their own ownership-scoped access and have no existing pattern to copy other than re-pasting the same `abort_unless` line a third/fourth time.

## Detailed Findings

### Risk #1 — Guardrail: verdict without reasoning

**Where the guarantee actually lives.** `GeminiClient::buildResult()`:
- `app/Services/Gemini/GeminiClient.php:322` — `$reasoning = is_string($decoded['reasoning'] ?? null) ? trim($decoded['reasoning']) : '';`
- `app/Services/Gemini/GeminiClient.php:324-328` — for any status other than `cannot_assess`, an empty `$reasoning` throws `GeminiInvalidResponseException`, quoted in-code as the guardrail: "never return a foul/no_foul verdict without reasoning — that response becomes an exception, never a verdict."
- `app/Services/Gemini/GeminiClient.php:338-344` — for `cannot_assess`, a fallback string (`'Model nie podał uzasadnienia.'`) is substituted if `$reasoning` is empty, so `cannot_assess` rows also always get non-empty `reasoning`.
- `app/Services/Gemini/GeminiVerdictResult.php:36-43` — the DTO's `public string $reasoning` property carries no validation of its own; the guarantee is entirely external to the DTO's type system, living only in `buildResult()`.
- The Gemini structured-output schema also declares `'reasoning' => ['type' => 'STRING', 'minLength' => '20']` and lists it in `'required'` (`app/Services/Gemini/GeminiClient.php:406-409,424`) — a request-side nudge to the model, not a guarantee independent of the `buildResult()` check.

**How the job consumes it.** `app/Jobs/AnalyzeClip.php::applyResult()` (lines 76-88) unconditionally sets `$analysis->reasoning = $result->reasoning` and sets `status = succeeded` (or `cannot_assess`) whenever this method runs. `applyResult()` is reached only from inside the `try` block around `$client->analyze(...)` (lines 60-66); `GeminiInvalidResponseException` is caught separately (lines 70-72) and routed to `recordFailure()`, never reaching `applyResult()`. **No code path was found where `status` becomes `succeeded` with null/empty `reasoning`** — this holds *given* the `GeminiClient` invariant above, because the job does not independently re-check `$result->reasoning` before trusting it.

**Where the single point of truth stops protecting.**
- DB schema: `database/migrations/2026_09_23_120000_create_analyses_table.php:22-23,26` — `verdict`, `reasoning`, `cannot_assess_reason` are all `->nullable()`. No CHECK constraint ties `reasoning` non-null to `status = succeeded`.
- Model: `app/Models/Analysis.php` casts (lines 33-40) cover only `confidence`, `started_at`, `finished_at` — no cast, accessor, mutator, or observer touches `reasoning`/`verdict` at all.
- Controller: `app/Http/Controllers/AnalysisController.php::serialize()` (lines 151-163), shared verbatim by `show()` (Inertia props, lines 88-95) and `status()` (polling JSON, lines 101-106), pipes `$analysis->reasoning` straight through with no validation and no branch on `$analysis->status`.
- Frontend: `resources/js/pages/analyses/show.tsx` types `reasoning: string | null` (line 25) and, for `status === 'succeeded'` (lines 143-159), renders the verdict label ("Faul"/"Brak faulu", lines 145-149) **unconditionally**, then wraps the reasoning paragraph in a bare truthy check (`{analysis.reasoning && (...)}`, lines 150-152) with **no fallback UI** if it's falsy — contrast with the `cannot_assess` branch (lines 161-171), which does have a fallback (`analysis.cannot_assess_reason ?? 'Nie udało się ocenić tego klipu.'`).

**Test coverage today** — only at the `GeminiClient` DTO boundary and the `Analysis`/DB layer, never at the controller-serialization or React-rendering layer:
- `tests/Unit/Services/Gemini/GeminiClientTest.php:112-133` (`test_response_missing_reasoning_throws_invalid_response_exception`) and two `cannot_assess` tests (lines 86, 105) asserting `$result->reasoning !== ''` — DTO-level only.
- `tests/Feature/Analyses/AnalyzeClipJobTest.php:38-78` (`test_job_records_a_succeeded_verdict_from_gemini`) asserts `$analysis->reasoning` equals the expected string for a real success case — model/DB level, happy path only, no adversarial case attempted.
- `tests/Feature/Analyses/AnalyzeClipJobTest.php:80-100` (`test_job_records_cannot_assess_when_gemini_cannot_assess`) asserts `cannot_assess_reason` is non-null but does not assert `reasoning` is non-empty for this case at the model layer.
- `tests/Feature/Analyses/UploadClipTest.php:55-80` is the only feature test calling `analyses.show`/`analyses.status`; it asserts only `assertNotFound()` for a stranger and never inspects response content for an owner.
- No test in the repository calls `assertInertia(...)` on any `analyses.*` route, and no test of any kind exists for `resources/js/pages/analyses/show.tsx` — confirmed no JS/TS test runner is configured (no `vitest`/`jest`/`playwright` config file, no `*.test.tsx`/`*.spec.tsx` file anywhere under `resources/js` or `tests/`, no `test` script in `package.json`).

### Risk #2 — Ownership-check centralization

**Every action's exact check**, `app/Http/Controllers/AnalysisController.php`:
- `create()` (lines 25-28): no `Analysis` touched, no check needed.
- `store()` (lines 34-83): no existing-resource check; ownership is established at write time (`'user_id' => $request->user()->id`, line 66) and the dedup lookup is scoped by `->where('user_id', $request->user()->id)` (line 40).
- `show()` (line 90), `status()` (line 103), `clip()` (line 115), `retry()` (line 129): each begins with the byte-for-byte identical `abort_unless($analysis->user_id === $request->user()->id, 404);`. `retry()` additionally has `abort_unless($analysis->isRetryable(), 403, ...)` immediately after (line 130).

**Route-model-binding is unscoped.** `routes/web.php:17-20` (`analyses.show`, `.status`, `.clip`) and line 20 (`.retry`) all bind `{analysis}` by plain primary key inside `Route::middleware(['auth','verified'])->group(...)` (lines 12-21) — the middleware only proves *a* user is authenticated, not that they own the bound `Analysis`. The manual `abort_unless` in each action is the only thing preventing cross-user access.

**`AnalysisPolicy` does not exist — correction to the test-plan's premise.** `app/Policies/` is not present in the tree at all (`find app -iname "*Policy*"` returns nothing). It existed transiently: the original `upload-clip-get-verdict` plan (`context/changes/upload-clip-get-verdict/plan.md:92-96`) specified creating it with a `view()` method, explicitly deciding the controller would use `abort_unless()` directly rather than `$this->authorize()`, keeping the policy only "as documentation / for possible future `@can` use." That change's impl-review then flagged it as dead code with two sources of truth for ownership (finding F5, `context/changes/upload-clip-get-verdict/reviews/impl-review.md:95-103`) and the fix — deleting `app/Policies/AnalysisPolicy.php` — landed, confirmed by `context/changes/upload-clip-get-verdict/change.md:18` ("Naprawione: ... F5 (usunięty martwy `AnalysisPolicy`) ... wszystkie z testami regresyjnymi"). Repo-wide grep for `AnalysisPolicy`, `->authorize(`, `Gate::`, `@can`, `can:` across `app/` and `routes/` returns zero hits other than the unrelated `StoreAnalysisRequest::authorize()` FormRequest hook (`app/Http/Requests/StoreAnalysisRequest.php:12`, which is Laravel's own always-true request-authorization stub, not a policy call). No `AuthServiceProvider` exists; `app/Providers/` contains only `AppServiceProvider.php` and `FortifyServiceProvider.php`, neither referencing a policy or gate.

**No reusable ownership pattern exists anywhere else in this codebase.** Searched `app/Http/Middleware/` (only `AddRequestIdToLogs.php`, `HandleInertiaRequests.php`, `HandleAppearance.php` — no authorization middleware), `app/Concerns/` (only two validation-rule traits, unrelated), and the two other controllers (`Settings/ProfileController.php`, `Settings/SecurityController.php` — both act exclusively on `$request->user()` itself, never on a route-bound foreign resource, so they set no ownership-check precedent either way). No `scopeBindingsFrom`, no custom middleware, no shared base-controller helper.

**Existing test coverage is real but duplicated, not shared.** `tests/Feature/Analyses/UploadClipTest.php:55-80` (`test_another_users_analysis_is_not_found_on_show_status_and_clip`) exercises `show`/`status`/`clip` with a fresh two-user (`owner`/`stranger`) setup and asserts `assertNotFound()` for each; `tests/Feature/Analyses/RetryAnalysisTest.php:99-117` (`test_another_users_analysis_cannot_be_retried`) repeats the same two-user/`forceCreate` setup independently for `retry`, again asserting only `assertNotFound()`. Neither test asserts response body/shape or that the row is left untouched by a rejected retry. This is the only place a `MatchFolder`-style helper for §6.4 of `test-plan.md` would consolidate.

**Roadmap implies the risk will recur, not shrink.** `context/foundation/roadmap.md` lists S-02 (`browse-verdict-history`, lines 108-116, status `proposed`) as a flat list of "swoich past clips and verdicts" — a new read query needing the same `user_id`-scoping discipline as today's `store()` dedup query, not a single-resource `abort_unless`. S-03 (`group-clips-by-match`, lines 120-129, status `proposed`) and S-04 (`manage-match-folders`, lines 132-141, `Prerequisites: S-03`) imply a new `MatchFolder`-shaped resource with its own by-ID fetch/rename/delete actions — exactly the single-resource-by-ID shape that today's `abort_unless` pattern covers, with no existing centralized alternative to copy. All three are `status: proposed` (not yet planned) as of this research.

## Code References

- `app/Services/Gemini/GeminiClient.php:322-344` — where the "never a bare verdict" guardrail is actually enforced (`buildResult()`)
- `app/Services/Gemini/GeminiClient.php:406-409,424` — Gemini structured-output schema `minLength`/`required` nudge on `reasoning`
- `app/Services/Gemini/GeminiVerdictResult.php:36-43` — DTO carries no independent validation
- `app/Services/Gemini/GeminiInvalidResponseException.php:1-13` — doc-comment states the guardrail intent
- `app/Jobs/AnalyzeClip.php:60-72` — try/catch routing `GeminiInvalidResponseException` to `recordFailure()`, never `applyResult()`
- `app/Jobs/AnalyzeClip.php:76-88` — `applyResult()`, unconditional trust of the DTO's `reasoning`
- `database/migrations/2026_09_23_120000_create_analyses_table.php:22-23,26` — `verdict`/`reasoning`/`cannot_assess_reason` all nullable at schema level
- `app/Models/Analysis.php:33-40` — casts; no cast/accessor/mutator on `reasoning`/`verdict`
- `app/Http/Controllers/AnalysisController.php:88-95,101-106,151-163` — `show()`/`status()` share `serialize()` with no validation
- `resources/js/pages/analyses/show.tsx:25,143-159` — succeeded-branch render; verdict label unconditional, reasoning paragraph has no fallback
- `app/Http/Controllers/AnalysisController.php:90,103,115,129` — the four identical `abort_unless` ownership checks
- `routes/web.php:12-21` — `analyses.*` route group, unscoped `{analysis}` binding
- `app/Http/Requests/StoreAnalysisRequest.php:12` — unrelated FormRequest `authorize()` stub (only `->authorize(`/`Gate::`/`@can` hit in the repo)
- `tests/Feature/Analyses/UploadClipTest.php:55-80` — cross-user 404 coverage for `show`/`status`/`clip`
- `tests/Feature/Analyses/RetryAnalysisTest.php:99-117` — cross-user 404 coverage for `retry`
- `tests/Unit/Services/Gemini/GeminiClientTest.php:86,105,112-133` — reasoning-guarantee tests at the DTO boundary

## Architecture Insights

- The guardrail (Risk #1) and the ownership check (Risk #2) share the same structural shape: a correct invariant enforced at exactly one point in the pipeline (`GeminiClient::buildResult()` for reasoning; the controller's manual `abort_unless` for ownership), with nothing downstream re-verifying it and no schema/framework-level backstop. Both are "true today, fragile tomorrow" — a new code path (a different job, an admin tool, a new controller copy-pasted without the check) could silently break either one without any existing test catching it.
- This repo has exactly one authorization primitive in active use anywhere: a manually repeated `abort_unless(...)` literal. There is no precedent — good or bad — for centralizing it via Policy/Gate, since the one attempt (`AnalysisPolicy`) was built, never wired, and deliberately removed.
- Test coverage in this codebase consistently stops at the PHP/backend boundary. Every existing test for both risks operates at the DTO, model, or HTTP-status-code level; nothing exercises Inertia prop shape or React rendering, and no JS/TS test tooling exists to do so even if a test were written.

## Historical Context (from prior changes)

- `context/changes/upload-clip-get-verdict/plan.md:92-96` — original design decision to build `AnalysisPolicy` but have the controller call `abort_unless` directly instead of `$this->authorize()`, keeping the policy as documentation only. This is the origin of the pattern Risk #2 describes.
- `context/changes/upload-clip-get-verdict/reviews/impl-review.md:95-103` — finding F5 identified `AnalysisPolicy` as dead code / two sources of truth for ownership, and the review's own framing already named the exact concern in `test-plan.md` Risk #2, one change cycle earlier.
- `context/changes/upload-clip-get-verdict/change.md:18` — confirms F5's fix landed: `AnalysisPolicy` was deleted, "ownership check zostaje wyłącznie jako `abort_unless(...)` w kontrolerze," with regression tests. **This is the correction to `test-plan.md`'s wording** ("wzorzec nie jest scentralizowany w policy") — the policy isn't merely uncentralized, it no longer exists; the risk statement's conclusion is still accurate, but its assumption that a policy class currently sits unused needs to be dropped before planning.

## Related Research

- None found under `context/changes/**/research.md` or `context/archive/**/research.md` for this topic — this is the first research artifact for the `testing-guardrail-ownership-lock` change.

## Open Questions

- For Risk #1: should the regression test assert at the controller/Inertia-props layer (cheapest — matches existing Feature-test conventions in this repo) or does the smoke-test planned for test-plan.md §3 Phase 2 make a props-level assertion redundant later? Recommend Phase 1 covers the props layer regardless, since Phase 2 is not yet scheduled and the props layer is cheap.
- For Risk #2: `test-plan.md` §6.4 already flags an open question — whether to centralize the ownership pattern (e.g., resurrect a wired Policy, or a shared controller/trait helper) or simply add a regression test locking the current four-copy `abort_unless` shape. This research found no existing precedent either way; the decision belongs to `/10x-plan`, not to this research document.
- Whether `resources/js/pages/analyses/show.tsx`'s missing-reasoning fallback gap (no UI for `succeeded` + falsy `reasoning`, unlike the `cannot_assess` branch) should be fixed as part of this rollout phase (code change) or only locked by a test documenting the current gap — also a planning decision, not resolved here.
