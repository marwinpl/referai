# Confidence-Backed Verdicts & Meaningful Error Messages — Plan Brief

> Full plan: `context/changes/clarify-ai-verdicts/plan.md`

## What & Why

A player uploads a clip, gets "nie można ocenić," and has no way to tell
whether that's a real error, a bad-quality clip, or Gemini simply being
unsure. This plan makes Gemini always commit to a `foul`/`no_foul` verdict
with a confidence percentage when a situation is actually in scope and
visible — reserving refusal for clips that are genuinely unassessable — and
gives every refusal reason and every technical error its own specific,
Polish message instead of a raw code or one generic sentence.

## Starting Point

The data model already distinguishes everything needed —
`cannot_assess_reason` (too_long/unclear/out_of_scope/no_contact_visible),
`error_code` (interrupted/rate_limited/daily_cap_exceeded/gemini_unavailable/
gemini_invalid_response), and a `confidence` column — but none of it reaches
the player: `confidence` is dropped before serialization, both frontend
pages render the raw `cannot_assess_reason` code verbatim, and the prompt
(`resources/prompts/foul_v1.md`) explicitly tells Gemini to refuse rather
than guess when unsure. That same prompt's rules section is still an empty
placeholder — Gemini has been judging clips with no actual rule text.

## Desired End State

Every `cannot_assess` result shows one of three specific sentences (too
long/unreadable, out of scope, no contact visible) instead of a raw code.
Every `foul`/`no_foul` verdict shows a confidence % with a "Niska pewność"
badge below 50%. Every technical failure (`gemini_unavailable`,
`gemini_invalid_response`) reads distinctly from a refusal and from each
other. Gemini only refuses when a clip is truly unassessable, never merely
because it's unsure between foul and no_foul.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) |
| --- | --- | --- |
| Rules placeholder | Fetch the official PZPN/IFAB 2026/27 PDF (link supplied), extract and paraphrase the Art. 12 §1/§2 excerpt into `foul_v2.md` | Likely root cause of frequent cannot_assess results; the user supplied the source rather than deferring it |
| Uncertainty handling | Always best-guess foul/no_foul + confidence; `cannot_assess` only for too_long/out_of_scope/no_contact_visible | Directly what was asked — no more refusal from mere interpretive uncertainty |
| Confidence requirement | Required whenever status is foul/no_foul (throws GeminiInvalidResponseException if missing) | Never show a verdict with no reliability signal |
| gemini_invalid_response retry | Stays non-retryable via the existing button; gets a distinct message instead | A deterministic parsing/model failure won't be fixed by clicking retry on the same analysis row |
| Confidence display | Both show.tsx and the history list; "Niska pewność" badge below 50% | Visible without opening each entry individually |
| Error message detail | Short, specific Polish sentence per error_code; no raw technical details exposed | Answers "is this an error or the clip?" without jargon |
| Priority if time runs short | Must-have: translated messages + confidence + prompt change; nice-to-have: low-confidence badge, expandable technical details | Core problem (ambiguity + forced refusal) ships first |
| Verification approach | Automated tests on mocked Gemini + one manual real-API check with a genuinely weak clip | Mocks can't prove the prompt wording actually changed real Gemini behavior |

(All decisions made in this planning session — no upstream frame/research doc.)

## Scope

**In scope:** prompt rewrite (`foul_v2.md`) with real rules + "always guess"
instruction; `GeminiClient` confidence-required validation and narrowed
`cannot_assess_reason` enum; `Analysis`/`AnalyzeClip` constant cleanup;
`AnalysisController` serializing `confidence`; `show.tsx`/`index.tsx`
friendly messages + confidence display + low-confidence badge; one real-API
manual verification pass.

**Out of scope:** card/severity classification, DOGSO/VAR/restart rules,
full PZPN rulebook, backfilling historical `unclear` rows, making
`gemini_invalid_response` retryable, confidence-based auto-blocking/retry,
expandable technical-error details.

## Architecture / Approach

Four phases, innermost-first: prompt/schema contract + a small job/model
naming cleanup bundled together → HTTP serialization → the two frontend
pages that render it → one manual real-API pass. Each phase is
independently revertible; the prompt change gets a new `foul_v2.md` file
(not an overwrite) so `prompt_version` keeps old analyses traceable, per the
file's own existing convention.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Prompt, Gemini Contract & Model Cleanup | `foul_v2.md` with real rules + always-guess instruction; confidence required; named constants for the two Gemini error codes | Gemini may not reliably emit confidence despite the instruction |
| 2. API Surface | `confidence` reaches the frontend | None — widens existing serialization |
| 3. Frontend | Specific messages + confidence % + low-confidence badge on both pages | `decimal:3` serializes as a string — must `Number()`-convert, not assume a float |
| 4. Real-World Verification | Confirms the prompt change works against real Gemini, not just mocks | Prompt wording may need a follow-up tweak if confidence is often missing |

**Prerequisites:** none — all touched columns already exist, no migration.
**Estimated effort:** ~1 session across 4 phases (3 code phases are small,
focused diffs; Phase 4 is a short manual pass).

## Open Risks & Assumptions

- The official PZPN/IFAB rules document restricts copying/translating it
  without IFAB's consent — `foul_v2.md`'s excerpt is paraphrased in original
  wording rather than quoted verbatim to reduce this risk; this is a product
  judgment call made during planning, not a legal opinion.
- Forcing a committed verdict means genuinely 50/50 clips now get a
  confident-looking `foul`/`no_foul` instead of a refusal — the confidence
  badge is the only signal that it was a close call.
- Gemini might not reliably emit `confidence` on every response despite the
  instruction; Phase 5's manual check is specifically there to catch this
  before it ships.

## Success Criteria (Summary)

- A player can always tell, from the message alone, whether a given outcome
  was "I can't tell" (and why), a real technical error, or an uncertain-but-
  committed verdict with its confidence shown.
- Gemini no longer refuses a clip solely because it's unsure between foul
  and no_foul — confirmed against the real API, not just mocked tests.
