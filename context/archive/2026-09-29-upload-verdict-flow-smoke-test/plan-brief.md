# Upload→Verdict Flow Smoke Test — Plan Brief

> Full plan: `context/changes/upload-verdict-flow-smoke-test/plan.md`
> Research: `context/changes/upload-verdict-flow-smoke-test/research.md`

## What & Why

Add the first automated browser test of the upload→polling→verdict→video flow (`test-plan.md` §3 Phase 2, Risk #3): today the frontend's 2-second polling loop and the `<video>` element never run through a real browser automatically — only backend Feature tests cover the pieces separately. This phase closes that gap with one deterministic Laravel Dusk smoke test.

## Starting Point

No e2e tooling exists in this repo — no Dusk, no Playwright, no JS/TS test runner at all. `resources/js/pages/analyses/show.tsx` already implements the polling UI correctly (2s interval, three terminal statuses, a 120s client timeout), and at runtime the app always has a real async queue worker running (`composer dev` and production both auto-start one) — only PHPUnit forces `QUEUE_CONNECTION=sync`, a shortcut a browser-driven test can't use.

## Desired End State

`composer dusk` boots Chrome, a local server, and a queue worker against a dedicated database, and runs a test that logs in, uploads a real clip fixture, watches the page poll through to a verdict, and asserts both the verdict text and that the video points at the correct clip — using a stubbed local Gemini endpoint so it's deterministic and free.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
|---|---|---|---|
| e2e tool | Laravel Dusk over Playwright | Playwright needs a JS/TS test runner built from zero; Dusk extends the already-working PHPUnit stack | Research |
| Gemini response source | Stubbed local endpoint, not the real API | Deterministic and free — Risk #3 is about JS/polling behavior, not Gemini's actual verdict content (already covered elsewhere) | Plan |
| CI wiring timing | Land it working locally first; wire into CI as an immediate, explicit follow-up | De-risks the first e2e test's early flakiness from blocking unrelated PRs | Plan |
| Stale-poll-response race (found by research) | Lock/document only, don't fix | Matches this phase's scope (testing, not bugfixing) and the precedent set in Phase 1 | Plan |
| `data-testid` selectors | Add 4 minimal attributes now | Dusk needs them anyway to avoid coupling to Polish UI text | Plan |
| Smoke test breadth | Strict happy path only, no retry scenario | Matches test-plan.md's explicit "one deterministic smoke, not a matrix" guidance | Plan |

## Scope

**In scope:**
- Laravel Dusk installation, ChromeDriver, dedicated Dusk environment (file-based SQLite + real queue worker)
- `composer dusk` orchestration script
- A config-gated local stub for Gemini's `generateContent` endpoint
- 4 `data-testid` selectors on `show.tsx`/`create.tsx`
- One deterministic browser test: upload → poll → verdict → correct video `src`
- `test-plan.md` §4/§5/§6.3 sync

**Out of scope:**
- Wiring the test into CI as a blocking gate (explicit immediate follow-up, not this phase)
- Fixing the stale-poll-response race research found
- Retry-after-failure coverage in the browser test
- Calling the real Gemini API
- Any additional e2e scenarios beyond the one happy path

## Architecture / Approach

Four dependent phases: environment/tooling → backend stub seam → the test itself → docs. A queue worker is a separate OS process from the web server, so the Dusk environment needs a file-based (not in-memory) SQLite database both processes can see — this is the one genuinely non-obvious constraint the whole plan is built around. `composer dusk` swaps `.env` for the Dusk environment *before* starting the server/worker helper processes (not relying on Dusk's own internal swap, which only wraps the test invocation itself), then runs `php artisan dusk`.

## Phases at a Glance

| Phase | What it delivers | Key risk |
|---|---|---|
| 1. Dusk environment setup | Working `composer dusk` toolchain, verified via Dusk's own scaffolded example test | Getting the env-swap-before-background-processes ordering right |
| 2. Gemini stub endpoint | Config-overridable `GeminiClient` base URL + a fake `generateContent` route | Must not change any behavior when the override is unset (existing tests stay green) |
| 3. Selectors + the smoke test | The actual `UploadVerdictFlowTest.php`, driving the real flow end to end | Wait-timeout tuning; video-plays check needs one manual headed-Chrome run |
| 4. Cookbook + test-plan sync | `test-plan.md` updated, CI follow-up explicitly recorded | None — documentation only |

**Prerequisites:** Chrome/Chromium installed locally (already present per research); builds directly on `testing-guardrail-ownership-lock`, already archived.
**Estimated effort:** Medium — 4 phases, one new dependency (Dusk), ~1-2 sessions given this is genuinely new tooling for the repo.

## Open Risks & Assumptions

- The env-swap-before-background-processes design in `bin/dusk.sh` is a workaround for a real ordering constraint, not standard Dusk usage — worth a careful read during implementation rather than treating it as boilerplate.
- CI wiring is deferred by design, not forgotten — `test-plan.md` §5 will explicitly note this so it doesn't read as an oversight later.
- The stale-poll-response race and retry-flow coverage both remain real, if narrow, gaps after this phase — deliberately, not accidentally.

## Success Criteria (Summary)

- `composer dusk` runs the new browser test end to end with zero manual steps beyond having Chrome installed.
- The test proves, through a real browser, that the polling UI reaches a verdict and the video points at the right clip — the exact failure shape Risk #3 names.
- `test-plan.md` no longer carries "TBD" for e2e tooling.
