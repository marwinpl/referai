---
artifact: domain-glossary
created: 2026-10-09
source: context/domain/domain-distillation.md
---

# Glossary: ReferAI

Use these words in code, tests, commits and conversations. When a name in
the code differs from the term, the term wins in new code; renaming old code
is a separate decision.

## Ocena spornej akcji (Core)

| term | means | name in code | don't call it |
| --- | --- | --- | --- |
| Gracz | Uwierzytelniony użytkownik aplikacji — jedyna rola, bez hierarchii | `User`, `user_id` | "użytkownik" jako coś innego niż gracz — w tej domenie to synonim |
| Klip (wideo) | Krótki plik wideo spornej akcji, wgrany przez gracza | kolumny `analyses.path/mime/size/sha256` + dysk `clips` | "nagranie" bez kontekstu — zawsze "klip" |
| Sporna akcja | Sam kontestowany incydent na boisku, który klip dokumentuje — odróżniony od pliku klipu | *missing in code* | mylenie z "klip" (plikiem) |
| Werdykt | Wynik oceny: faul kontaktowy lub nie faul | `GeminiVerdictResult`, `analyses.verdict` | "wynik", "rezultat" — zawsze "werdykt" |
| Faul kontaktowy | Werdykt pozytywny — kontakt stanowi faul wg przepisów | `GeminiVerdictResult::STATUS_FOUL`, UI "Faul" | plain "foul" po polsku bez "kontaktowy" w rozmowie produktowej |
| Nie faul | Werdykt negatywny | `STATUS_NO_FOUL`, UI "Brak faulu" | "nie faul" w UI — tam używane jest "Brak faulu" |
| Uzasadnienie | Tekstowe wyjaśnienie werdyktu, zawsze obowiązkowe | `analyses.reasoning` | samodzielny werdykt bez uzasadnienia — to nigdy nie powinno istnieć |
| Przepis | Konkretny artykuł/paragraf przepisów gry, który uzasadnia werdykt | `analyses.law_reference` | "reguła" w znaczeniu kodowym (to inny poziom — zob. "Guardrail") |
| Sędzia | Rola, którą model AI przyjmuje w promptcie — zastępuje brakującego ludzkiego sędziego | persona w `resources/prompts/foul_v2.md` | systemowa rola/uprawnienie — to nie jest rola dostępu, tylko persona modelu |
| Pewność | Szacowana przez model pewność własnego werdyktu, 0–1, wymagana dla foul/no_foul | `analyses.confidence`, `GeminiVerdictResult::$confidence` | "accuracy" — to inna miara (ewaluacyjna, nie per-werdykt) |
| cannot_assess (+ powód) | Stan "nie można ocenić" — tylko gdy ocena jest fizycznie niemożliwa (too_long/out_of_scope/no_contact_visible), nigdy z powodu samej niepewności | `Analysis::STATUS_CANNOT_ASSESS`, `cannot_assess_reason` | "niepewny werdykt" — od 2026-10-08 to już nie jest powód tego stanu |
| Guardrail (werdykt+uzasadnienie) | Zasada produktowa: werdykt nigdy nie istnieje bez uzasadnienia | wymuszone w `GeminiClient::buildResult()` | "walidacja" ogólnie — to konkretnie ta jedna, nazwana zasada |

## Organizacja i operacje (Supporting)

| term | means | name in code | don't call it |
| --- | --- | --- | --- |
| Folder meczu | Grupowanie klipów z jednego meczu, wybierane lub tworzone podczas uploadu | `MatchFolder` | "mecz" samodzielnie — folder reprezentuje mecz, nie jest meczem |
| Historia (analiz) | Lista wcześniejszych analiz gracza, pogrupowana po folderach | strona `analyses/index` | "dashboard" — to inna, ogólna strona startowa |
| Analiza | Jedna para klip+werdykt jako jednostka historii | `Analysis` | "zadanie"/"job" w rozmowie produktowej — to techniczny szczegół realizacji |
| Błąd analizy (error_code) | Techniczny powód, dla którego analiza się nie powiodła (nie to samo co "nie można ocenić") | `Analysis::ERROR_*` | mylenie z `cannot_assess_reason` — to dwa różne pola o różnym znaczeniu |
| Duplikat uploadu | Ten sam plik (sha256) wgrany ponownie w ciągu 10 minut przez tego samego gracza — nie tworzy drugiej analizy | okno w `AnalysisController::store()` | "duplikat" bez okna czasowego — reguła działa tylko 10 minut |
| Własność (prywatność klipu) | Klip i jego analiza są widoczne wyłącznie dla gracza, który je wgrał | `AnalysisPolicy`, `scopeOwnedBy()` | zakładanie jednego źródła prawdy — reguła jest dziś zduplikowana w 4 miejscach |

## Terminy dwuznaczne (sprawdź kontekst)

| term | means | name in code | don't call it |
| --- | --- | --- | --- |
| `status` (pipeline) | Stan przetwarzania analizy: pending/processing/succeeded/failed/cannot_assess | `Analysis::$status` | mylenie z wynikiem werdyktu (zob. poniżej) — to dwa różne pola o tej samej nazwie |
| `status` (werdykt) | Wynik oceny modelu: foul/no_foul/cannot_assess | `GeminiVerdictResult::$status` | mylenie ze stanem pipeline'u — rozważ `verdict_status`/`outcome` w nowym kodzie |
| `unclear` (blokada bezpieczeństwa) | Gemini zablokował odpowiedź (SAFETY/blockReason) — ustawiane przez system | `GeminiClient::cannotAssessResult()` | mylenie z historycznym "model nie był pewien" (poniżej) |
| `unclear` (historyczny wiersz) | Analiza sprzed 2026-10-08, gdy model sam zgłaszał niepewność jako powód | historyczne wiersze `analyses.cannot_assess_reason='unclear'` | traktowanie jako aktywnej reguły — model już nie może wybrać tej wartości |
