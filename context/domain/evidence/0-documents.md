# Sources: documents

- documents: 3 requirements, 11 narrative (sampled, see below), 1 reference, 4 engineering

## Domain documents

| path | kind | what it is about |
| --- | --- | --- |
| `context/foundation/prd.md` | requirements | Product requirements v2: vision/problem statement, persona, success criteria, user stories US-01/US-02, functional requirements FR-001–FR-008 with each requirement's considered counter-argument and resolution, non-functional requirements, the one business rule the product evaluates, access control, non-goals, one open question |
| `context/foundation/shape-notes.md` | requirements | Earlier shaping conversation that fed the PRD: the pain being solved, scope decisions and their resolutions (persona scope, access model, folder-assignment timing, folder-deletion behaviour), timeline budget |
| `context/foundation/roadmap.md` | requirements | Milestone "M-1: Quality-first verdict loop" derived from the PRD, decomposed into Foundation/Slice items (`F-NN`/`S-NN`) each with intent, done-when and status; a "vision recap" and a "north star" slice restating the PRD's core promise |
| `context/changes/bootstrap-verification/verification.md` | narrative | One-off scaffold-verification log, not product behaviour |
| `context/changes/clarify-ai-verdicts/{change.md,plan-brief.md,plan.md}` | narrative | In-progress change: AI verdict confidence scoring and distinguishing refusal reasons from technical errors |
| `context/changes/deployment/{deployment-plan.md,runbook.md}` | narrative | Deployment/operations planning, not product domain behaviour |
| `context/changes/manage-match-folders/{change.md,plan-brief.md,plan.md}` | narrative | In-progress change: rename/delete endpoints for match folders |
| `context/changes/refactor-opportunities/change.md` | narrative | Opened, not yet planned; a research-only intention record with no content yet |
| `context/archive/2026-09-23-upload-clip-get-verdict/{change.md,plan-brief.md,plan.md}` | narrative | Completed change: the original upload-clip → Gemini verdict pipeline (the product's north-star flow) |
| `context/archive/2026-09-28-testing-guardrail-ownership-lock/{change.md,plan-brief.md,plan.md,research.md}` | narrative | Completed change: locking down per-user ownership guardrails on analyses |
| `context/archive/2026-09-29-upload-verdict-flow-smoke-test/{change.md,plan-brief.md,plan.md,research.md}` | narrative | Completed change: an end-to-end smoke test for the upload→verdict flow |
| `context/archive/2026-10-05-browse-verdict-history/{change.md,plan-brief.md,plan.md}` | narrative | Completed change: the analyses history/browse feature |
| `context/archive/2026-10-06-group-clips-by-match/{change.md,plan-brief.md,plan.md}` | narrative | Completed change: introducing match folders and grouping clips by match |
| `resources/eval/README.md` | reference | Schema and purpose of the eval manifest (`clips.json`) consumed by `analyses:eval-verdicts` — labeled real clips, measuring latency/accuracy/repeatability against an expected label |
| `context/foundation/tech-stack.md` | engineering | Stack choice rationale (Laravel/Inertia/React, SQLite, Railway deployment), mapped back to specific FRs |
| `context/foundation/infrastructure.md` | engineering | Deployment platform research/decision record |
| `context/foundation/test-plan.md` | engineering | Phased test-rollout plan: which risks get covered, in what order |
| `CLAUDE.md` | engineering | Repo-level agent instructions: stack, commands, gotchas (e.g. session/queue/cache on the `database` driver, in-memory SQLite for tests); carries almost no business vocabulary of its own |

Excluded as non-business boilerplate (confirmed by inspection, not merely by name): root `README.md` (the stock Laravel starter boilerplate, unedited), `AGENTS.md` (generic "Laravel Boost" setup guidelines, no product content), `context/foundation/README.md`, `context/changes/README.md`, `context/archive/README.md` (meta-documentation about the `context/` folder convention itself, not the product).

## Narrative sample

11 narrative change-folders found; all 11 were opened and skimmed (titles + one-paragraph descriptions above) rather than read in full — each is small (1–4 short files). The docs-language agent decides, per its own reading budget, which of these 11 to read in full; none were pre-filtered out as irrelevant here.

## Product goals

> "Gracze amatorscy, którzy grają w meczach towarzyskich bez oficjalnego sędziego (...), nie mają bezstronnego sposobu rozstrzygania spornych akcji na boisku. Gdy dochodzi do kontaktu, który może być faulem, gra zatrzymuje się, a gracze kłócą się bez rozwiązania — marnując czas gry i nie dochodząc do jasnej konkluzji." — `context/foundation/prd.md:20`

> "Multimodalne modele AI zdolne analizować krótkie klipy wideo względem opisanych reguł otwierają możliwość taniego, niemal natychmiastowego \"VAR\" dla każdej grupy graczy, bez budowania własnej infrastruktury analizy obrazu." — `context/foundation/prd.md:22`

> Primary success criterion: "Zalogowany gracz może wgrać klip wideo spornej akcji i w ramach jednej sesji otrzymać werdykt (faul kontaktowy / nie faul) wraz z tekstowym uzasadnieniem odwołującym się do przepisów gry." — `context/foundation/prd.md:31`

> Secondary success criterion: "Werdykt pojawia się w czasie rzędu kilkunastu sekund, dając wrażenie \"VAR na żywo\" w trakcie gry." — `context/foundation/prd.md:34`

> Guardrail: "Werdykt zawsze towarzyszy uzasadnieniu — nigdy samo \"faul\"/\"nie faul\" bez wyjaśnienia." — `context/foundation/prd.md:37`

> Target user: "Amatorski gracz z lokalnej ligi / grupy znajomych (...) bez dostępu do oficjalnego sędziego." — `context/foundation/prd.md:26`

> Non-goal: "Nie oceniamy sytuacji spoza fauli kontaktowych — przewaga gry (advantage), wyraźna szansa na gola i ocena intencji zawodnika są poza zakresem MVP." — `context/foundation/prd.md:100`

> Non-goal: "Nie budujemy własnego modelu wizji komputerowej — ocena opiera się wyłącznie na gotowym multimodalnym modelu AI z zewnętrznego API (...)." — `context/foundation/prd.md:99`

`context/foundation/roadmap.md:21` restates the same promise as a "vision recap" and names it the product's "north star" at `context/foundation/roadmap.md:25-27` — corroborating, not a separate goal.

## Change goals

- `context/changes/clarify-ai-verdicts/plan-brief.md` (What & Why): the current in-progress change's goal is that a player should always be able to tell, from the outcome message alone, whether a refusal was "can't tell" (and why), a real technical error, or an uncertain-but-committed verdict with its confidence shown — a change-scoped UX goal, not a product goal.
- `context/changes/manage-match-folders/plan-brief.md`: adds rename/delete endpoints for match folders, operationalizing PRD FR-007/FR-008 — a change-scoped delivery goal, not a new product goal.

## Limitations

- The PRD is marked `status: draft`, `version: 2`; `roadmap.md` records that an earlier `prd-v2.md` temporarily coexisted with a stale `prd.md` (v1) before being merged — treated here as resolved per the roadmap's own note, so `prd.md` is read as the single current PRD.
- No standalone glossary document exists; `prd.md`'s "Business Logic" section is the only place the one core business rule is stated in prose.
- No API specification file (OpenAPI/GraphQL) exists — the HTTP contract lives only in `routes/web.php` and the controllers (code, not a document).
