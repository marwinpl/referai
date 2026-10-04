---
change_id: upload-verdict-flow-smoke-test
title: Upload verdict flow smoke test
status: archived
created: 2026-09-29
updated: 2026-10-04
archived_at: 2026-10-04T13:18:06Z
---

## Notes

<!-- Free-form notes for this change: links, ad-hoc context, decisions that don't belong in research/frame/plan. -->

Open a change folder for rollout Phase 2 of `context/foundation/test-plan.md`: "Upload→verdict flow smoke test".
Risk covered: #3 (flow upload→verdict never runs through a real browser automatically; a JS regression — polling that never stops, video pointing at the wrong clip — goes unnoticed).
Test type planned: e2e (Laravel Dusk).

**Status na 2026-09-30:** Fazy 1-3 zaimplementowane i zacommitowane (71bd1d5, 6d88ca9, adb4816). Dodano `composer dusk` (`bin/dusk.sh`) orkiestrujący ChromeDriver + `php artisan serve` + realny queue worker na dedykowanej plikowej SQLite (`database/dusk.sqlite`) — konieczne, bo web server i worker to dwa osobne procesy, które muszą widzieć te same wiersze. `GeminiClient::apiBase()` dodaje seam konfigurowalny przez `services.gemini.base_url`, podpięty pod lokalny, deterministyczny fake endpoint (`routes/dusk.php`, `services.gemini.fake_endpoint`) zwracający ustalony werdykt `foul`. `data-testid` selektory (`analysis-video`, `analysis-pending`, `analysis-verdict`, `clip-upload-submit`) odsprzęgają test od polskiego copy. `tests/Browser/UploadVerdictFlowTest.php` przechodzi cały flow: login → upload fixture clipa → polling przez realny frontend → assercja werdyktu i `src` wideo. Zweryfikowane przez `composer dusk` (2/2 testy) oraz ręczny przebieg w trybie headed Chrome potwierdzający faktyczne odtwarzanie wideo.

Świadomie NIE zrobione w tej fazie (patrz `plan.md` "What We're NOT Doing"):
- **CI wiring** — smoke test nie jest podpięty jako blokujący gate w `.github/workflows/ci.yml`. To świadomy, natychmiastowy follow-up (nie odłożony bezterminowo) — decyzja: najpierw ustabilizować lokalnie, zanim nowy, nieuchronnie na początku niestabilny e2e suite zacznie blokować niepowiązane PR-y.
- **Stale-poll-response race** (status poll dla analizy A może dotrzeć po nawigacji do analizy B i na chwilę wskazać złe wideo) — udokumentowany w `research.md`, nie naprawiony; to faza smoke-testu, nie faza bugfixu, a liniowy flow testu i tak go nie dotyka.
- **Retry-after-failure** — brak pokrycia w e2e; ścieżka retry jest już pokryta na warstwie backendu przez `RetryAnalysisTest.php`.
- **Real Gemini API** — test używa lokalnego stubowanego endpointu (deterministyczny, darmowy), nie prawdziwego API. Realna integracja była już zweryfikowana ręcznie w `upload-clip-get-verdict` Phase 5.
- **Macierz scenariuszy e2e** — jeden deterministyczny happy-path, zgodnie z zakresem `test-plan.md` dla tej fazy rollout.

`context/foundation/test-plan.md` §4 (Stack), §5 (Quality Gates — e2e gate note), §6.3 (cookbook: adding an e2e test) i §6.6 (per-phase notes) zaktualizowane w Fazie 4.
