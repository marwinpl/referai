<!-- IMPL-REVIEW-REPORT -->
# Implementation Review: Confidence-Backed Verdicts & Meaningful Error Messages

- **Plan**: context/changes/clarify-ai-verdicts/plan.md
- **Scope**: Full plan (as currently completed — Phases 1-3; Phase 4 is manual-only and still pending)
- **Reviewed phases**: 1, 2, 3
- **Date**: 2026-10-12
- **Verdict**: APPROVED
- **Findings**: 0 critical, 1 warning, 3 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| Plan Adherence | WARNING |
| Scope Discipline | PASS |
| Safety & Quality | PASS |
| Architecture | PASS |
| Pattern Consistency | PASS |
| Success Criteria | PASS |

## Findings

### F1 — Plan named the wrong file for the `confidence` type edit

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Plan Adherence
- **Location**: `resources/js/pages/analyses/show.tsx:29`, `resources/js/pages/analyses/index.tsx:43` (not `resources/js/types/analysis.ts`)
- **Detail**: Phase 3's Changes Required #2 named `resources/js/types/analysis.ts` as "the shared type surface both pages already import from" and said to add `confidence: string | null` there. That file only ever held `AnalysisStatus`/`Verdict` — there never was a shared `AnalysisData`/`AnalysisListItem` type to edit. The implementer correctly added `confidence` to each page's own pre-existing local type instead, exactly as the plan's own hedge ("if you find this assumption wrong, note it") anticipated — and reported it as an adaptation at the time. Functionally correct in both places; the plan's premise about *where* the type lives was simply wrong.
- **Fix**: Correct Phase 3's Changes Required #2 text to say `confidence: string | null` is added directly to each page's own local type (`AnalysisData` in `show.tsx`, `AnalysisListItem` in `index.tsx`), not to a shared `types/analysis.ts`.
- **Decision**: FIXED — plan's Changes Required #2 rewritten to name the two actual local types.

### F2 — Confidence-required guardrail discards an otherwise-good verdict

- **Severity**: 👁 OBSERVATION
- **Dimension**: Safety & Quality
- **Location**: `app/Services/Gemini/GeminiClient.php:338-340`
- **Detail**: A `foul`/`no_foul` response missing only `confidence` is discarded entirely (reasoning and law_reference included) via `GeminiInvalidResponseException`, with no partial-salvage path. This is exactly the tradeoff you chose explicitly during `/10x-plan`'s interview (Q3: "Wymagane dla foul/no_foul", tradeoff spelled out at the time: "część dotychczas 'udanych' odpowiedzi zacznie być odrzucana") — not a new concern, just confirmed implemented as decided. Phase 4's still-pending manual real-API check is specifically there to catch if this fires often in practice.
- **Fix**: None needed — implemented exactly as decided.
- **Decision**: ACCEPTED — tradeoff was explicitly chosen during planning.

### F3 — `cannot_assess_reason` validation asymmetry confirmed intentional

- **Severity**: 👁 OBSERVATION
- **Dimension**: Safety & Quality
- **Location**: `app/Services/Gemini/GeminiClient.php:342-346` vs `:338-340`
- **Detail**: An out-of-enum `cannot_assess_reason` silently falls back to `CANNOT_ASSESS_UNCLEAR`, while missing `reasoning`/`confidence` throws. Confirmed deliberate and test-pinned (`test_unrecognized_cannot_assess_reason_falls_back_to_unclear`): the throwing checks protect against showing an *unreliable committed verdict*; a malformed cannot-assess reason carries no such risk since no verdict is shown either way.
- **Fix**: None needed — matches documented design.
- **Decision**: ACCEPTED — matches documented design, test-pinned.

### F4 — `index.tsx` contributions survived a later unrelated rewrite intact

- **Severity**: 👁 OBSERVATION
- **Dimension**: Architecture
- **Location**: `resources/js/pages/analyses/index.tsx`
- **Detail**: This file was substantially rewritten by the later, unrelated `history-sidebar-layout` change (commit `b7ef1a0`, two-column layout). Confirmed clarify-ai-verdicts' own contributions — `cannotAssessMessage`/`failureMessage` routing and the confidence %/"Niska pewność" badge — are still present and correctly wired in the current file, just relocated into the new structure. No regression from the cross-change interaction.
- **Fix**: None needed.
- **Decision**: ACCEPTED — no regression, confirmed via code read.

## Grounding

- `composer test` — re-run: 110 tests, 97 passed, 13 skipped, clean.
- `vendor/bin/pint` — clean on all touched PHP files (Phases 1-2).
- `npm run check` (`vp check`) — clean on all touched frontend files (Phase 3).
- `npm run types:check` — clean, no errors.
- No scope creep beyond what's documented: the one undocumented-at-planning-time file (`EvalVerdictsCommandTest.php`) is explicitly recorded in the plan itself as a blast-radius fix discovered during Phase 1 implementation, not silent creep.
- Manual Progress rows (1.9, 3.4-3.6) all have concrete code backing in the diff — not rubber-stamped.
