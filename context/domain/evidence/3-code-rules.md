# Evidence: reguły pilnowane w kodzie

Zakres: cały `code_scope: .` (patrz `0-sources.md`), bez podziału na grupy.
Przeszukane warstwy: entry points (`routes/web.php`, `app/Http/Controllers/**`,
`app/Http/Requests/**`, `app/Console/Commands/*.php`, `routes/console.php`),
domain types (`app/Models/*.php`, `app/Policies/*.php`,
`app/Services/Gemini/**`), persystencja (`database/migrations/*.php`),
application logic (`app/Jobs/AnalyzeClip.php`, `app/Support/ClipDiskUsage.php`),
UI (`resources/js/pages/analyses/*.tsx`). Metoda: `grep`/`find` punktowe, potem
pełne odczyty plików. Nieprzeszukane celowo: `tests/**`,
`app/Actions/Fortify/**`, `app/Http/Controllers/Auth/**`,
`app/Http/Controllers/Settings/**` (wykluczone w `0-sources.md`).

## Guarded rules

| rule | guarded at | paths covered | strictness | failure handling |
| --- | --- | --- | --- | --- |
| Klip należy do dozwolonych formatów wideo (mp4/mov/webm/3gp) i realnej treści MIME `video/*` | app: `app/Http/Requests/StoreAnalysisRequest.php:26` (rozszerzenie+rozmiar), `:37-57` (`finfo` sniffing treści — komentarz "E7") | `analyses.store` | hard (app) — client w `resources/js/pages/analyses/create.tsx:35-47` to tylko podgląd (inference) | named error (`ValidationException`, komunikat "Plik nie wygląda na prawidłowy klip wideo.") |
| Klip ≤ 51200 KB | app: `StoreAnalysisRequest.php:26` (`max:51200`) | `analyses.store` | hard (app); client duplikuje w `create.tsx:23,42-44` | named error |
| Dysk klipów nie może przekroczyć 90% zajętości w momencie uploadu | app: `AnalysisController.php:53-59` wywołuje `ClipDiskUsage::percentUsed()` (`app/Support/ClipDiskUsage.php:19-35`) | tylko `analyses.store` — `retry()` (linie 175-194) nie powtarza tego sprawdzenia (inference) | soft — bypass: `retry` pomija check | named error (`ValidationException`, "Za mało miejsca na dysku, spróbuj później.") |
| Ten sam plik (po `sha256`) wgrany przez tego samego użytkownika w ciągu 10 min nie tworzy drugiej analizy — przekierowuje do istniejącej | app: `AnalysisController.php:43-51` | `analyses.store` | soft (app) — zakres czasowy 10 min, poza nim duplikat powstaje ponownie (by design, inference) | brak błędu — `to_route('analyses.show', $existing)` |
| Analiza/folder widoczny i edytowalny tylko przez właściciela (`user_id`) | domain: `app/Policies/AnalysisPolicy.php:22-25` (`view`), `app/Policies/MatchFolderPolicy.php:20-28` (`update`,`delete`); entry: `AnalysisController.php:138,151,163,177` i `MatchFolderController.php:20,33` (`abort_unless(Gate::forUser(...)->allows(...), 404)`); lista: `app/Models/Analysis.php:64-67` `scopeOwnedBy()` użyty w `AnalysisController.php:105` | `analyses.show/status/clip/retry`, `match-folders.update/destroy`, `analyses.index` | hard (app) — wszystkie znalezione czytające/piszące ścieżki przechodzą przez Gate albo `scopeOwnedBy`; dokumentacja w kodzie (`AnalysisPolicy.php:9-19`) wprost oznacza `scopeOwnedBy` jako drugie miejsce tej samej reguły "do zsynchronizowania ręcznie" | named error jako 404 (celowo zamiast 403, komentarz "E15": "a stranger's analysis 404s instead, so as not to reveal it exists") |
| Retry dozwolony tylko dla analiz `STATUS_FAILED` z `error_code` ∈ {`interrupted`,`rate_limited`,`daily_cap_exceeded`} | domain: `app/Models/Analysis.php:74-81` (`isRetryable()`); entry: `AnalysisController.php:178` (`abort_unless($analysis->isRetryable(), 403, ...)`) | `analyses.retry`; serializowane do UI jako `retryable` w `serialize()` `AnalysisController.php:241` | hard (app); UI w `resources/js/pages/analyses/show.tsx:197-199` tylko chowa przycisk gdy `retryable` jest false (client-only duplicate, re-checked server-side) | named error (403, "Ta analiza nie może zostać ponowiona.") |
| Limit wywołań Gemini: per-user na godzinę (`GEMINI_HOURLY_CAP_PER_USER`, domyślnie 10) i globalnie na dobę (`GEMINI_DAILY_CAP`, domyślnie 100) | app: `app/Services/Gemini/GeminiRateLimiter.php:22-36` (`tooManyForUser`, `tooManyGlobally`), użyte w `app/Jobs/AnalyzeClip.php:46-56` | tylko wywołanie z `AnalyzeClip::handle()` — upload (`store()`) nie sprawdza tego capu (komentarz `GeminiRateLimiter.php:8-13`: "checked only inside AnalyzeClip ... never at upload time") | hard (app) dla ścieżki joba — jedyny writer znaleziony w kodzie | named error (`Analysis::ERROR_RATE_LIMITED` / `ERROR_DAILY_CAP_EXCEEDED` zapisany jako `error_code`, status `failed`) |
| Osobny throttle HTTP: max 10 żądań/min na `analyses.store` i `analyses.retry` per user/IP | entry: `app/Providers/AppServiceProvider.php:91-93` (`RateLimiter::for('analyses-upload', ...)`), podłączony w `routes/web.php:18,22` (`middleware('throttle:analyses-upload')`) | `analyses.store`, `analyses.retry` | hard (app) na poziomie HTTP | generic error (standardowa odpowiedź 429 Laravela — treść nie znaleziona w kodzie domenowym) |
| Werdykt `foul`/`no_foul` nigdy nie może zostać zapisany bez `reasoning` i bez `confidence` | domain: `app/Services/Gemini/GeminiClient.php:324-328` (reasoning), `:335-340` (confidence); plus wymuszone strukturalnie w `responseSchema()` `:415-449` (`required: ['status','reasoning']`) | jedyna droga tworzenia `GeminiVerdictResult` — `buildResult()` wołane z `parseResponse()` | hard (app) — jedyny konstruktor wyniku w kodzie; brak drugiego writer'a do `verdict`/`reasoning` poza `AnalyzeClip::applyResult()` | named error (`GeminiInvalidResponseException`, komunikaty "Gemini returned a verdict without reasoning." / "...without a confidence value.") |
| `cannot_assess_reason` musi być jedną z `GeminiVerdictResult::CANNOT_ASSESS_REASONS` | domain: `GeminiClient.php:342-346` | `buildResult()` | hard (app) — poza enumem podstawiana wartość domyślna | silently corrects — falsy/nieznana wartość zamieniana na `CANNOT_ASSESS_UNCLEAR` bez logu i bez błędu (finding) |
| Nazwa folderu meczowego unikalna (case-insensitive) w ramach jednego użytkownika | app: `app/Http/Requests/UpdateMatchFolderRequest.php:36-57` (rename — named error "Masz już folder o tej nazwie..."); app: `AnalysisController.php:204-225` `resolveMatchFolderId()` — przy tworzeniu robi tylko lookup-or-create po `LOWER(name)`, nie blokuje | `match-folders.update` (blokuje), `analyses.store`/nowy folder (tylko dedupe-by-lookup, nie walidacja) | soft — brak unikalnego indeksu w `database/migrations/2026_10_06_120000_create_match_folders_table.php:14-21` (tylko `index(['user_id','name'])`, nie `unique`); sam kod zaznacza race jako przyjętą dziurę (`AnalysisController.php:201-203`: "an exact-duplicate-name race is an accepted gap, not solved here") | named error przy rename; brak błędu przy create (silent reuse-or-create) |

## Soft and client-only rules

- Limit zajętości dysku 90% (powyżej) — soft: ścieżka `retry()` go nie
  sprawdza (`AnalysisController.php:175-194`), tylko `store()` go sprawdza.
- Unikalność nazwy folderu — soft, jak opisano wyżej: brak unikalnego
  indeksu w bazie, kod sam nazywa to "an accepted gap".
- Walidacja formatu/rozmiaru klipu w UI (`create.tsx:35-47`) jest
  client-only *w sensie: to duplikat*, ale serwer (`StoreAnalysisRequest`)
  jest i tak źródłem prawdy — nie jest to furtka, bo backend re-weryfikuje
  (inference).
- Widoczność przycisku "ponów" (`show.tsx:197`) jest client-only duplikatem
  `isRetryable()`, ale serwer re-weryfikuje w `retry()` — nie jest to
  furtka (inference).

## Writers that work against a guard

- `GeminiClient::buildResult()` (`GeminiClient.php:342-346`) po walidacji
  `cannot_assess_reason` wobec enumu *nadpisuje* nieznaną wartość domyślną
  (`CANNOT_ASSESS_UNCLEAR`) zamiast odrzucić odpowiedź — to jest "silently
  corrects" wprost przeciwne do ostrego odrzucenia stosowanego dla
  `reasoning`/`confidence` kilka linii wyżej w tym samym pliku.

## Failure handling

- named error: `ValidationException` (dysk pełny, plik nie wygląda na wideo),
  `abort_unless(...,404)` (brak uprawnień), `abort_unless(...,403,...)`
  (retry niedozwolony), `GeminiInvalidResponseException` (brak
  reasoning/confidence, brak kandydatów, JSON invalid, `MAX_TOKENS`),
  `GeminiUnavailableException` (sieć/HTTP/Files API).
- generic error: throttle 429 na `analyses-upload` (treść nie zweryfikowana
  w kodzie domenowym — pochodzi z frameworka).
- logs and continues: `GeminiClient::deleteFile()` `GeminiClient.php:241-251`
  — błąd usunięcia pliku na Files API tylko `Log::warning`, przetwarzanie
  kontynuuje (komentarz: "a failure here must not turn a successful verdict
  into an exception"); `AnalyzeClip::handle()` `app/Jobs/AnalyzeClip.php:67-73`
  loguje `Log::warning` i zapisuje `error_code` (to jest zamierzony named
  error na poziomie `Analysis`, log jest dodatkiem).
- silently corrects: `cannot_assess_reason` fallback do
  `CANNOT_ASSESS_UNCLEAR`, opisane wyżej — brak logu.
- swallowed silently: nie znaleziono w przeszukanym zakresie (nie
  stwierdzam nieistnienia poza zakresem).

## Atomicity

- `grep -rn "DB::transaction\|->transaction(" app/` nie zwrócił żadnego
  wyniku w całym `app/` — w repo nie znalazłem ani jednej explicit
  transakcji.
- Wieloetapowa operacja "utwórz nowy folder + przypisz do analizy"
  (`AnalysisController.php:204-225` tworzy `MatchFolder`, potem
  `:71-79` tworzy `Analysis` z tym `match_folder_id`) — dwa niezależne
  zapisy Eloquent, bez transakcji otaczającej. Częściowy zapis przy awarii
  między nimi jest możliwy (finding, inference — nie przetestowane w tej
  sesji).
- Operacja uploadu: wiersz `Analysis` jest tworzony *przed* zapisem pliku
  na dysk (`AnalysisController.php:63-85`, komentarz wprost: "Row created
  BEFORE the file is written... so clips:sweep-orphans... can never observe
  this file mid-upload") — to jest zamierzona kolejność nieatomowa,
  udokumentowana jako obrona przed konkretnym race (plan review F4), nie
  błąd.
- `AnalyzeClip::finalize()` (`app/Jobs/AnalyzeClip.php:102-114`) zapisuje
  wszystkie kolumny terminal-state jednym `$analysis->save()` — jeden
  zapis, atomowy na poziomie wiersza.

## Scheduled and asynchronous work

- `clips:monitor-disk` (`app/Console/Commands/MonitorClipDiskUsage.php`,
  handler `:25-34`) ⟷ trigger `routes/console.php:11`
  (`Schedule::command('clips:monitor-disk')->hourly()`) — dopasowane.
- `clips:sweep-orphans` (`app/Console/Commands/SweepOrphanClips.php:25-38`)
  ⟷ trigger `routes/console.php:12` (`->weekly()`) — dopasowane.
- `analyses:reap-stale` (`app/Console/Commands/ReapStaleAnalyses.php:24-40`,
  reguła: analizy w `pending`/`processing` starsze niż 3 min stają się
  `failed`/`interrupted`) ⟷ trigger `routes/console.php:13`
  (`->everyMinute()`) — dopasowane.
- `AnalyzeClip` (`app/Jobs/AnalyzeClip.php`) to kolejkowany `ShouldQueue`
  job dispatchowany synchronously z żądania HTTP (`AnalysisController.php:87,191`)
  na driverze `database` (per `0-sources.md`) — wymaga działającego
  `queue:work`; samego wiązania workera nie szukałem (poza zakresem kodu
  domenowego — `start-container.sh`/`railway.json` są wykluczone w
  `0-sources.md`).

## Unknowns

- Treść komunikatu błędu dla throttle 429 na `analyses-upload` — nie
  zlokalizowana w kodzie domenowym (framework default), przeszukano
  `app/Providers/AppServiceProvider.php` i `routes/web.php`.
- Czy istnieje faktyczny race na nazwie folderu w produkcji (SQLite) —
  kod sam to nazywa zaakceptowaną dziurą, nie potwierdzałem przez test.
- Nie przeszukałem `tests/**` (wykluczone wg brief), więc nie wiem, czy
  jakiś test characteryzuje te zachowania inaczej niż tu opisano.

## Commands run

- `find app -type f -name "*.php" | sort`
- `find database/migrations -type f | sort`
- `find routes -type f`
- `grep -rn "analyses-upload" app/`
- `grep -rn "hourly_cap_per_user\|daily_cap" config/ .env.example`
- `grep -rn "DB::transaction\|->transaction(" app/`
- `grep -rn "unique(" database/migrations/*.php`
- `find resources/js/pages/analyses resources/js/components -type f`
- `grep -n "retryable|retry" resources/js/pages/analyses/show.tsx`
- Pełne odczyty (`Read`): `AnalysisController.php`, `MatchFolderController.php`,
  `Analysis.php`, `MatchFolder.php`, `AnalysisPolicy.php`, `MatchFolderPolicy.php`,
  `StoreAnalysisRequest.php`, `UpdateMatchFolderRequest.php`, `AnalyzeClip.php`,
  `GeminiRateLimiter.php`, `GeminiClient.php`, migracje `analyses`/`match_folders`,
  `ReapStaleAnalyses.php`, `SweepOrphanClips.php`, `MonitorClipDiskUsage.php`,
  `routes/console.php`, `routes/web.php`, `AppServiceProvider.php` (fragment),
  `create.tsx`, `index.tsx`, `ClipDiskUsage.php`, fragment `show.tsx`.
