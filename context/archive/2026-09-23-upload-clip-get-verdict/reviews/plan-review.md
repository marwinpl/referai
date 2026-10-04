<!-- PLAN-REVIEW-REPORT -->
# Plan Review: Upload klipu i werdykt AI w jednej sesji

- **Plan**: context/changes/upload-clip-get-verdict/plan.md
- **Mode**: Deep
- **Date**: 2026-09-23
- **Verdict**: REVISE
- **Findings**: 1 critical, 4 warnings, 2 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| End-State Alignment | WARNING |
| Lean Execution | PASS |
| Architectural Fitness | PASS |
| Blind Spots | FAIL |
| Plan Completeness | WARNING |

## Grounding

Grounding: 5/5 paths ✓, 8/8 symbols ✓, brief↔plan ✓. Deep-mode sub-agent additionally confirmed: `response()->file()` supports HTTP Range natively (Symfony `BinaryFileResponse`), `@inertiajs/react@3.7.1`'s `<Form>` exposes `onProgress` directly, `authorize()` failure defaults to 403 (no existing 404-override pattern in repo), no existing `Schedule::`/`services.gemini` usage to collide with.

## Findings

### F1 — retry() nie sprawdza własności analizy

- **Severity**: ❌ CRITICAL
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Blind Spots
- **Location**: Phase 3 — §3 Retry przerwanej analizy i endpoint statusu
- **Detail**: Kontrakt dla `show()`/`status()`/`clip()` jawnie wymaga `$this->authorize('view', $analysis)`. Kontrakt dla `retry()` tego nie wspomina — tylko `isRetryable()`. Bez jawnej autoryzacji dowolny zalogowany user może POST-ować `/analyses/{cudze-id}/retry`, zużywając cudzy limit Gemini/dzienny cap. Narusza NFR prywatności.
- **Fix**: Dodać `$this->authorize('view', $analysis)` na początku `retry()`, tak samo jak w pozostałych trzech akcjach.
- **Decision**: FIXED (mechanizm ostatecznie zmieniony na `abort_unless(...)` po F6, patrz F6)

### F2 — Retry nie pokrywa scenariusza, który sam plan obiecuje

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: End-State Alignment / Blind Spots
- **Location**: Phase 3 §1 (cap) vs §3 (retry); Brief "Blokada dziennego limitu Gemini"
- **Detail**: Decyzja z wywiadu (brief): cap blokuje dopiero wywołanie Gemini, żeby "klip nie ginął — można go przeanalizować ponownie jutro bez ponownego uploadu". `Analysis::isRetryable()` zwraca `true` wyłącznie dla `error_code=interrupted` — `rate_limited`/`daily_cap_exceeded` nie są retryable, więc użytkownik i tak musi wgrać klip od nowa. Obietnica z wywiadu niezaimplementowana.
- **Fix A ⭐ Recommended**: Rozszerzyć `isRetryable()` o `rate_limited` i `daily_cap_exceeded`
  - Strength: Realizuje dokładnie to, co obiecuje decyzja z wywiadu; zero nowego uploadu.
  - Tradeoff: `retry()` musi re-sprawdzić rate limiter, nie tylko dispatchować joba na ślepo.
  - Confidence: HIGH — mechanizm dispatch-na-tym-samym-pliku już istnieje.
  - Blind spot: UI (Faza 4) musi rozróżnić komunikat "przerwany deploy" od "limit wyczerpany, spróbuj jutro" — dziś jeden przycisk.
- **Fix B**: Zostawić jak jest, skorygować obietnicę w brief/roadmapie
  - Strength: Zero dodatkowej pracy w tej fazie.
  - Tradeoff: Realny UX regres względem ustalonej w wywiadzie decyzji.
  - Confidence: MED — poprawne, ale cicho odwraca decyzję z interview.
  - Blind spot: Brak.
- **Decision**: FIXED (Fix A)

### F3 — Limit godzinowy per-user zahardkodowany mimo istniejącego configu

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Plan Completeness
- **Location**: Phase 3 §1 (GeminiRateLimiter)
- **Detail**: Dzienny cap czyta `config('services.gemini.daily_cap')`, ale godzinowy limit per-user jest zahardkodowany jako `10` w `RateLimiter::tooManyAttempts($key, 10)`, mimo że ten sam akapit dodaje `services.gemini.hourly_cap_per_user` właśnie po to.
- **Fix**: `RateLimiter::tooManyAttempts($key, config('services.gemini.hourly_cap_per_user'))`.
- **Decision**: FIXED

### F4 — "Gotowy bez zmian" zaprzecza własnej Fazie 3

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Plan Completeness
- **Location**: Current State Analysis vs Phase 3 §1
- **Detail**: Current State Analysis twierdzi, że `config/queue.php` jest "gotowy do użycia bez zmian". Zweryfikowane: domyślny `retry_after` to 90 (`DB_QUEUE_RETRY_AFTER`, `config/queue.php:43`) — dokładnie tyle co `$timeout` joba (realny E13 dziś). Faza 3 słusznie każe podnieść >180, ale nie mówi którą zmienną/jaką wartość.
- **Fix**: Skorygować Current State Analysis (nie jest "bez zmian") i podać konkretnie: `DB_QUEUE_RETRY_AFTER=200` w `.env`/`.env.example`.
- **Decision**: FIXED

### F5 — Format błędu "dysk pełny" niezgodny z założeniem UI o `InputError`

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Blind Spots
- **Location**: Phase 1 §3 (store) vs Phase 4 §3 (create.tsx)
- **Detail**: Faza 1: dysk >90% → "422 z komunikatem". Faza 4 zakłada, że błędy walidacji renderują się przez istniejący `InputError`, który czyta Inertia'owy współdzielony prop `errors` — wypełniany tylko przy `ValidationException` (lub równoważnym), nie przy gołym `abort(422, ...)`.
- **Fix**: Faza 1 rzuca `ValidationException::withMessages(['clip' => '...'])` zamiast `abort(422, ...)`.
- **Decision**: FIXED

### F6 — Dwa niezdecydowane mechanizmy dla 404-zamiast-403

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Plan Completeness
- **Location**: Phase 1 §3 (AnalysisPolicy)
- **Detail**: Kontrakt podaje dwie opcje bez decyzji ("override w bootstrap/app.php albo lokalny abort(404)"). Zweryfikowane: repo nie ma dziś żadnego istniejącego wzorca "brak dostępu → 404" do naśladowania.
- **Fix**: Zdecydować teraz — lokalny `abort_unless($ownership, 404)` per-akcja (prostsze niż globalny override, który wpłynąłby na wszystkie przyszłe policy, w tym S-02/S-03).
- **Decision**: FIXED

### F7 — `show()` Inertia props nie sprecyzowane

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Plan Completeness
- **Location**: Phase 1 §3
- **Detail**: `Inertia::render('analyses/show', [...])` — `[...]` nie mówi, co trafia jako initial props.
- **Fix**: Sprecyzować: przekazać zserializowany `$analysis` (status, verdict, reasoning, law_reference, cannot_assess_reason, retryable) jako initial prop `analysis`.
- **Decision**: FIXED
