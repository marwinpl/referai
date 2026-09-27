<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Upload klipu i werdykt AI w jednej sesji

- **Plan**: context/changes/upload-clip-get-verdict/plan.md
- **Scope**: Full plan (phases fully completed only)
- **Reviewed phases**: 1, 2, 3, 4
- **Date**: 2026-09-23
- **Verdict**: NEEDS ATTENTION
- **Findings**: 0 critical, 5 warnings, 5 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | WARNING |
| Scope Discipline | WARNING |
| Safety & Quality | WARNING |
| Architecture | PASS |
| Pattern Consistency | WARNING |
| Success Criteria | PASS |

## Success Criteria — re-verified live

- `composer test`: 64 passed, 13 skipped, 0 failed
- `php artisan migrate:status`: `2026_09_23_120000_create_analyses_table` — Ran
- `vendor/bin/pint --test`: passed
- `npm run build`: succeeded
- `npx tsc --noEmit`: no errors
- Manual Progress rows for Phases 1-4 (1.6-1.8, 2.5, 3.4-3.5, 4.4-4.6) all `[x]` with commit SHAs and, for the ones involving real external state, inline evidence notes (e.g. live Gemini 402 handling, live 403 on non-retryable retry) — not rubber-stamped.

## Findings

### F1 — Brak throttle na /analyses (upload) i /analyses/{id}/retry

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Safety & Quality
- **Location**: routes/web.php:16,20
- **Detail**: Repo ma ugruntowany wzorzec throttle na endpointach podatnych na nadużycia (`FortifyServiceProvider.php:89-93`, `RateLimiter::for('login', ...)`), ale `analyses.store`/`analyses.retry` go nie używają. `GeminiRateLimiter` chroni koszt AI, ale nic nie chroni dysku/kolejki przed wieloma uploadami zanim nieatomowy próg 90% dysku zadziała.
- **Fix**: Dodać named limiter (`RateLimiter::for('analyses-upload', ...)` w `AppServiceProvider`, wzorem `login`) i `throttle:` middleware na `analyses.store`/`analyses.retry`.
  - Strength: Ten sam wzorzec co reszta repo, mała zmiana.
  - Tradeoff: Trzeba wybrać konkretny limit — decyzja produktowa.
  - Confidence: HIGH — wzorzec 1:1 z FortifyServiceProvider.
  - Blind spot: Wartość limitu nie jest ustalona w PRD/planie.
- **Decision**: PENDING

### F2 — GeminiRateLimiter: check-then-hit nie jest atomowy

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Safety & Quality
- **Location**: app/Services/Gemini/GeminiRateLimiter.php
- **Detail**: `tooManyAttempts()` (odczyt) i `hit()` (zapis) osobno — przy równoległych workerach możliwy TOCTOU przekraczający limit o (współbieżność−1). Dziś jeden worker, ryzyko niskie.
- **Fix**: `RateLimiter::attempt()` (atomowy check+hit) zamiast osobnych wywołań.
- **Decision**: PENDING

### F3 — Dedup uploadu: wyścig bez blokady/unique constraint

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Safety & Quality
- **Location**: app/Http/Controllers/AnalysisController.php:39-43
- **Detail**: Dedup-check to zwykły SELECT bez blokady, indeks nie jest unique. Dwa równoległe identyczne uploady mogą oba przejść check. Rate limiter i tak ogranicza całkowity koszt.
- **Fix A ⭐ Recommended**: Zaakceptować jako znane, ograniczone ryzyko, bez zmian kodu.
  - Strength: Zero dodatkowej złożoności; okno wąskie.
  - Tradeoff: Rzadki podwójny zapis/koszt pozostaje możliwy.
  - Confidence: MED — brak danych o realnej częstości.
  - Blind spot: Brak.
- **Fix B**: Transakcja + `lockForUpdate()` wokół dedup-check + insert.
  - Strength: Zamyka wyścig całkowicie.
  - Tradeoff: Blokada na SQLite mogłaby serializować uploady pod obciążeniem.
  - Confidence: MED — niezmierzone na tym stacku.
  - Blind spot: Wpływ na przepustowość.
- **Decision**: PENDING

### F4 — Wyścig: sweep osieroconych plików vs. zapis wiersza, niekorygowalny dead-end

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Safety & Quality
- **Location**: app/Http/Controllers/AnalysisController.php:59-72 vs app/Console/Commands/SweepOrphanClips.php
- **Detail**: Plik zapisywany przed wierszem `Analysis`. Cotygodniowy sweep mógłby (astronomicznie rzadko) usunąć plik w tym oknie; wynikowy `error_code=gemini_invalid_response` nie jest w `isRetryable()` — user utyka bez retry.
- **Fix A ⭐ Recommended**: Odwrócić kolejność — najpierw wiersz `Analysis`, potem plik, potem update `path`.
  - Strength: Zamyka klasę problemu całkowicie.
  - Tradeoff: Dwa zapisy do bazy zamiast jednego.
  - Confidence: MED — niewielka zmiana, nie przetestowana tu.
  - Blind spot: Czy `path` powinien być tymczasowo nullable.
- **Fix B**: Zostawić kolejność, dodać próg czasowy w sweep (pomijaj pliki nowsze niż 1h).
  - Strength: Minimalna zmiana, jedna linia.
  - Tradeoff: Nie zamyka wyścigu teoretycznie.
  - Confidence: HIGH — sprawdzony wzorzec.
  - Blind spot: Brak.
- **Decision**: PENDING

### F5 — AnalysisPolicy: martwy kod, dwa źródła prawdy dla ownership

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Pattern Consistency
- **Location**: app/Policies/AnalysisPolicy.php
- **Detail**: Policy istnieje, ale nieużywana — 4 identyczne `abort_unless` w kontrolerze duplikują tę samą logikę, powiązane tylko komentarzem.
- **Fix**: Usunąć `AnalysisPolicy` albo podłączyć ją przez `Gate`/`authorize()` zamiast duplikować logikę.
- **Decision**: PENDING

### F6 — Migracja: `model`/`prompt_version` nullable, nie w dosłownym kontrakcie planu

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Plan Adherence
- **Location**: database/migrations/2026_09_23_120000_create_analyses_table.php:31-32
- **Detail**: Poprawna, udokumentowana adaptacja — Faza 1 nie wypełnia tych pól, robi to Faza 3.
- **Fix**: brak — informacyjne.
- **Decision**: PENDING

### F7 — `show.tsx` używa `Spinner`, nie nowego `Progress`

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Plan Adherence
- **Location**: resources/js/pages/analyses/show.tsx
- **Detail**: Rozsądna substytucja (indeterminate lepiej pasuje niż determinate bar); `Progress` używany tylko w formularzu.
- **Fix**: brak.
- **Decision**: PENDING

### F8 — Niezaplanowane pliki: `bootstrap/app.php`, `dashboard.tsx`

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Scope Discipline
- **Detail**: Oba uzasadnione i udokumentowane w commit message Fazy 4 (naprawa blokującego bugu infra + reachability featureu).
- **Fix**: brak.
- **Decision**: PENDING

### F9 — `SweepOrphanClips`: nieograniczony `pluck()` wszystkich ścieżek

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Safety & Quality
- **Location**: app/Console/Commands/SweepOrphanClips.php:28
- **Detail**: Nieistotne przy MVP-owej skali.
- **Fix**: brak pilny.
- **Decision**: PENDING

### F10 — `GeminiClient`: stały 10s backoff, brak odczytu `Retry-After`

- **Severity**: 👁️ OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Safety & Quality
- **Location**: app/Services/Gemini/GeminiClient.php:369-375
- **Detail**: Dzienny/godzinowy cap to główna linia obrony przed throttlingiem.
- **Fix**: brak pilny.
- **Decision**: PENDING
