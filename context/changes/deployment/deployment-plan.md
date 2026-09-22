# Plan: integracje + deployment refer-ai na Railway

Źródło prawdy: `context/foundation/infrastructure.md` (Railway, SQLite na woluminie `/data`), `prd-v2.md` (FR-001..008, NFR <30 s, klip prywatny), `tech-stack.md`.
**Krok 0 po zatwierdzeniu (wykonanie):** zapisać ten plan jako `context/changes/deployment/deployment-plan.md` (ścieżka wskazana przez użytkownika; w plan mode mogę pisać tylko do pliku planu, więc kopia powstaje zaraz po zatwierdzeniu). Ta kopia jest trackerem i audit trailem: odhaczaj `[ ]` i aktualizuj statusy tam. CLAUDE.md wspomina starszą ścieżkę `context/deployment/deploy-plan.md`, zaktualizuję to odniesienie (Faza 7).

Legenda: ⬜ todo · 🟨 w toku · ✅ zrobione · ⛔ zablokowane · 🚫 poza zakresem tej lekcji. `[H]` = tylko człowiek (konto, sekret, panel, rzeczy nieodwracalne). `[A]` = agent może wykonać. `[V]` = weryfikacja/test.

**Granica zakresu (decyzja 2026-09-21):** ten plan powstał w ramach lekcji o infrastrukturze i deployu (10xDevs, Moduł 1, Lekcja 5) — zakres to *wybór platformy i wdrożenie szkieletu aplikacji*, nie budowa produktu. Fazy 0–2 (konta, CI, walking skeleton na Railway) mieszczą się w tym zakresie i są zamknięte. Faza 3 (Google OAuth) już wyszła poza ten zakres — jest zmergowana i wdrożona, zostaje jak jest, ale nie jest kontynuowana w ramach tej lekcji. **Fazy 4 i 5 (upload klipów, pipeline Gemini) to budowa produktu i świadomie zostają poza zakresem tej lekcji** — do podjęcia osobno, np. przez `/10x-implement`. Faza 6 i 7 zostały przycięte do części czysto infrastrukturalnej (patrz niżej) — reszta (backupy na planie, którego nie kupujemy; testy wymagające funkcji produktu) odpada lub czeka na dalszy rozwój.

## Context

Repo to goły szkielet Laravela 13: brak auth, uploadu, integracji z Gemini, CI i **zero commitów** (wszystko untracked). `bootstrap/app.php` ma już `trustProxies('*')`, `config/database.php` ma WAL/busy_timeout/synchronous (zweryfikowane), `/up` health istnieje. Cel: dowieźć MVP (deadline 2026-11-04) z czterema zewnętrznymi zależnościami: **Railway, Gemini API, Google OAuth, dostawca maili** — z jawnie obsłużonymi przypadkami skrajnymi i backupem.

Decyzje użytkownika (2026-09-20):
- Auth: **starter kit Fortify (email+hasło) + Google OAuth (Socialite)** ⇒ ~~potrzebny dostawca maili~~. **Zmiana 2026-09-21:** brak maili w MVP (bez Resenda, bez weryfikacji e-mail i resetu hasła), do dodania później jako ulepszenie.
- Werdykt: **job w tym samym kontenerze + polling** (`queue:work` obok serwera, UI odpytuje status).
- Backup: **tylko backupy Railway** (bez kopii off-site). Ryzyko utraty konta/projektu Railway świadomie zaakceptowane; dokładam tanie lokalne snapshoty SQLite (Faza 6).
- **Plan Railway (2026-09-21):** workspace zostaje na **Trial** (nie Hobby) po Fazie 2, świadomie — wolumen 500 MB i monitor miejsca >80% (Faza 4) wystarczą do testów przed realnymi uploadami. Upgrade do Hobby jest **opcjonalny aż do potrzeby**, z jednym twardym wyjątkiem: **wejście do Fazy 5 wymaga Hobby**, bo Trial ogranicza outbound network (blokuje wywołania do Gemini) — `gemini:ping` będzie testem, który to ujawni, ale wtedy upgrade jest obowiązkowy, nie opcjonalny.

## Tracker faz

| # | Faza | Status | Gate wyjścia |
|---|---|---|---|
| 0 | Konta, decyzje, twarde bramki | ✅ | OAuth client (maile odpadły z MVP; Gemini płatny tier przeniesiony do wejścia w Fazę 5) |
| 1 | Baseline repo, CI, konfiguracja deployu | ✅ | CI zielone na PR (`marwinpl/referai#1`), `railway.json` + `start-container.sh` w repo |
| 2 | Walking skeleton na Railway | ✅ | Persistence check (user + plik przeżywają redeploy) |
| 3 | Auth: Fortify + Google OAuth + maile | 🟨 | Logowanie obiema drogami działa na produkcji, aplikacja OAuth opublikowana. **Poza zakresem lekcji** (feature produktu) — zmergowane i wdrożone, zostaje jak jest, nie kontynuujemy tu. |
| 4 | Klipy: prywatny storage + upload | 🚫 | **Poza zakresem lekcji** (feature produktu) — nierozpoczęte, zostaje nierozpoczęte. Do podjęcia osobno. |
| 5 | Gemini: pipeline werdyktu (job + polling) | 🚫 | **Poza zakresem lekcji** (feature produktu) — nierozpoczęte, zostaje nierozpoczęte. Do podjęcia osobno. |
| 6 | Operacje: backupy, alerty, koszty, runbook | ✅ (przycięta) | Backupy Railway i własne snapshoty **odrzucone** (plan Pro / za duży narzut na hobby-skalę) — brak backupu to świadomie zaakceptowane ryzyko, patrz `runbook.md`. Zrobione: korelacja logów (`request_id`), runbook, granica dostępu agenta. |
| 7 | Gotowość do startu | ✅ (przycięta) | Zrobione: higiena bezpieczeństwa produkcji, korekty `infrastructure.md`/`CLAUDE.md`. **Poza zakresem:** pełny test E2E i macierz przypadków skrajnych — wymagają funkcji z Faz 3–5. |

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
4. Po pierwszym zielonym CI (Faza 1): Settings → Branches → Add branch protection rule dla `main` → zaznacz „Require status checks to pass" i wybierz job z CI. **Zweryfikowane 2026-09-21: reguła zapisuje się, ale GitHub informuje, że nie będzie egzekwowana, dopóki repo jest prywatne** — wymagane status checks na prywatnym repo to funkcja GitHub Pro (4 USD/mies. dla konta osobistego); na Free działa tylko na repo publicznym. Ten sam wzorzec co Advanced Security/secret scanning wyżej. **Decyzja użytkownika (2026-09-21):** zaakceptowane jako udokumentowane ryzyko (solo-dev, budżet MVP już obciążony Railway + płatnym Gemini) + darmowy lokalny fallback: pre-push hook (`.githooks/pre-push`, aktywowany przez `git config core.hooksPath .githooks`) blokujący bezpośredni `git push` na `main` z tej maszyny. Chroni tylko lokalnie i tylko bez `--no-verify` — do rozważenia GitHub Pro, jeśli dojdzie drugi kontrybutor.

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
**Zmiana 2026-09-21:** teraz robimy wszystko **poza „Publish app"**. Zostajemy w statusie **Testing** i dodajemy siebie w Audience → **Test users**. Publikacja wymaga linków do strony, polityki prywatności i regulaminu, więc idzie do Fazy 3 (patrz tam).
1. W tym samym projekcie: APIs & Services → **OAuth consent screen** (w nowym UI „Google Auth Platform").
2. Branding: nazwa aplikacji „ReferAI", e-mail wsparcia (Twój), e-mail dewelopera.
3. Audience: **External**.
4. Data access → Add scopes: `openid`, `.../auth/userinfo.email`, `.../auth/userinfo.profile`. **Tylko te trzy**, żeby nie wymagać weryfikacji aplikacji.
5. Audience → **Publish app** (status „In production"). W statusie „Testing" mogłoby się zalogować tylko 100 ręcznie dodanych osób.
6. Clients → **Create client** → typ **Web application** → nazwa `refer-ai-web`.
   - Authorized redirect URIs, teraz: `http://localhost:8000/auth/google/callback`.
   - Po Fazie 2 (gdy będziesz znać domenę Railway) dodaj: `https://<domena-railway>/auth/google/callback`.
7. Skopiuj **Client ID** i **Client secret**. Wklej do Railway Variables jako `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` i do lokalnego `.env`.

### H5. Domena i Resend (Faza 0) — POMINIĘTE w MVP (decyzja 2026-09-21)
Do wykonania dopiero, gdy dodamy maile (weryfikacja e-mail, reset hasła). Poniższe kroki zostają jako gotowa instrukcja na później.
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
| Faza 0 | H1, H2, część H4 (H3 przed Fazą 5, H5 pominięte) | „gotowe" + URL repo |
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

## Faza 0 — Konta, decyzje, twarde bramki   Status: ✅ (2026-09-21; Gemini płatny tier zostaje jako gate wejścia do Fazy 5)

- [x] [H] Railway: konto + CLI zalogowane (`railway whoami` potwierdza, 2026-09-21). **Plan Hobby i hard limit ≈ $8 zostają w Fazie 2** (H6), zgodnie z rekomendacją „Fazy 0–1 lokalnie, Hobby przy Fazie 2".
- [ ] [H] **PRZESUNIĘTE do wejścia w Fazę 5 (decyzja 2026-09-20):** Google Cloud: projekt z billingiem (Tier 1) dla Gemini API, klucz z AI Studio, budżet + alert w GCP, sprawdzić limity w AI Studio. Fazy 1–4 nie używają Gemini. Do tego czasu **nie wysyłać do Gemini żadnych klipów** (darmowy tier: trenowanie + recenzja człowieka, w EOG dozwolony tylko płatny). Faza 5 jest zablokowana, dopóki to nie jest zrobione.
- [x] [H] Google OAuth client (typ Web): ekran zgody z `openid email profile`, status **Testing** + Ty jako test user, redirect URI `http://localhost:8000/auth/google/callback` (2026-09-21). Domena produkcyjna i publikacja → Fazy 2–3.
- [x] ~~Domena pod maile + konto Resend + SPF/DKIM/DMARC~~ **Pominięte (2026-09-21):** wybrany fallback, czyli w `config/fortify.php` wyłączone `emailVerification()` i `resetPasswords()`; brak resetu hasła w MVP (Google OAuth jako droga awaryjna). Maile wracają jako ulepszenie po MVP. Domena z OVH zostaje do użycia jako własny adres aplikacji (Faza 2).
- [x] [H] Repo GitHub (prywatne): `marwinpl/referai`, `main` wypchnięty, `gh` i `railway` zalogowane (2026-09-20).
- [x] [H] Secret scanning: GitHub API na `marwinpl/referai` nie zwraca statusu (typowe dla prywatnego repo na Free — Advanced Security jest płatne). **Fallback zaakceptowany:** `gitleaks` jako krok w CI, Faza 1.
- [x] Domena: użytkownik ma ją na OVH (2026-09-20); użyjemy jej jako własnego adresu aplikacji w Fazie 2 (CNAME na Railway), nie do maili.
- [x] [H] Rozstrzygnąć: **React czy Vue** dla kitu → **React** (2026-09-20).
- [ ] [V] (Resend odpada.) Przed Fazą 5 potwierdzić, że aktualny model Gemini (`gemini-3.8-flash` lub nowszy) przyjmuje wideo i nie ma daty wygaszenia.

**Gate:** OAuth client istnieje. Ścieżka maili rozstrzygnięta: brak maili w MVP. Klucz Gemini na płatnym projekcie: gate wejścia do Fazy 5, nie Fazy 0.

## Faza 1 — Baseline repo, CI, konfiguracja deployu   Status: ✅ (2026-09-21; branch `faza-1-baseline-ci`, PR [marwinpl/referai#1](https://github.com/marwinpl/referai/pull/1), CI zielone na 3. przebiegu — dwa fixy po drodze, patrz niżej)

- [x] [A] Sprawdzić `.gitignore` (`.env`, `vendor`, `node_modules`, `database/*.sqlite`, `public/build`) — zrobione 2026-09-21 przy okazji merge kitu; dodatkowo naprawiono, bo domyślny `.gitignore` kitu ignorował `CLAUDE.md`/`AGENTS.md`/`.claude` (ten projekt je trackuje).
- [x] [A] Kit startowy: wygenerowany `laravel/react-starter-kit --react --phpunit` i scalony do repo (2026-09-21). Zachowano: `config/database.php` (WAL), `bootstrap/app.php` (`trustProxies`), `.npmrc`, `context/`, `.claude/`, `CLAUDE.md`, `AGENTS.md`, `composer.json` (`php ^8.4`, custom `setup`/`dev`/`test` scripts). Dodano `laravel/socialite`, `laravel/fortify`, `inertiajs/inertia-laravel`, `laravel/wayfinder`, `laravel/chisel` (+ `laravel/passkeys` jako zależność Fortify), dev: `larastan/larastan`, `laravel/sail`. `composer test` (39/39) i `vendor/bin/pint --test` przechodzą. **Pozostało ręcznie:** posprzątać `Users/`, `private/`, `_probe_from_claude.txt` w roocie repo (artefakty sandboksa tej sesji — `rm -rf` było blokowane przez tryb uprawnień).
- [x] [A] `.github/workflows/ci.yml` (2026-09-21): PHP 8.4, `composer install`, `vendor/bin/pint --test`, `npm ci --ignore-scripts`, `npm run build`, `composer test`. Trigger `push` na `main` i `pull_request`. Zastąpił domyślny `tests.yml` z kitu (odwoływał się do `composer ci:check`, którego nie mamy — zachowaliśmy prostszy `test` z CLAUDE.md). Dodany krok `gitleaks/gitleaks-action` (fallback z Fazy 0, darmowy dla repo na koncie osobistym). Akcje przypięte do SHA (konwencja z kitu), `dependabot.yml` z kitu je odświeży.
- [x] [A] `railway.json` (2026-09-21): `RAILPACK`, `railpackVersion: "0.39.0"` (aktualny w dniu pisania), `healthcheckPath: /up`, `healthcheckTimeout: 120`, `restartPolicyType: ON_FAILURE`, `restartPolicyMaxRetries: 5`, `drainingSeconds: 60`, bez `preDeployCommand`.
- [x] [A] `start-container.sh` (2026-09-21), oparty na źródle upstream (link w komentarzu w pliku): `mkdir -p /data/{videos,backups}` + `chown` (cel niepewny — do zweryfikowania w Fazie 2, patrz komentarz w pliku), `app:db-snapshot` jeśli istnieje i jest już zaimplementowany (no-op do Fazy 6), `config:clear` → `migrate --force`, `storage:link` → `optimize` (bez `optimize:clear`), pętla `queue:work --max-time=3600 --timeout=90` w tle + `schedule:work` w tle, na końcu `exec docker-php-entrypoint`. `chmod +x` ustawiony.
- [x] [A] `/php.ini` (2026-09-21): pełna kopia domyślnego php.ini z Railpacka (pobrana z źródła) z nadpisanymi `upload_max_filesize=55M`, `post_max_size=60M`, `max_input_time=300`, `max_execution_time=120`, `memory_limit=256M`.
- [x] [A] Health check (2026-09-21): listener na `DiagnosingHealth` w `AppServiceProvider` — `DB::select('select 1')` + `is_writable(dirname($database))`, tylko gdy `DB_DATABASE` jest ścieżką absolutną (czyli w produkcji; lokalnie/testowo no-op). Rzuca wyjątek zamiast cichej awarii. Test: `tests/Feature/HealthCheckTest.php`.
- [x] [A] `.env.example` (2026-09-21): dodane `GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI`, `GEMINI_API_KEY/MODEL/DAILY_CAP`, `CLIPS_PATH` (skomentowany, lokalny default z configu). Bez Resend (decyzja 2026-09-21: brak maili w MVP, `MAIL_MAILER=log`).
- [x] [A] **Dodatkowo znalezione i naprawione (2026-09-21):** merge kitu przez `rsync` tylko dodaje/nadpisuje, nie usuwa — zostały trzy osierocone pliki starego gołego szkieletu: `vite.config.js` (wygrywał z `vite.config.ts` w kolejności rozwiązywania configu Vite, więc `npm run build` budował stary `resources/js/app.js` zamiast `resources/js/app.tsx` — manifest bez wpisu dla realnego entry pointu, 12 testów Inertii wywalało 500). Usunięte: `vite.config.js`, `resources/js/app.js`, `resources/views/welcome.blade.php` (nieużywany, trasa `/` renderuje Inertia page, nie blade view). Po naprawie: `npm run build` daje pełny manifest (dziesiątki chunków zamiast jednego pustego), `composer test` 40/40.

**Gate:** `railway.json`, `start-container.sh`, `php.ini` w repo ✅; `composer test` lokalnie przechodzi ✅ (40/40); `vendor/bin/pint --test` ✅; **CI zielone na PR** ✅ ([run](https://github.com/marwinpl/referai/actions/runs/35632269961), 52 s).

Dwa fixy CI po drodze (pierwsze dwa przebiegi czerwone), oba w `.github/workflows/ci.yml`:
1. `gitleaks-action` na `pull_request` woła `GET /pulls/{n}/commits` — potrzebuje `permissions: pull-requests: read`, mieliśmy tylko `contents: read` → 403.
2. `gitleaks-action` odpala `git log <base>^..<head>`; `actions/checkout` domyślnie robi płytki klon (`fetch-depth: 1`), więc `<base>^` nie istnieje → dodane `fetch-depth: 0`.

**Do zrobienia (poza Fazą 1, nieblokujące):** merge PR do `main`; adnotacja CI ostrzega, że `actions/cache`, `actions/checkout`, `actions/setup-node` w przypiętych SHA celują jeszcze w Node 20 (na razie wymuszony Node 24 przez runner, nie błąd) — `dependabot.yml` z kitu powinien to sam podbić.

## Faza 2 — Walking skeleton na Railway   Status: ✅ (2026-09-21; projekt `rare-curiosity`/serwis `referai` na Railway, wszystkie blokujące punkty zamknięte, domena własna i rollback drill świadomie pominięte, patrz niżej)

- [x] [H] Projekt Railway z repo GitHub, serwis web (`referai`, projekt `rare-curiosity`), **wolumen na `/data`** (`referai-volume-Br_x`, potwierdzone `mountPath: /data` przez `railway volume list --json`), domena publiczna `referai-production.up.railway.app` (2026-09-21). **Nie zweryfikowane jeszcze:** „Wait for CI" ON i trigger `main` (Settings → Source/Deploy) — do sprawdzenia w panelu. **Nowy gap znaleziony:** metadata deploymentu pokazuje `"plan": "trial"` — upgrade do **Hobby** (H6 pkt 1) najwyraźniej nie został jeszcze zrobiony, mimo że Faza 0 go tam przesunęła. Wolumen ma limit 500 MB (pułap Trial/Free z `infrastructure.md`), nie 5 GB Hobby. Trial ogranicza też outbound network do czasu weryfikacji GitHub — nieblokujące teraz (bez Gemini), ale **twardy blocker wejścia do Fazy 5**.
- [x] [H] ~~Własna domena aplikacji (OVH)~~ **Pominięte, decyzja użytkownika (2026-09-21):** koszt/zachód nie uzasadnione dla MVP. Aplikacja zostaje na `referai-production.up.railway.app`; `APP_URL` i redirect URI w Google używają tej domeny (H4 pkt 6 zaktualizowane niżej). Do rewizji, jeśli produkt wyjdzie poza testy.
- [x] [H]/[A] Zmienne ustawione (2026-09-21, już po pierwszym buildzie — pierwszy deploy poszedł bez nich i wyłożył się na `MissingAppKeyException`, poprawione retroaktywnie): `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_CONNECTION`, `DB_DATABASE=/data/database.sqlite`, `CLIPS_PATH`, `LOG_CHANNEL=stderr`, `LOG_STDERR_FORMATTER`, `SESSION_SECURE_COOKIE=true`, `FILESYSTEM_DISK=local` — ustawione przez agenta (`railway variable set`, nie-sekretne). `APP_KEY` ustawiony ręcznie przez użytkownika w panelu (2026-09-21) po incydencie: agent przypadkiem wypisał wcześniejszą wartość `APP_KEY` w wyniku `railway variables` bez `--json`/`--kv` (domyślna tabela też pokazuje surowe wartości, wbrew sugestii CLI help) — rotacja jako środek ostrożności, zero realnych danych w tym momencie.
- [x] [V] Log buildu: `railpackInfo` potwierdza `php: 8.4.25`, `node: 24.21.0`, provider `php`/`phpLaravel: true`. Migracje (`users`, `cache`, `jobs`, `passkeys`) przechodzą bez błędu, `storage:link` łączy się bez wyjątku, serwer FrankenPHP startuje (`num_threads=4 max_threads=4`). Wayfinder/Vite build nie zweryfikowany osobno, ale strona ładuje zbudowane assety (`/build/assets/*.js` serwowane 200).
- [x] [V] Migracja trafiła w `/data/database.sqlite`: pośredni dowód — custom health check (`AppServiceProvider`, `DiagnosingHealth`) robi `is_writable(dirname($database))` tylko gdy `DB_DATABASE` jest ścieżką bezwzględną, i `/up` zwraca 200 na produkcji.
- [ ] [V] Uprawnienia: aplikacja pisze do `/data/videos`; katalog jeszcze nie istnieje (tworzy go dopiero `start-container.sh` / Faza 4), więc nie do przetestowania teraz.
- [x] [V] **Persistence check (gate), część „user":** zarejestrowany testowy user (`persistence-check-20260921@example.com`) przez publiczny `/register` → **201**. Zalogowany przed redeployem → **200**. `railway redeploy --yes` (nowy deployment `5163e8b7`, plan lokalny przez agenta za zgodą użytkownika) → po redeployu ten sam login → znowu **200 `{"two_factor":false}`**. **Część „plik testowy" jeszcze nie zrobiona** — nie ma jeszcze dysku do zapisu na `/data/videos` (Faza 4); do powtórzenia wtedy. Testowe konto zostaje w bazie produkcyjnej — posprzątać przed Fazą 7 (checklista launchowa już to sprawdza).
- [x] [V] `storage:link` przy restarcie nie przerywa startu (potwierdzone w logu obu deploymentów); `optimize:clear` nie jest wołane (zgodnie z własnym `start-container.sh`), więc issue #555 nie dotyczy tego builda.
- [x] [V] Limit body: 70 MB POST na `/register` (pole dodatkowe, multipart) → **413** po 0,25 s, strumień ucięty przy ~4,6 MB przesłanych, `{"message":"The POST data is too large."}`. Odrzucone przez FrankenPHP/PHP (`post_max_size=60M` z naszego `php.ini`) zanim trafiło do walidacji Laravela — żadna dodatkowa dyrektywa Caddy nie była potrzebna. (2026-09-21)
- [x] [V] Zmierzony przestój redeployu z wolumenem: ciągły ping `/up` co ~0,4 s w trakcie realnego `railway redeploy` (deployment `ab6208a2`). Ostatni `200` przed przestojem → pierwszy `200` po przestoju: **≈ 11 s** (3 nieudane próby połączenia podczas podmiany kontenera). Zgodne z oczekiwaniem z `infrastructure.md` („sekundy do kilkudziesięciu s"). Build+deploy do stanu `SUCCESS` trwał tym razem ~3,5–4,5 min od triggera. (2026-09-21)
- [x] [V] ~~Drill rollbacku~~ **Pominięte, decyzja użytkownika (2026-09-21):** świadomie zaakceptowane ryzyko — dashboardowy rollback (okno 72 h) zostaje jako jedyna, nieprzećwiczona siatka bezpieczeństwa; `git revert` + merge jako droga standardowa jest już rutyną z Fazy 1 (PR #1), więc mechanizm sam w sobie nie jest nowy, tylko nie zmierzony w tym środowisku.
- [x] [V] **Sprawdzić `FRANKENPHP_CONFIG`/liczbę wątków (2026-09-21):** tymczasowa trasa `/__diag/sleep30` (token-gated przez `DIAG_TOKEN`, PR [marwinpl/referai#4](https://github.com/marwinpl/referai/pull/4)) + 5 równoległych żądań 30 s, jednocześnie ping `/up` co 2 s.
  - **Przed fixem (domyślne `num_threads=4 max_threads=4`):** 4 z 5 requestów sleep zaliczone równolegle (~30,3 s), ale **`/up` całkowicie zablokowany przez ~27 s** (4 kolejne próby zwróciły `000`/timeout 5 s), 5. sleep request wystartował dopiero po zwolnieniu wątku i przekroczył 40 s. **Ustalenie: domyślne 4 wątki to twardy problem** — kilku użytkowników wgrywających klipy jednocześnie wystarczy, żeby zablokować health check (ryzyko restartu przez Railway) i wszystkich innych użytkowników.
  - **Fix:** `FRANKENPHP_CONFIG` = `num_threads 6\nmax_threads 8` jako zmienna Railway (potwierdzone w logu: `num_threads=6 max_threads=8`). Dobrane pod limit pamięci kontenera (`GOMEMLIMIT≈900 MB`, `memory_limit=256M` w `php.ini`) — konserwatywny margines, nie maksimum; do rewizji, jeśli realny ruch pokaże potrzebę więcej.
  - **Po fixie:** 5 równoległych sleep(30) → wszystkie 200 w ~30,6 s, **`/up` cały czas 200 w ~0,2 s** (13/13 probek), zero blokady.
  - Trasa `/__diag/sleep30` i `DIAG_TOKEN` do usunięcia po zamknięciu Fazy 2 (osobny PR/cleanup, patrz niżej).
- [ ] [V] Po pierwszym miesiącu porównać rachunek z szacunkiem (~$3,40 użycia, $5 minimum).

**Gate:** persistence check zaliczony ✅; rollback drill świadomie pominięty (decyzja użytkownika 2026-09-21, koszt/czas > wartość dla solo-MVP); FrankenPHP thread test w toku; ustalenia 3, 4, 7, 10 rozstrzygnięte i zapisane w `deployment-plan.md` ✅.

## Faza 3 — Auth: Fortify + Google OAuth + maile   Status: 🟨 (2026-09-21; PR [marwinpl/referai#6](https://github.com/marwinpl/referai/pull/6) zmergowany i wdrożony, sekrety Google ustawione w Railway; zostaje publikacja appki OAuth + dwa placeholdery w `/privacy`/`/terms`)

- [x] [A] Google OAuth przez Socialite: `config/services.php` (`google.client_id/client_secret/redirect`), `App\Http\Controllers\Auth\GoogleAuthController` z akcjami `redirect`/`callback`, trasy `GET /auth/google/redirect` i `GET /auth/google/callback` (middleware `guest`), migracja `google_id` (`string`, nullable, unikalna, po `email`). Przycisk „Continue with Google" (nowy `GoogleAuthButton` + `GoogleIcon`) dodany na `/login` i `/register`.
- [x] [A] **Łączenie kont:** `findOrLinkUser()` wymaga `email_verified === true` z raw payloadu Google (`Arr::get($googleUser->getRaw(), 'email_verified')`) zarówno przy tworzeniu nowego konta, jak i przy łączeniu z istniejącym — w przeciwnym razie logowanie jest odrzucane z komunikatem, zero konta nie zostaje utworzone/zmienione.
- [x] [A] **Przejęcie konta bez weryfikacji e-mail:** zaimplementowana rekomendacja z planu — przy logowaniu Google na istniejące konto hasłowe: `forceFill` nowego `google_id` + losowe, nigdy nieujawnione hasło (unieważnia stare) + `DB::table('sessions')->where('user_id', ...)->delete()` (zabija inne aktywne sesje) **przed** zalogowaniem. Pokryte testem (`test_google_login_links_an_existing_password_account_and_invalidates_its_password`).
- [x] [A] Użytkownik z Google bez hasła: dostaje losowe, zahaszowane hasło (`Str::random(64)` przez cast `hashed`) tylko po to, by spełnić `NOT NULL` — **świadomie brak flow „ustaw hasło"** w MVP, bo `resetPasswords()` jest wyłączone; jedyna droga logowania na takie konto to Google. Do dodania razem z mailem po MVP.
- [x] [A] Odmowa na ekranie zgody (`?error=...`), wygasły/podmieniony `state` (`InvalidStateException`), brak e-maila w odpowiedzi Google, inny nieoczekiwany wyjątek → wszystkie łapane, przekierowanie na `/login` z czytelnym komunikatem (`google_error`, osobny od Fortify `status`, renderowany na czerwono), zero 500. Pokryte testami.
- [x] [A] ~~Resend~~ **Odłożone (2026-09-21, potwierdzone w kodzie).** `Features::resetPasswords()` i `Features::emailVerification()` usunięte z `config/fortify.php`. Link „Forgot your password?" na `/login` znika automatycznie (`canResetPassword` = `Features::enabled(...)` = `false`), bez ręcznej edycji UI. `MAIL_MAILER=log` już było ustawione w Fazie 1.
- [x] [A] Rate limit logowania: bez zmian, już działa (naprawione w Fazie 1 przez brak `optimize:clear` w `start-container.sh`).
- [x] [A] **Strony `/privacy` i `/terms`** (`resources/js/pages/legal/*`, trasy publiczne bez middleware `auth`, layout `null` jak `welcome` — dodany case w `app.tsx`): wersja robocza po polsku, pokrywa dane konta (hasło/Google), klipy, Gemini API na płatnym tierze, hosting Railway, prawo do usunięcia danych. **Zostały dwa `[DO UZUPEŁNIENIA]` placeholdery** (administrator danych: imię/nazwa firmy + e-mail kontaktowy) — potrzebne od Ciebie przed Fazą 6/publikacją OAuth. Testy: strony zwracają 200 bez logowania.
- [ ] [H] **Publikacja aplikacji OAuth** (Audience → Publish app → „In production"): w Branding: strona główna = `https://referai-production.up.railway.app` (własna domena pominięta, patrz Faza 2), polityka = `/privacy`, regulamin = `/terms`, domena w Authorized domains. Deploy już gotowy (patrz [V] niżej) — **blokuje już tylko** uzupełnienie dwóch placeholderów w `/privacy`/`/terms` (administrator danych + e-mail kontaktowy). Do czasu publikacji logowanie Google działa wyłącznie dla kont dodanych ręcznie jako „Test users" w Google Cloud Console (ustawione w Fazie 0).
- [x] [H] **Sekrety w Railway:** `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` ustawione przez użytkownika (2026-09-21).
- [x] [A] Testy: `tests/Feature/Auth/GoogleAuthenticationTest.php` (7 przypadków: redirect, nowe konto, istniejące konto po `google_id`, odmowa niezweryfikowanego e-maila, przejęcie+unieważnienie hasła/sesji, `access_denied`, wygasły `state`, brak e-maila) + `tests/Feature/LegalPagesTest.php`. `Mail::fake()` niepotrzebne — MVP nie wysyła maili. Pełny `composer test`: 37 passed, 13 skipped (wyłączone feature'y Fortify), `pint`/`tsc`/`npm run build` zielone.
- [x] [V] **Na produkcji (2026-09-21):** PR #6 zmergowany, CI zielone, Railway zdeployował (migracja `add_google_id_to_users_table` przeszła bez błędu w logu). Automatyczna weryfikacja: `/up` 200, `/privacy` 200, `/terms` 200, `/login` 200, `GET /auth/google/redirect` → **302 do `accounts.google.com`** z poprawnym `client_id` i `redirect_uri=https://referai-production.up.railway.app/auth/google/callback`. **Nie zweryfikowane automatycznie** (wymaga człowieka i realnego konta Google w statusie „Testing"): pełny przeklik logowania Google od kliknięcia do `/dashboard`, wylogowanie, przeżycie sesji po redeployu. Rejestracja hasłem była już zweryfikowana w Fazie 2 (persistence check).

**Ryzyka:** niezgodność `redirect_uri` (schemat http za proxy — `trustProxies` już jest; zmiana domeny wymaga aktualizacji w Google) — nieaktualne teraz, bo domena Railway zostaje na stałe (Faza 2); przejęcie konta przez rejestrację cudzego e-maila — zaadresowane wyżej (invalidate + kill sessions on link).

## Faza 4 — Klipy: prywatny storage i upload   Status: 🚫 poza zakresem lekcji (2026-09-21)

**Nierozpoczęte, świadomie.** To feature produktu (storage, walidacja uploadu, model domenowy `matches`/`analyses`), nie infrastruktura — poza zakresem lekcji o deployu. Checklista niżej zostaje jako gotowy backlog dla kogoś, kto podejmie budowę tej funkcji.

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

## Faza 5 — Gemini: pipeline werdyktu   Status: 🚫 poza zakresem lekcji (2026-09-21)

**Nierozpoczęte, świadomie.** Rdzeń produktu (wywołanie Gemini, maszyna stanów, koszty), nie infrastruktura. Zależy od Fazy 4. Checklista niżej zostaje jako backlog. Uwaga: gate wejścia zakładał upgrade do Hobby — skoro ta faza nie startuje, workspace zostaje na Trial (patrz `infrastructure.md`, skorygowane 2026-09-21).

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

## Faza 6 — Operacje: backupy, alerty, koszty, runbook   Status: ✅ przycięta do zakresu lekcji (2026-09-21)

- [x] ~~[H] Railway → Backups: włączyć daily + weekly~~ **Odrzucone (2026-09-21):** backupy Railway wymagają planu **Pro**, którego nie kupujemy dla hobby-projektu. Brak backupu = świadomie zaakceptowane ryzyko, opisane w `runbook.md`.
- [x] ~~[A] `php artisan app:db-snapshot`~~ **Odrzucone (2026-09-21):** własny mechanizm snapshotów uznany za zbyt duży narzut utrzymaniowy jak na skalę tego projektu.
- [x] [A] **Korelacja logów:** middleware `AddRequestIdToLogs` (`Log::shareContext(['request_id' => ...])`, reużywa `X-Railway-Request-Id` gdy obecny, inaczej generuje UUID; dodaje nagłówek `X-Request-Id` do odpowiedzi) — `railway logs` da się teraz filtrować per-request. Bez `analysis_id` (Faza 4/5 nie istnieją). Testy: `tests/Feature/RequestIdLoggingTest.php`.
- [x] ~~[H] Monitor uptime~~ **Odrzucone (2026-09-21):** niepotrzebny na tym etapie.
- [x] ~~[A] Opcjonalnie: Sentry~~ **Odrzucone** — bez logów-jako-problemu nie ma powodu dodawać zależności.
- [x] [A] **Runbook** `context/changes/deployment/runbook.md`: deploy, rollback (`git revert` + dashboardowy jako awaryjny), rotacja sekretu, crash-loop po migracji, dysk pełny, granica dostępu agent/człowiek, jawny opis braku backupów jako zaakceptowanego ryzyka. Bez sekcji restore (nie ma z czego restorować) i bez „Gemini 429/403" (Faza 5 nie istnieje).
- [x] [A] **Granica dostępu agenta** — opisana w runbooku (sekcja „Granica dostępu: agent vs. człowiek"), zgodna z `CLAUDE.md`: agent = `railway logs`/`redeploy`/`variables --set` dla zmiennych niesekretnych; człowiek = rotacja sekretów, usuwanie serwisu/wolumenu, zmiana planu, dashboardowy rollback.
- [ ] ~~[V] Drill restore~~ **Odrzucone (2026-09-21):** bezprzedmiotowe bez backupów/snapshotów do przywracania.
- [ ] ~~[A] Prywatność/zgodność: informacja przy uploadzie, „usuń moje dane"~~ **Poza zakresem lekcji** — wymaga funkcji uploadu (Faza 4), której nie budujemy tu.

**Gate (skorygowany):** runbook napisany ✅, korelacja logów działa ✅, granica dostępu opisana ✅. Backupy/snapshoty/restore/monitor świadomie poza zakresem.

## Faza 7 — Gotowość do startu   Status: ✅ przycięta do zakresu lekcji (2026-09-21)

- [ ] ~~[V] Cała macierz przypadków skrajnych: kolumna „Test" wypełniona~~ **Poza zakresem** — większość wierszy dotyczy funkcji z Faz 4–5, których nie budujemy tu.
- [ ] ~~[V] Test end-to-end z telefonu: rejestracja → upload → werdykt → historia → usunięcie folderu~~ **Poza zakresem** — wymaga funkcji z Faz 4–5.
- [x] [V] **Sprawdzone (2026-09-21):** `APP_DEBUG=false` i `SESSION_SECURE_COOKIE=true` potwierdzone w zmiennych Railway; `gitleaks` aktywny w CI na każdym PR (Faza 1); ręczny skan historii repo pod kątem znanych wzorców sekretów (klucze Google, klucze prywatne, wartości `base64:` przypominające `APP_KEY`) — brak trafień. Brak `Test User`/seedera w produkcji — `DatabaseSeeder` nigdy nie jest uruchamiany (`start-container.sh` nie ma `--seed`, zweryfikowane w Fazie 1).
- [x] [A] **Korekty dokumentów wykonane:** `infrastructure.md` (sprzeczność „bucket" vs. wolumen, cap uploadu 90→50 MB, `max_input_time=60`, root-owned wolumen, issues #555/#719, limity backupów Railway, `up --ci` kończy się po buildzie, status planu Trial vs Hobby, stara wzmianka o `deployment_target: render`); `CLAUDE.md` — ścieżka `context/deployment/deploy-plan.md` zamieniona na `context/changes/deployment/deployment-plan.md` we wszystkich wystąpieniach.
- [ ] ~~[H] Anulowanie/monitorowanie planu Hobby przed drugim cyklem~~ **Bezprzedmiotowe:** projekt zostaje na Trial (Faza 5 nie startuje, więc nie ma presji na upgrade — patrz `infrastructure.md`).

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
| E18 | ~~Resend padł / limit 100/dzień~~ | N/A w MVP (brak maili) | – | – |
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

## Korekty do dokumentów (Faza 7) — ✅ wykonane 2026-09-21

- [x] `infrastructure.md`, wiersz ryzyka „Usage-based billing": „Keep clips in the bucket" było sprzeczne z decyzją o wolumenie — poprawione na wolumen.
- [x] `infrastructure.md`: dopisano root-owned wolumen, `max_input_time=60`, issues #555/#719, limity backupów Railway (Pro-only, ~50%, brak CLI, spójność SQLite nieopisana), `up --ci` kończy się po buildzie, status planu Trial vs Hobby po decyzji o pominięciu Fazy 5.
- [x] `infrastructure.md`: cap uploadu ~90 MB → ~50 MB; sekcja o tokenie CI zweryfikowana — nie jest w ogóle potrzebny (GitHub-native auto-deploy + „Wait for CI"), a jeśli kiedyś będzie, to `RAILWAY_TOKEN` (project token).
- [x] `infrastructure.md` linia 21: nieaktualna wzmianka o `deployment_target: render` poprawiona — `tech-stack.md` ma `railway`, stara wartość żyje tylko w `context/changes/bootstrap-verification/verification.md` (archiwalny snapshot, nie dotykamy).
- [x] `tech-stack.md`: założona Inertia, której w repo jeszcze nie ma — Faza 1 to naprawiła (nie wymagało dodatkowej zmiany tutaj).
- [x] `CLAUDE.md`: wszystkie odniesienia do `context/deployment/deploy-plan.md` zamienione na faktyczną ścieżkę `context/changes/deployment/deployment-plan.md`.
- [x] Wymóg płatnego tieru Gemini (prywatność + EOG) — **nie dopisany do `infrastructure.md`**, bo dotyczy Fazy 5, która zostaje poza zakresem lekcji; decyzja i uzasadnienie zostają w tym pliku (Faza 0, H3) jako gate wejścia w Fazę 5, gdyby ktoś ją kiedyś podjął.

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
