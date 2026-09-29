# Guardrail & Ownership Regression Lock — Plan Brief

> Full plan: `context/changes/testing-guardrail-ownership-lock/plan.md`
> Research: `context/changes/testing-guardrail-ownership-lock/research.md`

## What & Why

Lock the two risks named in `test-plan.md` §3 Phase 1: a verdict must never render without non-empty `reasoning` (PRD guardrail), and every endpoint touching an `Analysis` must 404 a non-owner without a hand-copied check per action. Both hold today only as a single, un-backstopped point of truth — this phase proves it and gives future contributors one place to reuse the pattern instead of copy-pasting it a 5th time.

## Starting Point

`GeminiClient::buildResult()` structurally forbids an empty `reasoning`, but nothing downstream (DB, model, controller, React) re-checks it — and the React page's reasoning paragraph has no fallback UI if it's ever falsy, unlike the sibling `cannot_assess` branch. Ownership is checked by `abort_unless($analysis->user_id === $request->user()->id, 404)`, copy-pasted 4× in `AnalysisController` — the same `AnalysisPolicy` class existed once but was deliberately deleted as dead code (F5) because it was built and never wired.

## Desired End State

`AnalysisPolicy` is the single source of truth for ownership, actually wired into all 4 actions, still returning `404` (not Laravel's default `403`). The existing cross-user tests check response shape and DB-state, not just status codes. A new test proves `reasoning` survives serialization to props for both outcome statuses, and a second test honestly documents (without fixing) what happens today if that invariant is ever bypassed downstream.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
|---|---|---|---|
| Ownership centralization | Resurrect `AnalysisPolicy`, wire it in (reversing F5) | User explicitly chose full centralization over locking the status quo, despite the premature-abstraction precedent | Plan |
| Preserving 404 vs Laravel's default 403 | `Gate::forUser($user)->allows('view', $analysis)` + local `abort_unless(..., 404)` per action | Keeps the existing E15 decision (don't reveal a stranger's resource exists) without a global exception-handler override that would affect every future policy | Plan |
| Frontend reasoning-fallback gap | Leave `show.tsx` as-is; lock via backend test only | No JS/TS test runner exists in this repo to verify a frontend fix automatically; fixing it would ship an unverified code change in a testing-only phase | Plan |
| Risk #1 defense-in-depth | Add a bypass-state test (forced empty `reasoning` via `forceCreate`) | Documents the "single point of truth, no defense in depth" gap research flagged, so a future regression elsewhere in the pipeline doesn't go silently uncaught | Plan |
| Risk #2 assertion depth | Extend cross-user tests to shape + DB-state-untouched | Today's tests assert only the status code, never that a rejected write left no side effect | Plan |

## Scope

**In scope:**
- `AnalysisPolicy` resurrection + wiring into `show`/`status`/`clip`/`retry`
- Direct policy unit test (no DB)
- Extended ownership regression tests (shape, DB-state-untouched)
- Controller/props-layer guardrail tests (legitimate paths + bypass-state)
- `test-plan.md` §6.4/§6.6 sync

**Out of scope:**
- Fixing the frontend reasoning-fallback UI gap
- Any JS/TS test tooling or e2e coverage (that's `test-plan.md` §3 Phase 2)
- Ownership scaffolding for roadmap S-02/S-03/S-04 (all still `proposed`, not planned)
- A global `403`→`404` exception-handler override

## Architecture / Approach

Two independent risk tracks, each ending in its own tests, then a documentation-only sync phase. Ownership goes first (it's a refactor of already-tested behavior, lower surprise risk); the guardrail phase is purely additive — no production code changes, only new tests, one of which deliberately documents an unfixed gap rather than asserting a guarantee that doesn't exist yet.

## Phases at a Glance

| Phase | What it delivers | Key risk |
|---|---|---|
| 1. Ownership centralization | `AnalysisPolicy` wired into all 4 actions, preserving 404; extended regression tests | Wiring must not silently flip 404→403 for a non-owner |
| 2. Guardrail regression lock | Props-layer tests for both outcomes + a bypass-state test documenting today's gap | The bypass-state test must read as "documents current behavior," not "guarantees safety" — wording matters to avoid a false sense of protection |
| 3. Cookbook + test-plan sync | `test-plan.md` §6.4/§6.6 updated, `change.md` closed out | None — documentation only |

**Prerequisites:** None — builds directly on `upload-clip-get-verdict`, already merged to `lesson-scope-closeout`.
**Estimated effort:** Small — 3 phases, no new dependencies, ~1 session.

## Open Risks & Assumptions

- The frontend reasoning-fallback gap (`resources/js/pages/analyses/show.tsx:150-152`) remains unfixed in production code after this phase — accepted risk until JS/TS test tooling exists.
- The bypass-state test in Phase 2 documents current pass-through behavior rather than a guarantee; if a later phase decides to actually defend against it (e.g. a model-level guard), that test's assertion will need to flip alongside the fix.

## Success Criteria (Summary)

- A cross-user request to any of the 4 `Analysis` actions still 404s, now proven via `AnalysisPolicy` as the single source of truth, with response-shape and DB-state assertions beyond just the status code.
- A `succeeded`/`cannot_assess` analysis's serialized `reasoning` is proven non-empty at the controller/props layer, not just at the `GeminiClient` DTO boundary.
- `test-plan.md` no longer carries an open question for this phase.
