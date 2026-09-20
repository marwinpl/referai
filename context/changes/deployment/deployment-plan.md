# Plan: integracje + deployment refer-ai na Railway

Źródło prawdy: `context/foundation/infrastructure.md` (Railway, SQLite na woluminie `/data`), `prd-v2.md` (FR-001..008, NFR <30 s, klip prywatny), `tech-stack.md`.
**Krok 0 po zatwierdzeniu (wykonanie):** zapisać ten plan jako `context/changes/deployment/deployment-plan.md` (ścieżka wskazana przez użytkownika; w plan mode mogę pisać tylko do pliku planu, więc kopia powstaje zaraz po zatwierdzeniu). Ta kopia jest trackerem i audit trailem: odhaczaj `[ ]` i aktualizuj statusy tam. CLAUDE.md wspomina starszą ścieżkę `context/deployment/deploy-plan.md`, zaktualizuję to odniesienie (Faza 7).

Legenda: ⬜ todo · 🟨 w toku · ✅ zrobione · ⛔ zablokowane. `[H]` = tylko człowiek (konto, sekret, panel, rzeczy nieodwracalne). `[A]` = agent może wykonać. `[V]` = weryfikacja/test.

## Context

Repo to goły szkielet Laravela 13: brak auth, uploadu, integracji z Gemini, CI i **zero commitów** (wszystko untracked). `bootstrap/app.php` ma już `trustProxies('*')`, `config/database.php` ma WAL/busy_timeout/synchronous (zweryfikowane), `/up` health istnieje. Cel: dowieźć MVP (deadline 2026-11-04) z czterema zewnętrznymi zależnościami: **Railway, Gemini API, Google OAuth, dostawca maili** — z jawnie obsłużonymi przypadkami skrajnymi i backupem.

Decyzje użytkownika (2026-09-20):
- Auth: **starter kit Fortify (email+hasło) + Google OAuth (Socialite)** ⇒ potrzebny dostawca maili.
- Werdykt: **job w tym samym kontenerze + polling** (`queue:work` obok serwera, UI odpytuje status).
- Backup: **tylko backupy Railway** (bez kopii off-site). Ryzyko utraty konta/projektu Railway świadomie zaakceptowane; dokładam tanie lokalne snapshoty SQLite (Faza 6).

## Tracker faz

| # | Faza | Status | Gate wyjścia |
|---|---|---|---|
| 0 | Konta, decyzje, twarde bramki | ⬜ | Gemini na płatnym tierze, OAuth client, domena do maili |
| 1 | Baseline repo, CI, konfiguracja deployu | ⬜ | CI zielone na PR, `railway.json` + `start-container.sh` w repo |
| 2 | Walking skeleton na Railway | ⬜ | Persistence check (user + plik przeżywają redeploy) |
| 3 | Auth: Fortify + Google OAuth + maile | ⬜ | Logowanie obiema drogami działa na produkcji |
| 4 | Klipy: prywatny storage + upload | ⬜ | Upload 50 MB z telefonu, cudzy klip = 404 |
| 5 | Gemini: pipeline werdyktu (job + polling) | ⬜ | p95 < 30 s na zestawie ewaluacyjnym, reaper działa |
| 6 | Operacje: backupy, alerty, koszty, runbook | ⬜ | Drill: restore + rollback udokumentowane |
| 7 | Gotowość do startu | ⬜ | Checklista launchowa 100% |

Kolejność ma znaczenie: skeleton (2) przed featurami, bo pre-mortem z infrastructure.md mówi, że najgorsza awaria to utrata danych/klipów przy pierwszym deployu.

---

## Instrukcje krok po kroku: czynności, które musisz wykonać Ty

Nazwy pozycji w panelach zmieniają się dość często. Jeśli czegoś nie widzisz, szukaj po słowach kluczowych i daj mi znać, co widzisz na ekranie.

**Zasady dla sekretów:** klucze (Gemini, Google client secret, Resend, `APP_KEY`) wklejasz **wyłącznie** do Railway Variables i do lokalnego `.env` (jest w `.gitignore`). **Nie wklejaj ich do czatu.** Mnie wystarczy „gotowe" oraz wartości niesekretne (domena Railway, nazwa projektu). Nazwy zmiennych mogę sprawdzić przez `railway variables`, ale nie potrzebuję ich wartości.

Polecenia interaktywne uruchamiaj w tej sesji z prefiksem `!`, np. `! railway login`.

### H1. Narzędzia lokalne (Faza 0)
1. Zainstaluj CLI Railway: `brew install railway`. Sprawdź: `railway --version` (potrzebna ≥ 5.44 dla `railway mcp`).
2. Opcjonalnie GitHub CLI (ułatwia mi pracę z repo i PR): `brew install gh`, potem `! gh auth login`.
3. Zaloguj się do Railway: `! railway login` (otworzy przeglądarkę).

### H2. Repozytorium GitHub (Faza 0)
1. Wejdź na github.com/new. Nazwa: `refer-ai`, widoczność **Private**, **bez** README, .gitignore i licencji (repo lokalne ma już własne pliki).
2. Po utworzeniu: Settings → Code security → włącz **Secret scanning** i **Push protection**.
3. Napisz mi „repo gotowe" i podaj URL (np. `git@github.com:<login>/refer-ai.git`). Ja dodam remote i zrobię pierwszy commit.
4. Po pierwszym zielonym CI (Faza 1): Settings → Branches → Add branch protection rule dla `main` → zaznacz „Require status checks to pass" i wybierz job z CI.

### H3. Google Cloud + klucz Gemini na PŁATNYM tierze (Faza 0, twardy gate)
Dlaczego: darmowy tier Gemini trenuje na Twoich danych i dopuszcza recenzję człowieka, a w Polsce (EOG) wolno używać tylko płatnego. Klipy mają być prywatne.
1. console.cloud.google.com → wybór projektu u góry → **New project** → nazwa `refer-ai` → Create.
2. Menu → **Billing** → połącz konto rozliczeniowe (karta) z projektem `refer-ai`.
3. Otwórz aistudio.google.com/apikey → **Create API key** → w polu projektu wybierz **`refer-ai`** (ten z billingiem; jeśli AI Studio go nie widzi, użyj „Import project").
4. W AI Studio sprawdź, że projekt ma plan **płatny / Tier 1** (lista kluczy lub strona Usage pokazuje tier). Jeśli nadal „Free tier", billing nie jest podpięty do tego projektu.
5. Skopiuj klucz. Wklej do Railway Variables jako `GEMINI_API_KEY` (H6) i do lokalnego `.env`.
6. Budżet: Cloud Console → Billing → **Budgets & alerts** → Create budget: 10 USD/mies., alerty na 50%, 90%, 100%. To tylko powiadomienia, nie twardy limit. Twardy bezpiecznik robi aplikacja (limit dzienny), więc niczego więcej nie ustawiaj.
7. Opcjonalnie zawęź klucz: APIs & Services → Credentials → klucz → **API restrictions** → Restrict key → „Generative Language API".

### H4. Klient Google OAuth (Faza 0, uzupełnienie po Fazie 2)
1. W tym samym projekcie: APIs & Services → **OAuth consent screen** (w nowym UI „Google Auth Platform").
2. Branding: nazwa aplikacji „ReferAI", e-mail wsparcia (Twój), e-mail dewelopera.
3. Audience: **External**.
4. Data access → Add scopes: `openid`, `.../auth/userinfo.email`, `.../auth/userinfo.profile`. **Tylko te trzy**, żeby nie wymagać weryfikacji aplikacji.
5. Audience → **Publish app** (status „In production"). W statusie „Testing" mogłoby się zalogować tylko 100 ręcznie dodanych osób.
6. Clients → **Create client** → typ **Web application** → nazwa `refer-ai-web`.
   - Authorized redirect URIs, teraz: `http://localhost:8000/auth/google/callback`.
   - Po Fazie 2 (gdy będziesz znać domenę Railway) dodaj: `https://<domena-railway>/auth/google/callback`.
7. Skopiuj **Client ID** i **Client secret**. Wklej do Railway Variables jako `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` i do lokalnego `.env`.

### H5. Domena i Resend (Faza 0)
1. Jeśli masz domenę, użyj jej (najlepiej subdomeny, np. `mail.twojadomena.pl`). Jeśli nie, kup dowolną u rejestratora (~10–15 zł/rok). **Bez domeny** wybieramy fallback z Fazy 0 (wyłączenie weryfikacji e-mail i resetu hasła), napisz mi o tym.
2. resend.com → załóż konto → **Domains** → Add Domain → wpisz domenę/subdomenę, region najbliższy (EU).
3. Resend pokaże rekordy DNS (SPF/TXT, DKIM, ewentualnie MX). Dodaj je w panelu DNS rejestratora dokładnie tak, jak podano, potem kliknij **Verify** (propagacja: kilka minut do kilku godzin).
4. Zalecane: dodaj rekord TXT `_dmarc` o wartości `v=DMARC1; p=none;`.
5. **API Keys** → Create API Key → uprawnienie **Sending access**, ogranicz do swojej domeny. Skopiuj klucz do Railway Variables jako `RESEND_API_KEY` i do `.env`.
6. Podaj mi adres nadawcy, którego chcesz używać (np. `noreply@mail.twojadomena.pl`). To niesekretne.

### H6. Projekt Railway (Faza 2)
1. Upgrade do Hobby: railway.com → workspace → Settings → **Billing** → plan **Hobby** (5 USD/mies. minimum). Uwaga na cykle rozliczeniowe (patrz Faza 0).
2. Limity: Workspace → Settings → **Usage** → ustaw **Hard limit ≈ 8 USD** oraz alert e-mail ≈ 4 USD.
3. **New Project** → **Deploy from GitHub repo** → zainstaluj aplikację Railway na GitHubie **tylko dla repo `refer-ai`** → wybierz repo. Jeśli build ruszy od razu bez zmiennych, anuluj go (deployment → Remove) i wróć po ustawieniu zmiennych.
4. W serwisie: **Settings → Networking → Generate Domain**. Przekaż mi domenę (niesekretna) i dodaj ją jako redirect URI w Google (H4 pkt 6).
5. **Wolumen:** kliknij prawym na canvasie (lub `Cmd+K`) → **Add Volume** → podłącz do serwisu → **Mount path: `/data`** (dokładnie tak, nie `/app/...`).
6. **Zmienne:** serwis → **Variables → Raw Editor**. Ja przygotuję blok z zmiennymi niesekretnymi (`APP_ENV`, `APP_URL`, `DB_DATABASE`, `LOG_*` itd.), Ty wklejasz go i dopisujesz sekrety:
   - `APP_KEY`: wygeneruj lokalnie `php artisan key:generate --show` i wklej wynik (zaczyna się od `base64:`).
   - `GEMINI_API_KEY`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `RESEND_API_KEY`.
   - Zmienne muszą być ustawione **przed pierwszym udanym buildem** (chodzi o `DB_DATABASE=/data/database.sqlite`).
7. **Settings → Source/Deploy:** włącz **Wait for CI** (deploy tylko po zielonym GitHub Actions) i sprawdź, że branch wyzwalający to `main`.
8. **Backups** (zakładka serwisu z wolumenem): włącz **Daily** i **Weekly**. Jeśli zakładki nie ma na Hobby, napisz mi.
9. Po pierwszym deployu napisz „deploy poszedł", a ja przejdę weryfikacje z Fazy 2 przez `railway logs`.

### H7. Monitor uptime (Faza 6)
1. uptimerobot.com (lub BetterStack) → konto → **Add New Monitor** → typ HTTP(s), URL `https://<domena-railway>/up`, interwał 5 min.
2. Alert na Twój e-mail. Ustaw opóźnienie alarmu ≥ 2 min, bo każdy redeploy z wolumenem daje krótki przestój.

### H8. Czynności ręczne przy incydentach i na koniec (Faza 6–7)
1. Rotacja sekretu: zmień wartość w Railway Variables → **Redeploy** (potwierdź, że to Ty, nie agent).
2. Rollback awaryjny w panelu: serwis → Deployments → starszy deployment → **Rollback** (tylko gdy `git revert` nie wystarcza; nie cofa wolumenu).
3. Usuwanie serwisu/wolumenu: tylko ręcznie w panelu.
4. Po 2026-11-04: Workspace → Billing → anuluj/obniż plan przed odnowieniem, jeśli nie chcesz drugiego cyklu.

### Kiedy potrzebuję od Ciebie sygnału (podsumowanie)
| Kiedy | Czynność | Co mi przekazać |
|---|---|---|
| Faza 0 | H1, H2, H3, H5, część H4 | „gotowe" + URL repo, adres nadawcy maili |
| Faza 2 | H6, uzupełnienie H4 pkt 6 | domena Railway, „deploy poszedł" |
| Faza 3 | Wklejenie sekretów do Railway (jeśli jeszcze nie) | „sekrety ustawione" |
| Faza 6 | H7 | „monitor ustawiony" |

---

## Zweryfikowane ustalenia (zmieniają plan względem infrastructure.md)

Sprawdzone 2026-09-20 w dokumentacji i źródłach Railpack/Railway/Gemini.

1. **Darmowy tier Gemini trenuje na treściach i dopuszcza recenzję człowieka; w EOG/UK/CH wolno używać wyłącznie płatnego** ([terms](https://ai.google.dev/gemini-api/terms)). To łamie NFR prywatności klipu. **Twardy gate: projekt Google z billingiem (Tier 1).** infrastructure.md tego nie zawiera.
2. **`railway up --ci` kończy się po buildzie, nie po healthchecku** ([docs](https://docs.railway.com/cli/deploying)). Zielone CI ≠ zdrowy deploy. Prostsza droga: auto-deploy z GitHuba + **„Wait for CI"** ([docs](https://docs.railway.com/deployments/github-autodeploys)); wtedy w GitHubie nie trzeba żadnego tokena Railway. Wymaga workflow z triggerem `push` na branchu; deploy jest pomijany po 2 h bez wyniku CI.
3. **Railpack `start-container.sh` (źródło):** `migrate --force` → `storage:link` → `optimize:clear` → `optimize` → FrankenPHP. Nie seeduje (echo kłamie). **Issue #555 (open):** `optimize:clear` czyści store cache przy każdym starcie — przy `CACHE_STORE=database` kasuje liczniki rate limitów po każdym deployu. **Issue #719 (open, fix #740 nie zmergowany):** migracja czyta stary `config:cache`. Oba naprawia własny `start-container.sh` (Faza 1).
4. **Wolumen jest montowany jako root** ([wątek](https://station.railway.com/questions/laravel-app-permission-denied-to-write-0d61fcf2)); `RAILWAY_RUN_UID=0` nie zawsze pomaga. Nieznany: użytkownik procesu w obrazie Railpack. Trzeba `mkdir`/`chown` w start scripcie i przetestować w Fazie 2.
5. **Redeploy z wolumenem zawsze oznacza chwilę przestoju, nawet z healthcheckiem** ([docs](https://docs.railway.com/volumes/reference)). Deploy zabija job w toku ⇒ reaper zawieszonych analiz jest obowiązkowy.
6. **Backupy Railway:** ręczne ≤50% rozmiaru woluminu, brak CLI/API, spójność dla SQLite nieopisana ([docs](https://docs.railway.com/reference/backups)). Nie polegać na nich jako jedynym zabezpieczeniu przed złą migracją ⇒ własny snapshot przed migracją.
7. **PHP z Railpack:** `max_execution_time=30`, **`max_input_time=60`**, `upload_max_filesize=0`, `post_max_size=0`, `memory_limit=-1`. `max_input_time=60` ucina upload 60 MB na wolnym LTE (2 Mb/s ≈ 4 min). Nadpisanie = własny `/php.ini` w rootcie (zastępuje cały plik). Limit body po stronie Caddy: `CADDY_SERVER_EXTRA_DIRECTIVES` (składnia bloku wymaga wieloliniowej wartości; **do zweryfikowania w Fazie 2**).
8. **Gemini:** inline do 100 MB od 2026-01-12, ale base64 dodaje ~33% ⇒ realnie ≤~70 MB surowego pliku, a przy 512 MB RAM to ryzyko OOM. Files API: 2 GB/plik (free) lub 20 GB (paid), retencja 48 h, upload wznawialny + polling stanu. `429 RESOURCE_EXHAUSTED` = limity per projekt. Aktualny stabilny model to `gemini-3.8-flash` wg strony modeli; PRD wyceniał 2.5 Flash. Model musi być w env, nie w kodzie.
9. **Cap uploadu z infrastructure.md (~90 MB) do obniżenia do ~50 MB**: inline base64 + max_input_time + realia telefonu. Klip „krótki" wg PRD to zwykle 10–40 MB.
10. **Kit startowy Laravel 13:** React/Vue/Svelte + Inertia 3 + Fortify (login, rejestracja, reset hasła, weryfikacja e-mail, 2FA); używa Wayfinder (generacja tras w buildzie Vite, wywołuje `php artisan`). W repo **nie ma jeszcze Inertii**, mimo że tech-stack.md ją zakłada. **Do zweryfikowania w Fazie 2:** czy build Wayfinder przechodzi w Railpack (Node instalowany po composerze, przed finalnym krokiem buildu).
11. **Google OAuth:** przy samych scope'ach `openid email profile` weryfikacja aplikacji nie jest wymagana, ale w statusie „Testing" limit to 100 użytkowników testowych ⇒ przełączyć na „In production" ([docs](https://support.google.com/cloud/answer/15549945)).
12. **Resend Free:** 3 000 maili/mies., 100/dzień. Wymóg zweryfikowanej domeny do wysyłki do dowolnych odbiorców — moja wiedza, nie potwierdzone na stronie cennika ⇒ zweryfikować w Fazie 0.

---

## Faza 0 — Konta, decyzje, twarde bramki   Status: ⬜

- [ ] [H] Railway: konto + weryfikacja GitHub. Plan Hobby, **hard usage limit ≈ $8** i alert e-mail ≈ $4. Koszt: start dziś ⇒ ~2,5 cyklu rozliczeniowego do 2026-11-04 ($10–15); start ok. 2026-10-01 ⇒ $5–10. Rekomendacja: Fazy 0–1 robić lokalnie, Hobby włączyć przy Fazie 2 (do sprawdzenia, czy Trial pozwoli na Fazę 2 za darmo; outbound jest tam ograniczony, więc do Fazy 5 i tak Hobby).
- [ ] [H] **Google Cloud: projekt z billingiem (Tier 1) dla Gemini API**, klucz z AI Studio, budżet + alert w GCP, sprawdzić limity w AI Studio. Bez tego Faza 5 jest zablokowana (prywatność + EOG).
- [ ] [H] Google OAuth client (typ Web): ekran zgody z samymi scope'ami `openid email profile`, status „In production", redirect URI dla `http://localhost:8000/auth/google/callback` i domeny produkcyjnej Railway.
- [ ] [H] Domena własna pod maile + konto Resend + rekordy SPF/DKIM/DMARC. **Fallback, jeśli domeny nie będzie:** wyłączyć w `config/fortify.php` `emailVerification()` i `resetPasswords()` i przyjąć brak resetu hasła w MVP (Google OAuth jako droga awaryjna).
- [ ] [H] Repo GitHub (prywatne), włączyć secret scanning + push protection.
- [ ] [H] Rozstrzygnąć: **React czy Vue** dla kitu (domyślnie React; tech-stack dopuszcza oba).
- [ ] [V] Potwierdzić na stronie Resend wymóg domeny i limity; potwierdzić, że aktualny model Gemini (`gemini-3.8-flash` lub nowszy) przyjmuje wideo i nie ma daty wygaszenia.

**Gate:** klucz Gemini działa na płatnym projekcie, OAuth client istnieje, ścieżka maili rozstrzygnięta (domena albo fallback).

## Faza 1 — Baseline repo, CI, konfiguracja deployu   Status: ⬜

- [ ] [A] Sprawdzić `.gitignore` (`.env`, `vendor`, `node_modules`, `database/*.sqlite`, `public/build`), pierwszy commit, push, ochrona `main`.
- [ ] [A] Kit startowy: wygenerować nową aplikację z kitem (Fortify, TS, `--phpunit` — sprawdzić flagi w `laravel new --help`) w katalogu scratchpad i **przenieść** do repo (git jest pusty, więc tanio). Zachować: `config/database.php` (WAL), `bootstrap/app.php` (`trustProxies`), `.npmrc`, `context/`, `.claude/`, `CLAUDE.md`, `AGENTS.md`, `composer.json` (`php ^8.4`). Dodać `laravel/socialite`.
- [ ] [A] `.github/workflows/ci.yml`: PHP 8.4, `composer install`, `composer test` (nie gołe phpunit), `vendor/bin/pint --test`, `npm ci --ignore-scripts`, `npm run build` (łapie problemy Wayfinder/Vite przed Railway). Trigger `push` na `main` i `pull_request` (wymóg „Wait for CI").
- [ ] [A] `railway.json`: builder `RAILPACK`, **`railpackVersion` przypięta** (własny start script jest kruchy wobec zmian upstreamu), `healthcheckPath: /up`, `healthcheckTimeout: 120`, `restartPolicyType: ON_FAILURE` z limitem prób, `drainingSeconds: 60`. Bez `preDeployCommand` (brak wolumenu w pre-deploy).
- [ ] [A] Własny `start-container.sh` w rootcie repo (zastępuje domyślny; skopiować `IS_LARAVEL` guard i wywołanie `docker-php-entrypoint --config /Caddyfile --adapter caddyfile` z upstreamu):
  1. `mkdir -p /data/videos /data/backups` + `chown` na użytkownika procesu, jeśli root;
  2. `php artisan app:db-snapshot` (Faza 6) jeśli istnieje `/data/database.sqlite`;
  3. `php artisan config:clear` (fix #719) → `migrate --force`;
  4. `storage:link || true` → `php artisan optimize` (**bez `optimize:clear`**, fix #555);
  5. pętla `queue:work --max-time=3600 --timeout=90` w tle i `schedule:work` w tle;
  6. na końcu proces FrankenPHP.
- [ ] [A] `/php.ini` (pełna kopia upstreamu ze zmianami): `upload_max_filesize=55M`, `post_max_size=60M`, `max_input_time=300`, `max_execution_time=120`, `memory_limit=256M`.
- [ ] [A] Health: nasłuch na `DiagnosingHealth` w `AppServiceProvider` — `select 1` na SQLite + zapisywalność `/data`. Zły wolumen = nieudany deploy zamiast cichej awarii.
- [ ] [A] `.env.example` na produkcyjne nazwy zmiennych (Gemini, Google, Resend, `CLIPS_PATH`), bez sekretów.

**Gate:** CI zielone na PR; `railway.json`, `start-container.sh`, `php.ini` w repo; `composer test` lokalnie przechodzi.

## Faza 2 — Walking skeleton na Railway   Status: ⬜

- [ ] [H] Projekt Railway z repo GitHub, serwis web, **wolumen na `/data`** (nie na katalog aplikacji, np. `/app/database`, bo przykryje kod — potwierdzone w [wątku](https://station.railway.com/questions/sqlite-3-on-volume-linked-to-project-ser-b0c870b8)), domena publiczna, „Wait for CI" ON, auto-deploy z `main`.
- [ ] [H] Zmienne **przed pierwszym buildem**: `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domena>`, `DB_CONNECTION=sqlite`, `DB_DATABASE=/data/database.sqlite`, `CLIPS_PATH=/data/videos`, `LOG_CHANNEL=stderr`, `LOG_STDERR_FORMATTER=\Monolog\Formatter\JsonFormatter`, `SESSION_SECURE_COOKIE=true`, `FILESYSTEM_DISK=local`. `RAILPACK_SKIP_MIGRATIONS` nie ustawiać. **Nie seedować.**
- [ ] [V] Log buildu: PHP 8.4, Vite + Wayfinder przeszły, `pdo_sqlite` dostępne (dowód: migracja przeszła).
- [ ] [V] Migracja trafiła w `/data/database.sqlite`, a nie w `database/database.sqlite` (#719).
- [ ] [V] Uprawnienia: aplikacja pisze do `/data/videos`; ustalić użytkownika procesu i zapisać w runbooku.
- [ ] [V] **Persistence check (gate):** utworzyć usera + wgrać mały plik testowy → zmienić zmienną (redeploy) → oba nadal istnieją. Powtórzyć po `railway redeploy`.
- [ ] [V] `storage:link` przy restarcie nie przerywa startu; brak `optimize:clear` (cache table nie jest czyszczona po redeployu).
- [ ] [V] Limit body: wysłać 70 MB → odrzucone przez Caddy/PHP zanim dotrze do Laravela. Jeśli składnia `request_body` w env nie działa, użyć wieloliniowej zmiennej albo własnego `/Caddyfile`.
- [ ] [V] Zmierzyć przestój redeployu z wolumenem (oczekiwane: sekundy do kilkudziesięciu s) i zapisać.
- [ ] [V] **Drill rollbacku:** wprowadzić trywialną zmianę, `git revert`, merge, potwierdzić powrót; zanotować czas. Dashboardowy rollback = tylko awaryjnie (okno 72 h, nie cofa wolumenu).
- [ ] [V] Sprawdzić `FRANKENPHP_CONFIG`/liczbę wątków: jedno długie żądanie nie może zablokować całej aplikacji (test: 5 równoległych `sleep(30)`); w razie potrzeby ustawić `num_threads`/`max_threads`.
- [ ] [V] Po pierwszym miesiącu porównać rachunek z szacunkiem (~$3,40 użycia, $5 minimum).

**Gate:** persistence check zaliczony, rollback przećwiczony, wszystkie „do zweryfikowania" z ustaleń 3, 4, 7, 10 rozstrzygnięte i zapisane w `deployment-plan.md`.

## Faza 3 — Auth: Fortify + Google OAuth + maile   Status: ⬜

- [ ] [A] Google OAuth przez Socialite: `config/services.php`, trasy `/auth/google/redirect` i `/callback`, kolumna `google_id` (nullable, unikalna).
- [ ] [A] **Łączenie kont:** ten sam e-mail przez Google i hasło → łączyć tylko jeśli Google zwraca `email_verified` (zapobiega przejęciu konta); w przeciwnym razie odmowa z komunikatem.
- [ ] [A] Użytkownik z Google bez hasła: obsłużyć „ustaw hasło"/reset (kit zakłada hasło). Sprawdzić `MustVerifyEmail` — konta z Google oznaczać jako zweryfikowane.
- [ ] [A] Odmowa na ekranie zgody (`access_denied`), wygasły/podmieniony `state`, brak e-maila w odpowiedzi → czytelny błąd i powrót do logowania, bez 500.
- [ ] [A] Resend: `resend/resend-php`, `MAIL_MAILER=resend`, `MAIL_FROM_ADDRESS` z własnej domeny. Maile (weryfikacja, reset) wysyłane przez kolejkę (`ShouldQueue`), żeby padnięcie Resenda nie blokowało rejestracji; `failover` na `log` w razie awarii.
- [ ] [A] Rate limit logowania (Fortify `login` limiter) — działa tylko, jeśli cache nie jest czyszczony przy starcie (naprawione w Fazie 1).
- [ ] [H] Sekrety w Railway: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `RESEND_API_KEY`, `GOOGLE_REDIRECT_URI` = `${APP_URL}/auth/google/callback`.
- [ ] [A] Testy: `Socialite::fake()`, `Mail::fake()`, konflikt kont, brak e-maila, odmowa zgody.
- [ ] [V] Na produkcji: rejestracja + mail weryfikacyjny dociera (sprawdzić spam/DKIM), reset hasła, logowanie Google, wylogowanie, sesja przeżywa redeploy (sesje w SQLite na woluminie).

**Ryzyka:** niezgodność `redirect_uri` (schemat http za proxy — `trustProxies` już jest; zmiana domeny wymaga aktualizacji w Google); limit 100 maili/dzień w Resend przy skoku rejestracji.

## Faza 4 — Klipy: prywatny storage i upload   Status: ⬜

- [ ] [A] Dysk `clips` w `config/filesystems.php`: driver `local`, root `env('CLIPS_PATH', storage_path('app/clips'))`, **bez** `serve` i bez linku publicznego.
- [ ] [A] Modele/migracje: `matches` (foldery, FK `nullOnDelete` ⇒ FR-008), `analyses` (status, ścieżka, sha256, rozmiar, mime, model, prompt_version, latency_ms, tokens, error_code, started_at, finished_at). Reversible `down()` (ryzyko złej migracji).
- [ ] [A] Walidacja uploadu: rozmiar ≤ 50 MB, allowlista rozszerzeń (`mp4`, `mov`, `webm`, `3gp`), sprawdzenie MIME po treści (finfo), nazwa pliku = ULID (ignorować nazwę klienta), ścieżka `{user_id}/{ulid}.{ext}`. iPhone `.mov` (HEVC): przetestować, że Gemini je przyjmuje.
- [ ] [A] **Serwowanie klipu przez kontroler** z policy „tylko właściciel" i odpowiedzią `response()->file()` (obsługa HTTP Range — bez niej wideo w iOS Safari nie zagra). Cudzy klip → 404, nie 403 (nie ujawniać istnienia).
- [ ] [A] Deduplikacja: ten sam sha256 od tego samego usera w ciągu 10 min → nie liczyć drugi raz (podwójny tap na słabym łączu, oszczędność kosztu).
- [ ] [A] Sprzątanie: usunięcie analizy/foldera z klipami/konta usuwa plik z dysku; komenda tygodniowa usuwa osierocone pliki bez wiersza w bazie (upload przerwany po zapisie pliku).
- [ ] [A] Monitor miejsca: scheduler loguje ostrzeżenie przy >80% z 5 GB (przy 100% Railway robi offline resize z restartem). Polityka: komunikat użytkownikowi, gdy dysk >90% (odmowa nowych uploadów zamiast awarii).
- [ ] [A] UI: pasek postępu uploadu, czytelne błędy (za duży, zły format, przerwane połączenie).
- [ ] [V] Testy feature: cudzy klip, zły MIME, za duży plik, dedup, usuwanie folderu nie usuwa klipów.
- [ ] [V] Produkcja: upload 50 MB przez LTE, odtwarzanie na iOS Safari i Androidzie, klip przetrwa redeploy.

**Gate:** klip przeżywa redeploy, cudzy dostęp niemożliwy, iOS odtwarza.

## Faza 5 — Gemini: pipeline werdyktu   Status: ⬜

- [ ] [A] `GeminiClient` na `Http` facade (REST, bez pakietu, łatwe `Http::fake`): `Http::timeout(45)->retry(...)` tylko dla 429/5xx, max 2 próby, backoff do ~10 s. Klucz `GEMINI_API_KEY`, model `GEMINI_MODEL` (env).
- [ ] [A] Dwie ścieżki wejścia: **inline base64 dla ≤20 MB**, **Files API powyżej** (wznawialny upload ze strumienia z dysku, polling `files.get` do `ACTIVE` co 1 s z limitem ~20 s, **usunięcie pliku w `finally`**; 48 h retencji to tylko siatka bezpieczeństwa).
- [ ] [A] Prompt w `resources/prompts/foul_v1.md` (wersjonowany; zapisujemy `prompt_version`): zawężony wyimek przepisów o faulach kontaktowych. `responseSchema`: `status` ∈ {`foul`, `no_foul`, `cannot_assess`}, `reasoning` (min. długość), `law_reference`, `confidence`, `cannot_assess_reason` ∈ {`too_long`, `unclear`, `out_of_scope`, `no_contact_visible`}. Niska temperatura; ograniczyć czas i rozdzielczość (`media_resolution`, `videoMetadata` z `end_offset`), żeby trzymać p95 < 30 s.
- [ ] [A] **Guardrail PRD:** odpowiedź bez uzasadnienia lub niezgodna ze schematem = `failed`, nigdy „sam werdykt". `cannot_assess` pokazuje powód zamiast werdyktu.
- [ ] [A] Przypadki skrajne odpowiedzi: `blockReason`/`finishReason=SAFETY` (ostre wślizgi mogą zadziałać jak „przemoc") → `cannot_assess` z komunikatem; pusty `candidates`; ucięty JSON (`MAX_TOKENS`); 400 na nieobsługiwany kodek; 403/`API_KEY_INVALID` → alert dla operatora, użytkownik dostaje ogólny błąd.
- [ ] [A] Job `AnalyzeClip`: `$timeout = 90`, `$tries = 1` (ponowienia tylko wewnątrz klienta, żeby nie płacić dwa razy), **`retry_after` w `config/queue.php` = 180** (> timeout, inaczej job odpali się drugi raz). Nie trzymać transakcji SQLite podczas wywołania HTTP.
- [ ] [A] Maszyna stanów: `pending → processing → succeeded | failed | cannot_assess`. **Reaper** w schedulerze co minutę: `pending/processing` starsze niż 3 min → `failed(interrupted)` z przyciskiem „spróbuj ponownie" (pokrywa deploy w trakcie analizy i upadek workera).
- [ ] [A] Polling UI: `GET /analyses/{id}/status`, interwał 2 s, zatrzymanie po statusie końcowym i po 2 min (komunikat zamiast kręcącego się w nieskończoność spinnera).
- [ ] [A] Ochrona kosztów: limit per użytkownik (np. 10 analiz/h) i globalny dzienny (env `GEMINI_DAILY_CAP`), po przekroczeniu komunikat „spróbuj później". Nasz limit + budżet GCP + limit Railway to trzy niezależne bezpieczniki.
- [ ] [A] Komenda `gemini:ping` (mała wywołanie tekstowe) — weryfikuje klucz, billing i outbound z Railway; uruchamiana ręcznie po deployu.
- [ ] [A] Komenda `app:eval-verdicts` na 10–15 własnych klipach z etykietami: mierzy p50/p95 latency, zgodność z etykietą, powtarzalność (3 uruchomienia), koszt. Wynik zapisany w `context/changes/`.
- [ ] [A] Testy: `Http::fake` dla każdej ścieżki błędu powyżej, reaper, dedup, limity.
- [ ] [H] Sekret `GEMINI_API_KEY` w Railway; rotacja = zmiana zmiennej + redeploy.
- [ ] [V] Produkcja: prawdziwy klip → werdykt z uzasadnieniem; klip 15 s, 45 MB (Files API), klip bez faulu, klip nieczytelny, klip 5 min (`too_long`); redeploy w trakcie analizy → reaper oznacza jako przerwaną; ponowienie działa.
- [ ] [V] Ustalić, jak mierzymy NFR „<30 s od wgrania": od zakończenia uploadu do statusu końcowego (`latency_ms`); upload z telefonu jest poza budżetem — zapisać w PRD/open questions.

**Gate:** p95 < 30 s na zestawie ewaluacyjnym (lub udokumentowana decyzja: tańszy/szybszy model, niższa rozdzielczość, krótszy `end_offset`), reaper przetestowany.

## Faza 6 — Operacje: backupy, alerty, koszty, runbook   Status: ⬜

- [ ] [H] Railway → Backups: włączyć **daily + weekly** (potwierdzić dostępność na Hobby). Ręczny backup przed każdą ryzykowną migracją (limit 50% wolumenu).
- [ ] [A] `php artisan app:db-snapshot`: `VACUUM INTO /data/backups/db-<ts>.sqlite` (spójna kopia w locie, bez zależności od binarki `sqlite3`), retencja 7 sztuk, uruchamiana **przed każdą migracją** (start script) i raz dziennie w schedulerze. **Uwaga:** leży na tym samym woluminie ⇒ chroni przed złą migracją i uszkodzeniem pliku, nie przed utratą woluminu (świadomie zaakceptowane).
- [ ] [A] Rotacja logów nie dotyczy (stderr JSON). Dodać `request_id`/`analysis_id` do kontekstu logów, żeby `railway logs` dało się filtrować.
- [ ] [H] Monitor uptime (UptimeRobot/BetterStack, darmowy) na `/up`; pamiętać o krótkim przestoju przy każdym redeployu (nie alarmować przed 2 min).
- [ ] [A] Opcjonalnie: Sentry (free) dla wyjątków. Dodać tylko jeśli logi okażą się niewystarczające (unikać kolejnej zależności w MVP).
- [ ] [A] Runbook `context/changes/deployment/runbook.md`: deploy, rollback (`git revert`), restore snapshotu, restore z backupu Railway (nowy wolumen, poprzedni zostaje odmontowany), rotacja sekretów, „aplikacja w crash-loopie po migracji", „dysk pełny", „Gemini 429/403".
- [ ] [A] Granica dostępu agenta wg CLAUDE.md: agent może `railway up`/`redeploy`/`logs`; **człowiek** robi rotację sekretów, usuwanie serwisu/wolumenu, dashboardowy rollback. Jeśli potrzebny token CI: tylko `RAILWAY_TOKEN` (project token, jedno środowisko), w GitHub Secrets.
- [ ] [V] **Drill restore:** przywrócić snapshot na kopii (lokalnie), sprawdzić integralność (`PRAGMA integrity_check`); raz przećwiczyć restore z backupu Railway na środowisku testowym, jeśli koszt na to pozwala.
- [ ] [A] Prywatność/zgodność (PRD open question + EOG): informacja przy uploadzie „klip zostanie przesłany do Google Gemini API do analizy", regulamin (prawa do klipów), akcja „usuń moje dane" (konto + pliki + rekordy).

**Gate:** runbook napisany, snapshot działa, restore przećwiczony, alerty ustawione.

## Faza 7 — Gotowość do startu   Status: ⬜

- [ ] [V] Cała macierz przypadków skrajnych poniżej: kolumna „Test" wypełniona i zielona.
- [ ] [V] Test end-to-end na produkcji z prawdziwego telefonu: rejestracja → upload klipu do folderu → werdykt → historia → usunięcie folderu (klipy zostają) → wylogowanie.
- [ ] [V] Sprawdzić przed startem: brak `Test User` z `DatabaseSeeder` w produkcyjnej bazie; `APP_DEBUG=false`; `SESSION_SECURE_COOKIE=true`; brak sekretów w repo (`git log -p | grep`); skan sekretów włączony.
- [ ] [V] Aktualizacja dokumentów: poprawki z sekcji „Korekty" poniżej; `context/changes/deployment/deployment-plan.md` odzwierciedla stan faktyczny; w `CLAUDE.md` zamienić odniesienia do `context/deployment/deploy-plan.md` na nową ścieżkę.
- [ ] [H] Anulowanie/monitorowanie planu Hobby względem drugiego cyklu rozliczeniowego (decyzja po 2026-11-04).

---

## Macierz przypadków skrajnych

| # | Przypadek | Obsługa | Faza | Test |
|---|---|---|---|---|
| E1 | Redeploy w trakcie analizy | Reaper → `failed(interrupted)` + retry | 5 | [ ] |
| E2 | Migracja psuje start (crash-loop) | Snapshot przed migracją, odwracalne migracje, `git revert`, limit restartów | 1, 6 | [ ] |
| E3 | Wolumen niezapisywalny/niezamontowany | Health check pada ⇒ deploy nieudany | 1, 2 | [ ] |
| E4 | Dysk pełny (5 GB) | Alert 80%, odmowa uploadu 90%, reguła sprzątania | 4 | [ ] |
| E5 | Upload przerwany/wolna sieć | `max_input_time=300`, limit body na Caddy, czytelny błąd, brak osieroconego pliku | 2, 4 | [ ] |
| E6 | Podwójny submit | Dedup po sha256 + blokada przycisku | 4 | [ ] |
| E7 | Plik nie-wideo z rozszerzeniem `.mp4` | Walidacja MIME po treści | 4 | [ ] |
| E8 | Klip za długi/nieczytelny | `cannot_assess` + powód, bez werdyktu (PRD) | 5 | [ ] |
| E9 | Gemini 429/503 | Backoff ≤2 próby, potem `failed` + komunikat | 5 | [ ] |
| E10 | Gemini blokuje treść (SAFETY) | `cannot_assess` z komunikatem | 5 | [ ] |
| E11 | Odpowiedź bez uzasadnienia / zły JSON | `failed`, nigdy sam werdykt | 5 | [ ] |
| E12 | Klucz Gemini nieważny/billing wyłączony | Alert operatora, ogólny błąd dla usera, `gemini:ping` | 5 | [ ] |
| E13 | Job odpala się dwa razy | `retry_after` > timeout, `$tries=1` | 5 | [ ] |
| E14 | Skok kosztów | Limit per user + dzienny cap + budżet GCP + limit Railway | 5, 0 | [ ] |
| E15 | Cudzy klip po URL | Policy, 404 | 4 | [ ] |
| E16 | Wideo nie gra na iOS | `response()->file()` z Range | 4 | [ ] |
| E17 | Konflikt kont Google/hasło | Łączenie tylko przy `email_verified` | 3 | [ ] |
| E18 | Resend padł / limit 100/dzień | Kolejka + failover na `log`, komunikat | 3 | [ ] |
| E19 | Cache czyszczony po deployu | Własny start script bez `optimize:clear` | 1 | [ ] |
| E20 | Blokada SQLite (worker + web) | WAL + `busy_timeout` 5000, brak transakcji wokół HTTP | 5 | [ ] |
| E21 | Nieaktualny model Gemini (wygaszenie) | Model w env, check przy wdrożeniu i co miesiąc | 5, 6 | [ ] |
| E22 | Wyczerpane wątki FrankenPHP | Test 5 równoległych długich żądań, `num_threads` | 2 | [ ] |
| E23 | Utrata woluminu/konta Railway | Zaakceptowane (bez off-site); backupy Railway + snapshoty lokalne | 6 | [ ] |
| E24 | Osierocone pliki na dysku/w Files API | Tygodniowy sweeper + usuwanie w `finally` | 4, 5 | [ ] |
| E25 | Zmiana domeny | Aktualizacja `APP_URL` i redirect URI w Google | 3 | [ ] |

## Dodatkowe kroki wsparcia (propozycje)

- Walking skeleton jako osobny PR z testem persystencji, zanim powstanie jakikolwiek feature.
- `gemini:ping` i `app:eval-verdicts` jako komendy, które pokazują awarię integracji bez klikania w UI.
- Skrypt `scripts/smoke.sh` (curl `/up`, nagłówki, 404 dla cudzego klipu) uruchamiany po każdym deployu; opcjonalnie workflow na `deployment_status` z Railway.
- Tygodniowy przegląd: rachunek Railway, wydatek Gemini, wolne miejsce, lista wygaszanych modeli.
- Wersjonowany prompt + zapisany `prompt_version` przy każdym werdykcie, żeby zmiana promptu nie unieważniała historii.
- `/10x-lesson` dla klas błędów z tej sesji (np. „nigdy nie montować wolumenu nad katalogiem aplikacji", „`up --ci` ≠ zdrowy deploy").

## Korekty do dokumentów (Faza 7)

- `infrastructure.md`, wiersz ryzyka „Usage-based billing": „Keep clips in the bucket" jest sprzeczne z decyzją o wolumenie — poprawić na wolumen.
- `infrastructure.md`: dopisać wymóg płatnego tieru Gemini (prywatność + EOG), issue #555, root-owned wolumen, `max_input_time=60`, backupy Railway (50%, brak CLI, spójność SQLite nieopisana), `up --ci` kończy się po buildzie.
- `infrastructure.md`: cap uploadu ~90 MB → ~50 MB; sekcja o tokenie CI („not verified") → zweryfikowane: `RAILWAY_TOKEN` (project token) albo „Wait for CI" bez tokena.
- `infrastructure.md` linia 21 twierdzi, że `tech-stack.md` ma `deployment_target: render` — `tech-stack.md` już mówi Railway; nieaktualna pozostałość jest tylko w `context/changes/bootstrap-verification/verification.md`.
- `tech-stack.md`: założona Inertia, której w repo jeszcze nie ma — Faza 1 to naprawia.

## Pliki do utworzenia/zmiany (wzorce, nie pełna lista)

- Nowe: `.github/workflows/ci.yml`, `railway.json`, `start-container.sh`, `php.ini`, `app/Services/Gemini/GeminiClient.php`, `app/Jobs/AnalyzeClip.php`, `app/Console/Commands/{DbSnapshot,GeminiPing,EvalVerdicts,ReapStaleAnalyses,SweepOrphans}.php`, `resources/prompts/foul_v1.md`, `context/changes/deployment/{deployment-plan,runbook}.md`.
- Zmieniane: `composer.json` (+socialite, +resend), `config/{filesystems,queue,services,fortify,mail}.php`, `routes/web.php`, `app/Providers/AppServiceProvider.php` (health), `.env.example`.
- Istniejące do zachowania: `config/database.php` (WAL), `bootstrap/app.php` (`trustProxies`, health `/up`), `.npmrc`.

## Weryfikacja end-to-end

1. Lokalnie: `composer test`, `vendor/bin/pint --test`, `npm run build`.
2. Po Fazie 2: persistence check, rollback drill, test limitu body i równoległych żądań (opisane w fazie).
3. Po Fazie 5: `php artisan gemini:ping` na produkcji, `app:eval-verdicts` na zestawie klipów, test redeployu w trakcie analizy.
4. Po Fazie 7: scenariusz z telefonu (Safari iOS + Chrome Android), `scripts/smoke.sh`, przegląd `railway logs` pod kątem błędów i wycieków sekretów.
5. Koszt: po tygodniu i po pierwszym cyklu porównać Railway i Gemini z szacunkami.
