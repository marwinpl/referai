<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Upload→Verdict Flow Smoke Test

- **Plan**: context/changes/upload-verdict-flow-smoke-test/plan.md
- **Scope**: Full plan
- **Reviewed phases**: 1, 2, 3, 4
- **Date**: 2026-10-01
- **Verdict**: NEEDS ATTENTION
- **Findings**: 0 critical, 2 warnings, 3 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | PASS |
| Scope Discipline | WARNING |
| Safety & Quality | WARNING |
| Architecture | PASS |
| Pattern Consistency | PASS |
| Success Criteria | PASS |

## Findings

### F1 — `bin/dusk.sh` unconditionally overwrites `.env.backup` on every run

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality
- **Location**: bin/dusk.sh:6
- **Detail**: `cp .env .env.backup` (line 6) runs unconditionally, then `cp .env.dusk.local .env` (line 7) swaps in the Dusk config. Both the restore paths — Dusk's own `teardownDuskEnvironment()` and this script's `cleanup()` trap (lines 9-16) — only restore `.env` from `.env.backup` if that file still exists, i.e. only if a prior run's teardown already ran. If a run is ever killed in a way neither restore path can catch (`kill -9`, OOM, a CI hard-timeout), `.env` is left holding the Dusk config and `.env.backup` holds the real one — both gitignored, no git recovery. A second run in that state would then overwrite the *real* `.env.backup` with a copy of the already-swapped `.env`, permanently losing the real config.

  A sub-agent reviewing this flagged it as "confirmed live on disk right now," citing an `.env`/`.env.backup` pair matching this exact bad state. I verified directly afterward: the repo's actual current state is clean — `.env` is the real 1518-byte config, and no `.env.backup` exists. That observation was very likely a race with my own `composer dusk` verification run (which transiently performs exactly this swap for ~13s) executing in parallel with the sub-agent's file reads, not a persistent bug artifact. The underlying design gap in the script is real and worth fixing regardless; the "currently broken" claim is not — correcting that here so it isn't repeated as fact.
- **Fix**: Guard the backup step with an identity check — skip (or loudly abort) instead of backing up when `.env` already matches `.env.dusk.local` (i.e., a prior run never restored), mirroring the identity check Dusk's own `setupDuskEnvironment()` already uses for the same reason.
- **Decision**: FIXED — added an identity-check guard (bin/dusk.sh) that aborts loudly if `.env.backup` already exists or `.env` already matches `.env.dusk.local`; verified `composer dusk` still passes (2/2) and cleans up correctly.

### F2 — Fake Gemini route is registered in every environment, including production

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality
- **Location**: routes/web.php:29, routes/dusk.php:32
- **Detail**: `routes/web.php` does `require __DIR__.'/dusk.php';` unconditionally, and `bootstrap/app.php` loads `routes/web.php` for every environment — so `POST _dusk-testing/gemini/v1beta/models/{model}:generateContent` exists in production's route table too. The only protection is the request-time `abort_unless(config('services.gemini.fake_endpoint'), 404)`, backed by `env('GEMINI_FAKE_ENDPOINT', false)` — correctly off by default, and the route's own comment explains why a boot-time conditional `require` can't work (it needs to react to `config([...])` set at runtime inside `FakeGeminiEndpointTest`). That reasoning justifies the request-time gate but doesn't require registering the route in production's route list at all. No auth middleware, CSRF exempted (justified, server-to-server) — if `GEMINI_FAKE_ENDPOINT` were ever flipped true in production by misconfiguration, this is an unauthenticated POST endpoint. Low likelihood, cheap to close off as defense in depth.
- **Fix**: Wrap the `require` in `routes/web.php` with `if (app()->environment('local', 'testing')) { require __DIR__.'/dusk.php'; }`, keeping the existing request-time `abort_unless` as the per-request toggle within those environments.
- **Decision**: FIXED — scoped the require in routes/web.php to `app()->environment('local', 'testing')` (matches PHPUnit's `APP_ENV=testing` and Dusk's `APP_ENV=local`); verified `composer test` (73/73) and `composer dusk` (2/2) both still pass.

### F3 — Scope extras beyond the plan's literal file list (benign)

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Scope Discipline
- **Location**: tests/Feature/Gemini/FakeGeminiEndpointTest.php; context/changes/upload-verdict-flow-smoke-test/{plan-brief.md,research.md}
- **Detail**: Two file groups exist that aren't named in the plan's "Changes Required" lists: `tests/Feature/Gemini/FakeGeminiEndpointTest.php` (a tight, well-scoped Feature test pinning the fake endpoint's on/off behavior — directly supports Phase 2's own success criterion "A new, small Feature test hitting the fake route directly," so it's in-spirit, just not named by file path in the plan text) and `plan-brief.md`/`research.md` (standard `/10x-new`→`/10x-research` workflow artifacts that precede `plan.md` in the same change folder, not product code). Neither represents undisclosed scope creep.
- **Fix**: None needed — noted for awareness only.
- **Decision**: SKIPPED

### F4 — No documented DB-reset convention for future Dusk tests

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Pattern Consistency
- **Location**: tests/Browser/UploadVerdictFlowTest.php
- **Detail**: Unlike every `tests/Feature/*` test (which use `RefreshDatabase`), this Dusk test uses no per-test DB reset trait — correct, since `RefreshDatabase`'s transaction wrapping can't cross the separate `serve`/`queue:work` processes a Dusk run spins up; `bin/dusk.sh`'s one-time `migrate:fresh --force` is the real reset point. Harmless today (one test method, scoped by `user_id`), but this convention isn't written down anywhere, so a future second Dusk test could assume per-test isolation that doesn't exist.
- **Fix**: Add a one-line note to `test-plan.md` §6.3 (or a comment in `DuskTestCase.php`) stating Dusk tests scope assertions by created-record ownership rather than relying on DB isolation between tests within a suite run.
- **Decision**: FIXED — added a "DB isolation between tests" bullet to test-plan.md §6.3.

### F5 — Fixed `sleep 1` instead of a server-readiness poll

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality
- **Location**: bin/dusk.sh:26
- **Detail**: The script waits a fixed 1 second between backgrounding `php artisan serve`/`queue:work` and invoking `php artisan dusk`, rather than polling for the server to actually accept connections. Could flake under load (slow CI/dev machine). Low severity — local dev tooling, and `php artisan serve`'s SIGTERM handling (verified against the vendor source) means the rest of the script's process lifecycle is otherwise sound.
- **Fix**: Optional — replace with a short readiness loop (curl `127.0.0.1:8000` until it responds or a few-second timeout elapses). Low priority.
- **Decision**: SKIPPED

## Additional notes (not findings)

- **Plan Adherence**: all 11 planned changes across 4 phases verified MATCH against actual file content. One minor, deliberate, functionally-equivalent deviation in Phase 2 item 3: the fake route is registered unconditionally at boot and gated at request time (`abort_unless`) rather than registered conditionally at boot as the plan's contract literally said — the code's own comment explains this is necessary because route registration happens before a test's `setUp()` can override config at runtime. Net behavior (404 when disabled) matches the plan's intent and is pinned by a test.
- **Scope guardrails**: all five "What We're NOT Doing" items (no CI wiring, no poll-race fix, no retry coverage, no real Gemini calls, no scenario matrix) verified respected.
- **Success criteria**: all automated gates re-run and green — `composer show laravel/dusk` resolves v8.7.0; `tests/Browser/ExampleTest.php`/`tests/DuskTestCase.php`/`.env.dusk.local.example` exist; `composer dusk` passes (2/2 tests, including `UploadVerdictFlowTest`); `composer test` passes (73 passed, 13 skipped, 0 failed, including `FakeGeminiEndpointTest`). All manual verification items were confirmed by the user before being checked off in Progress (3.2, 4.1-4.3).
