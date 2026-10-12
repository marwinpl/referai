# Redesign Welcome Page — Plan Brief

> Full plan: `context/changes/redesign-welcome-page/plan.md`
> Research: `context/changes/redesign-welcome-page/research.md`

## What & Why

The public `/` page is the untouched Laravel/Inertia starter welcome page —
"Let's get started," links to Laravel docs/Laracasts, a "Deploy now" CTA to
`cloud.laravel.com`. It has nothing to do with ReferAI, and a signed-in
player who lands there (bookmark, shared link, back button) sees the exact
same content as a first-time visitor. This change replaces it with a real
ReferAI landing page and sends signed-in players to a now-real dashboard
instead.

## Starting Point

`welcome.tsx`: 28 hardcoded-color/arbitrary-value literals, zero shared
components, confirmed via research as the worst outlier of 17 pages (next
worst scores 4). `dashboard.tsx`: three `PlaceholderPattern` blocks, zero
backend data (`Route::inertia`, no controller). `routes/web.php:8` has no
auth branching on `/`. Design-system contract (tokens in
`resources/css/app.css`, components in `resources/js/components/ui/`)
already exists and is followed by 13 of the other 16 pages.

## Desired End State

A guest at `/` sees a real two-column ReferAI hero (value prop + CTA left,
"how it works" visual right). A signed-in player hitting `/` lands on
`/dashboard` instead, showing their 5 most recent analyses as cards (or a
real empty state) plus the existing upload/history buttons.

## Key Decisions Made

| Decision | Choice | Why (1 sentence) | Source |
| --- | --- | --- | --- |
| Which page is "strona główna" | Public `/` (`welcome.tsx`), not `/dashboard` | User confirmed explicitly when two candidate mockups existed | Plan (interview) |
| Authenticated entry point for `/` | Server-side redirect to `/dashboard` | Laravel's own `RedirectIfAuthenticated` already resolves to the `dashboard` route — zero custom code | Plan (interview) |
| Hero content breadth | Richer: hero + 3-step "how it works" | User chose this over a minimal one-paragraph hero | Plan (interview) |
| Visual structure | Keep the two-column shape | User chose this over a centered auth-page-style layout | Plan (interview) |
| `dashboard.tsx` scope | In scope — also fixed in this change | Redirecting to a page that's still a placeholder wouldn't actually fix the complaint for signed-in players | Plan (interview) |
| Dashboard content | Player's 5 most recent analyses as cards | Reuses `AnalysisController::index()`'s exact data shape; most actionable at-a-glance content | Plan (interview) |
| Right-panel visual (two-column + no new assets) | Icon-driven 3-step "how it works", not an illustration | Combines the content-breadth and no-new-asset decisions without inventing a design asset | Plan (synthesis) |

## Scope

**In scope:**
- `resources/js/pages/welcome.tsx` — full rebuild
- `resources/js/pages/dashboard.tsx` — full rebuild
- `routes/web.php` — `/` moves into the `guest` middleware group; `/dashboard` gets a real controller
- `app/Http/Controllers/DashboardController.php` — new
- `CLAUDE.md` — new UI guardrail section

**Out of scope:**
- `/analyses` (history page) — untouched, already follows the design-system contract
- Any new npm/composer dependency
- Pagination on the dashboard's recent-analyses list
- A new illustration/photo asset

## Architecture / Approach

Backend first: move `/` into the existing `guest` middleware group (gets
the authenticated→`/dashboard` redirect for free from Laravel's framework
default) and add `DashboardController::index()` mirroring
`AnalysisController::index()`'s query/serialization shape. Then each view
gets its own frontend phase. Then one combined states/visual-gate phase
covers both views and adds the first UI rule to `CLAUDE.md`.

## Phases at a Glance

| Phase | What it delivers | Key risk |
| --- | --- | --- |
| 1. Backend | `/` → `/dashboard` redirect; `DashboardController` data | Low — reuses two already-proven patterns (`guest` group, `AnalysisController::index()`) |
| 2. welcome.tsx | Tokens, `Button`/`Card`/`AppLogoIcon`, two-column ReferAI hero | Copy quality — mitigated by sourcing every claim from the PRD |
| 3. dashboard.tsx | Real recent-analyses cards + empty state | Low — mirrors `analyses/index.tsx`'s existing status/badge pattern |
| 4. States & gate | 7-state matrix, visual gate, `CLAUDE.md` rule | Scope — this is the phase most likely to reveal a missed state |

**Prerequisites:** None — all referenced components/tokens/patterns already exist in the repo.
**Estimated effort:** ~4 phases, one session each; no new dependencies to install.

## Open Risks & Assumptions

- The "how it works" 3-step visual (icon-driven, no new asset) is this
  plan's own synthesis of two separate user decisions (richer content +
  keep two-column shape) rather than a decision the user reviewed directly
  — flagged here for visibility before Phase 2 starts.
- Exact hero/CTA copy wording is left to the implementer, anchored to the
  PRD's Vision & Problem Statement and "VAR na żywo" criterion — not
  pre-written word-for-word in the plan.

## Success Criteria (Summary)

- A guest at `/` sees a real ReferAI page sourced from the PRD, built
  entirely from this repo's tokens/components (0 hardcoded-value hits).
- A signed-in player never sees the Laravel starter content again — `/`
  redirects them to a `/dashboard` that shows their own recent analyses.
- Every applicable state (default/hover/focus-visible/empty) is visible in
  a kitchen sink or screenshot gate; `CLAUDE.md` now tells the next agent
  where tokens and components live.
