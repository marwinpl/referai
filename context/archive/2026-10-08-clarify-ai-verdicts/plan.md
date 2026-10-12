# Confidence-Backed Verdicts & Meaningful Error Messages Implementation Plan

## Overview

Today, when Gemini is not fully certain whether a clip shows a contact foul,
the prompt explicitly tells it to refuse (`cannot_assess`) rather than guess.
Separately, the three screens that show outcomes to the player
(`show.tsx`, `index.tsx`) collapse every refusal reason and every error code
into either a raw internal string or one generic sentence — so a player has
no way to tell "the clip was too long" from "Gemini is unsure" from "the AI
service actually failed." This plan removes the forced refusal for mere
interpretive uncertainty (Gemini must always commit to `foul`/`no_foul` with
a `confidence` percentage when a contact situation is in scope and visible),
and gives every remaining refusal reason and every technical error its own
clear, Polish message — backed by a real excerpt of the PZPN/IFAB contact-foul
rules instead of the current empty placeholder.

## Current State Analysis

The backend already captures almost everything this plan needs — it's just
never reaches the player:

- `Analysis` (`app/Models/Analysis.php:13-27`) already has distinct
  `cannot_assess_reason` values (`too_long`/`unclear`/`out_of_scope`/
  `no_contact_visible`) and `error_code` values
  (`interrupted`/`rate_limited`/`daily_cap_exceeded`/`gemini_unavailable`/
  `gemini_invalid_response`), plus a `confidence` column
  (`decimal(4,3)`, nullable — `database/migrations/2026_09_23_120000_create_analyses_table.php:23`).
- `GeminiClient::buildResult()` (`app/Services/Gemini/GeminiClient.php:306-345`)
  already parses `confidence` from Gemini's JSON into `GeminiVerdictResult`.
- `AnalyzeClip::applyResult()` (`app/Jobs/AnalyzeClip.php:76-88`) already
  persists `confidence` onto the `Analysis` row.
- **But** `AnalysisController::serialize()`/`serializeListItem()`
  (`app/Http/Controllers/AnalysisController.php:230-261`) never include
  `confidence` in the props sent to either page — it's computed, stored, and
  silently dropped before the frontend ever sees it.
- **And** both `show.tsx` (`resources/js/pages/analyses/show.tsx:165-175`)
  and `index.tsx` (`resources/js/pages/analyses/index.tsx:79-86`) render the
  raw `cannot_assess_reason` string (e.g. literally `"unclear"`) as the
  player-facing message, and collapse every `failed` outcome except
  `interrupted`/`rate_limited`/`daily_cap_exceeded` into one generic
  "Wystąpił błąd analizy." — so `gemini_unavailable` (a real connectivity
  failure) and `gemini_invalid_response` (a real parsing/model bug) are
  indistinguishable from each other and from a "can't tell" refusal.
- The prompt (`resources/prompts/foul_v1.md`) instructs the opposite of what
  this plan wants: *"Oceniaj konserwatywnie: gdy nie masz wystarczającej
  pewności, wybierz `cannot_assess` zamiast zgadywać między `foul` a
  `no_foul`."*
- The same prompt's "Przepisy o faulach kontaktowych" section is still the
  original placeholder — `(miejsce na treść przepisów — do uzupełnienia)` —
  Gemini has been judging every clip with no actual rule text at all.

### Key Discoveries:

- `GeminiVerdictResult::CANNOT_ASSESS_REASONS` (`app/Services/Gemini/GeminiVerdictResult.php:29-34`)
  is the single list both the Gemini response schema's enum and `GeminiClient`'s
  own self-report validation draw from — narrowing it in one place narrows both.
- `GeminiClient::cannotAssessResult()` (`GeminiClient.php:295-304`) already
  uses `CANNOT_ASSESS_UNCLEAR` as the fallback for system-detected
  `blockReason`/`finishReason=SAFETY` cases and for any malformed
  `cannot_assess_reason` string from the model — that fallback role doesn't
  change; only the model's own schema-level choice set shrinks.
- `Analysis::isRetryable()` (`Analysis.php:70-77`) does **not** include
  `gemini_unavailable`/`gemini_invalid_response` — confirmed to stay that way
  (decision below); only their *message* changes.
- Two existing fixtures in `AnalyzeClipJobTest.php` (the hourly-cap and
  daily-cap tests, lines ~130 and ~169) fake a `no_foul` Gemini response
  **without** a `confidence` field — Phase 1's new "confidence required for
  foul/no_foul" guardrail turns these into `GeminiInvalidResponseException`,
  breaking two tests whose actual point is the rate limiter, not Gemini
  parsing. Both fixtures need a `confidence` value added.
- `resources/prompts/foul_v1.md`'s own docblock already states the house
  convention: a prompt change that could change verdicts gets a new
  `foul_v2.md` file rather than an overwrite, so `prompt_version` keeps old
  analyses traceable to the behavior that actually produced them. This plan
  follows that convention.
- The official PZPN translation of the Laws of the Game 2026/27 carries a
  notice restricting copying/translating it, in whole or in part, without
  IFAB's consent (page 3 of the PDF at the URL supplied during planning).
  The excerpt below is written in paraphrased, original wording that
  preserves the substance of Art. 12 §1/§2 rather than quoting it verbatim —
  see Open Risks & Assumptions.
- Plan-review grep confirmed `CANNOT_ASSESS_REASONS` has exactly two callers
  in the whole codebase (`GeminiClient.php:332,430`) — both already redirect
  to the narrowed list below, so narrowing the constant in place (rather than
  introducing a second constant name) leaves nothing dead.

## Desired End State

A player who uploads a clip and gets `cannot_assess` sees one of three
specific, human sentences explaining why (too long/unreadable, not a situation
these rules cover, or no contact visible in frame) — never a raw code. A
player who gets a `foul`/`no_foul` verdict always sees a confidence
percentage next to it, with a "Niska pewność" badge below 50%. A player who
hits a genuine technical failure (`gemini_unavailable`/`gemini_invalid_response`)
sees a message that says so, distinct from both of the above. Gemini itself
only ever refuses to assess when the clip is genuinely unassessable — never
because it's merely unsure between `foul` and `no_foul`.

**Verification:** `composer test` passes with the new/updated test cases
listed per phase below, plus the Phase 4 manual check against the real
Gemini API.

## What We're NOT Doing

- Not changing anything about disciplinary severity (yellow/red cards),
  DOGSO, VAR, or restart procedures — the app's verdict stays the existing
  binary `foul`/`no_foul`, not a card recommendation.
- Not translating or including the full PZPN rulebook — only the Art. 12 §1/§2
  excerpt (direct free kick offenses, handball, dangerous play/impeding,
  shielding) needed to call "foul kontaktowy" vs. "nie faul" on a short clip,
  per the existing placeholder's own instruction to keep this narrow.
- Not backfilling historical `Analysis` rows that already have
  `cannot_assess_reason = 'unclear'` — they keep that value; the frontend's
  message lookup just needs a sane fallback sentence for it (and for any
  other unrecognized value), which it already needs for forward
  compatibility anyway.
- Not making `gemini_invalid_response` retryable via the existing "Spróbuj
  ponownie" button — re-uploading the same clip remains the way to retry it
  (decision below).
- Not adding a confidence threshold that blocks, retries, or re-prompts a
  low-confidence verdict — low confidence is always surfaced, never acted on
  automatically.
- Not building the "rozwijane szczegóły techniczne" (expandable technical
  details) affordance for error messages — deferred as nice-to-have past this
  plan's must-have scope.
- Not adding min/max schema validation beyond what's described in Phase 1 —
  no new Gemini API features, no changes to the Files API / inline-upload
  branching logic.

## Implementation Approach

Four independently revertible phases, innermost-first: the prompt/schema
contract Gemini itself sees, together with the small job/model naming
cleanup that touches the same test file (Phase 1 — bundled per plan review:
the error-code constant rename is pure hygiene with no independent reason to
be its own phase), then the HTTP layer that exposes the result (Phase 2),
then the two frontend pages that render it (Phase 3), closing with a
real-API manual check (Phase 4) because a prompt wording change can't be
fully trusted from mocked tests alone — only watching the actual Gemini
model's response to real low-quality/ambiguous footage confirms the new
instruction took.

## Phase 1: Prompt, Gemini Contract & Model Cleanup

### Overview

Replace the "refuse when unsure" instruction with "always commit + report
confidence," fill in the real (paraphrased) contact-foul rules, narrow the
reasons Gemini may self-report for `cannot_assess`, make `confidence` a
required field whenever Gemini commits to a verdict, and give the two
Gemini-layer error codes the same named-constant treatment the three
existing ones already have.

### Changes Required:

#### 1. New prompt file

**File**: `resources/prompts/foul_v2.md` (new; `foul_v1.md` stays untouched,
per its own docblock's "create a new file" convention)

**Intent**: Carry the same role/format sections as `foul_v1.md`, but (a) fill
the "Przepisy o faulach kontaktowych" placeholder with a real, narrow excerpt
of Art. 12 §1/§2, and (b) replace the "oceniaj konserwatywnie" instruction
with one that mandates a committed verdict + confidence whenever the
situation is in scope and the contact is visible.

**Contract**: Same three top-level sections as `foul_v1.md` (`## Rola`,
`## Instrukcje`, `## Przepisy o faulach kontaktowych`, `## Klip`). The two
sections that change:

```markdown
## Instrukcje

- Odpowiedz wyłącznie w formacie wymuszonym przez schemat odpowiedzi
  (`responseSchema`) dołączony do tego zapytania — nie dodawaj tekstu poza
  tym formatem.
- Zawsze wypełnij pole `reasoning` zwięzłym uzasadnieniem odwołującym się do
  przepisów poniżej. Nigdy nie zwracaj samego werdyktu bez uzasadnienia.
- Jeśli to możliwe, wskaż konkretny przepis/paragraf w polu `law_reference`.
- Jeśli widzisz sporny kontakt i sytuacja jest objęta przepisami poniżej,
  ZAWSZE wskaż `status` `foul` albo `no_foul` — nawet gdy nie masz pełnej
  pewności. Nie ma statusu "nie wiem" dla samej niepewności interpretacyjnej.
- Do wyrażenia niepewności służy pole `confidence` (liczba 0–1): podaj swoje
  najlepsze oszacowanie, jak bardzo jesteś przekonany o wybranym statusie
  (np. 0.35 dla niskiej pewności, 0.9 dla wysokiej). Pole `confidence` jest
  WYMAGANE, gdy `status` to `foul` lub `no_foul`.
- Ustaw `status` na `cannot_assess` (z odpowiednim `cannot_assess_reason`)
  WYŁĄCZNIE, gdy ocena jest fizycznie niemożliwa, nie tylko niepewna: klip
  jest za długi/nieczytelny (`too_long`), klip nie pokazuje sytuacji objętej
  tymi przepisami (`out_of_scope`), albo sporny kontakt nie jest widoczny w
  kadrze (`no_contact_visible`). To są jedyne trzy dopuszczalne wartości
  `cannot_assess_reason`.

## Przepisy o faulach kontaktowych

(Paraphrased from Art. 12 §1/§2, Przepisy Gry 2026/27 — PZPN/IFAB. Written in
original wording, not quoted verbatim, per Open Risks & Assumptions.)

### Faul kontaktowy — rzut wolny bezpośredni (Art. 12 §1)

Rzut wolny bezpośredni (= faul kontaktowy) następuje, gdy zawodnik w sposób
nieostrożny, nierozważny lub z użyciem nadmiernej siły: atakuje ciałem,
skacze na przeciwnika, kopie lub próbuje kopnąć, popycha, uderza lub próbuje
uderzyć (także głową), atakuje nogami, albo podstawia lub próbuje podstawić
nogę/inną część ciała. Trzy poziomy nasilenia — wszystkie są wciąż faulem:

- **nieostrożność** — atak niedokładny, nieuważny, bez należytej ostrożności;
- **nierozważność** — atak bez względu na bezpieczeństwo przeciwnika;
- **nadmierna siła/brutalność** — atak zagrażający bezpieczeństwu przeciwnika.

Rzutem wolnym bezpośrednim karane jest też: zatrzymywanie przeciwnika oraz
przeszkadzanie mu w poruszaniu się, gdy dochodzi do kontaktu między
zawodnikami.

### Nieprzepisowy kontakt ręki z piłką (handball)

Górna granica "ręki" sięga wysokości pachy. Nie każdy kontakt ręki/ramienia z
piłką jest faulem — jest nim tylko, gdy zawodnik: rozmyślnie kieruje
rękę/ramię w stronę piłki, dotyka piłkę ręką/ramieniem, które w danym
momencie nienaturalnie powiększały jego ciało (ułożenie ręki niewynikające z
naturalnego ruchu w tej sytuacji), albo zdobywa bramkę bezpośrednio
ręką/ramieniem (nawet nierozmyślnie). Bramkarz poza własnym polem karnym
podlega tym samym zasadom co inni zawodnicy.

### To NIE jest faul kontaktowy (rzut wolny pośredni, Art. 12 §2)

Gra niebezpieczna (próba zagrania piłki grożąca kontuzją komukolwiek,
włącznie z samym zawodnikiem) i przeszkadzanie przeciwnikowi w poruszaniu
się, gdy NIE dochodzi do kontaktu między zawodnikami — to przewinienia, ale
inne niż faul kontaktowy; nie karze się ich rzutem wolnym bezpośrednim.

### Co jest dozwolone — osłanianie i walka o piłkę

Zajęcie pozycji między przeciwnikiem a piłką (osłanianie) jest dozwolone,
jeśli piłka jest w zasięgu gry osłaniającego i przeciwnik nie jest
powstrzymywany rękami/ciałem. Gdy piłka jest w zasięgu gry, kontakt ciałem w
walce o nią (np. atak barkiem) jest dozwolony i NIE jest faulem. Samo
znalezienie się na drodze przeciwnika, bez celowego zablokowania, też nie
jest faulem.

### Dla kontekstu nasilenia (nie wpływa na foul/no_foul, tylko na law_reference)

Atak nogami lub w walce o piłkę z nadmierną siłą, zagrażający bezpieczeństwu
przeciwnika, to zawsze faul kontaktowy niezależnie od tego, czy zawodnik
zagrał piłkę. Gwałtowne/agresywne użycie siły wobec przeciwnika poza walką o
piłkę jest faulem niezależnie od tego, czy nastąpił kontakt.
```

#### 2. Gemini client — version, schema, validation

**File**: `app/Services/Gemini/GeminiClient.php`

**Intent**: Point at the new prompt file and version string; shrink the
schema's `cannot_assess_reason` enum to the three model-choosable reasons;
require `confidence` whenever Gemini commits to `foul`/`no_foul`.

**Contract**:
- `PROMPT_VERSION`: `'foul_v1'` → `'foul_v2'`.
- `prompt()`: `resource_path('prompts/foul_v1.md')` → `resource_path('prompts/foul_v2.md')`.
- `responseSchema()`'s `cannot_assess_reason` property: enum source becomes
  the narrowed `CANNOT_ASSESS_REASONS` (see item 3 below).
- `confidence` property gains `minimum: '0'`, `maximum: '1'` (same string-typed
  numeric bounds style the existing schema otherwise doesn't use yet, but
  Gemini's OpenAPI-subset schema accepts them on a `NUMBER` type).
- `buildResult()`: after the existing reasoning-required check, add a mirrored
  guardrail — if `$status` is `STATUS_FOUL` or `STATUS_NO_FOUL` and
  `$decoded['confidence']` is not numeric, throw `GeminiInvalidResponseException`
  (same "never show an unreliable verdict" principle as the reasoning check
  two lines above it).

#### 3. Narrow the model-choosable `cannot_assess_reason` list

**File**: `app/Services/Gemini/GeminiVerdictResult.php`

**Intent**: Separate "reasons the model may self-report" from "the internal
fallback/system-detected value" — `unclear` stops being something the model
is instructed or allowed to pick, but stays the fallback `GeminiClient`
itself assigns for `blockReason`/`finishReason=SAFETY` responses and for any
malformed `cannot_assess_reason` string.

**Contract**: `CANNOT_ASSESS_REASONS`'s own array literal shrinks from 4
items to the 3 model-choosable values (`TOO_LONG`, `OUT_OF_SCOPE`,
`NO_CONTACT_VISIBLE` — drop `CANNOT_ASSESS_UNCLEAR` from the array). No new
constant name: `GeminiClient::responseSchema()`'s enum and
`GeminiClient::buildResult()`'s self-report validation
(`GeminiClient.php:332,430`) are its only two callers in the codebase
(confirmed by grep during plan review), so narrowing the existing constant
in place covers both without leaving anything dead. `CANNOT_ASSESS_UNCLEAR`
stays defined on its own as the fallback value `GeminiClient` already
assigns — update its doc comment to say explicitly that it's no longer
part of the model-choosable set.

#### 4. New error-code constants

**File**: `app/Models/Analysis.php`

**Intent**: Match the existing `ERROR_INTERRUPTED`/`ERROR_RATE_LIMITED`/
`ERROR_DAILY_CAP_EXCEEDED` pattern for the two codes `AnalyzeClip` currently
hardcodes as raw strings.

**Contract**: Add `const ERROR_GEMINI_UNAVAILABLE = 'gemini_unavailable';`
and `const ERROR_GEMINI_INVALID_RESPONSE = 'gemini_invalid_response';`
(values unchanged — purely naming the strings that already exist in the
database and in `isRetryable()`'s exclusion).

#### 5. Use the new constants

**File**: `app/Jobs/AnalyzeClip.php`

**Intent**: Replace the two `'gemini_unavailable'`/`'gemini_invalid_response'`
literals in the `catch` blocks of `handle()` with the new `Analysis` constants.

**Contract**: No behavior change — same string values, just named.

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including:
  - New test: a `foul`/`no_foul` response missing `confidence` throws
    `GeminiInvalidResponseException` (mirrors
    `test_response_missing_reasoning_throws_invalid_response_exception`).
  - New test: a low-confidence (e.g. `0.3`) `foul`/`no_foul` response still
    parses into a normal verdict, not `cannot_assess`.
  - New/updated test: an unrecognized `cannot_assess_reason` string (or the
    `SAFETY`/`blockReason` paths) still falls back to the internal
    `CANNOT_ASSESS_UNCLEAR` value — unchanged behavior, now explicitly
    pinned now that the model can't choose it directly.
  - Existing `test_well_formed_response_parses_into_a_verdict` and
    `test_safety_finish_reason_maps_to_cannot_assess`/
    `test_prompt_block_reason_maps_to_cannot_assess` still pass unmodified.
  - `tests/Feature/Analyses/AnalyzeClipJobTest.php`: the hourly-cap and
    daily-cap test fixtures (`test_per_user_hourly_cap_blocks_the_call_without_hitting_gemini`,
    `test_global_daily_cap_blocks_the_call_without_hitting_gemini`) get a
    `'confidence' => 0.7` (or similar) added to their faked `no_foul` JSON
    payloads, so the new confidence guardrail doesn't turn their (unrelated)
    rate-limiter assertions into a `GeminiInvalidResponseException` failure.
  - `test_job_records_failed_with_gemini_unavailable_error_code_on_repeated_503`
    asserts against `Analysis::ERROR_GEMINI_UNAVAILABLE` instead of the raw
    string.
  - `tests/Feature/Analyses/RetryAnalysisTest.php::test_retry_is_forbidden_for_a_non_retryable_failure`
    asserts against `Analysis::ERROR_GEMINI_INVALID_RESPONSE` instead of the
    raw string.
- `vendor/bin/pint` reports no changes needed on touched files.

#### Manual Verification:

- Read the new `foul_v2.md` end-to-end: the rules excerpt is self-contained,
  narrow (no disciplinary sanctions/cards/VAR/restart procedures), and the
  instructions no longer mention choosing `cannot_assess` for interpretive
  uncertainty.

---

## Phase 2: API Surface

### Overview

Stop dropping `confidence` before it reaches the frontend.

### Changes Required:

#### 1. Expose `confidence`

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: `confidence` is already computed and persisted (Phase 1/existing
code) — add it to both serialization shapes so Phase 3's frontend work has
something to render.

**Contract**: `serialize()` and `serializeListItem()` (`AnalysisController.php:230-261`)
both gain `'confidence' => $analysis->confidence`. Note for Phase 3: the
model casts `confidence` as `decimal:3` (`Analysis.php:37`), which Eloquent
serializes as a **string** (e.g. `"0.910"`), not a float — the frontend
must `Number()`-convert before formatting as a percentage.

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including:
  - `tests/Feature/Analyses/AnalysisShowTest.php`: extend
    `test_show_and_status_expose_non_empty_reasoning_for_a_succeeded_verdict`
    to also assert `analysis.confidence` is present (non-null) in both the
    Inertia props and the JSON status response.
  - `tests/Feature/Analyses/BrowseVerdictHistoryTest.php`: extend the
    existing ordering/visibility test (or add a small new one) to assert a
    succeeded analysis's list item includes `confidence`.
- `vendor/bin/pint` reports no changes needed on touched files.

#### Manual Verification:

- None beyond the automated checks — this phase only widens an existing
  serialization shape.

---

## Phase 3: Frontend

### Overview

One shared helper translates every `cannot_assess_reason`/`error_code` into a
specific Polish sentence (replacing the raw-code and single-generic-sentence
rendering in both pages), and both pages gain a confidence percentage with a
low-confidence badge.

### Changes Required:

#### 1. Shared message/formatting helper

**File**: `resources/js/lib/analysis-copy.ts` (new)

**Intent**: Single source of truth for outcome copy so `show.tsx` and
`index.tsx` stop each maintaining their own partial, diverging switch
statements.

**Contract**: Exports —
- `cannotAssessMessage(reason: string | null): string` — one sentence per
  `too_long`/`out_of_scope`/`no_contact_visible`, a distinct sentence for the
  internal `unclear` fallback (covers both historical rows and the
  `blockReason`/`SAFETY` system path — phrase it as "treść została
  automatycznie zablokowana lub nie dało się jej ocenić", not as a rules
  judgment), and a generic fallback for any other/unknown value. The
  `unclear` sentence is deliberately generic because it covers two distinct
  situations (a real safety block vs. a legacy pre-this-plan "model wasn't
  sure" row) that aren't distinguishable from `cannot_assess_reason` alone —
  leave a one-line code comment noting this rather than trying to split it.
- `failureMessage(errorCode: string | null): string` — today's `show.tsx`
  switch (`interrupted`/`rate_limited`+`daily_cap_exceeded`/default), plus two
  new distinct cases for `gemini_unavailable` ("Nie udało się połączyć z
  usługą AI — spróbuj wgrać klip ponownie za chwilę.") and
  `gemini_invalid_response` ("Model AI zwrócił nieprawidłową odpowiedź i nie
  mógł wydać werdyktu. Zgłoszono do zespołu — spróbuj wgrać klip jeszcze
  raz.").
- `LOW_CONFIDENCE_THRESHOLD = 0.5` and `formatConfidencePercent(confidence:
  string | null): string | null` (returns e.g. `"35%"`, `null` when the input
  is `null`) plus `isLowConfidence(confidence: string | null): boolean`.

#### 2. Types

**File**: `resources/js/pages/analyses/show.tsx` (`AnalysisData` type),
`resources/js/pages/analyses/index.tsx` (`AnalysisListItem` type) —
corrected during impl-review (F1): `resources/js/types/analysis.ts` only
ever held `AnalysisStatus`/`Verdict`, never a shared `AnalysisData`/
`AnalysisListItem` type to edit.

**Intent**: Carry `confidence` through each page's own local type.

**Contract**: Add `confidence: string | null` to both pages' own
pre-existing local type (matching Phase 2's string-typed decimal cast).

#### 3. Result page

**File**: `resources/js/pages/analyses/show.tsx`

**Intent**: Remove the duplicated local `failureMessage()` in favor of the
shared helper; show the real explanation for `cannot_assess` instead of the
raw code; add the confidence percentage and low-confidence badge to the
`succeeded` block.

**Contract**:
- `AnalysisData` type gains `confidence: string | null`.
- The local `failureMessage()` function is deleted; its call site uses the
  import from `@/lib/analysis-copy`.
- The `cannot_assess` block (`show.tsx:165-175`) renders
  `cannotAssessMessage(analysis.cannot_assess_reason)` as the main sentence,
  and additionally renders `analysis.reasoning` below it when non-empty —
  today that field is computed (including the synthesized "Gemini zablokował
  odpowiedź..." text from the `SAFETY`/`blockReason` path) but never shown.
- The `succeeded` block (`show.tsx:144-163`) renders
  `formatConfidencePercent(analysis.confidence)` next to the verdict label,
  and a `Badge` (`variant="outline"`, text "Niska pewność") when
  `isLowConfidence(analysis.confidence)` is true.

#### 4. History list

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Same copy/confidence treatment as `show.tsx`, applied to the list
card.

**Contract**:
- `AnalysisListItem` type gains `confidence: string | null`.
- `outcomeCopy()` (`index.tsx:71-87`) uses `cannotAssessMessage()` for the
  `cannot_assess` case and `failureMessage()` for the `failed` case, both
  imported from `@/lib/analysis-copy`, instead of the raw fallback and the
  single static string.
- The `succeeded` card content (`index.tsx:291-313`) gains the same
  confidence percentage + low-confidence `Badge` as `show.tsx`.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (Dusk's `UploadVerdictFlowTest` doesn't assert on
  any of the touched strings — confirmed during planning — so no change
  needed there, but it must still pass).
- `npm run check` passes on the touched files.
- `npm run types:check` (`tsc --noEmit`) compiles with no new errors.

#### Manual Verification:

- Open a `cannot_assess` analysis for each of the three reasons and confirm
  each shows its own specific sentence, not a raw code.
- Open a `succeeded` analysis and confirm the confidence percentage renders
  correctly (spot-check the `decimal:3`-as-string conversion doesn't produce
  `NaN%`), and that the "Niska pewność" badge appears only below 50%.
- Open a `failed` analysis with each error code and confirm
  `gemini_unavailable` and `gemini_invalid_response` now read distinctly
  from each other and from the rate-limit/interrupted messages.

---

## Phase 4: Real-World Verification (Manual)

### Overview

Confirm the prompt wording change actually changes real Gemini behavior —
mocked tests can prove the code path works, not that Gemini's own judgment
shifted.

### Changes Required:

None — this phase runs the already-shipped Phases 1–3 against the real
Gemini API in the running dev app.

### Success Criteria:

#### Automated Verification:

- None — this phase is manual by nature (see Testing approach decision).

#### Manual Verification:

- Upload a genuinely ambiguous or low-quality clip (blurry contact, borderline
  challenge) and confirm the result is a `foul`/`no_foul` verdict with a
  confidence percentage — not `cannot_assess` — unless the clip is also
  too long/out of frame/no visible contact.
- Upload a clip that shows no relevant contact at all (e.g. open play, no
  challenge) and confirm it still correctly lands on `out_of_scope` or
  `no_contact_visible`, not a forced guess.
- Temporarily break `services.gemini.key` (or point `GEMINI_BASE_URL` at
  nothing) to force a `gemini_unavailable` failure, confirm the player-facing
  message matches Phase 3's wording, then restore the key.

---

## Testing Strategy

### Unit Tests:

- `GeminiClient::buildResult()`'s new confidence-required guardrail, and the
  narrowed `cannot_assess_reason` self-report validation (Phase 1).

### Integration Tests:

- `AnalyzeClip` end-to-end against faked Gemini responses, including the two
  rate-limiter fixtures that need a `confidence` value added (Phase 1).
- `AnalysisController` serialization exposing `confidence` through both the
  Inertia props and the JSON status endpoint (Phase 2).

### Manual Testing Steps:

1. Phase 3's three manual checks (cannot_assess wording, confidence render,
   distinct error messages).
2. Phase 4's real-Gemini checks (ambiguous clip, out-of-scope clip, forced
   `gemini_unavailable`).

## Migration Notes

No schema migration needed — `confidence` and `cannot_assess_reason` columns
already exist (`database/migrations/2026_09_23_120000_create_analyses_table.php`).
Historical rows with `cannot_assess_reason = 'unclear'` keep that value
unchanged; the frontend's fallback message covers them going forward (see
What We're NOT Doing).

## References

- `app/Models/Analysis.php:13-27` — status/error constants, `isRetryable()`.
- `app/Jobs/AnalyzeClip.php:60-96` — orchestration, `recordFailure()`.
- `app/Services/Gemini/GeminiClient.php:54-76,256-345,403-436` — `analyze()`,
  `parseResponse()`/`buildResult()`, `responseSchema()`.
- `app/Services/Gemini/GeminiVerdictResult.php:12-34` — status/reason
  constants.
- `resources/prompts/foul_v1.md` — current (placeholder) prompt, superseded
  by `foul_v2.md` in this plan.
- `app/Http/Controllers/AnalysisController.php:230-261` — `serialize()`/
  `serializeListItem()`.
- `resources/js/pages/analyses/show.tsx:34-44,165-199` — `failureMessage()`,
  `cannot_assess`/`failed` render blocks.
- `resources/js/pages/analyses/index.tsx:33-41,71-87` — list item type,
  `outcomeCopy()`.
- `tests/Unit/Services/Gemini/GeminiClientTest.php`,
  `tests/Feature/Analyses/AnalyzeClipJobTest.php`,
  `tests/Feature/Analyses/RetryAnalysisTest.php`,
  `tests/Feature/Analyses/AnalysisShowTest.php`,
  `tests/Feature/Analyses/BrowseVerdictHistoryTest.php` — existing coverage
  touched/extended per phase above.

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Prompt, Gemini Contract & Model Cleanup

#### Automated

- [x] 1.1 Test: foul/no_foul response missing confidence throws GeminiInvalidResponseException — 7dafdd6
- [x] 1.2 Test: low-confidence foul/no_foul response still parses as a verdict, not cannot_assess — 7dafdd6
- [x] 1.3 Test: unrecognized/system-detected cannot_assess_reason still falls back to CANNOT_ASSESS_UNCLEAR — 7dafdd6
- [x] 1.4 Existing GeminiClientTest suite passes unmodified — 7dafdd6
- [x] 1.5 Hourly/daily cap test fixtures updated with a confidence value — 7dafdd6
- [x] 1.6 gemini_unavailable test asserts against Analysis::ERROR_GEMINI_UNAVAILABLE — 7dafdd6
- [x] 1.7 RetryAnalysisTest non-retryable test asserts against Analysis::ERROR_GEMINI_INVALID_RESPONSE — 7dafdd6
- [x] 1.8 vendor/bin/pint clean on touched files — 7dafdd6

#### Manual

- [x] 1.9 foul_v2.md reviewed end-to-end: narrow scope, no refusal-for-uncertainty instruction — 7dafdd6

### Phase 2: API Surface

#### Automated

- [x] 2.1 AnalysisShowTest asserts confidence present in Inertia props and JSON status response — 588f231
- [x] 2.2 BrowseVerdictHistoryTest asserts confidence present in a list item — 588f231
- [x] 2.3 vendor/bin/pint clean on touched files — 588f231

### Phase 3: Frontend

#### Automated

- [x] 3.1 composer test passes (Dusk included) — 9f30be0
- [x] 3.2 npm run check passes on touched files — 9f30be0
- [x] 3.3 npm run types:check compiles with no new errors — 9f30be0

#### Manual

- [x] 3.4 Each of the three cannot_assess reasons shows its own specific sentence — 9f30be0
- [x] 3.5 Confidence percentage renders correctly; low-confidence badge appears only below 50% — 9f30be0
- [x] 3.6 gemini_unavailable and gemini_invalid_response read distinctly from each other and from rate-limit/interrupted — 9f30be0

### Phase 4: Real-World Verification

#### Manual

- [ ] 4.1 Ambiguous/low-quality clip yields foul/no_foul + confidence, not cannot_assess
- [ ] 4.2 No-relevant-contact clip still correctly lands on out_of_scope/no_contact_visible
- [ ] 4.3 Forced gemini_unavailable shows the Phase 3 wording
