# Evidence: język w dokumentach

**Przeczytane w całości:** `context/foundation/prd.md`, `context/foundation/shape-notes.md`,
`context/foundation/roadmap.md`, `resources/eval/README.md` (reference),
fragmenty `context/foundation/infrastructure.md` i `context/foundation/test-plan.md`
(tylko reguły, przez grep na `musi|nigdy|zawsze|must|never|guardrail`).
**Narrative (11 folderów, wszystkie przeglądnięte z `0-documents.md`):** w całości
przeczytano `change.md` + `plan-brief.md` dla 8 z 11 — `clarify-ai-verdicts`,
`manage-match-folders`, `refactor-opportunities`, `upload-clip-get-verdict`,
`testing-guardrail-ownership-lock`, `upload-verdict-flow-smoke-test` (tylko `change.md`),
`browse-verdict-history`, `group-clips-by-match` — wybrane jako najnowsze i/lub
nazywające rzeczowniki biznesowe (werdykt, folder, pewność), z preferencją
brief/plan nad research/log. **Tylko tytuł/skan:** `context/changes/deployment/*`
i `context/changes/bootstrap-verification/verification.md` (operacyjne, bez słownictwa
domenowego — zweryfikowane częściowym odczytem, nie tylko tytułem). Nie czytano
`plan.md` (pełne, 300-650 linii) ani `research.md` żadnej zmiany — zgodnie z budżetem.
Engineering `CLAUDE.md`/`tech-stack.md` dają zero słownictwa biznesowego (potwierdzone
w `0-documents.md`), nie czytano ich ponownie.

## Terms

| Termin (zapis) | Warianty | Rodzaj | Definicja (cytat) | Źródło |
| --- | --- | --- | --- | --- |
| Gracz | "zalogowany gracz", "amatorski gracz" | role | "Amatorski gracz z lokalnej ligi / grupy znajomych (...) bez dostępu do oficjalnego sędziego." | `context/foundation/prd.md:26` |
| Klip (wideo) | "krótki klip wideo", "clip" | entity | "Gracz może wgrać krótki klip wideo spornej akcji." | `context/foundation/prd.md:67` (FR-002) |
| Werdykt | "verdict" | value | "Wyjściem jest werdykt — "faul kontaktowy" albo "nie faul" — wraz z tekstowym uzasadnieniem..." | `context/foundation/prd.md:91` |
| Faul kontaktowy | "foul" (EN, w eval) | value | "ocenia, czy zarejestrowana na klipie akcja kontaktowa (wślizg, popchnięcie, gra ręką) stanowi faul" | `context/foundation/prd.md:89`; wariant EN `resources/eval/README.md:19` (`"expected_label": "foul"`) |
| Nie faul | "no_foul" (EN, w eval) | value | "werdykt (faul kontaktowy / nie faul)" | `context/foundation/prd.md:31`; wariant EN `resources/eval/README.md:23` |
| Uzasadnienie | "reasoning" (EN, w cytatach testowych) | value | "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo "faul"/"nie faul" bez wyjaśnienia." | `context/foundation/prd.md:37` |
| Folder meczu / Folder | "match folder" | entity | "Gracz może utworzyć folder reprezentujący mecz (nowy lub wybrać istniejący) podczas wgrywania klipu..." | `context/foundation/prd.md:73` (FR-005) |
| Historia (analiz) | "historię swoich wcześniejszych analiz" | value/view | "Gracz może przeglądać historię swoich wcześniejszych analiz (klipy + werdykty)." | `context/foundation/prd.md:71` (FR-004) |
| Analiza | plural "analizy" | entity | j.w. — para klip+werdykt jako jedna jednostka historii | `context/foundation/prd.md:71`; potwierdzone jako lifecycle w `context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:40` |
| Sporna akcja | — | value | "zalogowany gracz posiadający krótki klip wideo spornej akcji" | `context/foundation/prd.md:44` |
| Pewność / confidence | "confidence percentage", "Niska pewność" (badge) | measure | "gives Gemini always commit to a foul/no_foul verdict with a confidence percentage" | `context/changes/clarify-ai-verdicts/plan-brief.md:9` |
| cannot_assess (+ reason) | "nie można ocenić" | state/value | "too_long/unclear/out_of_scope/no_contact_visible" jako wyliczone powody | `context/changes/clarify-ai-verdicts/plan-brief.md:18-19` |
| Guardrail | "zawsze towarzyszy uzasadnieniu" | policy | prd.md:37 (patrz Rules) | `context/foundation/prd.md:37` |
| Przewaga gry / wyraźna szansa na gola / intencja zawodnika | "advantage", "clear goal-scoring opportunity" | value (explicit non-goal) | "Nie oceniamy sytuacji spoza fauli kontaktowych — przewaga gry (advantage), wyraźna szansa na gola i ocena intencji zawodnika są poza zakresem MVP." | `context/foundation/prd.md:100` |
| North star / gwiazda przewodnia | — | thesis | "Gwiazda przewodnia (...) to najmniejszy kompletny przepływ, który — jeśli zadziała — dowodzi, że produkt spełnia swoją podstawową obietnicę." | `context/foundation/roadmap.md:40` |

## Lifecycles

**Analiza (Analysis)** — maszyna stanów cytowana w planie S-01:
`pending → processing → succeeded | failed | cannot_assess`
(`context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:40`). Jedyny
retryable stan: "Przycisk "spróbuj ponownie": Tylko `failed(interrupted)`" —
`context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:24`.

**Folder meczu** — powstaje tylko przy uploadzie klipu (wybór istniejącego lub
utworzenie nowego), nigdy później przenoszeniem klipu (`context/foundation/shape-notes.md:29-30`,
topic "folder assignment timing"); może być zmieniony nazwą lub usunięty
(FR-007/008, `context/foundation/prd.md:77-80`); usunięcie nie kasuje klipów —
wracają "do ogólnej historii bez przypisania do folderu" (`context/foundation/prd.md:61`).
Brak w dokumentach przejścia "przenoszenie klipu między folderami" — jawnie poza
zakresem (`context/archive/2026-10-06-group-clips-by-match/plan-brief.md:51`).

## Rules

| Reguła (cytat) | Wiąże | Encja/Polityka | Źródło |
| --- | --- | --- | --- |
| "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo "faul"/"nie faul" bez wyjaśnienia." | Werdykt, Uzasadnienie | polityka (product-wide) | `context/foundation/prd.md:37` |
| "Usunięcie folderu nie usuwa przypisanych klipów — wracają do ogólnej historii bez przypisania do folderu." | Folder meczu, Klip | jedna encja | `context/foundation/prd.md:61` |
| "Wgrany klip jest widoczny wyłącznie dla gracza, który go wgrał — żadna inna osoba nie ma do niego domyślnego dostępu." | Klip, Gracz | polityka (product-wide, prywatność) | `context/foundation/prd.md:85` |
| "Gracz otrzymuje werdykt w czasie poniżej 30 sekund od momentu wgrania klipu." | Werdykt | NFR | `context/foundation/prd.md:84` |
| "Jeśli klip jest zbyt długi, nieczytelny lub poza zakresem oceny, aplikacja komunikuje to zamiast zwracać niepewny werdykt" | Klip, Werdykt | jedna encja (reguła oceny) | `context/foundation/prd.md:51` |
| "Confidence requirement: Required whenever status is foul/no_foul (throws `GeminiInvalidResponseException` if missing) — Never show a verdict with no reliability signal" | Werdykt, Pewność | jedna encja (nowa reguła, rozszerza guardrail) | `context/changes/clarify-ai-verdicts/plan-brief.md:43` |
| "Rename duplicate names: Reject with a validation error, never merge" | Folder meczu | jedna encja | `context/changes/manage-match-folders/plan-brief.md:35` |
| "A second player's folders can never be renamed or deleted" / "every endpoint touching an `Analysis` must 404 a non-owner" | Gracz, Folder, Analiza | polityka (ownership, product-wide) | `context/changes/manage-match-folders/plan-brief.md:27`; `context/archive/2026-09-28-testing-guardrail-ownership-lock/plan-brief.md:8` |

## Multiple meanings

- **"Faul" / werdykt-label**: PRD/UI używa polskiego "faul kontaktowy" / "nie faul"
  (`context/foundation/prd.md:31`), ale dokument referencyjny eval-manifestu używa
  angielskich etykiet `"foul"` / `"no_foul"` jako wartości pola `expected_label`
  (`resources/eval/README.md:19,23`) — ten sam koncept, inny zapis w innym
  dokumencie; nie stwierdzono konfliktu znaczenia, tylko wariant językowy.
- **Duplikat nazwy folderu — inna reguła zależnie od operacji**: przy tworzeniu
  folderu podczas uploadu duplikat jest automatycznie dołączany ("Auto-reuse on
  case-insensitive match" — `context/archive/2026-10-06-group-clips-by-match/plan-brief.md:36`),
  a przy zmianie nazwy istniejącego folderu duplikat jest odrzucany ("Reject with
  a validation error, never merge" — `context/changes/manage-match-folders/plan-brief.md:35`).
  Oba stwierdzenia są aktualne (nie starsze/nowsze wobec siebie) i dotyczą dwóch
  różnych operacji na tym samym terminie "duplikat nazwy folderu" — warto to
  zaznaczyć jako granicę kontekstu operacji create-vs-rename.

## Conflicting statements

- **cannot_assess / refusal policy** — starsze: `context/foundation/prd.md:51`
  (2026-09-19/v2) formułuje regułę oceny tak, że klip "zbyt długi, nieczytelny
  lub poza zakresem oceny" skutkuje komunikatem *zamiast* "niepewnego werdyktu"
  — co dopuszcza odmowę oceny przy niejednoznaczności. Nowsze: `context/changes/clarify-ai-verdicts/plan-brief.md:42`
  (2026-10-08) explicit zawęża: "Always best-guess foul/no_foul + confidence;
  `cannot_assess` only for too_long/out_of_scope/no_contact_visible" — "no more
  refusal from mere interpretive uncertainty". PRD sam nie został zaktualizowany
  (status wciąż `draft`, `version: 2`, data `2026-09-19`) — to zmiana zachowania
  zdecydowana na poziomie planu zmiany, nie zapisana z powrotem w PRD.
- **PRD v1 → v2** — starsze `prd.md` (v1) nie miał FR-005–008; `context/foundation/roadmap.md:21`
  dokumentuje, że tymczasowy `prd-v2.md` zastąpił je i `prd.md` został nadpisany
  (bump na v2) — rozstrzygnięte, `prd.md` v2 jest kanoniczny (zgodnie też z `0-documents.md` Limitations).

## Unknowns

- Brak samodzielnego dokumentu glosariusza — jedyne miejsce prozy biznesowej to
  sekcja "Business Logic" PRD (`context/foundation/prd.md:87-91`), przeszukane w całości.
  "Sędzia" (referee) występuje tylko w opisie problemu (`prd.md:20`), nigdy jako rola systemowa.
- `error_code` (interrupted/rate_limited/daily_cap_exceeded/gemini_unavailable/
  gemini_invalid_response, `context/changes/clarify-ai-verdicts/plan-brief.md:19`)
  jest opisany jako wymagający własnego komunikatu PL, ale żaden dokument
  requirements go nie definiuje — pochodzi wyłącznie z narrative plan-brief.
- Dedup klipów (sha256 + okno 10 min) wspomniany tylko w
  `context/archive/2026-09-23-upload-clip-get-verdict/plan-brief.md:22`
  jako decyzja planu, nieobecny w PRD/shape-notes — zakres przeszukania: wszystkie
  3 dokumenty requirements, brak wzmianki.
- Otwarta kwestia produktowa (nierozstrzygnięta): legalność/źródło klipów wideo
  do testów i ew. publicznego URL — `context/foundation/prd.md:105`, owner: użytkownik.

## Commands run

- `Read` na `context/foundation/prd.md`, `shape-notes.md`, `roadmap.md`, `resources/eval/README.md`
- `Read` (change.md + plan-brief.md) dla 8 folderów narrative wybranych z `0-documents.md`
- `wc -l` po plikach `context/changes/**/*.md`, `context/archive/**/*.md` (dobór próbki po rozmiarze/typie)
- `grep -n -i "musi|nigdy|zawsze|must|never|always|invariant|guardrail|rule\b"` na `context/foundation/infrastructure.md` i `context/foundation/test-plan.md`
