---
project: "ReferAI"
version: 2
status: draft
created: 2026-09-19
context_type: greenfield
product_type: web-app
target_scale:
  users: small
  qps: low
  data_volume: small
timeline_budget:
  mvp_weeks: 3
  hard_deadline: 2026-11-04
  after_hours_only: true
---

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
  > Socratic: Kontrargument rozważony: "bez logowania trudniej zbudować historię i odróżnić graczy w grupie". Rozstrzygnięcie: zostaje; logowanie jest wymagane, żeby historia analiz (FR-004) mogła być przypisana do konkretnego gracza.
- FR-002: Gracz może wgrać krótki klip wideo spornej akcji. Priority: must-have
  > Socratic: Kontrargument rozważony: "nagrywanie i wgrywanie klipu może zająć więcej czasu niż samo rozstrzygnięcie słowne". Rozstrzygnięcie: zostaje; produkt zakłada, że nagranie już istnieje (ktoś odruchowo nagrywał telefonem) — brak nagrania jest poza kontrolą produktu i nie unieważnia wartości, gdy klip jest dostępny.
- FR-003: Gracz otrzymuje werdykt (faul kontaktowy / nie faul) wraz z tekstowym uzasadnieniem, wygenerowany przez model AI na podstawie wgranego klipu. Priority: must-have
  > Socratic: Kontrargument rozważony: "model AI może się mylić, co obniża zaufanie i może wywoływać nowe spory zamiast kończyć stare". Rozstrzygnięcie: zostaje; ryzyko mitygowane zawężeniem MVP do jednoznacznych fauli kontaktowych oraz guardrailem wymagającym uzasadnienia tekstowego, żeby gracze mogli samodzielnie ocenić trafność werdyktu zamiast mu ślepo ufać.
- FR-004: Gracz może przeglądać historię swoich wcześniejszych analiz (klipy + werdykty). Priority: must-have
  > Socratic: Kontrargument rozważony: "jeśli grupa gra sporadycznie z różnymi ludźmi, historia pojedynczego gracza ma niską wartość". Rozstrzygnięcie: zostaje; persona to gracz z własnej, powtarzalnej grupy znajomych/lokalnej ligi — regularność składu czyni historię wartościową dla tej grupy docelowej.
- FR-005: Gracz może utworzyć folder reprezentujący mecz (nowy lub wybrać istniejący) podczas wgrywania klipu, aby pogrupować powiązane analizy. Priority: must-have
  > Socratic: Kontrargument rozważony: "wybór/tworzenie folderu przy każdym uploadzie dodaje tarcie w sytuacji 'na gorąco'". Rozstrzygnięcie: zostaje bez zmian — brak kontrargumentu uznanego za rozstrzygający.
- FR-006: Gracz przegląda historię analiz pogrupowaną według folderów meczów. Priority: must-have
  > Socratic: Kontrargument rozważony: "dodatkowy poziom nawigacji komplikuje prosty UI historii przy małej liczbie klipów". Rozstrzygnięcie: zostaje bez zmian — brak kontrargumentu uznanego za rozstrzygający.
- FR-007: Gracz może edytować nazwę folderu meczu. Priority: must-have
  > Socratic: Kontrargument rozważony: "to dodatkowa powierzchnia UI na MVP, której można uniknąć generując nazwę automatycznie (np. z datą)". Rozstrzygnięcie: zostaje; użytkownik świadomie chce pełnego CRUD (create/read/update/delete) na folderach dla kompletności wymagań zarządzania danymi.
- FR-008: Gracz może usunąć folder meczu; klipy przypisane do usuniętego folderu pozostają w historii, tracąc tylko przypisanie do folderu. Priority: must-have
  > Socratic: Kontrargument rozważony: "usuwanie folderów może być mylące, jeśli klipy 'znikają' z widoku pogrupowanego mimo że nadal istnieją". Rozstrzygnięcie: zostaje; ryzyko mitygowane jasnym komunikatem przy usuwaniu folderu, że klipy nie są kasowane, tylko wracają do ogólnej historii bez przypisania do folderu.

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
- Brak funkcji grupowych/zespołowych (udostępnianie klipów, role admina) — spójne z płaskim modelem użytkowników; każdy gracz widzi tylko swoje klipy.

## Open Questions

1. **Legalność/źródło klipów wideo używanych do testów i (opcjonalnie) do publicznego URL** — jeśli klipy miałyby pochodzić z oficjalnych transmisji meczowych, prawa autorskie do nagrań mogą być problematyczne. Dla klipów własnych/amatorskich ryzyko jest niskie. Owner: użytkownik. By: przed ewentualnym udostępnieniem publicznego URL.
