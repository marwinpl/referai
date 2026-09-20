---
project: "ReferAI"
context_type: greenfield
created: 2026-09-17
updated: 2026-09-19
product_type: web-app
target_scale:
  users: small
  qps: low
  data_volume: small
timeline_budget:
  mvp_weeks: 3
  hard_deadline: 2026-11-04
  after_hours_only: true
checkpoint:
  current_phase: 8
  phases_completed: [1, 2, 3, 4, 5, 6, 7]
  gray_areas_resolved:
    - topic: "pain category"
      decision: "coordination overhead — grupa graczy musi się dogadać/rozstrzygnąć spór, co zabiera czas i psuje atmosferę gry"
    - topic: "insight"
      decision: "nisza amatorska nigdy nie uzasadniała komercyjnej inwestycji w VAR-podobne narzędzie; dopiero multimodalne modele AI robią to tanio dostępnym"
    - topic: "primary persona scope"
      decision: "start wąski — własna grupa znajomych / lokalna liga, w której gra użytkownik"
    - topic: "access strategy"
      decision: "logowanie (email/OAuth), płaski model użytkowników bez ról"
    - topic: "mvp timeline"
      decision: "przepływ logowanie → upload → werdykt AI mieści się w ~3 tygodniach pracy po godzinach; brak potrzeby dalszego zawężania"
    - topic: "folder assignment timing"
      decision: "przypisanie klipu do folderu meczu wyłącznie podczas uploadu, bez późniejszego przenoszenia w MVP"
    - topic: "folder deletion behavior"
      decision: "usunięcie folderu nie kasuje klipów — tracą tylko przypisanie i wracają do ogólnej historii"
    - topic: "mvp timeline (po dodaniu folderów)"
      decision: "foldery meczów z pełnym CRUD nadal mieszczą się w ~3 tygodniach pracy po godzinach; brak potrzeby zawężania"
  frs_drafted: 8
  quality_check_status: accepted
---

# Shape Notes

## Seed idea (verbatim)

Aplikacja do analizy wgranych klipów wideo, która ocenia czy widoczna na filmie akcja była faulem czy nie, w myśl przepisów gry w piłkę nożną. Werdykt generowany przez multimodalny model AI (np. Gemini/GPT/Claude z obsługą wideo) — model dostaje klip + opis przepisów i zwraca werdykt + uzasadnienie tekstowe.

Zaakceptowane zawężenie na start MVP: wyłącznie faule kontaktowe (wślizgi, popchnięcia, gra ręką). Poza zakresem MVP: sytuacje wymagające oceny przewagi gry (advantage), wyraźnej szansy na gola, czy intencji zawodnika.

Sugerowany pierwszy działający przepływ: upload krótkiego klipu → wywołanie multimodalnego modelu z promptem zawierającym zawężony podzbiór przepisów (faule kontaktowe) → zwrócony werdykt + uzasadnienie tekstowe.

## Vision & Problem Statement

Gracze amatorscy, którzy grają w meczach towarzyskich bez oficjalnego sędziego (np. w ramach lokalnej ligi lub grupy znajomych), nie mają bezstronnego sposobu rozstrzygania spornych akcji na boisku. Gdy dochodzi do kontaktu, który może być faulem, gra zatrzymuje się, a gracze kłócą się bez rozwiązania — marnując czas gry i nie dochodząc do jasnej konkluzji.

Rozstrzyganie spornych sytuacji do tej pory wymagało albo oficjalnego sędziego, albo kosztownej infrastruktury VAR dostępnej tylko profesjonalnym ligom — nisza amatorska nigdy nie uzasadniała takiej inwestycji. Multimodalne modele AI zdolne analizować krótkie klipy wideo względem opisanych reguł otwierają możliwość taniego, niemal natychmiastowego "VAR" dla każdej grupy graczy, bez budowania własnej infrastruktury analizy obrazu.

## User & Persona

**Amatorski gracz z lokalnej ligi / grupy znajomych** — osoba regularnie grająca w piłkę nożną towarzysko lub w nieformalnej lidze, bez dostępu do oficjalnego sędziego. Sięga po aplikację zaraz po spornej akcji na boisku, gdy trzeba szybko rozstrzygnąć, czy doszło do faulu kontaktowego, żeby gra mogła być kontynuowana bez przedłużającej się kłótni.

## Success Criteria

### Primary
- Zalogowany gracz może wgrać klip wideo spornej akcji i w ramach jednej sesji otrzymać werdykt (faul kontaktowy / nie faul) wraz z tekstowym uzasadnieniem odwołującym się do przepisów gry.

### Secondary
- Werdykt pojawia się w czasie rzędu kilkunastu sekund, dając wrażenie "VAR na żywo" w trakcie gry.

### Guardrails
- Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo "faul"/"nie faul" bez wyjaśnienia.
- Czas odpowiedzi nie przekracza rozsądnego czasu oczekiwania w trakcie przerwy w grze.

## User Stories

### US-01: Gracz analizuje sporną akcję i otrzymuje werdykt

- **Given** zalogowany gracz posiadający krótki klip wideo spornej akcji
- **When** wgrywa klip do aplikacji
- **Then** w rozsądnym czasie widzi werdykt (faul kontaktowy / nie faul) wraz z tekstowym uzasadnieniem odwołującym się do przepisów dotyczących fauli kontaktowych

#### Acceptance Criteria
- Werdykt zawsze towarzyszy uzasadnieniu tekstowemu — nigdy sam "faul"/"nie faul" bez wyjaśnienia
- Ocena ogranicza się do fauli kontaktowych (wślizgi, popchnięcia, gra ręką); sytuacje wymagające oceny przewagi gry, wyraźnej szansy na gola czy intencji zawodnika są poza zakresem MVP
- Jeśli klip jest zbyt długi, nieczytelny lub poza zakresem oceny, aplikacja komunikuje to zamiast zwracać niepewny werdykt

### US-02: Gracz grupuje klipy z jednego meczu w folder

- **Given** zalogowany gracz wgrywający klip
- **When** wybiera istniejący folder meczu lub tworzy nowy podczas uploadu
- **Then** klip trafia do historii przypisany do tego folderu, a gracz może później przeglądać wszystkie klipy z danego meczu razem

#### Acceptance Criteria
- Gracz może edytować nazwę folderu i usunąć folder
- Usunięcie folderu nie usuwa przypisanych klipów — wracają do ogólnej historii bez przypisania do folderu

## Functional Requirements

- FR-001: Gracz może zalogować się do aplikacji (email/OAuth). Priority: must-have
  > Socrates: Kontrargument rozważony: "bez logowania trudniej zbudować historię i odróżnić graczy w grupie". Rozstrzygnięcie: zostaje; logowanie jest wymagane, żeby historia analiz (FR-004) mogła być przypisana do konkretnego gracza.
- FR-002: Gracz może wgrać krótki klip wideo spornej akcji. Priority: must-have
  > Socrates: Kontrargument rozważony: "nagrywanie i wgrywanie klipu może zająć więcej czasu niż samo rozstrzygnięcie słowne". Rozstrzygnięcie: zostaje; produkt zakłada, że nagranie już istnieje (ktoś odruchowo nagrywał telefonem) — brak nagrania jest poza kontrolą produktu i nie unieważnia wartości, gdy klip jest dostępny.
- FR-003: Gracz otrzymuje werdykt (faul kontaktowy / nie faul) wraz z tekstowym uzasadnieniem, wygenerowany przez model AI na podstawie wgranego klipu. Priority: must-have
  > Socrates: Kontrargument rozważony: "model AI może się mylić, co obniża zaufanie i może wywoływać nowe spory zamiast kończyć stare". Rozstrzygnięcie: zostaje; ryzyko mitygowane zawężeniem MVP do jednoznacznych fauli kontaktowych oraz guardrailem wymagającym uzasadnienia tekstowego, żeby gracze mogli samodzielnie ocenić trafność werdyktu zamiast mu ślepo ufać.
- FR-004: Gracz może przeglądać historię swoich wcześniejszych analiz (klipy + werdykty). Priority: must-have
  > Socrates: Kontrargument rozważony: "jeśli grupa gra sporadycznie z różnymi ludźmi, historia pojedynczego gracza ma niską wartość". Rozstrzygnięcie: zostaje; persona z Fazy 1 to gracz z własnej, powtarzalnej grupy znajomych/lokalnej ligi — regularność składu czyni historię wartościową dla tej grupy docelowej.
- FR-005: Gracz może utworzyć folder reprezentujący mecz (nowy lub wybrać istniejący) podczas wgrywania klipu, aby pogrupować powiązane analizy. Priority: must-have
  > Socrates: Kontrargument rozważony: "wybór/tworzenie folderu przy każdym uploadzie dodaje tarcie w sytuacji 'na gorąco'". Rozstrzygnięcie: zostaje bez zmian — brak kontrargumentu uznanego za rozstrzygający.
- FR-006: Gracz przegląda historię analiz pogrupowaną według folderów meczów. Priority: must-have
  > Socrates: Kontrargument rozważony: "dodatkowy poziom nawigacji komplikuje prosty UI historii przy małej liczbie klipów". Rozstrzygnięcie: zostaje bez zmian — brak kontrargumentu uznanego za rozstrzygający.
- FR-007: Gracz może edytować nazwę folderu meczu. Priority: must-have
  > Socrates: Kontrargument rozważony: "to dodatkowa powierzchnia UI na MVP, której można uniknąć generując nazwę automatycznie (np. z datą)". Rozstrzygnięcie: zostaje; użytkownik świadomie chce pełnego CRUD (create/read/update/delete) na folderach dla kompletności wymagań zarządzania danymi.
- FR-008: Gracz może usunąć folder meczu; klipy przypisane do usuniętego folderu pozostają w historii, tracąc tylko przypisanie do folderu. Priority: must-have
  > Socrates: Kontrargument rozważony: "usuwanie folderów może być mylące, jeśli klipy 'znikają' z widoku pogrupowanego mimo że nadal istnieją". Rozstrzygnięcie: zostaje; ryzyko mitygowane jasnym komunikatem przy usuwaniu folderu, że klipy nie są kasowane, tylko wracają do ogólnej historii bez przypisania do folderu.

## Non-Functional Requirements

- Gracz otrzymuje werdykt w czasie poniżej 30 sekund od momentu wgrania klipu.
- Wgrany klip jest widoczny wyłącznie dla gracza, który go wgrał — żadna inna osoba nie ma do niego domyślnego dostępu.

## Business Logic

Aplikacja ocenia, czy zarejestrowana na klipie akcja kontaktowa (wślizg, popchnięcie, gra ręką) stanowi faul w rozumieniu przepisów gry w piłkę nożną, i uzasadnia tę ocenę.

Reguła konsumuje jako wejście wgrany przez gracza krótki klip wideo przedstawiający sporną akcję. Wyjściem jest werdykt — "faul kontaktowy" albo "nie faul" — wraz z tekstowym uzasadnieniem odwołującym się do przepisów dotyczących fauli kontaktowych. Gracz spotyka tę regułę bezpośrednio po wgraniu klipu, w ramach tej samej sesji, jako odpowiedź zamykającą spór na boisku.

## Access Control

Logowanie (email/OAuth). Płaski model użytkowników — każdy zalogowany gracz ma te same uprawnienia: może wgrać klip, otrzymać werdykt i przeglądać historię własnych analiz. Brak ról ani hierarchii na start MVP.

## Non-Goals

- Nie budujemy własnego modelu wizji komputerowej — ocena opiera się wyłącznie na gotowym multimodalnym modelu AI z zewnętrznego API, zero własnego trenowania śledzenia zawodników/pozycji ciała.
- Nie oceniamy sytuacji spoza fauli kontaktowych — przewaga gry (advantage), wyraźna szansa na gola i ocena intencji zawodnika są poza zakresem MVP.
- Brak funkcji grupowych/zespołowych (udostępnianie klipów, role admina) — spójne z płaskim modelem użytkowników z Fazy 2; każdy gracz widzi tylko swoje klipy.

## Open Questions

1. **Legalność/źródło klipów wideo używanych do testów i (opcjonalnie) do publicznego URL** — jeśli klipy miałyby pochodzić z oficjalnych transmisji meczowych, prawa autorskie do nagrań mogą być problematyczne. Dla klipów własnych/amatorskich (persona z Fazy 1) ryzyko jest niskie. Owner: użytkownik. By: przed ewentualnym udostępnieniem publicznego URL.

## Forward: tech-stack

Notatka informacyjna dla etapu doboru stacku (nie wiąże PRD — stack openness pozostaje w mocy).

Sprawdzone 2026-09-19 (ceny mogą się zmienić, zweryfikować ponownie przy wyborze stacku):

- **Tylko Gemini przyjmuje wideo natywnie.** Claude (Anthropic) i GPT-4o/4.1 (OpenAI) nie mają wejścia wideo w API — wymagają wcześniejszej ekstrakcji klatek i wysłania ich jako osobnych obrazów, co dodaje kod po stronie aplikacji i zwiększa liczbę tokenów.
- **Szacowany koszt pojedynczej analizy (klip ~5s, ~1 klatka/s, krótki prompt z zawężonymi przepisami fauli kontaktowych):**
  - Gemini 2.5 Flash (natywne wideo): ~$0.0008 (< 0,1 grosza)
  - Gemini 2.5 Pro (natywne wideo): ~$0.003 (~0,3 grosza)
  - GPT-4.1 (ekstrakcja klatek): ~$0.007 (~0,7 grosza)
  - GPT-4o (ekstrakcja klatek): ~$0.009 (~0,9 grosza)
  - Claude Sonnet 5 (ekstrakcja klatek): ~$0.010 (~1 grosz)
  - Claude Opus 5 (ekstrakcja klatek): ~$0.025 (~2,5 grosza)
- Przy skali z Fazy 6 (garstka użytkowników) koszt analiz jest pomijalny niezależnie od wyboru modelu — decyzja może się opierać głównie na jakości werdyktu i prostocie integracji (Gemini = mniej kodu dzięki natywnemu wideo), nie na koszcie.
- Szacunek zależy od rozdzielczości klatek, długości promptu i liczby próbkowanych klatek (możliwe odchylenie ±2-3x) — zweryfikować dokładniej przy wyborze konkretnego modelu.
