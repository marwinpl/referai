---
project: "ReferAI"
version: 1
status: active
created: 2026-09-23
updated: 2026-10-12
prd_version: 2
main_goal: quality
top_blocker: time
milestone_id: quality-first-verdict-loop
milestone_seq: 1
milestone_status: open
---

# Roadmap: ReferAI

> Derived from `context/foundation/prd.md` (v2) + auto-researched codebase baseline.
> Edit-in-place; archive when superseded.
> Slices below are listed in dependency order. The "At a glance" table is the index.
>
> **Uwaga dot. źródła (rozwiązana 2026-10-04):** ten roadmap powstał z tymczasowego `prd-v2.md` po potwierdzeniu z użytkownikiem, gdy `prd.md` (v1) był jeszcze nieaktualnym duplikatem bez FR-005–FR-008. `prd.md` został od tego czasu nadpisany treścią `prd-v2.md` (bump na v2) i jest teraz jedynym, kanonicznym PRD; zduplikowany `prd-v2.md` został usunięty.

## Milestone

**M-1: Quality-first verdict loop** — Status: open

- **Intent:** Dowieźć pełną pionową pętlę produktu — prywatny upload klipu, werdykt AI z uzasadnieniem i historię pogrupowaną w foldery meczów — traktując trafność werdyktu i prywatność klipów jako wymagania bramkujące start, a nie poprawki po fakcie.
- **Source materials:** `context/foundation/prd.md` (v2)
- **Done when:** każdy F-NN i S-NN poniżej ma status `done`.
- **Scope anchors:** —

## Vision recap

Amatorscy gracze bez dostępu do oficjalnego sędziego kłócą się o sporne kontakty na boisku i nie mają bezstronnego sposobu ich rozstrzygnięcia — dotąd wymagało to albo sędziego, albo kosztownej infrastruktury VAR, niedostępnej dla amatorskiej niszy. ReferAI pozwala wgrać krótki klip spornej akcji i w tej samej sesji otrzymać werdykt AI (faul kontaktowy / nie faul) wraz z uzasadnieniem odwołującym się do przepisów gry — tani, niemal natychmiastowy „VAR" dla każdej grupy graczy, bez budowania własnej infrastruktury analizy obrazu.

## North star

**S-01: Gracz wgrywa klip i w tej samej sesji otrzymuje werdykt** — to jedyny przepływ, który wprost odpowiada głównemu kryterium sukcesu z PRD i sprawdza, czy werdykt AI faktycznie kończy spór, zamiast wywoływać nowy.

> Gwiazda przewodnia (ang. *north star*) to najmniejszy kompletny przepływ, który — jeśli zadziała — dowodzi, że produkt spełnia swoją podstawową obietnicę. Umieszczam go tak wcześnie, jak pozwalają na to zależności, bo reszta ma sens tylko wtedy, gdy to zadziała.

## At a glance

| ID | Change ID | Outcome (user can …) | Prerequisites | PRD refs | Status |
| --- | --- | --- | --- | --- | --- |
| F-01 | private-clip-storage | (foundation) prywatny dysk na klipy skonfigurowany na wolumenie Railway | — | NFR (prywatność klipu) | done |
| F-02 | gemini-client-billing-gate | (foundation) klient Gemini + płatny billing (Tier 1) podłączone | — | FR-003, NFR (prywatność klipu) | done |
| S-01 | upload-clip-get-verdict | wgrać klip i w tej samej sesji dostać werdykt z uzasadnieniem | F-01, F-02 | US-01, FR-001, FR-002, FR-003 | done |
| S-02 | browse-verdict-history | przeglądać płaską historię swoich analiz | S-01 | FR-004 | done |
| S-03 | group-clips-by-match | wybrać/utworzyć folder meczu przy uploadzie i widzieć klipy pogrupowane | S-01 | US-02, FR-005, FR-006 | done |
| S-04 | manage-match-folders | zmienić nazwę lub usunąć folder meczu | S-03 | US-02, FR-007, FR-008 | done |

## Baseline

Co już istnieje w kodzie na `2026-09-23` (auto-research + potwierdzenie użytkownika). Fundacje poniżej zakładają, że to jest obecne i NIE budują tego od nowa.

- **Frontend:** present — Laravel + Inertia.js/React 19 + TypeScript + Vite 8 + Tailwind 4 + shadcn/radix w pełni podpięte (`package.json`, `vite.config.ts`); brak jednak stron/komponentów domenowych (upload, werdykt, foldery) — tylko scaffold auth/dashboard/legal.
- **Backend / API:** partial — kontrolery i trasy istnieją tylko dla auth i ustawień konta (`routes/web.php`, `routes/settings.php`); brak logiki klipów/werdyktów/folderów; brak integracji AI.
- **Data:** partial — SQLite skonfigurowane (`config/database.php`), migracje tylko dla users/cache/jobs/passkeys/2FA/google_id; jedyny model to `User`; brak schematu klipów, werdyktów, folderów.
- **Auth:** present — Fortify + Socialite (Google OAuth) w pełni wdrożone, łączenie kont email+OAuth, middleware `auth`/`verified`/`guest` (`app/Http/Controllers/Auth/GoogleAuthController.php`). **Pokrywa FR-001.**
- **Deploy / infra:** present — Railway (`railway.json`), GitHub Actions CI, wdrożone i zweryfikowane produkcyjnie (`context/changes/deployment/deployment-plan.md`, `runbook.md`).
- **Observability:** present — korelacja logów przez `request_id` (`app/Http/Middleware/AddRequestIdToLogs.php`), health-check `/up` z testem DB.

## Foundations

### F-01: Prywatny storage na klipy

- **Outcome:** (foundation) Dedykowany, prywatny dysk plikowy na wgrywane klipy jest skonfigurowany na istniejącym wolumenie Railway (`/data/videos`), z limitem rozmiaru uploadu i bootstrapem katalogu, tak że pliki klipów można bezpiecznie przechowywać.
- **Change ID:** private-clip-storage
- **PRD refs:** NFR (prywatność: „Wgrany klip jest widoczny wyłącznie dla gracza, który go wgrał")
- **Unlocks:** S-01 (potrzebuje miejsca na trwałe przechowanie wgranych plików klipów)
- **Prerequisites:** — (wolumen Railway już zamontowany pod `/data`, patrz `infrastructure.md` Faza 2 ✅)
- **Parallel with:** F-02
- **Blockers:** —
- **Unknowns:** —
- **Risk:** Wolumen montuje się jako root (zweryfikowane ustalenie w `infrastructure.md`) — bootstrap dysku potrzebuje jawnego kroku `mkdir`/`chown`, inaczej pierwszy deploy padnie na błędzie uprawnień przy zapisie.
- **Status:** done — zrealizowane w ramach `upload-clip-get-verdict` (S-01) Faza 1, nie jako osobna zmiana `private-clip-storage`. Zaktualizowano 2026-10-04 przy `/10x-roadmap` po archiwizacji S-01.

### F-02: Klient Gemini i bramka billingowa

- **Outcome:** (foundation) Projekt Google Cloud z płatnym billingiem (Tier 1) jest podłączony, `GEMINI_API_KEY`/`GEMINI_MODEL`/`GEMINI_DAILY_CAP` są ustawione w Railway i lokalnie, a minimalny wrapper HTTP (timeout, sprawdzenie dziennego limitu) potrafi dobić do API Gemini — bez jeszcze sparsowanego werdyktu.
- **Change ID:** gemini-client-billing-gate
- **PRD refs:** FR-003 (werdykt generowany przez model AI — najpierw potrzebny działający klient), NFR (prywatność — darmowy tier Gemini trenuje na danych i dopuszcza recenzję człowieka, więc wymagany jest płatny tier)
- **Unlocks:** S-01 (generowanie werdyktu nie ma czego wywołać bez tego); redukuje główny zidentyfikowany bloker milestone'u
- **Prerequisites:** —
- **Parallel with:** F-01
- **Blockers:** —
- **Unknowns:**
  - Aktualizacja 2026-09-23: `GEMINI_API_KEY` ustawiony lokalnie i w Railway; deploy z nowym sekretem jeszcze się buduje. Do zweryfikowania przy implementacji: czy billing jest faktycznie Tier 1 (nie tylko klucz obecny), i realne wywołanie API po zakończonym deployu (`gemini:ping` lub równoważne). — Owner: team (weryfikacja przy `/10x-plan`/`/10x-implement`). Block: no.
- **Risk:** To była jednorazowa, ludzka bramka z realnymi pieniędzmi (karta + billing) w budżecie pracy po godzinach solo — teraz w większości zaadresowana (klucz podłączony w obu miejscach); zostaje tylko potwierdzenie działania po deployu.
- **Status:** done — zrealizowane w ramach `upload-clip-get-verdict` (S-01) Faza 2; `gemini:ping` na produkcji potwierdzony (HTTP 402 zniknął, billing Tier 1 działa — patrz archiwalny `plan.md` 5.2). Nie jako osobna zmiana `gemini-client-billing-gate`. Zaktualizowano 2026-10-04 przy `/10x-roadmap` po archiwizacji S-01.

## Slices

### S-01: Gracz wgrywa klip i w tej samej sesji otrzymuje werdykt

- **Outcome:** user can upload a short clip of a disputed action and, within the same session, see a verdict (contact foul / no foul) with a text justification citing the relevant rule.
- **Change ID:** upload-clip-get-verdict
- **PRD refs:** US-01, FR-001 (już dostarczone — patrz Baseline), FR-002, FR-003, NFR (werdykt < 30s), NFR (klip prywatny dla uploadującego)
- **Prerequisites:** F-01, F-02
- **Parallel with:** —
- **Blockers:** —
- **Unknowns:**
  - Czy `gemini-3.8-flash` to nadal właściwa nazwa modelu i punkt cenowy do `GEMINI_MODEL`, i czy pojedyncze wywołanie w ramach sesji mieści się w 30s razem z uploadem? — Owner: team (research przy `/10x-plan`). Block: no.
- **Risk:** Trafność werdyktu decyduje o tym, czy produkt w ogóle działa — błędny werdykt może wywołać nowy spór zamiast zakończyć stary (patrz Socratic przy FR-003 w PRD). Sekwencjonowanie „jakość najpierw" oznacza, że guardrail „zawsze z uzasadnieniem, nigdy bez wyjaśnienia" wchodzi od razu w tym wycinku, a nie jako poprawka później.
- **Status:** done

### S-02: Gracz przegląda historię swoich analiz

- **Outcome:** user can browse a flat list of their own past clips and verdicts.
- **Change ID:** browse-verdict-history
- **PRD refs:** FR-004
- **Prerequisites:** S-01
- **Parallel with:** S-03
- **Blockers:** —
- **Unknowns:** —
- **Risk:** Niskie — to czysty widok odczytu nad danymi, które S-01 już tworzy; jedyna realna decyzja (paginacja — PRD tego nie precyzuje) jest wystarczająco mała dla `/10x-plan`.
- **Status:** done

### S-03: Gracz grupuje klipy z jednego meczu w folder

- **Outcome:** user can pick or create a match folder while uploading a clip, and see clips from the same match grouped together.
- **Change ID:** group-clips-by-match
- **PRD refs:** US-02, FR-005, FR-006
- **Prerequisites:** S-01
- **Parallel with:** S-02
- **Blockers:** —
- **Unknowns:** —
- **Risk:** Rozszerza flow uploadu zbudowany w S-01 (dodaje wybór folderu) — sekwencjonowanie tego zaraz po S-01, a nie głęboko w backlogu, oszczędza ponowne otwieranie tego samego flow dwa razy.
- **Status:** done

### S-04: Gracz zarządza folderami meczów

- **Outcome:** user can rename a match folder or delete it; deleting a folder returns its clips to the unfiled history instead of deleting them.
- **Change ID:** manage-match-folders
- **PRD refs:** US-02, FR-007, FR-008
- **Prerequisites:** S-03
- **Parallel with:** —
- **Blockers:** —
- **Unknowns:** —
- **Risk:** Ścieżka usuwania ma konkretny wymóg poprawności (klipy przeżywają, tracą tylko przypisanie do folderu) — warto to zaznaczyć dla projektowania testów w `/10x-plan`, to nie jest ryzyko sekwencjonowania.
- **Status:** done

## Backlog Handoff

| Roadmap ID | Change ID | Suggested issue title | Ready for `/10x-plan` | Notes |
| --- | --- | --- | --- | --- |
| F-01 | private-clip-storage | Configure private clip storage disk on Railway volume | done | Zrealizowane w `upload-clip-get-verdict` (S-01) Faza 1 — brak osobnego planu |
| F-02 | gemini-client-billing-gate | Connect Google Cloud billing (Tier 1) and wire Gemini client | done | Zrealizowane w `upload-clip-get-verdict` (S-01) Faza 2 — brak osobnego planu |
| S-01 | upload-clip-get-verdict | Upload clip and get AI verdict in one session | done | Zarchiwizowane 2026-10-04 → `context/archive/2026-09-23-upload-clip-get-verdict/` |
| S-02 | browse-verdict-history | Browse own verdict history | yes | Zaplanowane 2026-10-05 → `context/changes/browse-verdict-history/plan.md`. Run `/10x-implement browse-verdict-history phase 1` |
| S-03 | group-clips-by-match | Group clips into match folders | yes | Odblokowane — S-01 `done`. Run `/10x-plan group-clips-by-match`. Równolegle z S-02 |
| S-04 | manage-match-folders | Rename/delete match folders | no | Czeka na S-03 |

## Open Roadmap Questions

1. **Legalność / źródło klipów wideo używanych do testów i (opcjonalnie) do publicznego URL** — Owner: user. Block: roadmap-wide (informacyjnie; żaden bieżący wycinek nie jest tym zablokowany — istotne dopiero przed ewentualną przyszłą funkcją publicznego udostępniania, która nie jest w zakresie tego milestone'u).

## Parked

- **Własny model wizji komputerowej** — Why parked: PRD Non-Goals — ocena opiera się wyłącznie na gotowym multimodalnym modelu AI z zewnętrznego API, zero własnego trenowania.
- **Sytuacje spoza fauli kontaktowych (przewaga gry, wyraźna szansa na gola, ocena intencji)** — Why parked: PRD Non-Goals — poza zakresem MVP.
- **Funkcje grupowe/zespołowe (udostępnianie klipów, role admina)** — Why parked: PRD Non-Goals — spójne z płaskim modelem użytkowników; każdy gracz widzi tylko swoje klipy.

## Milestone History

(brak — to pierwszy milestone)

## Done

- **S-01: user can upload a short clip of a disputed action and, within the same session, see a verdict (contact foul / no foul) with a text justification citing the relevant rule.** — Archived 2026-10-04 → `context/archive/2026-09-23-upload-clip-get-verdict/`. Lesson: —.
- **S-02: przeglądać płaską historię swoich analiz** — Archived 2026-10-06 → `context/archive/2026-10-05-browse-verdict-history/`. Lesson: —.
- **S-03: user can pick or create a match folder while uploading a clip, and see clips from the same match grouped together.** — Archived 2026-10-06 → `context/archive/2026-10-06-group-clips-by-match/`. Lesson: —.
- **S-04: user can rename a match folder or delete it; deleting a folder returns its clips to the unfiled history instead of deleting them.** — Archived 2026-10-12 → `context/archive/2026-10-06-manage-match-folders/`. Lesson: —.
