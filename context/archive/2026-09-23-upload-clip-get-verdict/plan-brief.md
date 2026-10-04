# Upload klipu i werdykt AI w jednej sesji — Plan Brief

> Full plan: `context/changes/upload-clip-get-verdict/plan.md`

## What & Why

Gracz wgrywa krótki klip spornej akcji i w tej samej sesji dostaje werdykt AI (faul kontaktowy / nie faul) z uzasadnieniem odwołującym się do przepisów. To S-01 w `context/foundation/roadmap.md` — gwiazda przewodnia milestone'u M-1, jedyny przepływ wprost odpowiadający głównemu kryterium sukcesu z PRD. Foldery meczów (FR-005–008) świadomie zostają poza tym planem.

## Starting Point

Działający szkielet Laravel 13 + Inertia/React z pełnym auth (Fortify + Google OAuth) i infrastrukturą (Railway, CI, health check, korelacja logów). Zero kodu domenowego — brak modeli poza `User`, brak `app/Services`/`app/Jobs`, brak dysku na klipy. `context/changes/deployment/deployment-plan.md` (Fazy 4–5) już rozstrzygnął większość decyzji projektowych dla tego featureu; ten plan je formalizuje, minus foldery.

## Desired End State

Zalogowany gracz wgrywa klip, trafia na `/analyses/{id}`, widzi polling statusu, a po zakończeniu — werdykt, uzasadnienie, przepis i odtwarzacz wideo z klipem. Cudzy klip pod tym URL zwraca 404.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
| --- | --- | --- | --- |
| Zakres folderów | Odłożone do S-03 | S-01 zostaje najmniejszym przepływem weryfikującym trafność werdyktu (main_goal: quality) | Plan |
| Dedup | sha256 + okno 10 min, w zakresie | Tanie do zbudowania, chroni przed podwójnym kosztem Gemini | Plan |
| Weryfikacja produkcyjna | Osobna Faza 5 w tym planie | Feature nie jest gotowy bez realnego testu na Railway+Gemini | Plan |
| Przycisk "spróbuj ponownie" | Tylko `failed(interrupted)` | Inne błędy (Gemini 429, zły JSON) zwykle powtórzą się przy retry | Plan |
| Korelacja logów | `analysis_id` dodany teraz | `deployment-plan.md` odkładał to "do czasu aż Faza 4/5 powstaną" — to ten moment | Plan |
| Snapshot przed migracją | Brak — same odwracalne migracje | Zgodne z zaakceptowanym w `runbook.md` ryzykiem braku backupów | Plan |
| Głębokość testów automatycznych | Tylko E4, E9, E10, E11, E15 | Reszta mechanizmów budowana, ale bez dedykowanego testu na start (budżet czasu) | Plan |
| Blokada dziennego limitu Gemini | Blokuje wywołanie Gemini, nie upload | Klip nie ginie, można przeanalizować ponownie bez re-uploadu | Plan |
| URL wyniku | Dedykowany `/analyses/{id}` | Przetrwa odświeżenie strony na słabym LTE po meczu | Plan |
| Schemat danych, walidacja, klient Gemini, maszyna stanów, reaper, cost caps | Jak w `deployment-plan.md` Faza 4/5 | Już rozstrzygnięte 2026-09-21, ten plan je formalizuje | Research |

## Scope

**In scope:** upload klipu, prywatny storage, `GeminiClient` (inline + Files API), job asynchroniczny z maszyną stanów, reaper, rate limiting (per-user + dzienny cap), retry przerwanych analiz, UI upload+wynik z pollingiem, `gemini:ping`, `analyses:eval-verdicts`, weryfikacja produkcyjna.

**Out of scope:** foldery meczów (S-03/S-04), historia/przegląd analiz (S-02), maile, publiczne udostępnianie, pełna automatyzacja testów dla 9 z 17 przypadków skrajnych (mechanizm budowany, test — nie).

## Architecture / Approach

Upload → walidacja+dedup+zapis na dysku `clips` → wiersz `Analysis` (`pending`) → dispatch `AnalyzeClip` job (biegnie w już działającym `queue:work`, więc nie blokuje HTTP) → `GeminiRateLimiter` → `GeminiClient::analyze()` → maszyna stanów `pending→processing→succeeded|failed|cannot_assess` → UI polluje `/analyses/{id}/status` co 2s. Reaper co minutę zamyka przerwane analizy (`interrupted`), jedyny retryable stan.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Model danych + storage | Tabela `analyses`, dysk `clips`, walidacja, dedup, serwowanie z policy, monitor dysku | Root-owned wolumen — bootstrap dysku wymaga jawnego `mkdir`/`chown` |
| 2. Klient Gemini | `GeminiClient`, prompt, `gemini:ping` | Guardrail: brak uzasadnienia = zawsze `failed`, nigdy sam werdykt |
| 3. Async pipeline | Job, maszyna stanów, reaper, rate limity, retry | SQLite WAL — żadnej transakcji wokół wywołania HTTP do Gemini |
| 4. UI | Formularz uploadu + strona wyniku z pollingiem | Brak gotowego komponentu progress bar w repo — trzeba dodać |
| 5. Ewaluacja + produkcja | `analyses:eval-verdicts`, pełna weryfikacja na Railway | Billing Gemini (Tier 1) musi faktycznie działać, nie tylko mieć klucz |

**Prerequisites:** `GEMINI_API_KEY` ustawiony lokalnie i w Railway (zrobione 2026-09-23, deploy w trakcie); billing Tier 1 do potwierdzenia w Fazie 5.
**Estimated effort:** 5 faz, każda z automatyczną + manualną weryfikacją — bez estymat czasowych (roadmap i ten plan świadomie ich nie zawierają).

## Open Risks & Assumptions

- Billing Gemini Tier 1 nie jest jeszcze formalnie potwierdzony jako aktywny (tylko klucz jest ustawiony) — `gemini:ping` w Fazie 5 to pierwsza realna weryfikacja.
- 9 z 17 przypadków skrajnych ma zbudowany mechanizm, ale nie ma automatycznego testu na start (decyzja o priorytecie czasu) — regresje w tych ścieżkach nie zostaną złapane automatycznie.
- Prompt `resources/prompts/foul_v1.md` wymaga treści merytorycznej (wyimek przepisów o faulach) — jeśli nie jest jeszcze dostarczona, Faza 2 zostawia miejsce do uzupełnienia.

## Success Criteria (Summary)

- Zalogowany gracz wgrywa klip i w tej samej sesji widzi werdykt z uzasadnieniem (US-01)
- Cudzy klip nie jest dostępny pod żadnym URL (prywatność, NFR)
- Realny klip na produkcji Railway kończy się werdyktem w rozsądnym czasie, zweryfikowane ręcznie
