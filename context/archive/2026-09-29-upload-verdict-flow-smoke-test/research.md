---
date: 2026-09-29T16:43:14+02:00
researcher: Claude (Sonnet 5)
git_commit: ef4bc36258198578bd323ec552307e6e41e4e6ed
branch: lesson-scope-closeout
repository: 10xdevs
topic: "Rollout Phase 2 (test-plan.md): upload→verdict flow e2e smoke test — tooling, runtime queue behavior, frontend polling mechanics"
tags: [research, codebase, e2e, dusk, playwright, inertia, polling, queue]
status: complete
last_updated: 2026-09-29
last_updated_by: Claude (Sonnet 5)
---

# Research: Upload→verdict flow e2e smoke test (test-plan.md §3 Phase 2)

**Date**: 2026-09-29T16:43:14+02:00
**Researcher**: Claude (Sonnet 5)
**Git Commit**: ef4bc36258198578bd323ec552307e6e41e4e6ed
**Branch**: lesson-scope-closeout
**Repository**: 10xdevs

## Research Question

Ground `test-plan.md` §3 Phase 2 ("Upload→verdict flow smoke test", Risk #3) before planning the first automated browser test of the upload→polling→verdict→video flow:

1. Which e2e tool is the lower-cost choice for this repo's current state — Laravel Dusk or Playwright?
2. Does a browser-driven e2e test need a separately-started queue worker, or does the app already run one at runtime?
3. What are the exact mechanics of the frontend polling loop and video element that the smoke test must assert against?

## Summary

**Tool choice — Laravel Dusk over Playwright.** Neither is installed today (`composer.json`/`composer.lock` and `package.json`/`package-lock.json` both confirmed to have zero Dusk/Playwright references — see Code References for exact search evidence). Playwright would require standing up an entire JS/TS test runner from zero in this repo: no jest, no vitest config, no `*.test.tsx`/`*.spec.tsx` file anywhere, no `test` script in `package.json`, and `.npmrc`'s `ignore-scripts=true` breaks Playwright's own browser-binary postinstall step, requiring an explicit extra CI step regardless. Dusk only extends the already-working PHPUnit/`composer test` stack (23 existing PHP test files, class-style `test_*` methods) and needs no new CI toolchain beyond installing a matching ChromeDriver — GitHub's `ubuntu-latest` runners ship Chrome preinstalled. `test-plan.md:92,94` independently anticipated this exact research gap ("brak Playwright MCP w tej sesji, decyzja lokalna").

**Queue/runtime behavior — no manual worker needed if the standard dev/prod startup is used.** At runtime (not test), `QUEUE_CONNECTION=database` (a real, asynchronous queue) — this holds for both `.env` and `.env.example` (`.env:38`, `.env.example:38`). `composer dev` (`php artisan dev`) automatically starts `php artisan queue:listen --tries=1 --timeout=0` alongside the HTTP server and Vite dev server (Laravel 13's `DevCommands::registerDefaults()`), so a developer running the standard dev workflow already has a live worker. Production (`start-container.sh:53-64`) runs a self-restarting `queue:work --max-time=3600 --timeout=90` loop plus `schedule:work` in the same container as the web server — this is a deliberate architecture decision recorded in `context/changes/deployment/deployment-plan.md:16`. Only the PHPUnit test environment forces `QUEUE_CONNECTION=sync` (`phpunit.xml:30`), which is why existing Feature tests can assert final job state immediately after `dispatch()` with no async wait — that shortcut does not exist for a browser-driven e2e test, which must poll for a terminal status with a generous timeout rather than assume synchronous completion. The one failure mode: if the e2e harness starts the app via bare `php artisan serve` without also starting a worker, jobs will sit `pending` forever.

**Frontend polling mechanics — precise, single-file, single-race-condition.** `resources/js/pages/analyses/show.tsx` polls `GET /analyses/{id}/status` every 2000ms (`POLL_INTERVAL_MS`, `show.tsx:9`) via a `useEffect` keyed on `[analysis.id, analysis.status]` (`show.tsx:71,106`), stopping on any of exactly three terminal statuses — `succeeded`, `failed`, `cannot_assess` (`TERMINAL_STATUSES`, `show.tsx:32-36`) — or after a 120000ms client-side timeout (`POLL_TIMEOUT_MS`, `show.tsx:10,79-83`), whichever comes first. This is a one-off implementation local to this page — no shared polling hook exists anywhere else in `resources/js/` (confirmed via repo-wide `setInterval`/`poll` search, see Code References). A real race condition exists and is worth an explicit e2e assertion: the poll's `fetch(...).then(data => setAnalysis(data))` callback (`show.tsx:94`) does not check whether the response still corresponds to the currently-displayed `analysis.id` before applying it — React's effect cleanup clears the *interval* on a dependency change but cannot cancel an *already in-flight* fetch, so a stale response from analysis A can land and briefly overwrite state after a client-side navigation to analysis B, which would also transiently point the `<video src={clip(analysis.id).url}>` element (`show.tsx:7,120-126`) at the wrong clip. No `data-testid` (or similar stable selector) exists anywhere in `show.tsx` or `create.tsx` today — an e2e suite would need to either add them as a prerequisite or rely on fragile Polish-text selectors.

## Detailed Findings

### e2e tooling — current state and viable options

- **Laravel Dusk**: not a dependency anywhere — `grep -n -i "dusk" composer.lock composer.json` returns zero matches; no `tests/Browser/` directory, no `DuskTestCase.php` exists (`find . -iname "*dusk*"`, excluding vendor, zero results). No mention in any `context/foundation/*.md`, `context/changes/**/*.md`, or `context/archive/**/*.md` (`grep -rniE "dusk|chromedriver" context/` — zero hits). Installing it would need `composer require --dev laravel/dusk` + `php artisan dusk:install`, a matching ChromeDriver binary (`php artisan dusk:chrome-driver`; local machine already has Chrome/Chromium present per direct check), a running app server for Dusk to drive, and reconciling `QUEUE_CONNECTION` between Dusk's real-HTTP-server model and the job pipeline (see queue section below — this is the exact question `test-plan.md:62` already flagged as needing research).
- **Playwright**: not a dependency anywhere in `package.json`'s 47 lines (`dependencies`/`devDependencies` fully read); no `playwright.config.*` file anywhere (`find . -iname "playwright.config*"`, excluding node_modules/vendor, zero results); no jest either — no `jest.config.*`, no `node_modules/jest` entry in `package-lock.json`, no `jest`/`playwright` binary in `node_modules/.bin` despite `node_modules/` existing locally with 244 top-level entries (i.e., genuinely never added, not merely un-synced). The one `playwright` string hit in `package-lock.json` (lines 7836, 8109) is `@vitest/browser-playwright`, an optional peer dependency nested inside `vitest`'s own transitive entry (pulled in via `vite-plus`) — not an installed/usable Playwright capability. `.npmrc`'s `ignore-scripts=true` (confirmed, 2-line file) means `npm ci --ignore-scripts` (already what CI runs, `.github/workflows/ci.yml`'s "Install JS dependencies" step) would not auto-fetch Playwright's browser binaries even if the package were added — a separate `npx playwright install --with-deps chromium` CI step would be required regardless of jest/vitest status.
- **CI today** (`.github/workflows/ci.yml`, 68 lines, fully read; `.github/dependabot.yml` is the only other file under `.github/`): checkout → Gitleaks secret scan → PHP 8.4 setup → Node 22 setup → `composer install` → `.env` + key:generate → `vendor/bin/pint --test` → `npm ci --ignore-scripts` → `npm run build` (asset build only, not a test) → `composer test`. No ChromeDriver step, no browser install step, no e2e job, no `tsc --noEmit` (matches `test-plan.md:111`'s "planned" status for that gate).
- **`context/foundation/tech-stack.md`** and **`context/foundation/infrastructure.md`**: no mention of Dusk, Playwright, e2e, or browser testing (`grep -i "dusk|playwright|browser|chromedriver"` on infrastructure.md returns zero matches).
- **`context/changes/deployment/deployment-plan.md:31`**: the one adjacent line anywhere — "**Poza zakresem:** pełny test E2E i macierz przypadków skrajnych — wymagają funkcji z Faz 3–5" — full E2E explicitly deferred, no tool named.
- **Session-level browser automation** (`claude-in-chrome`, `computer-use` skills available to this Claude Code session) is interactive tooling for a live conversation, not a CI-runnable automated test framework — cannot be invoked headlessly by `composer test`/GitHub Actions and has no assertion/reporting mechanism suited to a repeatable regression check. Noted for completeness; excluded from the tool comparison above.

### Queue/runtime behavior

| Environment | `QUEUE_CONNECTION` | Worker present? | Source |
|---|---|---|---|
| PHPUnit tests | `sync` (forced override) | N/A — jobs run inline in-process, no worker | `phpunit.xml:30` |
| Local dev via `composer dev` | `database` | Yes — `php artisan queue:listen --tries=1 --timeout=0` auto-started alongside `serve`/Vite/`pail` | `composer.json:50-53`; `vendor/laravel/framework/src/Illuminate/Foundation/DevCommands.php:112-113` (`registerDefaults()`), confirmed by direct read |
| Local dev via bare `php artisan serve` | `database` | No — no worker in that invocation; jobs stay `pending` | inferred from absence of any worker process in that single command |
| Production (Railway/FrankenPHP container) | `database` | Yes — self-restarting `queue:work --max-time=3600 --timeout=90` loop + `schedule:work`, same container as the web server | `start-container.sh:53-64`, confirmed by direct read; `context/changes/deployment/deployment-plan.md:16` records this as the deliberate architecture decision ("job w tym samym kontenerze + polling") |

- `config/queue.php:17` — even the env-var fallback default is `database`, not `sync`; `config/queue.php:39-45` configures the `database` connection with `retry_after` overridden to `200`s via `.env:39`/`.env.example` (`DB_QUEUE_RETRY_AFTER=200`), which exceeds `AnalyzeClip`'s own `$timeout = 90` (job-level cap) — preventing the job from being picked up a second time while still legitimately running.
- `app/Services/Gemini/GeminiClient.php:371-374` — the Gemini HTTP call itself has a 45s per-attempt timeout with up to 2 retries at a 10s backoff on transient errors (429/5xx/connection failures); `AnalyzeClip`'s job-level `$timeout = 90` is the hard ceiling regardless. `context/foundation/infrastructure.md` cites ~30s as the typical Gemini call duration, with 90s as the worst-case bound — an e2e polling assertion should use a timeout budget of roughly 90-120s (job timeout plus worker pickup latency) rather than the typical figure, and should not use a fixed `sleep`.
- Existing Feature tests exploit the test-only `sync` override directly: `tests/Feature/Analyses/AnalyzeClipJobTest.php` calls `AnalyzeClip::dispatch(...)` with no `Bus::fake()` and immediately asserts final state (e.g. line 66) because `sync` makes `dispatch()` execute `handle()` inline; `tests/Feature/Analyses/UploadClipTest.php:114-122` explicitly documents (in-code comment) why it *does* fake the bus for its throttle test — to avoid the real job/real Gemini retry backoff stretching wall-clock time under `sync`. Neither pattern is available to a real browser-driven e2e test, which sees genuine async queue behavior.

### Frontend polling & upload flow mechanics

- **Trigger & stop conditions** — `resources/js/pages/analyses/show.tsx:71-106`, a `useEffect` with deps `[analysis.id, analysis.status]`. Skips creating an interval entirely if the analysis is already in one of exactly three terminal statuses on mount: `succeeded`, `failed`, `cannot_assess` (`TERMINAL_STATUSES`, `show.tsx:32-36`; `isTerminal`, `show.tsx:38-40`) — confirmed by direct read. Any status value outside that allow-list would not stop polling on its own; only the 120000ms client-side timeout (`POLL_TIMEOUT_MS`, `show.tsx:10`, checked each tick at `show.tsx:79-83`) provides a hard stop in that case.
- **Poll request** — `fetch(statusRoute(analysis.id).url, { headers: { Accept: 'application/json' } })` every `POLL_INTERVAL_MS = 2000`ms (`show.tsx:9,78,85-87`), hitting `AnalysisController::status` (`app/Http/Controllers/AnalysisController.php:102-107`), gated by `Gate::forUser(...)->allows('view', $analysis)` → 404 on denial (confirmed in the prior `testing-guardrail-ownership-lock` change, `app/Http/Controllers/AnalysisController.php:104`). A 404 response makes `response.ok` false, so the tick is silently skipped (`show.tsx:88,90-92`) — polling continues, doesn't error out.
- **UI update mechanism** — local React state (`setAnalysis(data)`, `show.tsx:94`), not an Inertia page visit/reload. The only Inertia navigation involved is the retry form's redirect back to `analyses.show` (`AnalysisController.php:146`, `to_route('analyses.show', $analysis)`), picked up by a separate resync `useEffect` keyed on `[initialAnalysis]` (`show.tsx:66-69`) that detects the new prop object identity (not a value change, since the id is the same) and calls `setAnalysis(initialAnalysis)` + `setTimedOut(false)`.
- **Stale-response race** (not previously documented in this repo) — the poll callback's `setAnalysis(data)` (`show.tsx:94`) runs unconditionally, without checking that `data` still corresponds to the `analysis.id` currently displayed. React's effect cleanup (`show.tsx:105`, `() => window.clearInterval(interval)`) stops *future* ticks when `analysis.id` changes, but cannot cancel a `fetch` already in flight at the moment of the id change. If a user navigates client-side from one analysis to another while a status poll for the first is still in transit, that stale response can land after the navigation and briefly overwrite `analysis` (and therefore the `<video src={clip(analysis.id).url}>` element, `show.tsx:7,120-126`) with the wrong analysis's data, until the next 2s tick self-corrects. This is exactly the "video wskazuje zły URL" failure shape `test-plan.md:62`'s risk statement names — verified by direct read of the effect/fetch/setAnalysis chain, not previously called out in any prior research or plan document (`grep`-checked against `context/changes/**` and `context/archive/**`, no match).
- **Video element** — `src={clip(analysis.id).url}` (`show.tsx:7,120-126`), builder in `resources/js/routes/analyses/index.ts:369-395` producing `/analyses/{id}/clip`, backed by `AnalysisController::clip` (`app/Http/Controllers/AnalysisController.php:114-119`), same ownership gate, 404-not-403 on denial (comment at `AnalysisController.php:111-112`), served via `response()->file()` (supports HTTP Range).
- **Upload flow** — `resources/js/pages/analyses/create.tsx`: an Inertia `Form` component posts to `analyses.store` (throttled `analyses-upload`); on success the server redirects to `analyses.show` for the new row, or — for a same-user/same-sha256 upload within the last 10 minutes — to the existing analysis instead (`AnalysisController.php:46-48,83`), without creating a new row or job. Client-side validation (`create.tsx:19-31`) checks file extension (`mp4`/`mov`/`webm`/`3gp`) and a 50MB size cap on `onChange`, disabling submit while an error is present or the request is in flight (`create.tsx:96-98`) — explicitly documented in-code as "a quick client-side hint only," with the server doing the authoritative MIME sniff.
- **No shared polling utility** — repo-wide `grep` for `setInterval` and `poll` (case-insensitive) across `resources/js/`, excluding generated `routes/`/`actions/` directories, returns hits only inside `show.tsx` itself; none of the 8 files under `resources/js/hooks/` implement polling.
- **No stable test selectors** — `grep -rn "data-testid" resources/js/pages/analyses/*.tsx` returns zero hits in both `show.tsx` and `create.tsx`. Available selectors today are the single `<video>` tag, Polish UI text (e.g. `'Analiza oczekuje w kolejce...'`, `'Faul'`/`'Brak faulu'`, `'Spróbuj ponownie'`), and `#clip` for the file input — all either fragile or language-coupled.

## Code References

- `composer.json:1-45` — full require/require-dev block, no Dusk
- `package.json` (47 lines, full read) — full dependencies/devDependencies, no Playwright/jest
- `.npmrc` (2 lines) — `ignore-scripts=true`, `audit=true`
- `.github/workflows/ci.yml` (68 lines, full read) — current CI pipeline, no browser/e2e step
- `phpunit.xml:30` — `QUEUE_CONNECTION=sync` test-only override
- `.env:38`, `.env.example:38` — `QUEUE_CONNECTION=database` at runtime
- `config/queue.php:17,35-45` — default connection resolution + `database`/`sync` connection configs
- `composer.json:50-53` — `dev` script invoking `php artisan dev`
- `vendor/laravel/framework/src/Illuminate/Foundation/DevCommands.php:112-113` — `registerDefaults()`, auto-starts `queue:listen`
- `start-container.sh:53-64` — production entrypoint's self-restarting `queue:work`/`schedule:work` loop
- `context/changes/deployment/deployment-plan.md:16` — "job w tym samym kontenerze + polling" architecture decision
- `app/Services/Gemini/GeminiClient.php:371-374` — HTTP timeout/retry config for the Gemini call
- `app/Jobs/AnalyzeClip.php` — `$tries = 1`, `$timeout = 90`
- `resources/js/pages/analyses/show.tsx:1-199` (full read) — polling effect, resync effect, video element, terminal statuses
- `resources/js/pages/analyses/create.tsx:1-117` (full read) — upload form, client-side validation
- `resources/js/routes/analyses/index.ts:264-290,369-395` — generated Wayfinder URL builders for `status`/`clip`
- `app/Http/Controllers/AnalysisController.php:102-119` — `status()`/`clip()` actions, ownership gate
- `routes/web.php:15-20` — route names/middleware for `analyses.*`
- `tests/Feature/Analyses/AnalyzeClipJobTest.php:62,66` — relies on `sync` for inline job execution in tests
- `tests/Feature/Analyses/UploadClipTest.php:114-122` — in-code comment on why `Bus::fake()` is needed under `sync`

## Architecture Insights

- The team has already made two deliberate architecture decisions this research leans on: jobs run in the *same container* as the web server via a background worker loop (`deployment-plan.md:16`), and the "retry" flow reuses a fresh Inertia page load (not a client-side-only state reset) specifically so the existing resync-by-prop-identity mechanism in `show.tsx` handles it — meaning an e2e test's retry-flow assertions can rely on a real page navigation happening, not just a client-side state flip.
- The stale-poll-response race in `show.tsx` is a genuine, previously undocumented gap in the same family as the "single point of truth, no defense in depth" pattern flagged in the prior `testing-guardrail-ownership-lock` research (`context/archive/2026-09-28-testing-guardrail-ownership-lock/research.md`) — a correct-today mechanism (the resync effect) with no protection against an adjacent async edge case (an in-flight fetch surviving a navigation). Worth deciding explicitly during planning whether the e2e phase should also add a client-side guard (e.g. checking the response's `id` against current state before applying it) or only lock/document current behavior, mirroring the choice already made for Phase 1's guardrail gap.

## Historical Context (from prior changes)

- `context/archive/2026-09-28-testing-guardrail-ownership-lock/research.md:61` — independently reconfirms, in the course of unrelated work, that no JS/TS test runner exists anywhere in this repo (no vitest/jest/playwright config, no `*.test.tsx`/`*.spec.tsx` files, no `test` script in `package.json`) — consistent with this research's own findings, done fresh rather than merely cited.
- `context/archive/2026-09-28-testing-guardrail-ownership-lock/plan.md:35` and `plan-brief.md:39` — both explicitly scoped "JS/TS test tooling or any component/e2e test" out of Phase 1, deferring it to exactly this Phase 2 change.
- `context/changes/deployment/deployment-plan.md:31` — "full E2E test and edge-case matrix" explicitly out of scope for the deployment-readiness phase (Phase 7 of that change), deferred to feature phases — consistent with e2e still being greenfield today.
- `context/foundation/test-plan.md:62,75,92,94,111,113,136` — the rollout plan itself: Risk #3 statement, Phase 2 row (`not started` until this change), the "TBD by research" tool-choice note, the not-yet-available Playwright MCP note, the `planned` status of the typecheck/e2e CI gates, and the still-empty §6.3 "Adding an e2e test" cookbook entry (literally "TBD — see §3 Phase 2").

## Related Research

- `context/archive/2026-09-28-testing-guardrail-ownership-lock/research.md` — Phase 1 research (guardrail + ownership); establishes the backend test conventions (`Http::fake`, `forceCreate`, `Cache::flush()` teardown pattern for rate-limiter test isolation) this phase's Dusk tests should stay consistent with where applicable.

## Open Questions

- **Dusk + `QUEUE_CONNECTION` reconciliation**: Dusk boots the app through a real HTTP server (not PHPUnit's in-process kernel), so a Dusk test suite needs an explicit decision on which queue mode it runs under — force `sync` for Dusk specifically (fast, deterministic, but doesn't exercise the real async worker path that's the actual production architecture) vs. run against a real `database`-queue + live `queue:work` process during the test (closer to production, but needs the test harness to manage starting/stopping that worker and a longer/variable-timeout polling assertion). This is a genuine planning decision, not resolved by this research — both are technically viable per the findings above.
- **Stale-poll-response race fix scope**: whether Phase 2 should add a defensive check in `show.tsx` (verify the poll response's `id` before applying it) as part of this change, or only cover/document the current behavior with the new e2e test — mirrors the same "fix vs. lock" decision already made once for Phase 1's frontend guardrail gap.
- **`data-testid` prerequisite**: whether adding stable test selectors to `show.tsx`/`create.tsx` is in-scope for this phase (a small, low-risk frontend change) or should be treated as a separate prerequisite step before the Dusk suite is written.
