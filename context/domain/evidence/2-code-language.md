# Evidence: language in the code

Zakres: cały `.`, zgodnie z `0-sources.md` (wyłączenia tam wymienione
respektowane — auth/settings scaffolding, `resources/js/actions|routes|wayfinder`,
testy, tooling). Przeglądane warstwy: persistence (migracje), domain types
(`app/Models`, `app/Services/Gemini/*Result.php`, `*Exception.php`), operations
(`app/Http/Controllers`, `app/Jobs`, `app/Console/Commands`, `app/Http/Requests`,
`app/Policies`, `app/Support`), entry points (`routes/*.php`), UI
(`resources/js/pages/analyses/*.tsx`, `resources/js/lib/analysis-copy.ts`,
`resources/js/types/analysis.ts`). Próbkowane raczej niż w 100%: `dashboard.tsx`,
`welcome.tsx` i reszta `resources/js/components/**` nie zostały otwarte — poza
zakresem próbki, nie "nie istnieją". `resources/prompts/foul_v2.md` przeczytany
jako dane wejściowe runtime (treść promptu wysyłana do Gemini), nie jako
dokument produktowy — zawiera samo źródło słownictwa domenowego (artykuły
przepisów), więc jego cytaty nie oznaczam `comment`.

## Concepts and their names across layers

| concept | persistence | domain type | operations | entry points | UI | user-facing label |
|---|---|---|---|---|---|---|
| analiza klipu | `analyses` table, cols `status,path,mime,size,sha256,verdict,reasoning,law_reference,confidence,cannot_assess_reason,error_code,model,prompt_version,latency_ms,started_at,finished_at` (database/migrations/2026_09_23_120000_create_analyses_table.php:14-33) | `Analysis` (app/Models/Analysis.php:11) | `AnalysisController` (app/Http/Controllers/AnalysisController.php:21), `AnalyzeClip` job (app/Jobs/AnalyzeClip.php:21), `ReapStaleAnalyses` (app/Console/Commands/ReapStaleAnalyses.php:8) | routes `analyses`, `analyses/create`, `analyses/{analysis}` etc. (routes/web.php:14-20); console cmd `analyses:reap-stale` (routes/console.php:12, app/Console/Commands/ReapStaleAnalyses.php:15) | `pages/analyses/index.tsx`, `show.tsx`, `create.tsx` | "Analiza oczekuje w kolejce...", "Analiza w toku..." (resources/js/pages/analyses/index.tsx:78,80) |
| klip wideo (plik) | `analyses.path/mime/size/sha256` (migration above) + `clips` disk (app/Http/Controllers/AnalysisController.php:81, config referenced) | — (no dedicated type; lives as columns on `Analysis`) | `ClipDiskUsage` (app/Support/ClipDiskUsage.php:12), `SweepOrphanClips` "clip" (app/Console/Commands/SweepOrphanClips.php:9-23), `MonitorClipDiskUsage` | route `analyses/{analysis}/clip` (routes/web.php:20); console `clips:sweep-orphans`, `clips:monitor-disk` (routes/console.php:13-14) | — | "Klip wideo" / "Wgraj klip" labels (resources/js/pages/analyses/create.tsx:93,77); "Klipy z tego folderu zostaną zachowane..." (index.tsx:189) |
| werdykt (foul/no_foul/cannot_assess) | `analyses.verdict,status` (migration above) | `GeminiVerdictResult::STATUS_FOUL/STATUS_NO_FOUL/STATUS_CANNOT_ASSESS` (app/Services/Gemini/GeminiVerdictResult.php:12-16); mirrored on `Analysis::STATUS_*` (app/Models/Analysis.php:13-21) | `AnalyzeClip::applyResult()` maps result→columns (app/Jobs/AnalyzeClip.php:76-88); `GeminiClient::buildResult()` validates (app/Services/Gemini/GeminiClient.php:306-357) | JSON `analyses/{analysis}/status` (routes/web.php:17) | `types/analysis.ts` `Verdict = 'foul' \| 'no_foul' \| null` (resources/js/types/analysis.ts:8) | "Faul" / "Brak faulu" (resources/js/pages/analyses/index.tsx:85, show.tsx:148-149); prompt role "Jesteś sędzią" (resources/prompts/foul_v2.md:15) |
| folder meczowy | `match_folders` table, cols `user_id,name` (database/migrations/2026_10_06_120000_create_match_folders_table.php:14-19); `analyses.match_folder_id` FK, `nullOnDelete` (database/migrations/2026_10_06_120100_add_match_folder_id_to_analyses_table.php:16) | `MatchFolder` (app/Models/MatchFolder.php:12) | `MatchFolderController::update/destroy` (app/Http/Controllers/MatchFolderController.php:11), `resolveMatchFolderId()` lookup-or-create (app/Http/Controllers/AnalysisController.php:204-225), `UpdateMatchFolderRequest` duplicate-name guard (app/Http/Requests/UpdateMatchFolderRequest.php:36-57) | routes `match-folders/{matchFolder}` PATCH/DELETE (routes/web.php:22-23) | grouping by `group.folder` in `index.tsx` (resources/js/pages/analyses/index.tsx:48,242) | "Folder meczowy" (create.tsx:120-121); "Bez folderu" for the null group (index.tsx:250); "+ Nowy folder" sentinel (create.tsx comment, create.tsx:131) |
| przepis (law reference) | `analyses.law_reference` (migration above) | `GeminiVerdictResult::$lawReference` (app/Services/Gemini/GeminiVerdictResult.php:50) | `GeminiClient::buildResult()` reads `law_reference` (app/Services/Gemini/GeminiClient.php:353) | — | — | prompt field `law_reference`, "wskaż konkretny przepis/paragraf" (resources/prompts/foul_v2.md:24); articles named "Art. 12 §1/§2, Przepisy Gry 2026/27 — PZPN/IFAB" (resources/prompts/foul_v2.md:43) |
| pewność oceny (confidence) | `analyses.confidence decimal(4,3)` (migration above) | `GeminiVerdictResult::$confidence` (GeminiVerdictResult.php:51); `LOW_CONFIDENCE_THRESHOLD=0.5` (resources/js/lib/analysis-copy.ts:40) | guardrail: foul/no_foul requires numeric confidence or `GeminiInvalidResponseException` (app/Services/Gemini/GeminiClient.php:338-340) | — | `formatConfidencePercent`, `isLowConfidence` (resources/js/lib/analysis-copy.ts:42-58) | prompt: "Pole `confidence`... WYMAGANE, gdy status to foul lub no_foul" (resources/prompts/foul_v2.md:32-33) |
| powód niemożności oceny | `analyses.cannot_assess_reason` (migration above) | `GeminiVerdictResult::CANNOT_ASSESS_TOO_LONG/OUT_OF_SCOPE/NO_CONTACT_VISIBLE/UNCLEAR` (GeminiVerdictResult.php:18-32) | `cannotAssessMessage()` switch (resources/js/lib/analysis-copy.ts:5-22) | — | — | "Klip jest za długi lub nieczytelny...", "Klip nie pokazuje sytuacji objętej przepisami...", "Spornego kontaktu nie widać w kadrze." (analysis-copy.ts:8-12) |
| błąd analizy (error_code) | `analyses.error_code` (migration above) | `Analysis::ERROR_INTERRUPTED/RATE_LIMITED/DAILY_CAP_EXCEEDED/GEMINI_UNAVAILABLE/GEMINI_INVALID_RESPONSE` (app/Models/Analysis.php:23-31) | `AnalyzeClip::recordFailure()` (app/Jobs/AnalyzeClip.php:90-96); `isRetryable()` (Analysis.php:74-81) | — | — | `failureMessage()` switch (resources/js/lib/analysis-copy.ts:24-38) |
| rate limit / limit Gemini | RateLimiter facade keys, not a table: `gemini:daily`, `gemini:user:{id}` (app/Services/Gemini/GeminiRateLimiter.php:16,48-50) | `GeminiRateLimiter` (GeminiRateLimiter.php:14) | `AnalyzeClip::handle()` checks `tooManyForUser`/`tooManyGlobally` before calling Gemini (app/Jobs/AnalyzeClip.php:46-58) | HTTP throttle `throttle:analyses-upload` on upload/retry routes (routes/web.php:16,19) — a separate, HTTP-level limiter, not `GeminiRateLimiter` | — | "Limit analiz wyczerpany, spróbuj ponownie później." (analysis-copy.ts:29-30) |
| własność (ownership) | `analyses.user_id`, `match_folders.user_id` FKs (both migrations) | `AnalysisPolicy::view()`, `MatchFolderPolicy::update/delete()` — `$user->id === $x->user_id` (app/Policies/AnalysisPolicy.php:21-24, MatchFolderPolicy.php:16-23); `scopeOwnedBy()` on both models (Analysis.php:64-67, MatchFolder.php:28-31) | `Gate::forUser(...)->allows(...)` + `abort_unless(..., 404)` in every controller action (AnalysisController.php:138,151,163,177; MatchFolderController.php:20,33) | — | — | — |

## One concept, many names

- **Werdykt wyniku `foul`/`no_foul`**: kolumna `analyses.verdict`, konstanta
  `GeminiVerdictResult::STATUS_FOUL`/`STATUS_NO_FOUL`, typ `Verdict` w UI, ale
  etykieta użytkownika to "Faul"/"Brak faulu" — "Faul" po polsku nie jest
  prostym tłumaczeniem `foul` 1:1 z kodem angielskim; `cannot_assess` jako
  stan jest osobno nazwany "Nie można ocenić" (badge, index.tsx:60) i osobno
  jako treść "Nie udało się ocenić tego klipu." (analysis-copy.ts:20) — dwie
  różne etykiety dla tego samego stanu w dwóch miejscach UI.
- **`unclear` reason**: skomentowany w kodzie jako nazwa podwójnego znaczenia
  — "covers both a real Gemini `blockReason`/`SAFETY` block and a legacy
  (pre-this-plan) 'model wasn't sure' row" (resources/js/lib/analysis-copy.ts:14-17,
  `comment`) — jedna nazwa, dwa źródła tego samego stanu w czasie.

## One name, many concepts

Nie znaleziono w przeszukanym zakresie (controllers, models, jobs, policies,
routes, analyses UI) przypadku jednej nazwy użytej dla dwóch różnych pojęć
biznesowych. `status` jest używany i na `Analysis` (pipeline status:
pending/processing/succeeded/failed/cannot_assess) i w odpowiedzi Gemini
(foul/no_foul/cannot_assess, GeminiVerdictResult::$status) — to są formalnie
dwa różne zbiory wartości pod tą samą nazwą pola, zob. `AnalyzeClip::applyResult()`
(app/Jobs/AnalyzeClip.php:78-81), gdzie `$result->status` (werdykt) jest
mapowany na `$analysis->status` (stan pipeline'u) tylko warunkowo — warte
odnotowania jako potencjalne pomieszanie nazw, nie policzone jako pełny
"one name, many concepts", bo oba pola nazywają się `status` ale żyją w
różnych strukturach.

## Implicit concepts

- **"Pipeline analizy" / etapy przetwarzania** nie mają własnego typu — żyją
  tylko jako wartości `Analysis::STATUS_*` plus komentarz w `AnalyzeClip`
  klasy: "Orchestrates one analysis run: rate limit check -> Gemini call ->
  persisted verdict/error" (app/Jobs/AnalyzeClip.php:17-19, `comment`).
- **"Duplikat uploadu" (idempotency window)**: brak dedykowanego typu/flagi —
  tylko zapytanie `where sha256 = ... where created_at >= now()-10min`
  (app/Http/Controllers/AnalysisController.php:43-47) — koncept istnieje
  jedynie jako logika zapytania, bez nazwy.
- **"Retry window"/retryable**: brak kolumny `retryable` — liczone na
  bieżąco z `status`+`error_code` przez `Analysis::isRetryable()`
  (app/Models/Analysis.php:74-81) i tylko eksponowane w serializacji jako pole
  `retryable` (app/Http/Controllers/AnalysisController.php:241) — implicit w
  bazie, explicit tylko na granicy API.
- **"Format promptu / wersjonowanie werdyktów"**: `prompt_version` to zwykła
  kolumna string (`analyses.prompt_version`) bez enumu/typu — wartość
  `'foul_v2'` żyje tylko jako `GeminiClient::PROMPT_VERSION` (GeminiClient.php:22)
  i w nazwie pliku `resources/prompts/foul_v2.md`.

## States and transitions

- `Analysis::STATUS_PENDING/PROCESSING/SUCCEEDED/FAILED/CANNOT_ASSESS` (app/Models/Analysis.php:13-21).
  Przejścia pisane inline w `AnalyzeClip::handle()`: `pending→processing`
  (app/Jobs/AnalyzeClip.php:42), `processing→failed` via `recordFailure()`
  (AnalyzeClip.php:90-96, wywołane z linii 47,53,69,72), `processing→succeeded|cannot_assess`
  via `applyResult()` (AnalyzeClip.php:76-88); `failed→pending` ponownie w
  `AnalysisController::retry()` (AnalysisController.php:180); `pending|processing→failed`
  (`ERROR_INTERRUPTED`) w `ReapStaleAnalyses::handle()` po 3 min bez update
  (app/Console/Commands/ReapStaleAnalyses.php:26-37). Brak formalnej maszyny
  stanów (enum class/transition table) — same string-literal porównania i
  przypisania.
- `GeminiVerdictResult::STATUS_FOUL/NO_FOUL/CANNOT_ASSESS` — ustalane raz,
  bez przejść, w `GeminiClient::buildResult()`/`cannotAssessResult()`
  (GeminiClient.php:295-357).
- `Analysis::ERROR_*` (5 wartości) — ustawiane tylko, nigdy nie "przechodzą"
  między sobą; każdy to terminal outcome przypisywany w jednym miejscu.

## Where business logic lives

- Reguły faulu (treść prawna) żyją poza kodem PHP/TS: `resources/prompts/foul_v2.md`
  (Art. 12 §1/§2) — to model Gemini interpretuje przepisy, aplikacja tylko
  waliduje kształt odpowiedzi.
- Walidacja "czy werdykt jest użyteczny" (reasoning niepusty, confidence
  wymagany dla foul/no_foul) — w `GeminiClient::buildResult()`
  (app/Services/Gemini/GeminiClient.php:306-357), nie w modelu `Analysis`.
- Reguła własności (ownership) — zduplikowana międzywarstwowo: w Policies
  (`AnalysisPolicy`, `MatchFolderPolicy`) dla pojedynczych zasobów i w
  `scopeOwnedBy()` na modelach dla list — oba miejsca mają komentarz
  wymuszający synchronizację (app/Models/Analysis.php:57-63, `comment`).
  Brak jednego źródła prawdy.
- Orkiestracja pipeline'u (kolejność: limiter → Gemini → zapis) — w jobie
  `AnalyzeClip::handle()`, nie w modelu `Analysis` ani w kontrolerze.
  Retencja/retry/orphan-sweep logika — w trzech osobnych Console Commands,
  każda z własną regułą czasową (3 min stale, weekly sweep, hourly disk
  check — routes/console.php:12-14).
- Baza danych: brak stored procedures/triggers (potwierdzone w `0-sources.md`
  i migracjach przeczytanych tutaj) — tylko FK (`cascadeOnDelete`,
  `nullOnDelete`) i indeksy.

## Unknowns

- `app/Console/Commands/MonitorClipDiskUsage.php`, `EvalVerdicts.php`,
  `GeminiPing.php` — znalezione przez listing, nie otworzone (budżet); mogą
  nosić dodatkowe nazwy domenowe.
- `resources/js/components/**` i `resources/js/pages/dashboard.tsx`,
  `welcome.tsx` — nieprzeszukane; mogą zawierać dodatkowe etykiety UI.
- `app/Http/Controllers/Auth/GoogleAuthController.php` — poza zakresem
  (auth scaffolding), nie sprawdzony.

## Commands run

- `ls`/`find` on `app/Models`, `app/Policies`, `app/Http/Controllers`, `app/Jobs`, `app/Services`, `app/Console/Commands`, `app/Http/Requests`, `app/Support`, `database/migrations`, `routes`, `resources/js/pages/analyses`, `resources/js/lib`, `resources/js/types`
- `cat` / `Read` on each file named above
- `grep -n "folder meczowy\|match.folder\|Mecz\|werdykt\|Werdykt\|Brak faulu\|Faul\b\|klip\|Klip"` over `resources/js/pages/analyses/*.tsx`
- `grep -n "Bez folderu\|unassigned"` over `resources/js/pages/analyses/index.tsx`
- `wc -l` + `sed -n` sampling `resources/prompts/foul_v2.md`
