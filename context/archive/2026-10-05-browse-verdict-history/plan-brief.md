# Browse Own Verdict History — Plan Brief

> Full plan: `context/changes/browse-verdict-history/plan.md`

## What & Why

Players can currently see one analysis at a time by URL, but have no way to
browse their own past clips and verdicts. This adds that history list —
roadmap slice S-02, PRD FR-004 — so a returning player can find and reopen
any of their earlier analyses without remembering a link.

## Starting Point

`AnalysisController` already has `create`/`store`/`show`/`status`/`clip`/
`retry`, all gated by the same ownership rule in `AnalysisPolicy::view()`
(404, not 403, for a stranger's analysis). There is no `index` action, no
list page, and no pagination anywhere in the app yet. `dashboard.tsx` is
still the starter-kit placeholder with a single "Wgraj klip" button.

## Desired End State

A logged-in player visiting `/analyses` sees all of their own analyses —
any status, not just resolved verdicts — newest first, 15 per page, each
as a card with a status badge and the same verdict wording the show page
already uses, linking into that analysis. A second player's analyses never
appear. Two new links ("Historia" on the dashboard, "Historia analiz" on
the show page) make the list reachable without typing the URL.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
| --- | --- | --- | --- |
| Pagination | Laravel `paginate(15)`, classic full-page links | Built into Eloquent/Inertia already, no new JS dependency, fits the app's low expected volume | Plan |
| Status scope | All statuses (pending…cannot_assess), badge per state | Matches FR-004's literal "klipy + werdykty", not just resolved verdicts | Plan |
| Row UI | Card list (reuses existing `card`/`badge`), not a new `table` component | Zero new shadcn components; matches the app's current page style | Plan |
| Entry points | Link from both `dashboard.tsx` and `show.tsx` | Covers both natural arrival points (after login, after finishing an analysis) | Plan |
| Ownership | Query scope `where('user_id', ...)`, not a new policy | Reuses the rule `AnalysisPolicy::view()` already centralizes, applied as a `WHERE` instead of a per-row Gate call | Plan |
| Testing | One Feature test, no e2e | Read-only list — e2e would be the "feels safer" anti-pattern `test-plan.md` §1 explicitly rejects | Plan |

## Scope

**In scope:** `analyses.index` route + controller action, Feature test for
ownership/ordering/pagination/empty-state, the `analyses/index.tsx` page,
two entry-point links.

**Out of scope:** clip thumbnails/inline video in the list, filtering or
sorting controls, match-folder grouping (S-03), search, infinite scroll,
any change to `AnalysisPolicy` itself.

## Architecture / Approach

One new `GET /analyses` endpoint scopes `Analysis` to the authenticated
user, orders by `created_at` descending, and paginates at 15 — Laravel's
paginator already serializes to the `{ data, links, ... }` shape Inertia
needs. The new React page renders that shape directly: cards for `data`,
a row of `Link`s for `links` (skipping `null` urls, marking `active`).

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Backend — history endpoint | `analyses.index` route + controller + Feature test | Scoping the query wrong would leak another user's rows — the Feature test asserts this directly |
| 2. Frontend — history page and entry points | `analyses/index.tsx` page + dashboard/show links | First page to consume Laravel's paginator shape — getting the `links` array wrong breaks pagination silently |

**Prerequisites:** none beyond what's already shipped (S-01, archived).
**Estimated effort:** ~1 session across the 2 phases — small, read-only
feature over existing data.

## Open Risks & Assumptions

- Assumes 15/page and classic full-page links are acceptable UX for now;
  revisit if a player's history regularly exceeds a few pages.
- Assumes showing every status (including in-flight `pending`/`processing`)
  in the list is desired, per FR-004's literal wording — flagged explicitly
  during planning since the PRD doesn't spell this out.

## Success Criteria (Summary)

- A player can browse all of their own past analyses, newest first, and
  open any of them from the list.
- A player never sees another player's analysis in the list.
- The list is reachable from the dashboard and from the show page, not
  only by typing the URL.
