---
change_id: testing-guardrail-ownership-lock
title: Regression tests for verdict-guardrail and analysis ownership checks
status: implementing
created: 2026-09-28
updated: 2026-09-28
archived_at: null
---

## Notes

Open a change folder for rollout Phase 1 of context/foundation/test-plan.md: "Guardrail & ownership regression lock".
Risks covered: #1 (werdykt renderuje się bez uzasadnienia), #2 (brak scentralizowanego ownership-checku dla przyszłych endpointów).
Test types planned: unit + integration.
Risk response intent:
- #1: prove werdykt nigdy nie renderuje się bez niepustego tekstu uzasadnienia — od odpowiedzi klienta Gemini aż po realny render strony wyniku (nie tylko granicę API klienta).
- #2: prove każdy endpoint dotykający analizy (obecny i przyszły) zwraca 404 dla nie-właściciela, bez polegania na ręcznym powtórzeniu checku w każdej akcji kontrolera.
After creating the folder, follow the downstream continuation rule (suggest /10x-research next unless blocked).
