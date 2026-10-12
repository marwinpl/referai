<!-- PLAN-REVIEW-REPORT -->
# Plan Review: Two-Column History Layout

- **Plan**: context/changes/history-sidebar-layout/plan.md
- **Mode**: Deep
- **Date**: 2026-10-10
- **Verdict**: REVISE (pre-triage) → SOUND (post-triage, all findings fixed)
- **Findings**: 1 critical, 1 warning, 1 observation

## Verdicts

| Dimension | Verdict |
|-----------|---------|
| End-State Alignment | PASS |
| Lean Execution | PASS |
| Architectural Fitness | PASS |
| Blind Spots | FAIL (2 findings) |
| Plan Completeness | WARNING (1 finding) |

## Grounding

7/7 referenced paths exist; citations spot-checked exact
(`app-sidebar-layout.tsx:12`, `index.tsx:146/194`,
`AnalysisController.php:102-131`, `BrowseVerdictHistoryTest.php:143-162`,
`group-clips-by-match/plan-brief.md:34`). Blast-radius: only other consumer
of "analyses/index" is `BrowseVerdictHistoryTest` (backend props,
unaffected); no existing `URLSearchParams`/`history.*` pattern anywhere
else in `resources/js` (this plan introduces the first one); Dusk's
`UploadVerdictFlowTest` doesn't touch this page.

## Findings

### F1 — Folder key type mismatch breaks the one feature the plan added complexity for

- **Severity**: ❌ CRITICAL
- **Impact**: 🏃 LOW — quick decision; fix is obvious and narrowly scoped
- **Dimension**: Blind Spots
- **Location**: Phase 1, Changes Required #1 and #2
- **Detail**: `group.folder?.id ?? 'unassigned'` types as `number |
  'unassigned'` (`index.tsx:51`); `URLSearchParams.get()` always returns a
  string. A URL-restored selection would never match a real folder's
  numeric key, breaking Manual Verification 1.6 (now 1.7) for every real
  folder — only the already-string `'unassigned'` sentinel would appear to
  work.
- **Fix**: Make the key-deriving helper always return a string —
  `String(group.folder?.id ?? 'unassigned')` — used for the URL value and
  every comparison.
- **Decision**: FIXED — plan's Changes Required #1/#2 now specify the
  always-string key helper explicitly, with the type-mismatch rationale
  inline.

### F2 — Testing approach didn't consider the existing Dusk harness

- **Severity**: ⚠️ WARNING
- **Impact**: 🔎 MEDIUM — real tradeoff; pause to reason through it
- **Dimension**: Plan Completeness
- **Location**: Testing Strategy — Unit Tests
- **Detail**: The plan ruled out automated coverage citing no Vitest/RTL,
  without considering the existing Dusk suite
  (`UploadVerdictFlowTest.php`), which could cover the core interaction
  with no new tooling — and it's exactly the logic F1 found a live bug in.
- **Fix A ⭐ Recommended**: Add one Dusk test covering the core click →
  cards swap → URL update flow.
  - Strength: Protects the riskiest new code with a real regression test,
    reusing proven infrastructure.
  - Tradeoff: Slower/more brittle than a unit test; one more browser test
    to maintain.
  - Confidence: MED — Dusk works here for one flow already; this review
    didn't check the suite's current runtime/flakiness budget.
  - Blind spot: Team's appetite for more Dusk tests, given that budget is
    unverified.
- **Fix B**: Keep manual-only, as written.
  - Strength: No added test-maintenance burden.
  - Tradeoff: Zero regression protection for this new logic going forward.
  - Confidence: HIGH.
  - Blind spot: None significant.
- **Decision**: FIXED via Fix A — added `tests/Browser/HistoryFolderSelectionTest.php`
  as Changes Required #5, wired into Success Criteria, Testing Strategy,
  and Progress (renumbered 1.1–1.11).

### F3 — replaceState vs. pushState changes back-button behavior, undiscussed

- **Severity**: 👁 OBSERVATION
- **Impact**: 🏃 LOW
- **Dimension**: Blind Spots
- **Location**: Phase 1, Changes Required #2
- **Detail**: The plan picks `replaceState` (no history trail through
  folder picks) without stating this as a deliberate choice vs.
  `pushState`.
- **Fix**: Add one line to the plan's Contract stating the chosen
  back-button behavior explicitly.
- **Decision**: FIXED — one sentence added to Changes Required #2 naming
  the `replaceState` choice and its back-button consequence explicitly.
