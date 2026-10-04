# Upload→Verdict Flow Smoke Test Implementation Plan

## Overview

Add the first automated browser test of the upload→polling→verdict→video flow (`context/foundation/test-plan.md` §3 Phase 2, Risk #3), using Laravel Dusk. The test drives a real Chrome browser through a real upload, watches the frontend's 2-second polling loop reach a terminal state via a real (but stubbed-Gemini) async queue job, and asserts the verdict renders and the video element points at the correct clip.

## Current State Analysis

- No e2e tooling exists in this repo today. Neither Laravel Dusk nor Playwright is installed; CI (`​.github/workflows/ci.yml`) runs lint + PHPUnit + a frontend asset build, nothing browser-driven.
- `resources/js/pages/analyses/show.tsx` polls `GET /analyses/{id}/status` every 2000ms, stopping on exactly `succeeded`/`failed`/`cannot_assess` (or a 120000ms client timeout) — this is the exact mechanism the smoke test must drive through a real browser, not just assert against via a Feature test.
- At runtime (not test), `QUEUE_CONNECTION=database` and a worker is always running — `composer dev` auto-starts `queue:listen`, production runs a self-restarting `queue:work` in the same container. Only PHPUnit forces `QUEUE_CONNECTION=sync`. A Dusk test therefore needs its own worker process running against a real (not `:memory:`) database, since the worker is a separate OS process from the web server.
- `GeminiClient::API_BASE` (`app/Services/Gemini/GeminiClient.php:24`) is a hardcoded private constant — there is no existing seam to redirect it at a fake endpoint the way `Http::fake()` does inside PHPUnit's in-process kernel.
- No `data-testid` (or similar) selector exists anywhere in `show.tsx`/`create.tsx`.

### Key Discoveries:

- `resources/js/pages/analyses/show.tsx:9-10,32-40,71-106` — polling interval/timeout constants, terminal-status allow-list, the effect driving them.
- `resources/js/pages/analyses/show.tsx:120-126` — the `<video src={clip(analysis.id).url}>` element the test must assert points at the right clip.
- `resources/js/pages/analyses/create.tsx:59-99` — upload form: `#clip` file input (real `id`, stable), submit button (Polish text only today).
- `app/Services/Gemini/GeminiClient.php:24,369-375,97-121` — `API_BASE` constant and the one call site (`generate()`) the smoke test's small test clip will hit (the resumable Files API path, `INLINE_MAX_BYTES = 20MB`, is irrelevant for a tiny fixture clip).
- `config/services.php:31-36` — existing `services.gemini` config block to extend.
- `.env:2`, `.env.example:2` — `APP_ENV=local`, which fixes the Dusk env-file convention to `.env.dusk.local` (Dusk swaps `.env` for `.env.dusk.<APP_ENV>` for the duration of a `php artisan dusk` run).
- `config/database.php:38` — default SQLite path is `database_path('database.sqlite')`; the Dusk DB must be a *different* file so it doesn't collide with a developer's real local dev database, and must be file-based (not `:memory:`) so the web server and queue worker processes — two separate OS processes — see the same data.
- `composer.json:50-56` — existing `dev`/`setup`/`test` script conventions to follow for a new `dusk` script.
- `tests/Feature/Analyses/UploadClipTest.php`'s `fakeVideoFile()` helper — the hex MP4 signature pattern to reuse for a real on-disk fixture file (Dusk drives a real Chrome file input, so it needs an actual file path, not an in-memory `UploadedFile::fake()`).

## Desired End State

- `composer dusk` boots ChromeDriver, a local app server, and a queue worker against a dedicated file-based SQLite database, runs the Browser test suite, and tears everything down afterward — runnable by any developer with zero manual steps beyond having Chrome installed.
- `tests/Browser/UploadVerdictFlowTest.php` logs in a test user, uploads a real small clip fixture, watches the page poll through `pending`/`processing`, and asserts a deterministic `foul` verdict renders with the video pointing at that analysis's clip URL — using a stubbed local Gemini endpoint, not the real API.
- `resources/js/pages/analyses/show.tsx` and `create.tsx` carry a handful of `data-testid` attributes so the test isn't coupled to Polish UI copy.
- `test-plan.md` no longer lists e2e tooling as "TBD" or "none yet"; the CI-wiring follow-up is recorded as an explicit next step, not silently dropped.

### Key Discoveries:

(see "Current State Analysis" above — the two sections share the same evidence base for this plan)

## What We're NOT Doing

- **Not wiring this into CI** (`.github/workflows/ci.yml`) as a blocking gate in this phase. Decision: land it working and stable locally first; wiring it into CI as a required check is an explicit, immediate follow-up once it's proven itself, not deferred indefinitely (matches this repo's allowance for an ad hoc integration gate when local infra is expensive, and de-risks the very first e2e test's inevitable early flakiness from blocking unrelated PRs).
- **Not fixing the stale-poll-response race** documented in `research.md` (a status poll for analysis A can land after a client-side navigation to analysis B and briefly point the video at the wrong clip). Decision: this phase is a smoke-test phase, not a bugfix phase — mirrors the precedent from `testing-guardrail-ownership-lock`, where a known frontend gap was locked, not fixed, in a testing-only phase. The smoke test's own flow is a single linear upload→verdict path and does not exercise this race, so no test coverage for it is added or needed here either.
- **Not covering retry-after-failure** in the smoke test. Decision: strict happy path only (upload → verdict → video), matching `test-plan.md`'s explicit guidance ("one deterministic smoke happy-path, not a matrix") and its named anti-pattern to avoid (a large e2e suite duplicating already-good backend coverage — `RetryAnalysisTest.php` already covers retry at the backend layer).
- **Not calling the real Gemini API.** The test uses a local stubbed endpoint returning a fixed canned verdict — deterministic, free, no CI/network flakiness. The real integration was already verified manually once (`upload-clip-get-verdict` Phase 5).
- **Not building a matrix of e2e scenarios** (different verdict types, error paths, edge cases) — one deterministic happy path, per `test-plan.md`'s explicit scope for this rollout phase.

## Implementation Approach

Four phases, each depending on the previous: environment/tooling setup first (nothing else can run without it), then the backend seam that makes the test deterministic (the Gemini stub), then the test itself (which needs both), then a documentation-only sync phase. This mirrors the ordering already established in this rollout's Phase 1 (`testing-guardrail-ownership-lock`): infrastructure → rule/seam → test → cookbook.

## Phase 1: Dusk environment setup

### Overview

Install Laravel Dusk and ChromeDriver, set up a dedicated Dusk environment (file-based SQLite shared between the web server and a real queue worker), and add a `composer dusk` script that orchestrates the whole toolchain in one command. Verified end-to-end using Dusk's own scaffolded example test before any of this repo's real test is written.

### Changes Required:

#### 1. Install Dusk

**File**: `composer.json`, `tests/Browser/`, `tests/DuskTestCase.php` (all via `composer require --dev laravel/dusk` + `php artisan dusk:install`)

**Intent**: Standard Dusk scaffolding — `dusk:install` creates `tests/Browser/`, `tests/DuskTestCase.php`, and a working `tests/Browser/ExampleTest.php` that just loads the homepage and checks its title. `dusk:chrome-driver` fetches a ChromeDriver binary matching the locally installed Chrome/Chromium version.

**Contract**: No custom code yet — this step's only job is a working `php artisan dusk` invocation against the scaffolded example test, proving Chrome/ChromeDriver actually work in this environment before building anything on top.

#### 2. Dedicated Dusk environment file

**File**: `.env.dusk.local.example` (new, tracked in git — mirrors the `.env`/`.env.example` pattern already used in this repo) and `.env.dusk.local` (new, gitignored, copied from the example on first run)

**Intent**: Dusk swaps `.env` for `.env.dusk.<APP_ENV>` for the duration of a `php artisan dusk` run (`APP_ENV=local` here, confirmed in `.env`/`.env.example`). This file must point at a *file-based* SQLite database distinct from the developer's normal dev DB — `:memory:` would not work here, because the web server and the queue worker are two separate OS processes that must see the same rows, unlike a PHPUnit test where everything runs in one process.

**Contract**: Key values — `DB_CONNECTION=sqlite`, `DB_DATABASE=database/dusk.sqlite` (a new file, distinct from `database/database.sqlite`), `QUEUE_CONNECTION=database` (real async, matching runtime — not `sync`, which would defeat the whole point of testing the polling UI), `GEMINI_FAKE_ENDPOINT=true`, `GEMINI_BASE_URL=http://127.0.0.1:8000/_dusk-testing/gemini/v1beta` (self-referential — see Phase 2), `APP_URL=http://127.0.0.1:8000`.

#### 3. `composer dusk` orchestration script

**File**: `composer.json` (new `dusk` script) + `bin/dusk.sh` (new, executable)

**Intent**: `php artisan dusk`'s own `.env` swap only wraps the `phpunit` invocation itself — it does not extend to any *other* process the test needs, like `php artisan serve` or `php artisan queue:work`. Those need to see the Dusk env too (the dedicated SQLite file, the fake Gemini endpoint flag), which means the swap has to happen *before* starting them, not be left to Dusk's own internal mechanism. This is the non-obvious ordering constraint this script exists to solve.

**Contract**: `composer.json` gets `"dusk": "bash bin/dusk.sh"`. `bin/dusk.sh`:
```bash
#!/usr/bin/env bash
set -euo pipefail

[ -f .env.dusk.local ] || cp .env.dusk.local.example .env.dusk.local

cp .env .env.backup
cp .env.dusk.local .env

cleanup() {
    kill "$SERVE_PID" "$QUEUE_PID" 2>/dev/null || true
    mv .env.backup .env
}
trap cleanup EXIT

php artisan migrate:fresh --force

php artisan serve --quiet &
SERVE_PID=$!
php artisan queue:work --sleep=1 --tries=1 --quiet &
QUEUE_PID=$!

sleep 1

php artisan dusk
```
(Dusk's own internal `.env` swap becomes a harmless no-op here since `.env` is already the Dusk env by the time `php artisan dusk` runs.)

### Success Criteria:

#### Automated Verification:

- `composer show laravel/dusk` resolves an installed version
- `tests/Browser/ExampleTest.php`, `tests/DuskTestCase.php`, `.env.dusk.local.example` all exist
- `composer dusk` runs the scaffolded `ExampleTest` end-to-end (Chrome launches, hits the local server, passes) with no manual steps

#### Manual Verification:

- None — Chrome/ChromeDriver working is exactly what the automated check above proves.

---

## Phase 2: Gemini stub endpoint

### Overview

Make `GeminiClient`'s API base URL swappable, and add a config-gated local route that mimics Gemini's `generateContent` response shape with a fixed, deterministic verdict — so the smoke test never depends on network access or real Gemini quota.

### Changes Required:

#### 1. Config-overridable API base

**File**: `app/Services/Gemini/GeminiClient.php`

**Intent**: `API_BASE` is currently a hardcoded private constant with no seam to redirect it. Add a config-driven override, defaulting to the real Gemini URL everywhere except when explicitly overridden (only true in `.env.dusk.local`).

**Contract**: Replace direct uses of `self::API_BASE` in `generate()` (the only call site a small test clip will hit — `analyzeViaFilesApi()`'s `UPLOAD_URL` path is unreachable below `INLINE_MAX_BYTES`) with a new private method `apiBase(): string` returning `config('services.gemini.base_url') ?: self::API_BASE`.

#### 2. New config keys

**File**: `config/services.php`

**Intent**: Wire the override and a boolean flag controlling whether the fake route itself is even registered.

**Contract**: Add to the existing `services.gemini` block: `'base_url' => env('GEMINI_BASE_URL'), 'fake_endpoint' => env('GEMINI_FAKE_ENDPOINT', false)`.

#### 3. Fake `generateContent` route

**File**: `routes/web.php` (or a new `routes/dusk.php`, conditionally required from `web.php` — implementer's choice, matching whichever keeps `web.php` least cluttered)

**Intent**: A single POST route, registered only when `config('services.gemini.fake_endpoint')` is true, returning a response shaped exactly like `GeminiClient::parseResponse()` expects: one candidate, `finishReason: STOP`, and a JSON-encoded text payload matching the response schema (`status`, `reasoning`, `law_reference`, `confidence`). Fixed, deterministic content — always `status: 'foul'` with a real (≥20-char, per the schema's `minLength`) reasoning string — so the smoke test's assertions never have to branch on verdict type.

**Contract**: `POST /_dusk-testing/gemini/v1beta/models/{model}:generateContent` → JSON body matching `{"candidates":[{"finishReason":"STOP","content":{"parts":[{"text":"<json-encoded {status:'foul', reasoning:'...', law_reference:'...', confidence:0.9}>"}]}}]}` — same shape already used as the `Http::fake()` payload in `tests/Feature/Analyses/AnalyzeClipJobTest.php`'s succeeded-verdict test, reused here as the literal response body instead of a fake.

### Success Criteria:

#### Automated Verification:

- `composer test` (full PHPUnit suite) still passes — this phase's `GeminiClient` change must not alter any existing behavior when `services.gemini.base_url`/`fake_endpoint` are unset
- A new, small Feature test hitting the fake route directly (with `fake_endpoint` config enabled) asserts it returns the expected shape

#### Manual Verification:

- None — fully covered by automated checks.

---

## Phase 3: Selectors + the smoke test

### Overview

Add the minimal `data-testid` attributes the smoke test needs, then write the test itself: log in, upload a real fixture clip, watch it reach a terminal verdict through the real polling UI, assert the verdict and the video's `src`.

### Changes Required:

#### 1. Minimal test selectors

**File**: `resources/js/pages/analyses/show.tsx`

**Intent**: Four attributes, no more — exactly what the smoke test below needs to avoid depending on Polish copy.

**Contract**: `data-testid="analysis-video"` on the `<video>` element (`show.tsx:120`); `data-testid="analysis-pending"` on the pending/processing indicator wrapper (`show.tsx:127`); `data-testid="analysis-verdict"` on the succeeded-branch verdict `<p>` ("Faul"/"Brak faulu", `show.tsx:145-149`).

**File**: `resources/js/pages/analyses/create.tsx`

**Intent**: The file input already has a stable real `id="clip"` — no new attribute needed there. Only the submit button's selector today is fragile Polish text.

**Contract**: `data-testid="clip-upload-submit"` on the submit `<Button>` (`create.tsx:96-99`).

#### 2. Test fixture clip

**File**: `tests/Browser/fixtures/valid-clip.mp4` (new, small binary file, a few KB)

**Intent**: Dusk drives a real Chrome file input, so it needs an actual file on disk — unlike PHPUnit's `UploadedFile::fake()`. Reuse the same minimal-but-valid MP4 signature already used in `tests/Feature/Analyses/UploadClipTest.php::fakeVideoFile()` so it passes `StoreAnalysisRequest`'s real content-sniffing validation.

**Contract**: A binary file starting with the same `ftyp isom` MP4 header bytes as the existing PHP test helper, padded to a few KB.

#### 3. The smoke test

**File**: `tests/Browser/UploadVerdictFlowTest.php` (new)

**Intent**: One deterministic scenario, end to end: `$browser->loginAs($user)` (the sanctioned Dusk pattern for skipping the login UI — auth itself is out of this test budget per `test-plan.md` §7), visit `analyses.create`, attach the fixture clip to `#clip`, submit, wait for the redirect to `analyses.show`, assert the pending indicator (`analysis-pending`) is visible at some point, then wait (Dusk's `waitForText()`/`waitUntilMissing()`) for the verdict (`analysis-verdict`, text "Faul") to appear, then assert the video element's `src` attribute equals `/analyses/{id}/clip` for the analysis actually created (read the id from the resulting URL or by querying the DB for the just-created row).

**Contract**: One test method covering the full linear flow. Wait timeout: generous enough to cover queue-worker pickup latency plus a couple of 2-second poll ticks (the stubbed endpoint responds instantly, so this is seconds, not the ~90-120s budget a real Gemini call would need) — 30 seconds is a reasonable ceiling, not a fixed sleep.

### Success Criteria:

#### Automated Verification:

- `composer dusk` runs `tests/Browser/UploadVerdictFlowTest.php` and it passes

#### Manual Verification:

- Run `composer dusk` once with Chrome in headed (non-headless) mode and visually confirm the video element actually renders/plays the uploaded clip — the automated `src`-equality assertion proves the URL is correct but not that the browser can actually decode/play the file.

---

## Phase 4: Cookbook + test-plan sync

### Overview

Record this phase's decisions in `test-plan.md` and close out `change.md`, matching the pattern already established by `testing-guardrail-ownership-lock`.

### Changes Required:

#### 1. Resolve the e2e tool and stack entries

**File**: `context/foundation/test-plan.md`

**Intent**: §4's Stack table currently lists e2e as "none yet ... narzędzie do wyboru przez research"; §6.3's cookbook entry is literally "TBD — see §3 Phase 2." Both get replaced with the actual decision and pattern.

**Contract**: §4 e2e row → Laravel Dusk, with the `composer dusk` entry point and the file-based-SQLite/real-queue-worker requirement noted. §6.3 → the pattern this phase established (stubbed Gemini endpoint, `data-testid` selectors, fixture file location, wait-for-terminal-status approach), pointing at `UploadVerdictFlowTest.php` as the reference test.

#### 2. Record the CI-wiring follow-up

**File**: `context/foundation/test-plan.md`

**Intent**: §5's Quality Gates table already marks "e2e on critical flow | CI on PR | planned — required after §3 Phase 2." This phase intentionally does not flip that to required (see "What We're NOT Doing") — the table entry needs a note saying so explicitly, not silence, so it isn't mistaken for an oversight.

**Contract**: Append a short note to §5's e2e row (or §6.6 per-phase notes) recording that CI wiring is a deliberate, immediate follow-up, not done in this phase.

#### 3. Close out change.md

**File**: `context/changes/upload-verdict-flow-smoke-test/change.md`

**Intent**: Record what shipped and the deliberate exclusions (no CI wiring yet, poll-race not fixed, no retry coverage, stubbed not real Gemini), matching the resolution-note convention from prior changes.

**Contract**: Notes section updated once Phases 1-3 land; `updated:` frontmatter bumped.

### Success Criteria:

#### Automated Verification:

- None — this phase is documentation only.

#### Manual Verification:

- `test-plan.md` §4/§6.3 read as resolved (Dusk named, pattern documented), not "TBD"
- `test-plan.md` §5's e2e gate note records the CI-wiring follow-up explicitly
- `change.md` reflects the final state

---

## Testing Strategy

### Unit Tests:

- N/A — this phase adds no isolated unit-level logic; the `GeminiClient::apiBase()` seam is thin enough to be covered by the existing `GeminiClientTest.php` suite continuing to pass unmodified.

### Integration Tests:

- A small Feature test for the fake Gemini route itself (Phase 2).
- The Dusk browser test (Phase 3) is the actual integration/e2e layer this whole plan exists to add.

### Manual Testing Steps:

1. `composer dusk` once with headed Chrome, confirm the video visibly plays (Phase 3).
2. Read back `test-plan.md`'s updated §4/§5/§6.3 sections for accuracy (Phase 4).

## References

- Related research: `context/changes/upload-verdict-flow-smoke-test/research.md`
- Rollout strategy: `context/foundation/test-plan.md` §2 (Risk #3), §3 Phase 2, §4, §5, §6.3
- Prior phase precedent (env → seam → test → cookbook ordering): `context/archive/2026-09-28-testing-guardrail-ownership-lock/plan.md`
- Pattern reference (Gemini fake response shape): `tests/Feature/Analyses/AnalyzeClipJobTest.php` (succeeded-verdict `Http::fake()` payload)
- Pattern reference (fixture MP4 signature): `tests/Feature/Analyses/UploadClipTest.php::fakeVideoFile()`
- Pattern reference (`.env`/`.env.example` convention): `composer.json`'s `setup` script

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Dusk environment setup

#### Automated

- [x] 1.1 `composer show laravel/dusk` resolves an installed version — 71bd1d5
- [x] 1.2 `tests/Browser/ExampleTest.php`, `tests/DuskTestCase.php`, `.env.dusk.local.example` all exist — 71bd1d5
- [x] 1.3 `composer dusk` runs the scaffolded `ExampleTest` end-to-end with no manual steps — 71bd1d5

### Phase 2: Gemini stub endpoint

#### Automated

- [x] 2.1 `composer test` (full PHPUnit suite) still passes — 6d88ca9
- [x] 2.2 New Feature test for the fake Gemini route asserts the expected response shape — 6d88ca9

### Phase 3: Selectors + the smoke test

#### Automated

- [x] 3.1 `composer dusk` runs `tests/Browser/UploadVerdictFlowTest.php` and it passes — adb4816

#### Manual

- [x] 3.2 Headed-Chrome run of `composer dusk` visually confirms the video actually plays — adb4816

### Phase 4: Cookbook + test-plan sync

#### Manual

- [x] 4.1 `test-plan.md` §4/§6.3 read as resolved, not "TBD" — 7257c58
- [x] 4.2 `test-plan.md` §5's e2e gate note records the CI-wiring follow-up explicitly — 7257c58
- [x] 4.3 `change.md` reflects the final state — 7257c58
