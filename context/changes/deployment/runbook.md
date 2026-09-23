# Runbook: referai na Railway

Krótkie, praktyczne procedury na incydenty. Pełny kontekst decyzji: `context/changes/deployment/deployment-plan.md`.

Projekt Railway: `rare-curiosity`, serwis `referai`, wolumen `referai-volume-Br_x` na `/data`. Domena: `referai-production.up.railway.app`.

## Ryzyko zaakceptowane: brak backupów

**Ta aplikacja nie ma obecnie żadnego mechanizmu backupu bazy/klipów.** Świadoma decyzja (2026-09-21) dla hobbystycznego MVP:

- Backupy Railway (daily/weekly) wymagają planu **Pro** — nie kupujemy go dla tego projektu.
- Własna komenda snapshotów SQLite (`VACUUM INTO`) uznana za zbyt duży narzut utrzymaniowy jak na tę skalę.

**Konsekwencja:** utrata wolumenu, uszkodzenie pliku SQLite przez złą migrację lub usunięcie serwisu = **utrata wszystkich danych bez możliwości odzyskania**. Jeśli projekt kiedyś przejdzie z hobby na coś poważniejszego, to pierwsza rzecz do dodania z powrotem (patrz `deployment-plan.md`, zarchiwizowana Faza 6 — komenda `app:db-snapshot` jest tam opisana gotowa do wdrożenia).

Jedyna dostępna dziś siatka bezpieczeństwa: **`git revert`** cofa kod (patrz niżej), ale nie cofa danych w SQLite.

## Deploy

Standardowy przepływ: PR → CI (GitHub Actions) zielone → merge do `main` → Railway auto-deployuje (Wait for CI ON). Deploy z wolumenem daje ~11 s przestoju (zmierzone w Fazie 2).

Ręczny redeploy (bez nowego kodu, np. po zmianie zmiennej): `railway redeploy --yes` — tylko po potwierdzeniu z człowiekiem, patrz sekcja o granicy dostępu.

## Rollback (kod)

1. Zidentyfikuj commit do cofnięcia na `main`.
2. `git revert <sha>` na nowym branchu, PR, merge — CI + auto-deploy jak przy normalnym deployu.
3. Awaryjnie (gdy `git revert` nie wystarcza, np. potrzebny natychmiastowy powrót): panel Railway → Deployments → wybrany wcześniejszy deployment → **Rollback**. Działa tylko w oknie 72 h i **nie cofa stanu wolumenu** (SQLite, klipy) — tylko obraz aplikacji.

## Crash-loop po migracji

1. `railway logs --deployment` — sprawdź, czy błąd jest w kroku `migrate --force` w `start-container.sh`.
2. Jeśli tak: napraw migrację lub przygotuj migrację korygującą, standardowy przepływ PR → deploy.
3. `restartPolicyMaxRetries: 5` w `railway.json` ogranicza pętlę restartów — po wyczerpaniu serwis zostaje w stanie failed, nie zapętla się w nieskończoność.
4. Bez backupu (patrz wyżej) — jeśli migracja uszkodziła dane, jedyna droga to ręczna naprawa danych albo akceptacja straty.

## Rotacja sekretu

**Tylko człowiek**, nigdy agent: Railway → Variables → zmień wartość → **Redeploy** (potwierdź, że robi to człowiek, nie automatyzacja).

## Dysk pełny

Wolumen ma dziś 500 MB (plan Trial). `disk_free_space()`/`disk_total_space()` na `/data` (patrz `App\Support\ClipDiskUsage`, jeśli w kodzie — dodane w fazie budowy uploadu, poza zakresem tej lekcji) pokazują realne zużycie niezależnie od planu. Przy 100% Railway robi offline resize z restartem serwisu.

## Granica dostępu: agent vs. człowiek

Zgodnie z `CLAUDE.md` („Production-access boundary"):

- **Agent może** (przez `railway` CLI, z potwierdzeniem w sesji): `railway logs`, `railway redeploy`, `railway variables --set` dla zmiennych **niesekretnych** (np. `FRANKENPHP_CONFIG`, feature flagi).
- **Tylko człowiek**: rotacja sekretów (`GOOGLE_CLIENT_SECRET`, `APP_KEY`, przyszłe klucze API), usuwanie serwisu/wolumenu/projektu, dashboardowy rollback, zmiana planu (Trial → Hobby/Pro).
- Token: jeśli kiedyś potrzebny `RAILWAY_TOKEN` w CI, to **project token** ograniczony do jednego środowiska, w GitHub Secrets — nie w repo, nie w `.mcp.json`.

## Kontakt / dalsze kroki

Ten runbook obejmuje wyłącznie warstwę infrastruktury (deploy, rollback kodu, sekrety, dysk). Scenariusze związane z funkcjami produktu (upload klipów, analiza Gemini) nie istnieją jeszcze w kodzie — do opisania osobno, gdy te funkcje powstaną.
