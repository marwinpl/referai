# Test Plan

> Phased test rollout for this project. Strategy is frozen at the top
> (§1–§5); cookbook patterns at the bottom (§6) fill in as phases ship.
> Read before writing any new test.
>
> Refresh: re-run `/10x-test-plan --refresh` when stale (see §8).
>
> Last updated: 2026-10-05

## 1. Strategy

Tests follow three non-negotiable principles for this project:

1. **Cost × signal.** The cheapest test that gives a real signal for the
   risk wins. Do not promote to e2e because e2e "feels safer." Do not put a
   vision model on top of a deterministic visual diff that already catches
   the regression.
2. **User concerns are first-class evidence.** Risks anchored in "the team
   is worried about X, and the failure would surface somewhere in area Y"
   carry the same weight as PRD lines or hot-spot data.
3. **Risks are scenarios, not code locations.** This plan documents *what
   could fail* and *why we believe it's likely* — drawn from documents,
   interview, and codebase *signal* (churn, structure, test base). It does
   NOT claim to know which line owns the failure. That knowledge is
   produced by `/10x-research` during each rollout phase. If the plan and
   research disagree about where the failure lives, research is the ground
   truth.

Hot-spot scope used for likelihood weighting: `app/`, `resources/js/`,
`routes/`, `database/`, `resources/prompts/`, `config/` (13 commits/30d —
sufficient signal). Excluded: `context/`, `vendor/`, `node_modules/`,
`storage/`, build output.

## 2. Risk Map

The top failure scenarios this project must protect against, ordered by
risk = impact × likelihood. Risks are failure scenarios in user / business
terms, not test names. The Source column cites the *evidence that surfaced
this risk* — never a specific file as "where the failure lives" (that is
research's job, see §1 principle #3).

| # | Risk (failure scenario) | Impact | Likelihood | Source (evidence — not anchor) |
|---|---|---|---|---|
| 1 | Werdykt renderuje się graczowi bez tekstu uzasadnienia — guardrail PRD pęka po cichu między granicą klienta Gemini a tym, co faktycznie trafia na ekran | High | Medium | PRD §Guardrails; interview Q1; `upload-clip-get-verdict/plan.md` (design decision: `GeminiInvalidResponseException`) |
| 2 | Nowy endpoint (S-02 historia, S-03/S-04 foldery) nie powtarza ręcznego ownership-checku i przecieka zasób innego gracza — jedyny istniejący wzorzec to ręczny check powtórzony w kontrolerze, bez centralnego mechanizmu do skopiowania | High | Medium | interview Q1; `upload-clip-get-verdict/plan.md` + `reviews/impl-review.md` (policy istniała, została świadomie usunięta jako martwy kod); roadmap S-02/S-03 `proposed` jako kolejne w kolejce |
| 3 | Flow upload→werdykt nigdy nie przechodzi przez realną przeglądarkę automatycznie — regresja JS (polling się nie zatrzymuje, wideo wskazuje zły URL) przechodzi niezauważona | High | Medium | interview Q4; test-base profile (0 plików JS/TS, brak configu przeglądarkowego); CI (brak nawet `tsc --noEmit`) |
| 4 | Plik udający wideo (zła zawartość, poprawne rozszerzenie) trafia do pipeline'u bez automatycznej ochrony regresyjnej | Medium | Medium | `upload-clip-get-verdict/plan.md` (E7 świadomie zaakceptowane bez testu automatycznego); `deployment/deployment-plan.md` macierz E1–E25 |
| 5 | Zmiana w kliencie Gemini (prompt, media resolution, retry) po cichu podnosi koszt pojedynczej analizy; albo jeden upload płaci za Gemini dwa razy (wyścig z oknem dedupu) | Medium | Medium | interview Q3; interview Q4; hot-spot dir `app/Services/Gemini` (6 commitów/30d); `upload-clip-get-verdict/plan.md` (E13 zaakceptowane bez testu) |

Pominięte celowo z mapy: wyczerpanie wątków FrankenPHP pod równoległymi
długimi requestami (`deployment-plan.md` E22) — High impact, ale Low
likelihood przy `target_scale: users=small, qps=low` z PRD; kandydat na
obserwowalność/alerting, nie na dedykowaną fazę testów.

### Risk Response Guidance

| Risk | What would prove protection | Must challenge | Context `/10x-research` must ground | Likely cheapest layer | Anti-pattern to avoid |
|---|---|---|---|---|---|
| #1 | Werdykt nigdy nie renderuje się bez niepustego uzasadnienia — od odpowiedzi klienta Gemini aż po realny render strony wyniku | "wyjątek na złej odpowiedzi już to pokrywa" — to gwarantuje tylko granicę API, nie serializację do frontowych propsów ani render | Dokładny kształt propsów strony wyniku; jak polling i strona renderują uzasadnienie dla każdego statusu | integration | Asercja na aktualny kształt serializera (oracle problem) zamiast na słowa guardrail z PRD |
| #2 | Każdy endpoint dotykający analizy (obecny i przyszły) zwraca 404 dla nie-właściciela, bez polegania na ręcznym powtórzeniu w każdej akcji | "mamy klasę policy" — policy istniała, ale została świadomie usunięta jako martwy kod w poprzednim change'u; dziś nie istnieje w ogóle, jedyny check to 4× powtórzony ręczny warunek w kontrolerze | Czy warto wskrzesić i tym razem faktycznie podpiąć policy, czy tylko zablokować regresję dzisiejszego wzorca; jak kolejne slice'y (historia, foldery) planują reużyć (lub nie) ten wzorzec | integration (już częściowo istnieje — zablokować regresję + spisać jako lesson) | Kopiowanie tego samego ręcznego wzorca w nowym teście zamiast zakwestionowania centralizacji |
| #3 | Flow upload→polling→werdykt→wideo działa poprawnie z perspektywy realnej przeglądarki, powtarzalnie, automatycznie | "testy Feature już biją w trasy uploadu/statusu, więc flow jest pokryty" — nigdy nie wykonują pętli pollingu w JS ani elementu wideo | Czy jest już dostępne narzędzie do automatyzacji przeglądarki; jak kolejka w trybie synchronicznym zachowuje się w środowisku testowym | e2e (TBD przez research) — jeden deterministyczny smoke happy-path, nie macierz | Budowanie dużego zestawu e2e duplikującego już dobre pokrycie backendowe |
| #4 | Plik z realną zawartością nie-wideo, ale poprawnym rozszerzeniem, jest odrzucony przed dotarciem do Gemini | "allowlista rozszerzeń wystarczy" — plan wprost mówi, że to wymaga sniffu treści, nie ufania rozszerzeniu/MIME klienta | Dokładna implementacja content-checku i punkt odrzucenia (przed czy po zapisie na dysk) — czy nie zostaje osierocony plik | integration | Testowanie tylko allowlisty rozszerzeń zamiast trudniejszego przypadku (bajty kłamiące o typie) |
| #5 | Zmiana w kliencie Gemini nie może po cichu zgubić parametru kontrolującego koszt; jeden upload nie może zostać rozliczony przez Gemini dwa razy | "rate limiter już ogranicza koszt" — limity ograniczają wolumen, nie koszt pojedynczego wywołania | Kontrakt requestu do Gemini (które pola kontrolują koszt); czy istniejąca konfiguracja faktycznie chroni przed podwójnym dispatchem, czy tylko jest ustawiona | unit (fake HTTP, wzorzec już używany w tym repo) | Asercja na dokładny obecny payload (oracle problem) zamiast na same ograniczenia kosztowe |

## 3. Phased Rollout

Each row is a discrete rollout phase that will open its own change folder
via `/10x-new`. Status moves left-to-right through the values below; the
orchestrator updates Status as artifacts appear on disk.

| # | Phase name | Goal (one line) | Risks covered | Test types | Status | Change folder |
|---|---|---|---|---|---|---|
| 1 | Guardrail & ownership regression lock | Zablokować dwa strachy nazwane wprost w wywiadzie (werdykt bez uzasadnienia, cudzy klip) deterministycznymi testami backendu | #1, #2 | unit + integration | complete | `context/archive/2026-09-28-testing-guardrail-ownership-lock/` |
| 2 | Upload→verdict flow smoke test | Dodać pierwszy automatyczny, przeglądarkowy check core flow'u, dziś chroniony wyłącznie ręcznym QA | #3 | e2e | complete | `context/archive/2026-09-29-upload-verdict-flow-smoke-test/` |
| 3 | Input & cost-contract hardening | Domknąć lukę złego pliku i dryfu kosztu/podwójnego dispatchu w kliencie Gemini | #4, #5 | integration + unit | not started | — |

**Status vocabulary** (fixed): `not started` → `change opened` →
`researched` → `planned` → `implementing` → `complete`.

## 4. Stack

The classic test base for this project. Recommendations below are grounded
in local manifests/configs plus the MCP/tools actually exposed in the
current session.

| Layer | Tool | Version | Notes |
|---|---|---|---|
| unit + integration (PHP) | PHPUnit (class-style, `composer test`) | ^12.5 | 23 pliki, dobre pokrycie Auth/Settings/Analyses; wzorzec `test_*` metody, `RefreshDatabase` |
| API mocking | Laravel `Http::fake` | — | już używany wzorzec dla Gemini (`tests/Unit/Services/Gemini/GeminiClientTest.php`) |
| unit + integration (JS/TS) | none yet | — | see §3 Phase 2 |
| e2e | Laravel Dusk | — | entry point `composer dusk` (`bin/dusk.sh`); requires a file-based SQLite DB (not `:memory:`) and a real queue worker running alongside `php artisan serve`, since the web server and worker are separate OS processes that must see the same rows — see §6.3 |
| accessibility | none | — | poza zakresem — zob. §7 (UI wyłączone z budżetu testowego) |
| (optional) AI-native | not available in current session | n/a | brak Context7/Exa/Playwright MCP podpiętych w tej sesji |

**Stack grounding tools (current session):**
- Docs: none available in current session
- Search: none available in current session (ogólny `WebSearch`/`WebFetch` dostępny, nieużyty do tego wyboru)
- Runtime/browser: none available in current session; checked: 2026-09-28
- Provider/platform: `gh` CLI (zalogowany), `railway` CLI (zalogowany, podpięty do produkcji) — dostępne przez shell, nie jako MCP; checked: 2026-09-28

## 5. Quality Gates

The full set of gates that must pass before a change reaches production.
"Required for §3 Phase N" means the gate is enforced once that rollout
phase lands; before that, the gate is `planned`.

| Gate | Where | Required? | Catches |
|---|---|---|---|
| lint (Pint) | local + CI | required | style drift |
| typecheck (`tsc --noEmit`) | local + CI | planned — required after §3 Phase 2 | frontend type drift ahead of the new e2e layer |
| unit + integration (`composer test`) | local + CI | required | backend logic regressions |
| e2e on critical flow | CI on PR | planned — required after §3 Phase 2; see §6.6 note (`upload-verdict-flow-smoke-test`) | broken upload→verdict path |
| pre-prod manual smoke | between merge + prod | optional | production-only failures (billing, network, real devices) — already the pattern in `upload-clip-get-verdict` Phase 5 |

## 6. Cookbook Patterns

How to add new tests in this project. Each sub-section is filled in once
the relevant rollout phase ships; before that, the sub-section reads
"TBD — see §3 Phase N."

### 6.1 Adding a unit test

- **Location**: `tests/Unit/<Area>/`.
- **Naming**: class-style, `test_*` methods (not Pest).
- **Reference test**: `tests/Unit/Services/Gemini/GeminiClientTest.php`.
- **Run locally**: `composer test` (never bare `phpunit` — clears config cache first).

### 6.2 Adding a Feature/integration test

- **Location**: `tests/Feature/<Area>/`.
- **Mocking policy**: mock only at the external HTTP edge (`Http::fake` for Gemini). `QUEUE_CONNECTION=sync` in tests means job dispatch runs inline — no `Queue::fake()` needed to assert side effects.
- **Reference test**: `tests/Feature/Analyses/UploadClipTest.php`.
- **Run locally**: `composer test`.

### 6.3 Adding an e2e test

- **Tool**: Laravel Dusk. Run via `composer dusk` (`bin/dusk.sh`), never `php artisan dusk` directly — the script swaps in `.env.dusk.local` *before* starting `php artisan serve` and `php artisan queue:work` (not just around the `phpunit` invocation Dusk itself wraps), then runs a real async queue worker against a dedicated file-based SQLite DB (`database/dusk.sqlite`, distinct from the dev DB) so the web server and worker processes — two separate OS processes — see the same rows.
- **External API determinism**: don't call the real Gemini API from an e2e test. Give the client under test a config-overridable base URL (`GeminiClient::apiBase()` → `config('services.gemini.base_url')`) and, in the Dusk env only, point it at a local config-gated stub route (`routes/dusk.php`, guarded by `services.gemini.fake_endpoint`) returning a fixed, deterministic response shaped like the real API.
- **Selectors**: add `data-testid` attributes to the minimum set of elements the test asserts on or waits for, rather than coupling to copy (this app's UI text is Polish). Keep the count small and purposeful, not a blanket pass over every element.
- **Fixtures**: real files Dusk drives through an actual browser file input need to live on disk (unlike PHPUnit's `UploadedFile::fake()`) — under `tests/Browser/fixtures/`.
- **Async flow assertions**: wait for a terminal status (`waitForText()`/`waitUntilMissing()` on the terminal-state selector) with a generous-but-bounded timeout, not a fixed `sleep()` — the timeout only needs to cover queue-pickup latency plus a couple of poll ticks when the external dependency is stubbed.
- **Reference test**: `tests/Browser/UploadVerdictFlowTest.php` (logs in via `loginAs()`, uploads a fixture clip, waits through the frontend's polling loop, asserts the verdict text and the video element's `src`).
- **Run locally**: `composer dusk`.
- **DB isolation between tests**: don't reach for `RefreshDatabase`/`DatabaseMigrations` per-test — a Dusk run's web server and queue worker are separate OS processes from the test runner, so a per-test transaction or migration can't be shared across them. `bin/dusk.sh` resets the Dusk DB once per suite run (`migrate:fresh`), not once per test. Scope assertions by records the test itself just created (e.g. `where('user_id', $user->id)`) rather than assuming a clean slate, the way `UploadVerdictFlowTest.php` does.
- **Resolved** (`upload-verdict-flow-smoke-test`, §3 Phase 2): CI wiring is a deliberate immediate follow-up, not done in this phase — see §5.

### 6.4 Adding an ownership check for a new endpoint

- **Test type**: Feature (integration) for the endpoint; Unit for the policy rule itself.
- **Pattern**: consult `AnalysisPolicy` via `Gate::forUser($request->user())->allows('view', $analysis)`, then `abort_unless(..., 404)` locally in the action (not 403, not `$this->authorize()` — Laravel's default `AuthorizationException` maps to 403, which would leak that a stranger's resource exists; see `AnalysisPolicy`'s docblock and `context/changes/testing-guardrail-ownership-lock/plan.md` Phase 1). A new resource type gets its own policy class following the same `view(User $user, <Model> $model): bool` shape; a new endpoint on an *existing* policied resource just adds the same `Gate::forUser(...)->allows(...)` line.
- **Reference test**: `tests/Feature/Analyses/UploadClipTest.php::test_another_users_analysis_is_not_found_on_show_status_and_clip`, `tests/Feature/Analyses/RetryAnalysisTest.php::test_another_users_analysis_cannot_be_retried` (two-user, cross-user 404 + response-shape + DB-state-untouched assertions), `tests/Unit/Policies/AnalysisPolicyTest.php` (direct rule test, no DB).
- **Resolved** (`testing-guardrail-ownership-lock`, §3 Phase 1): centralized via a real `AnalysisPolicy`, reversing the prior decision to delete it as dead code (`upload-clip-get-verdict` impl-review F5) — this time the controller actually consults it instead of re-typing the condition. S-02/S-03/S-04 (when planned) should reuse this pattern rather than adding a fifth inline `abort_unless` condition.

### 6.6 Per-rollout-phase notes

**§3 Phase 1 — Guardrail & ownership regression lock** (`testing-guardrail-ownership-lock`, 2026-09-28):
- Centralizing `AnalysisPolicy` only works without leaking 404→403 by keeping the controller's own `abort_unless(..., 404)` and having it *consult* the policy via `Gate::forUser(...)->allows(...)`, never `$this->authorize()` (which throws and defaults to 403). Worth remembering before reaching for `authorize()`/`@can` anywhere in this app.
- The frontend guardrail gap (`resources/js/pages/analyses/show.tsx` has no fallback UI for an empty `reasoning`, unlike the `cannot_assess` branch) was identified but deliberately left unfixed — locked by a backend test that documents current pass-through behavior, not fixed, since no JS/TS test runner exists yet to verify a frontend change automatically.
- Found and fixed two unrelated pre-existing flaky tests in `tests/Feature/Analyses/UploadClipTest.php::test_uploads_are_throttled_per_user`: it dispatched the real `AnalyzeClip` job synchronously (`QUEUE_CONNECTION=sync`, no `Bus::fake()`), and lacked the `Cache::flush()` teardown its sibling `AnalyzeClipJobTest` already has — both let shared `array`-cache rate-limiter state leak across tests. Any new Feature test that dispatches `AnalyzeClip` should fake `Bus` (or flush cache in `tearDown()`) unless it specifically needs the real job to run.

**§3 Phase 2 — Upload→verdict flow smoke test** (`upload-verdict-flow-smoke-test`, 2026-09-30):
- §5's e2e gate stays `planned`, not `required`, on purpose. The smoke test itself shipped and passes locally via `composer dusk` (see §6.3, `UploadVerdictFlowTest.php`), but wiring it into `.github/workflows/ci.yml` as a blocking check was explicitly scoped out of this phase ("What We're NOT Doing" in the plan), not overlooked. Decision: land it working/stable locally first and let a brand-new e2e suite's early flakiness get shaken out before it can block unrelated PRs. CI wiring is a deliberate, *immediate* follow-up — not deferred indefinitely.
- Also deliberately not done in this phase (see `plan.md` "What We're NOT Doing"): the stale-poll-response race (a status poll for analysis A landing after navigation to analysis B) is not fixed, only left undisturbed by the test's single linear flow; retry-after-failure has no e2e coverage (backend-layer coverage already exists in `RetryAnalysisTest.php`); the test calls a local stubbed Gemini endpoint, never the real API.

## 7. What We Deliberately Don't Test

Exclusions agreed during the rollout (Phase 2 interview, Q5). Future
contributors should respect these unless the underlying assumption
changes.

- **Auth (Fortify + Google OAuth, stron logowania/rejestracji/2FA)** — sprawdzony starter kit, ma już własne testy w `tests/Feature/Auth/`. Re-evaluate if custom auth logic beyond the starter kit is added. (Source: Phase 2 interview Q5.)
- **Wygląd/UI, snapshoty wizualne** — nieistotne dla tego projektu; produkt oceniany po trafności werdyktu, nie estetyce. Re-evaluate if a design-system pass (`/10x-ui`) is scoped in. (Source: Phase 2 interview Q5.)

## 8. Freshness Ledger

- Strategy (§1–§5) last reviewed: 2026-09-28
- Stack versions last verified: 2026-09-28
- AI-native tool references last verified: 2026-09-28

Refresh (`/10x-test-plan --refresh`) when:

- a new top-3 risk surfaces from the roadmap or archive,
- a recommended tool's `checked:` date is older than three months,
- the project's tech stack changes (new framework, new test runner),
- §7 negative-space no longer matches what the team believes.
