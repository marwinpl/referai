---
change_id: testing-guardrail-ownership-lock
title: Regression tests for verdict-guardrail and analysis ownership checks
status: archived
created: 2026-09-28
updated: 2026-09-29
archived_at: 2026-09-29T14:37:58Z
---

## Notes

Open a change folder for rollout Phase 1 of context/foundation/test-plan.md: "Guardrail & ownership regression lock".
Risks covered: #1 (werdykt renderuje się bez uzasadnienia), #2 (brak scentralizowanego ownership-checku dla przyszłych endpointów).
Test types planned: unit + integration.
Risk response intent:
- #1: prove werdykt nigdy nie renderuje się bez niepustego tekstu uzasadnienia — od odpowiedzi klienta Gemini aż po realny render strony wyniku (nie tylko granicę API klienta).
- #2: prove każdy endpoint dotykający analizy (obecny i przyszły) zwraca 404 dla nie-właściciela, bez polegania na ręcznym powtórzeniu checku w każdej akcji kontrolera.
After creating the folder, follow the downstream continuation rule (suggest /10x-research next unless blocked).

**Status na 2026-09-28:** Fazy 1-3 zaimplementowane i zacommitowane (40528e2, 6c8bc5f). Risk #1 (guardrail) zablokowany na warstwie controller/props (`tests/Feature/Analyses/AnalysisShowTest.php`) — real pipeline dla `succeeded`/`cannot_assess`, plus test dokumentujący (nie naprawiający) obecne przepuszczanie pustego `reasoning`, gdyby inwariant `GeminiClient::buildResult()` został kiedyś obejściony. Risk #2 (ownership) scentralizowany przez wskrzeszony `AnalysisPolicy` (odwraca decyzję F5 z `upload-clip-get-verdict/reviews/impl-review.md` — tym razem kontroler faktycznie z niej korzysta przez `Gate::forUser(...)->allows('view', ...)` + lokalny `abort_unless(..., 404)`, zachowując 404-nie-403 z E15).

Świadomie NIE naprawione (patrz plan.md "What We're NOT Doing"): brak fallback UI w `resources/js/pages/analyses/show.tsx` dla pustego `reasoning` — zablokowany testem backendowym, nie naprawiony (brak narzędzia JS/TS do automatycznej weryfikacji frontendu); ownership scaffolding dla S-02/S-03/S-04 (wszystkie `proposed`, nie zaplanowane).

Przy okazji naprawione dwa niezwiązane, wcześniej istniejące flaky testy w `UploadClipTest::test_uploads_are_throttled_per_user` (brak `Bus::fake()` — real job synchronicznie przez Gemini; brak `Cache::flush()` w tearDown) — szczegóły w `context/foundation/test-plan.md` §6.6.

`context/foundation/test-plan.md` §6.4 (wzorzec ownership-checku) i §6.6 (per-phase notes) zaktualizowane.
