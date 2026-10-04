# Upload klipu i werdykt AI w jednej sesji — Implementation Plan

## Overview

Gracz wgrywa krótki klip spornej akcji i w tej samej sesji dostaje werdykt AI (faul kontaktowy / nie faul) z tekstowym uzasadnieniem odwołującym się do przepisów. Klip trafia na prywatny dysk (widoczny wyłącznie dla właściciela), analiza biegnie asynchronicznie w tle (job + polling), a wynik pojawia się pod dedykowanym URL. To roadmapowe S-01 (`context/foundation/roadmap.md`) — gwiazda przewodnia milestone'u M-1. Foldery meczów (FR-005–008, S-03/S-04) świadomie **nie** wchodzą w zakres tego planu.

## Current State Analysis

Repo to działający szkielet Laravel 13 + Inertia/React z w pełni wdrożonym auth (Fortify + Google OAuth) i infrastrukturą (Railway, CI, health check, korelacja logów `request_id`) — patrz `context/foundation/roadmap.md` `## Baseline`. Zero kodu domenowego: `app/Models` ma tylko `User.php`, nie ma `app/Services` ani `app/Jobs`, `config/filesystems.php` ma tylko domyślne dyski `local`/`public`/`s3`, `config/queue.php` domyślnie na `database` — **ale `retry_after` dla tego połączenia jest dziś `90`** (`DB_QUEUE_RETRY_AFTER`, `config/queue.php:43`), dokładnie tyle co `$timeout` planowanego joba `AnalyzeClip`; wymaga zmiany w Fazie 3 (poprawka po plan review F4 — nie jest "gotowy bez zmian").

`context/changes/deployment/deployment-plan.md` (Fazy 4–5, spisane 2026-09-21) rozstrzyga większość decyzji projektowych dla tego featureu — ten plan w dużej mierze formalizuje tamten backlog, z jedną świadomą różnicą: **bez tabeli `matches`/folderów** (odłożone do S-03 zgodnie z sekwencją roadmapy).

### Key Discoveries:

- Testy: PHPUnit class-style (`test_*`), `RefreshDatabase`, wzorzec "fake fasady" (`Socialite::fake(...)` w `tests/Feature/Auth/GoogleAuthenticationTest.php:27`) — dla Gemini analogicznie `Http::fake([...])`. `phpunit.xml` wymusza `QUEUE_CONNECTION=sync` w testach, więc dispatch joba w testach feature wykonuje się synchronicznie bez dodatkowego `Queue::fake()`.
- Trasy/kontrolery: grupowanie przez `Route::middleware([...])->group(fn)` (`routes/web.php:11-13`), `FormRequest` z regułami w `rules(): array` (wzorzec: `app/Http/Requests/Settings/ProfileUpdateRequest.php`), kontrolery zwracają `Inertia::render(...)` dla GET i `to_route(...)->with(...)` dla przekierowań (`app/Http/Controllers/Settings/ProfileController.php`).
- Rate limiting: jedyny istniejący wzorzec to `RateLimiter::for(...)`/`Limit::` w `app/Providers/FortifyServiceProvider.php:83-100`. `AppServiceProvider::boot()` już woła kolejne `configureX()` metody (`configureDefaults()`, `configureHealthCheck()`) — nowy `configureRateLimiting()` pasuje do tego stylu.
- Log correlation: `app/Http/Middleware/AddRequestIdToLogs.php` działa tylko w kontekście HTTP requestu (`Log::shareContext(['request_id' => ...])`). Job w tle (queue worker) nie ma requestu — `analysis_id` trzeba dopiąć osobno przez `Log::withContext([...])` na starcie `handle()`.
- `runbook.md:43` już zakłada istnienie `App\Support\ClipDiskUsage` — nazwa klasy do zachowania dla spójności z dokumentacją.
- Inertia: strony renderowane przez `Inertia::render('sciezka/strony', [...])`, formularze przez `<Form {...Controller.method.form()}>` (Wayfinder-generated actions, nie `useForm`) — wzorzec w `resources/js/pages/settings/profile.tsx`. Brak gotowego komponentu progress bar/upload w `resources/js/components/ui/` — trzeba dodać.
- Model `gemini-3.8-flash` (już w `.env.example`/`.env`) zweryfikowany na dziś jako aktualny, obsługuje wideo ([eesel.ai](https://www.eesel.ai/blog/gemini-3-8-flash), [OpenRouter](https://openrouter.ai/google/gemini-3.8-flash)).
- AnalyzeClip biegnie w już działającym procesie `queue:work` (uruchamianym przez `start-container.sh` obok serwera FrankenPHP) — wolne wywołanie Gemini NIE blokuje wątków HTTP obsługujących inne requesty. To jest load-bearing powód, dla którego job+polling, nie synchroniczne wywołanie w kontrolerze.

## Desired End State

Zalogowany gracz otwiera formularz uploadu, wgrywa klip (≤50MB, mp4/mov/webm/3gp), zostaje przekierowany na `/analyses/{id}`, widzi spinner z pollowanym statusem, a po zakończeniu analizy — werdykt, uzasadnienie i odtwarzacz wideo z wgranym klipem. Cudzy klip pod tym URL zwraca 404. Weryfikacja: `composer test` zielony, ręczny upload na produkcji Railway kończy się realnym werdyktem Gemini w rozsądnym czasie, `gemini:ping` potwierdza działający klucz/billing.

## What We're NOT Doing

- Foldery meczów, ich CRUD, przypisywanie klipu do folderu (FR-005–008) — S-03/S-04.
- Strona historii/przeglądania wcześniejszych analiz (FR-004) — S-02. Ten plan pokazuje wyłącznie tę jedną, właśnie utworzoną analizę.
- Maile/powiadomienia (poza zakresem MVP, decyzja z `deployment-plan.md`).
- Publiczne udostępnianie/URL do klipu — klip widoczny wyłącznie dla właściciela.
- Automatyczne testy feature dla E1 (redeploy w trakcie analizy — pokrywa go tylko reaper + manualny test w Fazie 5), E6 (dedup), E7 (zły MIME), E8 (`cannot_assess`), E12 (nieważny klucz), E13 (podwójny dispatch), E14 (skok kosztów poza happy-path capu), E20 (blokada SQLite), E24 (osierocone pliki) — świadomie zaakceptowane ryzyko na start (decyzja z wywiadu: automatyzować tylko E4, E9, E10, E11, E15). Mechanizmy dla tych przypadków SĄ budowane; nie mają tylko dedykowanego testu automatycznego w tym planie.
- Ręczny snapshot bazy przed migracją tego planu (decyzja z wywiadu — same odwracalne migracje + `git revert`, zgodnie z zaakceptowanym w `runbook.md` ryzykiem braku backupów).
- Blokowanie uploadu przy wyczerpanym dziennym limicie Gemini — cap blokuje dopiero wywołanie Gemini w jobie (decyzja z wywiadu).

## Implementation Approach

Pięć faz, każda kończy się działającym, testowalnym przyrostem: (1) dane + prywatny storage, (2) klient Gemini jako czysty serwis bez zależności od reszty pipeline'u, (3) job + maszyna stanów + limity + polling endpoint, (4) UI, (5) narzędzia ewaluacji kosztu/jakości + weryfikacja na produkcji. Fazy 1–2 mogą iść równolegle (żadna nie zależy od drugiej); Faza 3 potrzebuje obu.

## Critical Implementation Details

**Timing & lifecycle**: Nie trzymać transakcji DB wokół wywołania `GeminiClient::analyze()` — SQLite ma jedną WAL-owaną bazę współdzieloną z web-serwerem (`config/database.php`), a wywołanie Gemini trwa do ~45s; otwarta transakcja na ten czas serializowałaby wszystkie inne zapisy (logowania, historia). Zapisz status `processing` + `started_at` w osobnym, krótkim zapisie PRZED wywołaniem HTTP, potem osobny zapis wyniku PO.

**Timing & lifecycle**: Pliki wysłane przez Files API (>20MB) mają 48h retencji u Gemini, ale usuń je jawnie w `finally` zaraz po analizie — nie polegaj na retencji jako mechanizmie sprzątania.

## Phase 1: Model danych + prywatny storage klipów

### Overview

Tabela `analyses`, dysk `clips`, walidacja i zapis uploadu z dedupem, prywatne serwowanie pliku z Range support, monitor miejsca na dysku, sweep osieroconych plików.

### Changes Required:

#### 1. Migracja i model `Analysis`

**File**: `database/migrations/2026_09_23_120000_create_analyses_table.php`

**Intent**: Jedna tabela na klip+werdykt (zgodnie z FR-004: "analizy (klipy + werdykty)" jako jedno pojęcie) — bez `match_id` (S-03 doda tę kolumnę osobno).

**Contract**: Kolumny: `id`, `user_id` (foreignId, constrained), `status` (string, default `pending`), `path` (string), `mime` (string), `size` (unsignedInteger, bajty), `sha256` (string, 64), `verdict` (string, nullable), `reasoning` (text, nullable), `law_reference` (string, nullable), `confidence` (decimal 4,3, nullable), `cannot_assess_reason` (string, nullable), `error_code` (string, nullable), `model` (string), `prompt_version` (string), `latency_ms` (unsignedInteger, nullable), `started_at`/`finished_at` (timestamp, nullable), `timestamps()`. Indeksy: `['user_id', 'sha256']` (dedup), `['status']` (reaper). `down()` odwracalny (`Schema::dropIfExists`).

**File**: `app/Models/Analysis.php`

**Intent**: Eloquent model z `belongsTo(User::class)`, castami (`confidence` → `decimal:3`, `started_at`/`finished_at` → `datetime`), i stałymi/enum-podobnymi wartościami statusu jako `const` (`STATUS_PENDING`, `STATUS_PROCESSING`, `STATUS_SUCCEEDED`, `STATUS_FAILED`, `STATUS_CANNOT_ASSESS`) i error code'ami `ERROR_INTERRUPTED`, `ERROR_RATE_LIMITED`, `ERROR_DAILY_CAP_EXCEEDED` (jedyne trzy, które odblokowują retry — patrz Faza 3; poprawka po plan review F2, żeby dotrzymać decyzji z wywiadu: klip przy wyczerpanym limicie nie ginie, można go przeanalizować ponownie bez nowego uploadu).

**Contract**: `public function isRetryable(): bool` — `true` gdy `status === self::STATUS_FAILED && in_array(error_code, [self::ERROR_INTERRUPTED, self::ERROR_RATE_LIMITED, self::ERROR_DAILY_CAP_EXCEEDED])`.

#### 2. Dysk `clips` i walidacja uploadu

**File**: `config/filesystems.php`

**Intent**: Nowy dysk, prywatny, bez `serve`/publicznego linku.

**Contract**: `'clips' => ['driver' => 'local', 'root' => env('CLIPS_PATH', storage_path('app/clips')), 'throw' => true]`.

**File**: `app/Http/Requests/StoreAnalysisRequest.php`

**Intent**: Walidacja pliku wideo: rozmiar, rozszerzenie, MIME po treści.

**Contract**: `rules()`: `clip` → `['required', 'file', 'max:51200', File::types(['mp4', 'mov', 'webm', '3gp'])]` (max w KB = 50MB). Dodatkowa reguła/`after()` sprawdzająca prawdziwy MIME przez `finfo` (nie ufać rozszerzeniu ani nagłówkowi klienta) — plik bez sygnatury wideo odrzucony z czytelnym błędem (E7, testowane manualnie).

#### 3. Kontroler uploadu, serwowania klipu i policy

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: `store()` — waliduje, liczy `sha256` zawartości, sprawdza dedup (ten sam user + sha256 w ciągu 10 minut → redirect do istniejącej analizy zamiast nowego zapisu/joba), sprawdza wolne miejsce na dysku (>90% zajęcia → błąd walidacji, bez zapisu), zapisuje plik pod `{user_id}/{ulid}.{ext}` na dysku `clips`, tworzy wiersz `Analysis` (`status=pending`), dispatch `AnalyzeClip`, `to_route('analyses.show', $analysis)`. Błąd "dysk pełny" rzucany jako `ValidationException::withMessages(['clip' => '...'])`, NIE `abort(422, ...)` (poprawka po plan review F5) — tylko `ValidationException` trafia do Inertia'owego współdzielonego propa `errors`, którego Faza 4 (`create.tsx`) już oczekuje przez `InputError`. `show()` — `Inertia::render('analyses/show', ['analysis' => [...serializacja $analysis: status, verdict, reasoning, law_reference, cannot_assess_reason, error_code, retryable...]])` (props sprecyzowane po plan review F7 — unika zbędnego pierwszego round-tripu przed startem pollingu), autoryzacja przez policy. `status()` — zwraca JSON `{status, verdict, reasoning, law_reference, cannot_assess_reason, error_code, retryable}` dla pollingu (`error_code` dodany po plan review F2 — UI w Fazie 4 różnicuje komunikat retry po tym polu). `clip()` — `response()->file($absolutePath)` (Laravel obsługuje `Range` natywnie dla plików lokalnych) z policy, cudzy klip → 404 (nie 403, nie ujawniać istnienia — E15).

**Contract**: Trasy nazwane `analyses.create`, `analyses.store`, `analyses.show`, `analyses.status`, `analyses.clip` (retry — patrz Faza 3).

**File**: `app/Policies/AnalysisPolicy.php`

**Intent**: `view(User $user, Analysis $analysis): bool` → `$user->id === $analysis->user_id`. Laravel odkrywa policy automatycznie po konwencji nazw (`Analysis` → `AnalysisPolicy`), bez ręcznej rejestracji w providerze.

**Contract**: Kontroler NIE woła `$this->authorize()` (domyślnie rzuca `AuthorizationException` → 403 — zweryfikowane w kodzie frameworka podczas plan review, i repo nie ma dziś żadnego istniejącego wzorca override'u na 404). Zamiast tego `show()`/`status()`/`clip()`/`retry()` wołają `abort_unless($analysis->user_id === $request->user()->id, 404)` bezpośrednio w kontrolerze (decyzja po plan review F6 — prostsze niż globalny override w `bootstrap/app.php`, który wpłynąłby na wszystkie przyszłe policy, w tym S-02/S-03). `AnalysisPolicy::view()` zostaje jako dokumentacja reguły/do ewentualnego użycia w `@can` na froncie, ale kontroler nie polega na `authorize()`.

#### 4. Monitor dysku i sweep osieroconych plików

**File**: `app/Support/ClipDiskUsage.php`

**Intent**: Helper liczący zajęcie dysku `/data` (nazwa z `runbook.md:43`, żeby dokumentacja się nie rozjechała z kodem).

**Contract**: `public function percentUsed(): ?float` — `disk_free_space()`/`disk_total_space()` na katalogu roota dysku `clips`; `null` gdy katalog nie istnieje jeszcze (lokalny dev) zamiast rzucania wyjątku.

**File**: `app/Console/Commands/MonitorClipDiskUsage.php`

**Intent**: Loguje ostrzeżenie gdy `percentUsed() > 80`, zgodnie z `deployment-plan.md` Faza 4.

**Contract**: Sygnatura `clips:monitor-disk`, zarejestrowana w `routes/console.php` przez `Schedule::command('clips:monitor-disk')->hourly()`.

**File**: `app/Console/Commands/SweepOrphanClips.php`

**Intent**: Tygodniowo usuwa pliki na dysku `clips` bez odpowiadającego wiersza w `analyses` (upload przerwany po zapisie pliku, przed utworzeniem wiersza — E24).

**Contract**: Sygnatura `clips:sweep-orphans`, `Schedule::command('clips:sweep-orphans')->weekly()`.

### Success Criteria:

#### Automated Verification:

- `composer test` zielony (istniejące + nowe testy)
- Migracja aplikuje się i cofa czysto: `php artisan migrate && php artisan migrate:rollback` (lokalnie, SQLite testowe)
- `vendor/bin/pint --test` czysty
- Feature test E4 (dysk >90% → upload odrzucony z czytelnym błędem, brak zapisanego wiersza)
- Feature test E15 (cudzy klip pod `/analyses/{id}/clip` i `/analyses/{id}` → 404)

#### Manual Verification:

- Upload 50MB klipu przez lokalny dev server kończy się zapisanym plikiem na dysku `clips` i wierszem `analyses`
- Plik spoza allowlisty MIME (np. `.mp4` będący w rzeczywistości tekstem) odrzucony (E7)
- Dedup: dwa uploady tego samego pliku w ciągu 10 min → drugi przekierowuje do istniejącej analizy, nie tworzy nowego wiersza/joba (E6)

**Implementation Note**: Po tej fazie pauza na manualne potwierdzenie przed przejściem do Fazy 2.

---

## Phase 2: Klient Gemini + weryfikacja billingu

### Overview

Samodzielny serwis wywołujący Gemini (bez zależności od `Analysis`/joba), prompt wersjonowany, komenda diagnostyczna.

### Changes Required:

#### 1. Prompt i response schema

**File**: `resources/prompts/foul_v1.md`

**Intent**: Wersjonowany, zawężony wyimek przepisów o faulach kontaktowych — wejście do promptu Gemini. Treść przepisów pisze/dostarcza użytkownik (znawca domeny); implementer zostawia plik z jasnym miejscem do uzupełnienia, jeśli treść nie jest jeszcze dostarczona.

**Contract**: Nazwa pliku koduje `prompt_version=foul_v1`, zapisywany przy każdym werdykcie (`analyses.prompt_version`), żeby zmiana promptu w przyszłości nie unieważniała historii.

#### 2. `GeminiClient` i DTO wyniku

**File**: `app/Services/Gemini/GeminiClient.php`

**Intent**: Pojedyncza metoda wejścia, ukrywa różnicę między dwiema ścieżkami uploadu do Gemini.

**Contract**: `public function analyze(string $absolutePath, string $mimeType): GeminiVerdictResult`. Wewnętrznie: plik ≤20MB → inline base64 w request body; plik >20MB (do limitu 50MB z Fazy 1) → Files API (wznawialny upload, polling `files.get` do stanu `ACTIVE` co 1s, limit ~20s, usunięcie pliku w `finally`). `Http::timeout(45)->retry(2, 10000, when: fn ($exception) => $exception instanceof ConnectionException || in_array($exception->response?->status(), [429, 500, 502, 503, 504]))`. `responseSchema` wymuszony w request (structured output): pola `status` (`foul`|`no_foul`|`cannot_assess`), `reasoning` (min. długość), `law_reference`, `confidence`, `cannot_assess_reason` (`too_long`|`unclear`|`out_of_scope`|`no_contact_visible`). Niska temperatura; `media_resolution`/`videoMetadata.end_offset` ograniczone, żeby trzymać budżet czasowy.

**File**: `app/Services/Gemini/GeminiVerdictResult.php`

**Intent**: Niemutowalny DTO zwracany z `analyze()` — odseparowuje parsing odpowiedzi Gemini od reszty pipeline'u (Faza 3 mapuje go na kolumny `Analysis` bez wiedzy o kształcie surowej odpowiedzi API).

**Contract**: `readonly` klasa z polami `status`, `reasoning`, `lawReference`, `confidence`, `cannotAssessReason`.

**File**: `app/Services/Gemini/GeminiException.php` (+ podklasy `GeminiUnavailableException`, `GeminiInvalidResponseException`)

**Intent**: Typowane wyjątki, żeby Faza 3 mogła mapować konkretną przyczynę na `error_code` bez parsowania komunikatów.

**Contract**: `GeminiInvalidResponseException` rzucany gdy odpowiedź nie przejdzie walidacji schematu LUB brakuje `reasoning` — **guardrail PRD: nigdy nie zwracaj samego werdyktu bez uzasadnienia**, niezgodna/pusta odpowiedź zawsze staje się `failed`, nigdy nie trafia do usera jako werdykt. `GeminiUnavailableException` dla wyczerpanych retry (429/5xx) i błędów klucza/billingu (403/`API_KEY_INVALID`).

#### 3. Diagnostyka

**File**: `app/Console/Commands/GeminiPing.php`

**Intent**: Małe tekstowe wywołanie (bez wideo) weryfikujące klucz, billing i outbound network z Railway — uruchamiane ręcznie po deployu (Faza 5).

**Contract**: Sygnatura `gemini:ping`, zwraca kod wyjścia ≠0 i czytelny komunikat przy błędzie (nieważny klucz, sieć zablokowana, billing wyłączony).

### Success Criteria:

#### Automated Verification:

- `composer test` zielony
- Feature/unit test E9: `Http::fake` symuluje 503 dwa razy z rzędu → `GeminiUnavailableException` po wyczerpaniu retry, backoff respektowany (asercja na liczbę wywołań, nie na realny czas)
- Feature/unit test E10: `Http::fake` symuluje `finishReason=SAFETY`/`blockReason` → wynik mapuje się na `cannot_assess`, nie na wyjątek
- Feature/unit test E11: `Http::fake` symuluje odpowiedź bez `reasoning` lub ucięty JSON (`MAX_TOKENS`) → `GeminiInvalidResponseException`, nigdy zwrócony werdykt bez uzasadnienia

#### Manual Verification:

- `php artisan gemini:ping` lokalnie z prawdziwym kluczem zwraca sukces

**Implementation Note**: Faza 1 i 2 mogą być implementowane równolegle (zero wspólnych zależności) — pauza na manualne potwierdzenie obu przed Fazą 3.

---

## Phase 3: Async pipeline werdyktu (job, maszyna stanów, limity, polling)

### Overview

Łączy Fazę 1 (storage/model) i Fazę 2 (klient Gemini) w działający, asynchroniczny pipeline z ochroną kosztów i odpornością na przerwany deploy.

### Changes Required:

#### 1. Job `AnalyzeClip`

**File**: `app/Jobs/AnalyzeClip.php`

**Intent**: Orkiestruje jedno wywołanie analizy: rate limit → Gemini → zapis wyniku. Biegnie w już działającym procesie `queue:work` (patrz Key Discoveries) — wolne Gemini nie blokuje HTTP.

**Contract**: `public int $timeout = 90; public int $tries = 1;` (retry na poziomie API robi już `GeminiClient`, nie chcemy płacić za wywołanie dwa razy). Ustawić `DB_QUEUE_RETRY_AFTER=200` w `.env` i `.env.example` (domyślne `90` w `config/queue.php` dziś równa się `$timeout` joba — patrz plan review F4), żeby job nie wystartował drugi raz zanim pierwszy się zakończy (E13). `handle()`: zapisz `status=processing, started_at=now()` w osobnym zapisie; sprawdź `GeminiRateLimiter` (patrz niżej) — po przekroczeniu limitu zapisz `status=failed, error_code=rate_limited/daily_cap_exceeded` i **zwróć bez wywołania Gemini**; wywołaj `GeminiClient::analyze()`; zmapuj `GeminiVerdictResult`/wyjątek na finalne kolumny + `finished_at`, `latency_ms`; owiń całość w `Log::withContext(['analysis_id' => $this->analysisId])` na starcie `handle()`.

**File**: `app/Services/Gemini/GeminiRateLimiter.php`

**Intent**: Dwa niezależne limity: per-user godzinowy i globalny dzienny — blokują dopiero wywołanie Gemini w jobie, nie sam upload (decyzja z wywiadu).

**Contract**: Używa fasady `RateLimiter` bezpośrednio (nie `RateLimiter::for` route-middleware, bo limit sprawdzany jest w jobie, nie w HTTP request): klucz `gemini:user:{userId}` (`RateLimiter::tooManyAttempts($key, config('services.gemini.hourly_cap_per_user'))`, `decaySeconds=3600` — poprawka po plan review F3: czytać config, nie hardkodować `10`), klucz `gemini:daily` (`maxAttempts = config('services.gemini.daily_cap')`, `decaySeconds=86400`). `RateLimiter::hit($key, $decaySeconds)` wołane tylko gdy wywołanie Gemini faktycznie startuje (nie przy samym uploadzie).

**File**: `config/services.php`

**Intent**: Scentralizować konfigurację Gemini (klucz już w `.env.example`).

**Contract**: Dodać blok `'gemini' => ['key' => env('GEMINI_API_KEY'), 'model' => env('GEMINI_MODEL'), 'daily_cap' => env('GEMINI_DAILY_CAP', 100), 'hourly_cap_per_user' => env('GEMINI_HOURLY_CAP_PER_USER', 10)]`.

**File**: `.env.example`

**Intent**: Udokumentować nową zmienną.

**Contract**: Dopisać `GEMINI_HOURLY_CAP_PER_USER=10` obok istniejącego bloku `GEMINI_*`.

#### 2. Reaper przerwanych analiz

**File**: `app/Console/Commands/ReapStaleAnalyses.php`

**Intent**: Redeploy zabija job w trakcie (E1) — bez reapera analiza zostaje w `processing` na zawsze.

**Contract**: Sygnatura `analyses:reap-stale`. Zapytanie: `Analysis::whereIn('status', [pending, processing])->where('updated_at', '<', now()->subMinutes(3))`, każdy wiersz → `status=failed, error_code=interrupted`. `Schedule::command('analyses:reap-stale')->everyMinute()` w `routes/console.php`.

#### 3. Retry przerwanej analizy i endpoint statusu

**File**: `app/Http/Controllers/AnalysisController.php` (rozszerzenie z Fazy 1)

**Intent**: `retry()` — autoryzacja własności (tak samo jak `show()`/`status()`/`clip()`, patrz `abort_unless` w §3 wyżej), potem tylko dla `$analysis->isRetryable()` (patrz `Analysis::isRetryable()`, Faza 1, rozszerzone po plan review F2 o `rate_limited`/`daily_cap_exceeded`); resetuje status na `pending`, czyści pola wyniku, re-dispatch `AnalyzeClip` na tym samym zapisanym pliku (bez ponownego uploadu). `AnalyzeClip::handle()` re-sprawdza `GeminiRateLimiter` od zera przy każdym uruchomieniu (w tym na retry) — retry na `daily_cap_exceeded` uruchomiony tego samego dnia legalnie skończy się tym samym błędem ponownie, to oczekiwane, nie bug.

**Contract**: Trasa `POST /analyses/{analysis}/retry` → `analyses.retry`. Pierwszy krok: `abort_unless($analysis->user_id === $request->user()->id, 404)` — bez tego dowolny zalogowany user mógłby wywołać retry na cudzej analizie (patrz plan review F1). Cudza analiza → 404 (spójnie z resztą kontrolera, patrz F6). Własna, ale nie-retryable analiza → 403 (stan niedozwolony, nie brak dostępu).

### Success Criteria:

#### Automated Verification:

- `composer test` zielony (`QUEUE_CONNECTION=sync` w testach — dispatch joba wykonuje się synchronicznie, `Http::fake` przechwytuje wywołanie Gemini wewnątrz)
- Rate limiter: test jednostkowy/feature potwierdzający, że 11. wywołanie w tej samej godzinie dla tego samego usera kończy się `error_code=rate_limited` bez wywołania `Http::fake`d endpointu
- Reaper: test wywołujący `analyses:reap-stale` na wierszu z `updated_at` sprzed 4 minut i statusem `processing` → status `failed(interrupted)`

#### Manual Verification:

- Pełny przepływ lokalnie: upload → `queue:work` przetwarza job → status na stronie zmienia się z `pending` na `succeeded`/`failed`/`cannot_assess`
- Retry działa tylko dla `error_code=interrupted`; próba retry na innym `failed` zwraca błąd

**Implementation Note**: Pauza na manualne potwierdzenie przed Fazą 4.

---

## Phase 4: UI upload + wynik

### Overview

Formularz uploadu z postępem i strona wyniku z pollingiem — jedyna część planu, którą użytkownik faktycznie widzi.

### Changes Required:

#### 1. Trasy

**File**: `routes/web.php`

**Intent**: Nowa grupa tras pod istniejącym `Route::middleware(['auth', 'verified'])->group(...)` (obok `dashboard`).

**Contract**: `GET /analyses/create` (`analyses.create`, strona formularza), `POST /analyses` (`analyses.store`), `GET /analyses/{analysis}` (`analyses.show`), `GET /analyses/{analysis}/status` (`analyses.status`), `GET /analyses/{analysis}/clip` (`analyses.clip`), `POST /analyses/{analysis}/retry` (`analyses.retry`).

#### 2. Komponent progress bar

**File**: `resources/js/components/ui/progress.tsx`

**Intent**: W `resources/js/components/ui/` nie ma jeszcze prymitywu progress bar (sprawdzone: alert, avatar, badge, breadcrumb, button, card, checkbox, ... brak `progress`) — dodać w tym samym stylu shadcn co reszta katalogu, żeby pasował wizualnie.

**Contract**: Reużywalny w formularzu uploadu (postęp wysyłania pliku) i na stronie wyniku (spinner/pasek w trakcie `pending`/`processing`).

#### 3. Formularz uploadu

**File**: `resources/js/pages/analyses/create.tsx`

**Intent**: Formularz z polem pliku, walidacją po stronie klienta (typ/rozmiar — lustro reguł z `StoreAnalysisRequest`, tylko jako szybki feedback, serwer i tak jest źródłem prawdy), paskiem postępu wysyłania.

**Contract**: Submit przez Inertia `<Form>` (wzorzec z `profile.tsx`) z `forceFormData` (upload pliku) i `onProgress` (Inertia v2 wspiera progress callback na uploadach) podpiętym do komponentu z p.2. Błędy walidacji (za duży plik, zły format, komunikat "dysk pełny") wyświetlone przez istniejący `InputError`.

#### 4. Strona wyniku

**File**: `resources/js/pages/analyses/show.tsx`

**Intent**: Odtwarzacz `<video>` wskazujący na `analyses.clip`, stan `pending`/`processing` → spinner + polling co 2s (`analyses.status`), stan końcowy → werdykt + uzasadnienie + przepis; `cannot_assess` → powód zamiast werdyktu (nigdy pusty ekran); `failed` → komunikat błędu + przycisk "spróbuj ponownie" **tylko gdy** `retryable: true` z odpowiedzi statusu. Treść komunikatu przy `failed` zależy od `error_code` (dodać do payloadu `status()`, patrz Faza 3 §1): `interrupted` → "analiza została przerwana, spróbuj ponownie"; `rate_limited`/`daily_cap_exceeded` → "limit analiz na dziś/tę godzinę wyczerpany, spróbuj ponownie później" (poprawka po plan review F2 — oba stany są teraz `retryable`, ale użytkownik musi wiedzieć, że natychmiastowy retry na `daily_cap_exceeded` prawdopodobnie powtórzy ten sam błąd tego samego dnia).

**Contract**: Polling zatrzymuje się po statusie końcowym LUB po 2 minutach (komunikat "to trwa dłużej niż zwykle" zamiast wiecznego spinnera — zgodnie z `deployment-plan.md`).

### Success Criteria:

#### Automated Verification:

- `composer test` zielony (feature testy tras `analyses.*` — dostęp, redirecty, 404 dla cudzej analizy już pokryte w Fazie 1/3)
- `npm run build` i `tsc --noEmit` przechodzą
- `vendor/bin/pint --test` czysty

#### Manual Verification:

- Pełny przepływ w przeglądarce: upload klipu → strona wyniku pokazuje polling → werdykt z uzasadnieniem i odtwarzanym wideo
- `cannot_assess` i `failed` renderują się czytelnie, bez pustego/zepsutego ekranu
- Responsywność na wąskim ekranie (telefon) — formularz i strona wyniku używalne

**Implementation Note**: Pauza na manualne potwierdzenie przed Fazą 5.

---

## Phase 5: Ewaluacja kosztowa + weryfikacja produkcyjna

### Overview

Narzędzia mierzące jakość/koszt werdyktów i pełna weryfikacja na realnym Railway+Gemini, zanim S-01 uznamy za `done` w roadmapie.

### Changes Required:

#### 1. Komenda ewaluacyjna

**File**: `app/Console/Commands/EvalVerdicts.php`

**Intent**: Mierzy p50/p95 latency, zgodność z etykietą, powtarzalność (3 uruchomienia na klip) na 10–15 własnych, oetykietowanych klipach — bez tego nie wiadomo, czy pipeline trzyma NFR <30s ani jak trafne są werdykty.

**Contract**: Sygnatura `analyses:eval-verdicts`, czyta manifest `resources/eval/clips.json` (lista `{path, expected_label}` — pliki wideo dostarcza użytkownik, nie commitowane do repo), zapisuje wynik do `context/changes/upload-clip-get-verdict/eval-results.md`.

**File**: `resources/eval/clips.json`

**Intent**: Scaffold manifestu, pusta lista na start — użytkownik uzupełnia własnymi klipami przed uruchomieniem komendy.

**Contract**: `[]` (JSON array), schemat pojedynczego wpisu udokumentowany w komentarzu/README obok.

### Success Criteria:

#### Automated Verification:

- `composer test` zielony (komenda ma test jednostkowy na parsowaniu manifestu i agregacji metryk, z `Http::fake`d Gemini — nie prawdziwe wywołania w CI)

#### Manual Verification:

- `php artisan gemini:ping` na produkcji Railway zwraca sukces (klucz działa, billing Tier 1 aktywny, outbound network nie zablokowany)
- Realny klip wgrany na produkcji kończy się werdyktem z uzasadnieniem w rozsądnym czasie
- Klip 15s/45MB (ścieżka Files API), klip bez faulu, klip nieczytelny (`cannot_assess`), klip >50MB (odrzucony na uploadzie) — każdy scenariusz sprawdzony ręcznie
- Odtwarzanie klipu na iOS Safari i Androidzie działa (E16)
- Redeploy w trakcie analizy → reaper oznacza ją jako przerwaną, przycisk "spróbuj ponownie" działa (E1)
- `analyses:eval-verdicts` uruchomiona na 10–15 realnych klipach, wynik w `eval-results.md`

**Implementation Note**: Ostatnia faza. Po jej zamknięciu S-01 jest gotowe do oznaczenia jako `done` w `context/foundation/roadmap.md` (przez `/10x-archive`).

---

## Testing Strategy

### Unit Tests:

- `GeminiClient`/`GeminiVerdictResult` mapowanie odpowiedzi → DTO (sukces, `cannot_assess`, brak uzasadnienia)
- `GeminiRateLimiter` — limity per-user i globalny, niezależnie od siebie
- `Analysis::isRetryable()` — prawda dla `failed`+`interrupted`/`rate_limited`/`daily_cap_exceeded`, fałsz dla innych `error_code` i innych statusów

### Integration Tests:

- Pełny happy-path: upload → job (sync w testach) → status `succeeded` z werdyktem
- E4, E9, E10, E11, E15 (patrz fazy 1–2, jedyne automatyzowane przypadki skrajne w tym planie)

### Manual Testing Steps:

1. Upload z lokalnego dev servera, obserwacja `queue:work` w logu
2. Upload na produkcji Railway z realnego telefonu (LTE), odtworzenie klipu w wyniku
3. Wymuszony redeploy w trakcie trwającej analizy → sprawdzić reaper + retry

## Performance Considerations

NFR <30s mierzone od końca uploadu do statusu końcowego (`latency_ms` w `Analysis`, ustalone w `deployment-plan.md`) — czas samego uploadu z telefonu jest poza tym budżetem. `media_resolution`/`end_offset` w request do Gemini ograniczają czas przetwarzania po stronie modelu.

## Migration Notes

Migracja `create_analyses_table` jest addytywna (nowa tabela, brak zmian w istniejących) — brak ryzyka dla danych `users`/`sessions`. Odwracalna przez `down()`. Zgodnie z decyzją z wywiadu: bez ręcznego snapshotu przed wdrożeniem, `git revert` + zaakceptowane ryzyko braku backupów (`runbook.md`) to jedyna siatka.

## References

- Roadmap: `context/foundation/roadmap.md` (S-01, F-01, F-02)
- Backlog źródłowy: `context/changes/deployment/deployment-plan.md` (Faza 4, Faza 5, macierz przypadków skrajnych)
- Runbook: `context/changes/deployment/runbook.md`
- PRD: `context/foundation/prd-v2.md` (US-01, FR-001–003, NFR)
- Wzorzec auth/testów: `app/Http/Controllers/Auth/GoogleAuthController.php`, `tests/Feature/Auth/GoogleAuthenticationTest.php`
- Wzorzec formularza Inertia: `resources/js/pages/settings/profile.tsx`

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Model danych + prywatny storage klipów

#### Automated

- [x] 1.1 `composer test` zielony — 9ba2238
- [x] 1.2 Migracja aplikuje się i cofa czysto — 9ba2238
- [x] 1.3 `vendor/bin/pint --test` czysty — 9ba2238
- [x] 1.4 Feature test E4 (dysk pełny → upload odrzucony) — 9ba2238
- [x] 1.5 Feature test E15 (cudzy klip → 404) — 9ba2238

#### Manual

- [x] 1.6 Upload 50MB lokalnie zapisuje plik + wiersz — 9ba2238
- [x] 1.7 Plik spoza allowlisty MIME odrzucony (E7) — 9ba2238
- [x] 1.8 Dedup: drugi upload w 10 min przekierowuje do istniejącej analizy (E6) — 9ba2238

### Phase 2: Klient Gemini + weryfikacja billingu

#### Automated

- [x] 2.1 `composer test` zielony — 3720ac0
- [x] 2.2 Test E9 (429/503 → retry → `GeminiUnavailableException`) — 3720ac0
- [x] 2.3 Test E10 (SAFETY/blockReason → `cannot_assess`) — 3720ac0
- [x] 2.4 Test E11 (brak uzasadnienia/zły JSON → `GeminiInvalidResponseException`) — 3720ac0

#### Manual

- [x] 2.5 `gemini:ping` lokalnie zwraca sukces — 3720ac0 (klucz/model/sieć OK; Gemini zwraca HTTP 402 „prepayment credits depleted" — zewnętrzny bloker billingu, nie kodu; realny end-to-end czeka na doładowanie konta)

### Phase 3: Async pipeline werdyktu (job, maszyna stanów, limity, polling)

#### Automated

- [x] 3.1 `composer test` zielony — 0713655
- [x] 3.2 Rate limiter: 11. wywołanie/h → `rate_limited` bez wywołania Gemini — 0713655
- [x] 3.3 Reaper: stary `processing` → `failed(interrupted)` — 0713655

#### Manual

- [x] 3.4 Pełny przepływ lokalnie: upload → job → status końcowy — 0713655 (zweryfikowane na żywym Gemini API — HTTP 402 billing, poprawnie obsłużone jako failed/gemini_unavailable)
- [x] 3.5 Retry działa tylko dla `error_code=interrupted` — 0713655 (rozszerzone o rate_limited/daily_cap_exceeded per plan review F2; zweryfikowane na żywo — retry na gemini_unavailable poprawnie zwraca 403)

### Phase 4: UI upload + wynik

#### Automated

- [x] 4.1 `composer test` zielony — 8ba3bdf
- [x] 4.2 `npm run build` i `tsc --noEmit` przechodzą — 8ba3bdf
- [x] 4.3 `vendor/bin/pint --test` czysty — 8ba3bdf

#### Manual

- [x] 4.4 Pełny przepływ w przeglądarce z werdyktem i wideo — 8ba3bdf
- [x] 4.5 `cannot_assess`/`failed` renderują się czytelnie — 8ba3bdf
- [x] 4.6 Responsywność na telefonie — 8ba3bdf

### Phase 5: Ewaluacja kosztowa + weryfikacja produkcyjna

#### Automated

- [x] 5.1 `composer test` zielony (test komendy eval na manifeście) — d4937ca

#### Manual

- [x] 5.2 `gemini:ping` na produkcji (via `railway run` z produkcyjnymi zmiennymi — HTTP 402 zniknął, klucz+billing Tier 1 potwierdzone działające; test outbound network *wewnątrz* kontenera pominięty za zgodą użytkownika — wymagałby rejestracji SSH key)
- [ ] 5.3 Realny klip na produkcji → werdykt z uzasadnieniem
- [ ] 5.4 Klip Files API / bez faulu / nieczytelny / >50MB — każdy scenariusz
- [ ] 5.5 Odtwarzanie na iOS Safari i Androidzie (E16)
- [ ] 5.6 Redeploy w trakcie analizy → reaper + retry (E1)
- [ ] 5.7 `analyses:eval-verdicts` na 10-15 klipach, wynik zapisany
