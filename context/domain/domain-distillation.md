---
artifact: domain-distillation
created: 2026-10-09
repo_root: /Users/marwin/projects/10xdevs
code_scope: .
head: 588f231
dirty: .claude/.10x-cli-manifest.json, CLAUDE.md, context/changes/manage-match-folders/plan.md, context/foundation/roadmap.md, resources/js/pages/analyses/index.tsx, context/changes/clarify-ai-verdicts/ (in-progress change, phases 1-2 committed, phase 3 staged/uncommitted), context/changes/refactor-opportunities/ (untracked)
path_alias: none
documents: 3 requirements, 11 narrative (8 read in full, 3 titled/skimmed), 1 reference, 4 engineering
previous: none
evidence: context/domain/evidence/
glossary: context/domain/glossary.md
---

# Domain distillation: ReferAI

## Summary

ReferAI rozstrzyga sporne kontakty w amatorskiej piłce nożnej: gracz wgrywa krótki
klip, model AI (Gemini) wydaje werdykt "faul kontaktowy" / "nie faul" z
uzasadnieniem, w ramach jednej sesji. To jedyny Core subdomain — wszystko inne
(foldery meczów, limity/koszty Gemini, cykl życia plików na dysku) jest
Supporting lub Generic. Na 19 terminów Core/Supporting z dokumentów, 1 (encja
"sporna akcja" — sam kontestowany incydent, odróżniony od pliku klipu) jest
**missing in code**; 1 dodatkowy termin (`error_code`) jest w kodzie, ale
dokumentowany tylko w narrative, nigdy w wymaganiach. Najsilniejszy dryf: PRD
(wersja z 2026-09-19) dopuszcza odmowę werdyktu przy niejednoznaczności, ale
nowsza decyzja zmiany `clarify-ai-verdicts` (2026-10-08) — już wdrożona w
kodzie — zawęża odmowę tylko do fizycznie niemożliwych do oceny klipów i
wymusza zawsze best-guess + confidence; PRD nie zostało zaktualizowane. #1 w
rankingu to nie dryf, a strukturalne ryzyko: reguła prywatności z PRD
("żadna inna osoba nie ma domyślnego dostępu do klipu") jest dziś w pełni
pilnowana, ale zduplikowana ręcznie w 4 miejscach bez jednego źródła prawdy —
sam kod ostrzega, że trzeba je synchronizować. Dryf: 1 fix:docs, 1 fix:decision,
0 fix:code. Otwarte pytania: 2.

## Ubiquitous language

| id | term | kind | definition (quoted) | source | in code (path:line) or **missing in code** | other names in code |
| --- | --- | --- | --- | --- | --- | --- |
| T-01 | Gracz | role | "Amatorski gracz z lokalnej ligi / grupy znajomych (...) bez dostępu do oficjalnego sędziego." | `context/foundation/prd.md:26` | `app/Models/User.php`; `user_id` FK na obu domenowych tabelach | `User`, `$request->user()` |
| T-02 | Klip (wideo) | entity | "Gracz może wgrać krótki klip wideo spornej akcji." | `context/foundation/prd.md:67` (FR-002) | brak własnego typu — żyje jako kolumny `analyses.path/mime/size/sha256` (`database/migrations/2026_09_23_120000_create_analyses_table.php:14-18`) + dysk `clips` (`app/Http/Controllers/AnalysisController.php:81`) | "clip" (reference doc), "Klip wideo" / "Wgraj klip" (UI) |
| T-03 | Sporna akcja | value | "zalogowany gracz posiadający krótki klip wideo spornej akcji" | `context/foundation/prd.md:44` | **missing in code** (szukano: `app/`, `resources/js/pages`, `resources/js/lib`, `routes/`, `database/migrations`, `resources/prompts` — zero trafień na "sporna/incydent/dispute/incident") | — |
| T-04 | Werdykt | value | "Wyjściem jest werdykt — \"faul kontaktowy\" albo \"nie faul\" — wraz z tekstowym uzasadnieniem..." | `context/foundation/prd.md:91` | `GeminiVerdictResult` (`app/Services/Gemini/GeminiVerdictResult.php:10`); `analyses.verdict` | "verdict" |
| T-05 | Faul kontaktowy | value | "ocenia, czy zarejestrowana na klipie akcja kontaktowa (wślizg, popchnięcie, gra ręką) stanowi faul" | `context/foundation/prd.md:89` | `GeminiVerdictResult::STATUS_FOUL` (`GeminiVerdictResult.php:12`) | "Faul" (UI, `resources/js/pages/analyses/index.tsx:85`), `"foul"` (EN, `resources/eval/README.md:19`) |
| T-06 | Nie faul | value | "werdykt (faul kontaktowy / nie faul)" | `context/foundation/prd.md:31` | `GeminiVerdictResult::STATUS_NO_FOUL` (`GeminiVerdictResult.php:14`) | "Brak faulu" (UI — nie dosłowne "nie faul"; `resources/js/pages/analyses/show.tsx:149`), `"no_foul"` (EN, `resources/eval/README.md:23`) |
| T-07 | Uzasadnienie | value | "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo \"faul\"/\"nie faul\" bez wyjaśnienia." | `context/foundation/prd.md:37` | `analyses.reasoning`; `GeminiVerdictResult::$reasoning` (`GeminiVerdictResult.php:49`) | "reasoning" |
| T-08 | Przepis | value | "...z tekstowym uzasadnieniem odwołującym się do przepisów gry" | `context/foundation/prd.md:31` | `analyses.law_reference`; `GeminiVerdictResult::$lawReference` (`GeminiVerdictResult.php:50`) | "law_reference" |
| T-09 | Sędzia | role | "nie mają bezstronnego sposobu rozstrzygania spornych akcji na boisku" (brak sędziego — problem, nie rola systemu) | `context/foundation/prd.md:20` | w kodzie jako rola AI, nie człowieka: "Jesteś sędzią oceniającym pojedynczy, krótki klip wideo..." (`resources/prompts/foul_v2.md:16`) — znaczenie przesunięte z "brakującej osoby" (dokumenty) na "persona modelu" (prompt); nie sprzeczność, ale warto odnotować | — |
| T-10 | Folder meczu | entity | "Gracz może utworzyć folder reprezentujący mecz (...) podczas wgrywania klipu..." | `context/foundation/prd.md:73` (FR-005) | `MatchFolder` (`app/Models/MatchFolder.php:12`); `match_folders` table | "Folder meczowy" (UI, `create.tsx:120`), "Bez folderu" dla grupy null (`index.tsx:250`) |
| T-11 | Historia (analiz) | value/view | "Gracz może przeglądać historię swoich wcześniejszych analiz (klipy + werdykty)." | `context/foundation/prd.md:71` (FR-004) | brak własnego typu — tytuł strony/linku: `resources/js/pages/analyses/index.tsx:228`, `resources/js/pages/dashboard.tsx:17` | "Historia analiz" |
| T-12 | Analiza | entity | j.w. (para klip+werdykt jako jedna jednostka historii) | `context/foundation/prd.md:71`; lifecycle w `context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:40` | `Analysis` (`app/Models/Analysis.php:11`); `analyses` table | "Analysis" |
| T-13 | Pewność | measure | "gives Gemini always commit to a foul/no_foul verdict with a confidence percentage" | `context/changes/clarify-ai-verdicts/plan-brief.md:9-10` | `analyses.confidence decimal(4,3)`; `GeminiVerdictResult::$confidence` (`GeminiVerdictResult.php:51`); `LOW_CONFIDENCE_THRESHOLD=0.5` (`resources/js/lib/analysis-copy.ts:40`) | "confidence", "Pewność:" / "Niska pewność" (UI) |
| T-14 | cannot_assess (+ reason) | state/value | "too_long/unclear/out_of_scope/no_contact_visible" jako wyliczone powody | `context/changes/clarify-ai-verdicts/plan-brief.md:18` | `Analysis::STATUS_CANNOT_ASSESS` (`app/Models/Analysis.php:21`); `GeminiVerdictResult::CANNOT_ASSESS_TOO_LONG/OUT_OF_SCOPE/NO_CONTACT_VISIBLE/UNCLEAR` (`GeminiVerdictResult.php:18-32`) | "Nie można ocenić" (badge), "Nie udało się ocenić tego klipu." (tekst) — dwie różne etykiety dla tego samego stanu w dwóch miejscach UI |
| T-15 | Guardrail (werdykt+uzasadnienie) | policy | "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo \"faul\"/\"nie faul\" bez wyjaśnienia." | `context/foundation/prd.md:37` | `GeminiClient::buildResult()` — kod cytuje PRD wprost w komentarzu: "// Guardrail (PRD): never return a foul/no_foul verdict without reasoning" (`app/Services/Gemini/GeminiClient.php:324-328`) | — |
| T-16 | Błąd analizy (error_code) | value | brak w wymaganiach — tylko narrative | `context/changes/clarify-ai-verdicts/plan-brief.md:19-20` | `Analysis::ERROR_INTERRUPTED/RATE_LIMITED/DAILY_CAP_EXCEEDED/GEMINI_UNAVAILABLE/GEMINI_INVALID_RESPONSE` (`app/Models/Analysis.php:23-31`) | — |
| T-17 | Duplikat uploadu (dedup okno) | value | "ten sam plik w ciągu 10 min nie tworzy drugiej analizy" — tylko narrative | `context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:22` | `AnalysisController.php:43-51` (sha256 + `created_at >= now()-10min`) | — |
| T-18 | Własność (ownership/prywatność) | policy | "Wgrany klip jest widoczny wyłącznie dla gracza, który go wgrał — żadna inna osoba nie ma do niego domyślnego dostępu." | `context/foundation/prd.md:85` | `AnalysisPolicy::view()` (`app/Policies/AnalysisPolicy.php:22-25`), `MatchFolderPolicy` (`:20-28`), `scopeOwnedBy()` na obu modelach | — |
| T-19 | Przewaga gry / wyraźna szansa na gola / intencja zawodnika | value (explicit non-goal) | "Nie oceniamy sytuacji spoza fauli kontaktowych (...) są poza zakresem MVP." | `context/foundation/prd.md:100` | **missing in code — prawidłowo** (non-goal honorowany; brak wzmianek w `app/`, promptach, UI) | — |

Razem w dokumentach: ~17 wierszy terminów + 1 thesis ("North star / gwiazda
przewodnia", `context/foundation/roadmap.md:40` — nie liczony). Po scaleniu z
10 konceptami z kodu: **19 terminów Core/Supporting** w tabeli powyżej.
Missing-in-code: **1** rzeczywisty (T-03, entity), **1** poprawnie nieobecny
z projektu (T-19, non-goal). Generic/peryferyjne terminy kodu (liczone, nie
wypisane): ~8 — bookkeeping `prompt_version`/`model`, progi monitoringu dysku
(`ClipDiskUsage`), zamiatanie osieroconych klipów, reaping martwych analiz,
Gemini connectivity ping, HTTP throttle uploadu, mechanika Files API
(upload/poll/delete), etykiety harnessu eval.

Code-only koncepty (nie w próbce dokumentów): **limit Gemini / rate limit**
(`GeminiRateLimiter`, `app/Services/Gemini/GeminiRateLimiter.php:14`) —
*not in the docs sample* (żaden z 3 dokumentów requirements go nie wymienia).

## Multiple meanings and context boundaries

| id | word | meaning A (context, source) | meaning B (context, source) | suggested names |
| --- | --- | --- | --- | --- |
| B-01 | `status` | Stan pipeline'u analizy: pending/processing/succeeded/failed/cannot_assess, na `Analysis::$status` — kontekst orkiestracji zadania (`app/Models/Analysis.php:13-21`) | Wynik oceny modelu: foul/no_foul/cannot_assess, na `GeminiVerdictResult::$status` — kontekst werdyktu AI (`app/Services/Gemini/GeminiVerdictResult.php:12-16`); mapowane warunkowo jedno na drugie w `AnalyzeClip::applyResult()` (`app/Jobs/AnalyzeClip.php:78-81`) | Pipeline-status zostaje `status`; wynik modelu nazwać np. `verdict_status` lub `outcome`, żeby nie dzielić nazwy między dwiema strukturami |
| B-02 | `cannot_assess_reason = unclear` | Kontekst systemowy: Gemini zablokował odpowiedź (`blockReason`/`finishReason=SAFETY`) — ustawiane przez `GeminiClient::cannotAssessResult()` (`GeminiClient.php:295-304`) | Kontekst historyczny: wiersz sprzed zmiany `clarify-ai-verdicts`, gdy model sam wybierał "niepewny" werdykt — udokumentowane w komentarzu kodu (`resources/js/lib/analysis-copy.ts:14-17`, `comment`) | Rozdzielić na `blocked` (bezpieczeństwo) i zachować `unclear` tylko dla historycznych wierszy, albo dodać pole `source` |
| B-03 | "Duplikat nazwy folderu" | Kontekst tworzenia (podczas uploadu klipu): dopasowanie case-insensitive = **dołącz do istniejącego**, nigdy błąd — `AnalysisController.php:204-225`, `resolveMatchFolderId()` | Kontekst zmiany nazwy: dopasowanie case-insensitive = **odrzuć** walidacją — `app/Http/Requests/UpdateMatchFolderRequest.php:36-57` | Oba stany są zamierzone (różne operacje); nazwać wprost w dokumentacji jako "reguła tworzenia" vs "reguła zmiany nazwy", żeby nie czytać ich jako tę samą regułę |

## Subdomains

| subdomain | class | concepts | why (goal quote, or description and usage) |
| --- | --- | --- | --- |
| Ocena spornej akcji (werdykt AI) | **Core** | T-02–T-09, T-13, T-14, T-15, T-19 | Primary success criterion produktu wprost o tym: "Zalogowany gracz może wgrać klip wideo spornej akcji i w ramach jednej sesji otrzymać werdykt (...) wraz z tekstowym uzasadnieniem" (`context/foundation/prd.md:31`) |
| Organizacja klipów w foldery meczu | Supporting | T-10, T-11 | Potrzebne i specyficzne dla tego produktu (FR-005–008), ale własny Socratic-rozstrzygnięcie w PRD mówi, że dodane "bez kontrargumentu uznanego za rozstrzygający" — nie jest to powód istnienia produktu, tylko rozszerzenie historii o grupowanie (`context/foundation/prd.md:76`) |
| Koszt i dostępność Gemini (limity, retry, klasyfikacja błędów) | Supporting | T-16, limit Gemini (code-only) | Potrzebne wyłącznie dlatego, że produkt płaci za zewnętrzne, limitowane API — nic z tego nie jest widoczne w success criteria PRD; to koszt integracji, nie wartość dla gracza |
| Cykl życia klipów na dysku (sweep, monitoring, dedup) | Supporting/Generic | T-17, monitoring dysku (code-only) | Operacyjna higiena pliku binarnego — rozwiązywana tak samo w każdej aplikacji przechowującej duże pliki użytkownika; dedup (T-17) jest jedynym elementem specyficznym dla domeny (zapobiega powtórnej, płatnej analizie tego samego klipu) |
| Własność / kontrola dostępu | Generic | T-18 | Standardowy wzorzec per-user row-level authorization — biblioteka lub framework robiłby to tak samo; specyficzne dla domeny jest tylko to, *co* chroni (prywatność klipu, T-02), nie *jak* |
| Logowanie / konta (OAuth, 2FA, passkeys) | Generic | — (poza zakresem kodu, wykluczone w `0-sources.md`) | Scaffolding uwierzytelniania — generyczne, bez wpływu na ocenę faulu |

## Invariants and policies

| id | candidate | invariant (quoted) | source | status | guarded at | gap |
| --- | --- | --- | --- | --- | --- | --- |
| R-01 | Guardrail werdyktu | "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo \"faul\"/\"nie faul\" bez wyjaśnienia." | `context/foundation/prd.md:37` | **enforced** | hard (app) — `GeminiClient::buildResult()` rzuca `GeminiInvalidResponseException` gdy `reasoning` puste dla foul/no_foul (`app/Services/Gemini/GeminiClient.php:324-328`); jedyny konstruktor `GeminiVerdictResult` w kodzie | — |
| R-02 | Confidence wymagane dla werdyktu | "Required whenever status is foul/no_foul (...) Never show a verdict with no reliability signal" | `context/changes/clarify-ai-verdicts/plan-brief.md:43` | **enforced** | hard (app) — `GeminiClient.php:335-340`, ten sam jedyny konstruktor | — |
| R-03 | Prywatność klipu (własność) | "Wgrany klip jest widoczny wyłącznie dla gracza, który go wgrał — żadna inna osoba nie ma do niego domyślnego dostępu." | `context/foundation/prd.md:85` | **enforced** | hard (app) — `AnalysisPolicy::view()` + `abort_unless(...,404)` na każdej akcji kontrolera (`app/Http/Controllers/AnalysisController.php:138,151,163,177`); lista: `Analysis::scopeOwnedBy()` (`app/Models/Analysis.php:64-67`) | **brak jednego źródła prawdy** — reguła zduplikowana w ≥4 miejscach (2 Policy + 2 `scopeOwnedBy()`), kod sam to nazywa "do zsynchronizowania ręcznie" (`AnalysisPolicy.php:9-19`, komentarz) → patrz D-rank #1 |
| R-04 | Usunięcie folderu nie usuwa klipów | "Usunięcie folderu nie usuwa przypisanych klipów — wracają do ogólnej historii bez przypisania do folderu." | `context/foundation/prd.md:61` | **enforced** | hard (data) — `analyses.match_folder_id` FK z `nullOnDelete` (`database/migrations/2026_10_06_120100_add_match_folder_id_to_analyses_table.php:16`) | — |
| R-05 | Retry tylko dla błędów przejściowych | (narrative, patrz Stale documents — aktualna lista 3 kodów) | `app/Models/Analysis.php:74-81` (`isRetryable()`) | **enforced** | hard (app) — `abort_unless($analysis->isRetryable(), 403, ...)` (`AnalysisController.php:178`); UI (`show.tsx:197`) tylko duplikuje, serwer re-weryfikuje | — |
| R-06 | Unikalność nazwy folderu meczowego (per user) | "Rename duplicate names: Reject with a validation error, never merge" | `context/changes/manage-match-folders/plan-brief.md:35` | **declared** | soft — sprawdzane tylko przy `match-folders.update` (`app/Http/Requests/UpdateMatchFolderRequest.php:36-57`); przy tworzeniu nowego folderu podczas uploadu reguła nie istnieje — tylko lookup-or-create (`AnalysisController.php:204-225`) | brak unikalnego indeksu w bazie (`database/migrations/2026_10_06_120000_create_match_folders_table.php:14-21` ma tylko `index`, nie `unique`); kod sam nazywa to przyjętą dziurą ("an accepted gap", `AnalysisController.php:201-203`) |
| R-07 | Limit zajętości dysku przy uploadzie | (reguła operacyjna, bez cytatu z dokumentów — code-only) | `app/Http/Controllers/AnalysisController.php:53-59` | **declared** | soft — sprawdzane tylko w `store()`; `retry()` tego nie powtarza (`AnalysisController.php:175-194`) — ale `retry()` nie zapisuje nowego pliku na dysk, więc brak powtórnego sprawdzenia nie zwiększa realnego ryzyka (inference) | brak sprawdzenia na `retry()`, niski rzeczywisty wpływ |

**Code-only rules** (reguła widoczna tylko w kodzie, nigdzie nieopisana w dokumentach):

- `GeminiClient::buildResult()` (`GeminiClient.php:342-346`) **przeciwstawia się własnemu wzorcowi** dwa wiersze wyżej: `reasoning`/`confidence` brakujące → `GeminiInvalidResponseException` (ostre odrzucenie), ale `cannot_assess_reason` poza enumem `CANNOT_ASSESS_REASONS` → **silently corrects** do `CANNOT_ASSESS_UNCLEAR`, bez logu, bez błędu. Ta sama funkcja, dwa różne traktowania nieprawidłowego wejścia. (patrz Ranking #2)
- Limity Gemini (`GeminiRateLimiter`) są sprawdzane *wyłącznie* wewnątrz `AnalyzeClip::handle()`, nigdy przy samym uploadzie — jawnie zamierzone (komentarz `GeminiRateLimiter.php:8-13`), zabezpieczone osobno innym throttle'em HTTP (`throttle:analyses-upload`, 10/min, `routes/web.php:18,22`) — nie finding, bo druga warstwa istnieje.
- Rząd `Analysis` jest tworzony *przed* zapisem pliku na dysk, celowo, jako obrona przed wyścigiem z `clips:sweep-orphans` (`AnalysisController.php:63-67`, komentarz) — zamierzona nieatomowość, nie błąd.

## Model vs code drift

| id | the documents say (newest) | the code does | evidence (path:line) | consequence | fix: code / docs / decision |
| --- | --- | --- | --- | --- | --- |
| D-01 | PRD (2026-09-19, v2): "Jeśli klip jest zbyt długi, nieczytelny lub poza zakresem oceny, aplikacja komunikuje to zamiast zwracać niepewny werdykt" — dopuszcza odmowę werdyktu przy samej niejednoznaczności (`context/foundation/prd.md:51`) | Prompt i walidacja wymuszają werdykt foul/no_foul + confidence nawet przy niepewności; `cannot_assess` zarezerwowane tylko dla too_long/out_of_scope/no_contact_visible — "no more refusal from mere interpretive uncertainty" | `resources/prompts/foul_v2.md:30-32`; `app/Services/Gemini/GeminiVerdictResult.php:41-45` (`CANNOT_ASSESS_REASONS`, 3 wartości, bez `unclear`) | Gracz dziś dostaje zawsze werdykt+% zamiast odmowy na niejednoznacznych klipach — zgodne z nowszą, celową decyzją, ale PRD wciąż opisuje starsze zachowanie | **docs** — cytowana późniejsza decyzja: `context/changes/clarify-ai-verdicts/plan-brief.md:42` (2026-10-08) |
| D-02 | NFR: "Gracz otrzymuje werdykt w czasie poniżej 30 sekund od momentu wgrania klipu." | Backend budżety czasowe strukturalnie przekraczają 30s: HTTP `timeout(45)` + `retry(2, 10000, ...)` (do 2×10s backoff), job `timeout = 90` (`app/Services/Gemini/GeminiClient.php:383-386`, `app/Jobs/AnalyzeClip.php:32`); frontend sam czeka do 2 minut przed komunikatem "To trwa dłużej niż zwykle" | `context/foundation/prd.md:84`; `resources/js/pages/analyses/show.tsx:18` (`POLL_TIMEOUT_MS = 2 * 60 * 1000`) | Brak gwarancji <30s nigdzie w kodzie; UI samo zakłada, że "dłużej niż zwykle" może oznaczać do 2 minut — NFR nie jest mierzone ani wymuszane | **decision** — nie znaleziono cytowanej decyzji, że 30s zostało świadomie poluzowane; patrz Q-01 |

## Stale documents

- `context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:24` ("Przycisk \"spróbuj ponownie\": Tylko `failed(interrupted)`") jest nieaktualne względem obecnego kodu, który dopuszcza retry dla trzech kodów: `interrupted`, `rate_limited`, `daily_cap_exceeded` (`app/Models/Analysis.php:74-81`). Nowsza decyzja (`context/changes/clarify-ai-verdicts/plan-brief.md:44`, 2026-10-08: "gemini_invalid_response retry: Stays non-retryable") domyślnie potwierdza, że pozostałe kody *są* retryable — zgodne z obecnym kodem. Brak dryfu, tylko starszy dokument do zignorowania.

## Ranking

| # | candidate | kind | subdomain | status | related IDs | reason | done when |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Reguła własności/prywatności bez jednego źródła prawdy | policy | Generic (mechanizm) / Core (chronione dane) | enforced *(przesunięte na #1)* | R-03 | **Przesunięcie z domyślnej pozycji (wszystkie poniżej są "declared"/"contradicted", więc normalnie wyżej) uzasadnione blast-radius: jeśli te 4 ręcznie synchronizowane miejsca (2 Policy + 2 `scopeOwnedBy()`) kiedykolwiek rozjedą się, skutkiem jest cichy wyciek prywatnych klipów jednego gracza do drugiego — dokładne złamanie jedynej jawnej gwarancji prywatności z PRD (`prd.md:85`). Dziś w pełni pilnowane; ryzyko jest strukturalne, nie aktualnym naruszeniem.** | Dla danego zasobu istnieje tylko jedno miejsce w kodzie porównujące `user_id` właściciela — `rg "user_id ===" app/` i `rg "where\('user_id'" app/` nie zwracają dwóch niezależnych porównań tej samej reguły |
| 2 | `cannot_assess_reason` poza enumem jest cicho poprawiane, nie odrzucane | code-only rule (contradicted w obrębie tej samej funkcji) | Core | contradicted | — | Ta sama funkcja (`GeminiClient::buildResult()`) ostro odrzuca brak `reasoning`/`confidence`, ale dla `cannot_assess_reason` robi coś przeciwnego — podstawia wartość bez błędu i bez logu | Nieznana wartość `cannot_assess_reason` kończy się tym samym traktowaniem co brak `reasoning`/`confidence` (wyjątek lub co najmniej wpis w logu), nie cichą podstawą |
| 3 | Unikalność nazwy folderu niekonsekwentna między tworzeniem i zmianą nazwy | policy | Supporting | declared | R-06 | Reguła istnieje tylko przy rename; przy tworzeniu nie ma żadnej walidacji, a baza nie ma unikalnego indeksu w ogóle | `match_folders` ma unikalny indeks (user_id, lower(name)) na poziomie bazy, i ścieżka tworzenia folderu zwraca ten sam błąd walidacji co rename na bliskim duplikacie, zamiast cicho dołączać |
| 4 | Wieloetapowy zapis folder+analiza bez transakcji | aggregate candidate | Supporting | declared | — | `grep -rn "DB::transaction" app/` nie zwraca żadnego wyniku w całym repo; stworzenie nowego folderu i przypisanej mu analizy to dwa niezależne zapisy | `AnalysisController::store()`'s zapis folderu+analizy jest w jednej transakcji — nieudany drugi zapis nigdy nie zostawia osieroconego folderu |

**#1:** Reguła prywatności klipu (PRD `prd.md:85`) jest dziś w pełni
pilnowana na każdej znalezionej ścieżce, ale żyje w 4 niezależnie
utrzymywanych miejscach bez jednego źródła prawdy, a kod sam to nazywa
ryzykiem do ręcznej synchronizacji. To jedyna pozycja w tym rankingu, gdzie
błąd oznaczałby nie niezgrabność, a cichy wyciek prywatnych danych jednego
gracza do drugiego — wprost sprzeczny z jedyną jawną gwarancją prywatności w
PRD.

## Questions

| id | question | who can answer | unblocks |
| --- | --- | --- | --- |
| Q-01 | Czy NFR "<30s" (`prd.md:84`) jest wciąż realnym celem, czy został po cichu zastąpiony przez obecne budżety (45s HTTP + retry, 90s job, 2 min polling UI) jako "na tyle szybkie, żeby wystarczyło"? | product owner | D-02 |
| Q-02 | Czy PRD powinno zostać zaktualizowane, żeby odzwierciedlać zawężoną politykę odmowy werdyktu z `clarify-ai-verdicts` (zawsze best-guess+confidence poza 3 wyjątkami), czy to jest traktowane jako szczegół implementacyjny niewarty wpisu do PRD? | product owner | D-01 |

## Unknowns and limitations

- PRD ma status `draft`, `version: 2` — traktowany tu jako jedyny aktualny dokument requirements (zgodnie z notatką w `roadmap.md:21`, że tymczasowy `prd-v2.md` go zastąpił).
- Brak samodzielnego dokumentu glosariusza; jedyna proza biznesowa poza user stories to sekcja "Business Logic" PRD (`prd.md:87-91`).
- Trzy komendy konsolowe nie zostały otwarte przez agentów ewidencji z powodu budżetu: `app/Console/Commands/EvalVerdicts.php`, `GeminiPing.php` (częściowo — `MonitorClipDiskUsage.php` i `SweepOrphanClips.php` zostały przeczytane przez agenta reguł) — mogą nosić dodatkowe nazwy domenowe nieujęte tutaj.
- `resources/js/components/**`, `resources/js/pages/dashboard.tsx`, `welcome.tsx` nie zostały przeszukane pod kątem dodatkowych etykiet UI.
- `tests/**` nie było przeszukiwane (świadomie wykluczone z zakresu reguł) — nieznane, czy jakiś test charakteryzuje opisane tu zachowania (np. cichą korekcję `cannot_assess_reason`) inaczej, niż tu opisano.
- Czy w produkcji (SQLite) faktycznie dochodzi do wyścigu przy tworzeniu folderu o zduplikowanej nazwie — nie testowane w tej sesji, kod sam nazywa to przyjętą dziurą.
- Legalność/źródło klipów wideo do testów i ew. publicznego URL — jawnie nierozstrzygnięte w PRD (`prd.md:105`), owner: użytkownik, poza zasięgiem tej dystylacji.
- Aplikacja nigdzie nie mierzy faktycznego czasu trwania klipu — "too_long" jako `cannot_assess_reason` jest wyłącznie subiektywną oceną modelu, nie sprawdzaną wartością; nie jest to uznane za błąd, tylko ograniczenie tego, co kod faktycznie wie.
