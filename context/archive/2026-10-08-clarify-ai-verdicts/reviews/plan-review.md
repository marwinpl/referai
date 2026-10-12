<!-- PLAN-REVIEW-REPORT -->
# Plan Review: Confidence-Backed Verdicts & Meaningful Error Messages

- **Plan**: context/changes/clarify-ai-verdicts/plan.md
- **Mode**: Deep
- **Date**: 2026-10-08
- **Verdict**: REVISE (pre-triage) → SOUND (post-triage, all findings fixed)
- **Findings**: 0 critical, 2 warnings, 2 observations

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| End-State Alignment | PASS |
| Lean Execution | PASS (1 observation) |
| Architectural Fitness | PASS |
| Blind Spots | PASS (1 observation) |
| Plan Completeness | WARNING (2 findings) |

## Grounding

14/14 referenced file paths exist; 6/6 referenced symbols confirmed by grep;
brief↔plan consistent. Blast-radius: frontend — only `show.tsx`/`index.tsx`/
`types/analysis.ts` reference `cannot_assess_reason`/`AnalysisStatus`/
`error_code` client-side (grep), all three already in scope. Backend —
`app/Console/Commands/ReapStaleAnalyses.php` also touches `error_code` but
only `ERROR_INTERRUPTED`, which this plan doesn't change — unaffected.
Gemini's `minimum`/`maximum` support on `NUMBER`-type schema properties
confirmed against ai.google.dev's structured-output docs — Phase 1's claim
holds.

## Findings

### F1 — New constant leaves the old one dead

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Plan Completeness
- **Location**: Phase 1, Changes Required #3
- **Detail**: `GeminiVerdictResult::CANNOT_ASSESS_REASONS` has exactly two
  callers in the codebase (`GeminiClient.php:332,430`), both of which the
  plan redirected to a new `MODEL_CANNOT_ASSESS_REASONS` constant — leaving
  the old 4-item constant unreferenced dead code, and misdescribing it as
  "the fallback target" (that's actually `CANNOT_ASSESS_UNCLEAR` alone).
- **Fix**: Shrink `CANNOT_ASSESS_REASONS`'s own array to the 3
  model-choosable values instead of inventing a new constant name — same
  two call sites, zero dead code.
- **Decision**: FIXED — plan edited to narrow the existing constant in
  place; no new constant introduced.

### F2 — Hedged command names instead of the real scripts

- **Severity**: ⚠️ WARNING
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Plan Completeness
- **Location**: Phase 3 (frontend) — Automated Verification
- **Detail**: Plan said `npm run lint` ("or the project's configured
  frontend lint script") and `tsc --noEmit` ("or the project's equivalent
  build step"). `package.json` has no `lint` script — the real ones are
  `npm run check` (`vp check`) and `npm run types:check` (already literally
  `tsc --noEmit`).
- **Fix**: Replace with `npm run check` and `npm run types:check` verbatim.
- **Decision**: FIXED — plan edited to cite the exact scripts.

### F3 — "unclear" fallback message conflates two different situations

- **Severity**: 👁 OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Blind Spots
- **Location**: Phase 3 (frontend), Changes Required #1
- **Detail**: `cannotAssessMessage()`'s fallback sentence covers both a
  genuine safety-block (`finishReason=SAFETY`/`blockReason`) and legacy rows
  where the pre-change model self-reported "unclear" out of rule
  uncertainty — two different situations, one vague sentence. Can't be
  split without a new column, and the model can no longer produce this
  value going forward, so it's a shrinking/legacy-only path.
- **Fix**: No code change required; added a note to the plan that a
  one-line code comment should explain why the message is intentionally
  generic for this value.
- **Decision**: FIXED — plan's Contract for the helper now includes this
  note.

### F4 — Phase 2 is pure hygiene, not tied to the ask

- **Severity**: 👁 OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Lean Execution
- **Location**: (former) Phase 2 — Job & Model Cleanup
- **Detail**: Naming the two Gemini error codes as constants is safe and
  matches existing style, but removing it entirely wouldn't stop the plan
  from reaching its Desired End State. It was never placed in the
  must-have/nice-to-have split from planning.
- **Fix options offered**: tag it as optional/skippable, or fold it into
  Phase 1 (which already touches the same test file for the
  confidence-fixture fix).
- **Decision**: FIXED via "fold into Phase 1" — the former Phase 2 is now
  Phase 1, Changes Required #4/#5; the plan renumbered to 4 phases total
  (API Surface → Phase 2, Frontend → Phase 3, Real-World Verification →
  Phase 4), including the Progress section, Testing Strategy, and the
  sibling `plan-brief.md`.
