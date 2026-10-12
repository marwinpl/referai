---
date: 2026-10-12T11:52:08Z
researcher: Claude (Sonnet 5)
git_commit: d925eb82a5ae78828e380a6f8993fafa141e8bdc
branch: lesson-scope-closeout
repository: 10xdevs
topic: "Audit resources/js/pages/welcome.tsx against this repo's token source and shared components (10x-ui pre-plan audit)"
tags: [research, codebase, ui, welcome, design-system, tailwind, tokens]
status: complete
last_updated: 2026-10-12
last_updated_by: Claude (Sonnet 5)
---

# Research: Audit of the public "/" welcome page against the design-system contract

**Date**: 2026-10-12T11:52:08Z
**Researcher**: Claude (Sonnet 5)
**Git Commit**: d925eb82a5ae78828e380a6f8993fafa141e8bdc
**Branch**: lesson-scope-closeout
**Repository**: 10xdevs

## Research Question

Opened via `/10x-ui` for `redesign-welcome-page`: the user wants to replace the
public `/` page's current look — "jakiś mockup" — with a real page for ReferAI
("stronę dashboarda"). Before planning, audit `resources/js/pages/welcome.tsx`
two-way against this repo's token source (`resources/css/app.css`) and shared
components (`resources/js/components/ui/`): which literals should map to which
semantic token or component, and what architectural gap (if any) explains why
this page looks the way it does. Also check `CLAUDE.md`/`AGENTS.md` for UI
guidance that might have caused the drift.

## Summary

`welcome.tsx` is the untouched Laravel/Inertia starter-kit welcome page,
confirmed never edited for product content (only `resources/views/welcome.blade.php`
was removed as dead weight during deployment setup — `context/changes/deployment/deployment-plan.md:164`
— the Inertia `welcome.tsx` component itself was never touched). It is a stark
outlier in this codebase on both halves of the design-system contract: a
hardcoded-value scan (hex/rgba/arbitrary-value literals) returns **28 hits**,
versus 0–4 in every one of the other 16 page files in `resources/js/pages/`,
and it is one of only 4 page files (of 17) that import nothing from
`@/components/ui` — the other 13 all already do. This repo's token source
(`resources/css/app.css`) is correctly wired (shadcn-standard `:root`/`.dark`
→ `@theme`) and is actively read by every other page via `button.tsx`,
`card.tsx` and the rest of `components/ui/`; nothing here needs introducing,
only using. Beyond the token/component gap, the route itself
(`routes/web.php:8`) has no auth-aware branching, so an authenticated player
who lands on `/` sees the identical Laravel-onboarding hero content as a
first-time visitor — this is the "mockup" the user means, and it is an
entry-point/architecture gap, not only a styling one. `CLAUDE.md`/`AGENTS.md`
carry no UI guidance at all today, so there is no existing rule that caused
or excuses the drift, and none to fix.

## Detailed Findings

### Token source (`resources/css/app.css`)

Tailwind v4 + shadcn/ui, the course's standard variant. `:root`/`.dark`
(`resources/css/app.css:64-133`) hold the oklch values; `@theme`
(`resources/css/app.css:10-62`) publishes them as `--color-*` custom
properties so classes like `bg-primary`/`text-foreground`/`bg-card` resolve.
Full semantic set already defined: `background`, `foreground`, `card`,
`popover`, `primary`, `secondary`, `muted`, `accent`, `destructive`, `border`,
`input`, `ring`, `chart-1..5`, `sidebar*` (`resources/css/app.css:20-61`).
`@layer base` (`resources/css/app.css:135-143`) applies `border-border` to
`*` and `bg-background text-foreground` to `body` — the theme is live
site-wide regardless of any one page's own markup.

### Component source (`resources/js/components/ui/`)

24 shadcn primitives present, including the two this page's duplicated markup
maps to: `button.tsx` (variants `default`/`destructive`/`outline`/`secondary`/
`ghost`/`link`, each built from the same tokens above — e.g.
`bg-primary text-primary-foreground` for `default`,
`border border-input bg-background` for `outline`) and `card.tsx`
(`bg-card text-card-foreground` + `rounded-xl border py-6 shadow-sm`).

### Adoption baseline across all 17 pages

| Check | `welcome.tsx` | Rest of `resources/js/pages/` |
| --- | --- | --- |
| Hardcoded-value scan hits | **28** | 0–4 (13 of 16 other files score 0–1; `dashboard.tsx` scores 4, also out of scope for this change per the user's own clarification) |
| Imports from `@/components/ui` | **0** | 13 of the other 16 files do; only `dashboard.tsx`, `legal/privacy.tsx`, `legal/terms.tsx` also import nothing (the two legal pages are prose-only by design) |

This is an isolated-page gap, not a repo-wide pattern needing a new token
system or component library — the contract already exists and is already
followed almost everywhere else.

### Literal-to-token mapping on `welcome.tsx`

- `bg-[#FDFDFC] ... text-[#1b1b18] ... dark:bg-[#0a0a0a]` (`resources/js/pages/welcome.tsx:11`)
  — page shell background/text → `bg-background text-foreground` (already
  near-equivalent: `--background: oklch(1 0 0)` light / `oklch(0.145 0 0)`
  dark).
- `border-[#19140035]` / `dark:border-[#3E3E3A]`, repeated on every nav link
  (`resources/js/pages/welcome.tsx:17,25,31`) and the `before:border-l`
  divider dots (`:51-54,82-85`) → `border-border`/`border-input`.
- `bg-white ... dark:bg-[#161615] ... shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)]`
  (`resources/js/pages/welcome.tsx:41`) — the content panel — → `bg-card
  text-card-foreground` plus `Card`'s own `border` + `shadow-sm`, dropping the
  hand-rolled inset-shadow entirely.
- `text-[#706f6c] dark:text-[#A1A09A]` (`resources/js/pages/welcome.tsx:45`)
  → `text-muted-foreground` (`CardDescription` already uses exactly this
  token/class pair).
- `text-[#f53003] dark:text-[#FF4433]` on both outbound links
  (`resources/js/pages/welcome.tsx:62,93`) — Laravel's own brand
  red/orange, unrelated to ReferAI — → `text-primary` once this page's
  content changes, or removed along with the links themselves (the links
  are to `laravel.com/docs` and `laracasts.com`).
- `text-[13px]` / `leading-[20px]` (`resources/js/pages/welcome.tsx:41`) —
  arbitrary type scale instead of Tailwind's own (`text-sm` is `0.875rem`/
  `1.25rem` line-height, close to this exact pair).
- The remaining ~15 hits are the animated Laravel wordmark SVG's own
  `currentColor`-driven literal hex fills/strokes
  (`resources/js/pages/welcome.tsx:129,134-379` — `text-[#F53003]`,
  `dark:text-[#F61500]`, `#F3BEC7`, `#F8B803`, etc.) — tied one-for-one to
  Laravel's brand artwork, which goes away entirely once the page's content
  is replaced; no token mapping applies to artwork that is being deleted.

### Entry-point behavior (`routes/web.php:8`)

```php
Route::inertia('/', 'welcome')->name('home');
```

No middleware, no controller, no conditional view — Inertia renders
`welcome.tsx` identically for every visitor. The only auth-aware branching
anywhere in the page is the nav (`resources/js/pages/welcome.tsx:14-20`):
logged-in visitors get a single "Dashboard" link instead of Login/Register.
The hero body below it — "Let's get started", the Laravel docs/Laracasts
links, the "Deploy now" button linking to `cloud.laravel.com`, and the full
animated Laravel logo — renders the same for a returning, authenticated
ReferAI player as for a first-time anonymous visitor.

### Agent rules (`CLAUDE.md`, `AGENTS.md`)

Neither file contains any UI/styling guidance today (`grep -niE
"ui|tailwind|style|color|token|component|shadcn" CLAUDE.md` matches only
unrelated lines — the tech-stack one-liner and the commands table;
`AGENTS.md` is exclusively the Laravel Boost bootstrap block, unrelated to
UI). There is no existing rule that invites one-off values, and nothing to
remove or rewrite — the "Make it stick" rule this change should add will be
the first UI guidance either file carries.

## Code References

- `resources/js/pages/welcome.tsx:11` — page-shell literal background/text colours
- `resources/js/pages/welcome.tsx:14-20` — the only auth-aware branch on this page (nav link swap only)
- `resources/js/pages/welcome.tsx:17,25,31` — three hand-built nav-link `<a>` tags duplicating `Button` variants
- `resources/js/pages/welcome.tsx:41` — content panel duplicating `Card`'s token/shadow contract
- `resources/js/pages/welcome.tsx:45` — literal muted-text colour
- `resources/js/pages/welcome.tsx:62,93` — Laravel-brand literal link colour
- `resources/js/pages/welcome.tsx:115-124` — "Deploy now" CTA duplicating `Button`
- `resources/js/pages/welcome.tsx:129-379` — Laravel wordmark SVG, literal brand-colour fills/strokes
- `routes/web.php:8` — the unbranched `/` route
- `resources/css/app.css:10-62` — `@theme` token publication
- `resources/css/app.css:64-133` — `:root`/`.dark` token values
- `resources/js/components/ui/button.tsx` — the component this page's nav links and CTA duplicate
- `resources/js/components/ui/card.tsx` — the component this page's content panel duplicates

## Architecture Insights

The design-system contract (tokens + importable components) is correctly set
up and already the norm in this codebase — 13 of 17 pages follow it. This is
not a "introduce the contract" change; it is the "fresh starter with a dead
token file" case the `/10x-ui` skill names explicitly, scoped to exactly one
neglected page. The one genuine architecture question — not a styling one —
is what an authenticated visitor should see at `/`: today nothing
distinguishes "returning player" from "first-time visitor" except the single
nav link, which is itself the behavioral symptom behind the user's complaint.

## Historical Context (from prior changes)

- `context/changes/deployment/deployment-plan.md:164` — during deployment
  setup (2026-09-21), the dead `resources/views/welcome.blade.php` (an
  orphaned bare-skeleton leftover, unrelated to the Inertia `welcome.tsx`
  page this change targets) was found and deleted because `/` renders the
  Inertia page, not a Blade view. No prior change ever touched
  `welcome.tsx`'s own content — this confirms the page was never a
  deliberate design decision, just an unmodified scaffold.
- `context/changes/deployment/deployment-plan.md:205` — `/privacy` and
  `/terms` share `welcome`'s `layout: null` case in `app.tsx`; relevant only
  as a note that any entry-point fix for `/` should check it doesn't affect
  those two routes' own layout resolution.
- No other `context/changes/**/` or `context/archive/**/` artifact mentions
  `welcome.tsx`, the landing page, or "strona główna" — confirmed by a
  repo-wide `grep -rli` for those terms, which returned only this change's
  own `change.md` and the deployment plan above.

## Related Research

None — this is the first research artifact for this change, and no other
change's research covers `welcome.tsx` or the public landing page.

## Open Questions

These are product/design decisions for `/10x-plan`, not further research —
the codebase evidence above is sufficient to answer them, but the answer
itself is a choice, not a fact:

1. Should an authenticated visitor at `/` be redirected to `/dashboard`
   server-side, or should `welcome.tsx` branch its own content for
   `auth.user` (as it already does for the nav, just not the body)?
2. What should the unauthenticated hero actually say/show for ReferAI —
   this research did not investigate marketing copy or product positioning,
   only the current page's technical shape.
3. `dashboard.tsx` (`/dashboard`) is itself still placeholder content
   (`PlaceholderPattern` blocks) — out of scope per the user's explicit
   choice of `/` over `/dashboard` as this change's target — but if Open
   Question 1 resolves toward "redirect to /dashboard", that page's own
   placeholder-ness becomes a blocking dependency worth flagging in the plan.

## Charges

Three categories per the `/10x-ui` audit framework — missing tokens, missing
shared component, accidental architecture. Each carries file:line evidence
and the fix a plan phase should make.

### C1 — Missing tokens: the whole page ignores this repo's palette

- **Evidence**: `resources/js/pages/welcome.tsx:11,17,25,31,41,45` (28 total
  hits repo-wide in this file; see Detailed Findings' mapping table above for
  exact literal → token pairs).
- **User impact**: the page doesn't follow the app's light/dark theme
  system — a player who switches appearance mode in
  `resources/js/pages/settings/appearance.tsx` sees every other page respond
  to the toggle and this one keep its own separately hand-maintained
  `dark:` literals; any future palette adjustment silently skips this page.
- **Fix**: replace each literal with the token named in the mapping table
  (`bg-background`/`text-foreground`/`bg-card`/`text-card-foreground`/
  `text-muted-foreground`/`border-border`), once the content itself is
  decided (the Laravel-wordmark-SVG hits go away with the content, not via
  token substitution).

### C2 — Missing shared component: nav links and CTA duplicate `Button`

- **Evidence**: `resources/js/pages/welcome.tsx:15-20,23-35,115-124` — three
  nav `<a>` tags and the "Deploy now" CTA hand-build border/padding/hover
  classes that `resources/js/components/ui/button.tsx`'s `outline`/`ghost`/
  `default` variants already provide, token-driven.
- **User impact**: a future focus-ring, hover-state or disabled-state fix
  made once in `button.tsx` — as 13 of the other 16 pages already benefit
  from — never reaches this page; its interactive affordances silently
  diverge from the rest of the app's.
- **Fix**: import `Button` and use it for every link styled as a button
  (`asChild` + `Link`/`a` as `resources/js/pages/dashboard.tsx:13-18` already
  demonstrates for Inertia `<Link>`).

### C3 — Missing shared component: the content panel duplicates `Card`

- **Evidence**: `resources/js/pages/welcome.tsx:41` reimplements
  `bg-card`-equivalent styling plus a literal inset-shadow border instead of
  importing `Card`/`CardContent`, the way
  `resources/js/pages/analyses/index.tsx` already does for its clip list.
- **User impact**: same drift risk as C2 — a later `Card` restyle (radius,
  border width, shadow) applies everywhere in the app except this page.
- **Fix**: wrap the content panel in `Card`/`CardContent` once the panel's
  actual content is decided.

### C4 — Accidental architecture: no entry-point branch for a returning player

- **Evidence**: `routes/web.php:8` has no auth middleware or controller
  logic on `/`; `resources/js/pages/welcome.tsx:14-20` is the *only*
  auth-aware code on the page, and it touches only the nav, not the hero
  body — a signed-in player hitting `/` sees "Let's get started... Laravel
  has an incredibly rich ecosystem" and a "Deploy now" button linking to
  `cloud.laravel.com`, identical to what a first-time anonymous visitor
  sees.
- **User impact**: this is the literal complaint — a returning player who
  lands on `/` (bookmark, shared link, back button) is shown
  framework-onboarding marketing for an unrelated hosting product instead of
  anything about their own analyses. No token or component fix resolves
  this; it needs an entry-point decision (redirect to `/dashboard`, or
  branch the page's own content on `auth.user`) before the "one view" phase
  of the plan can be written — see Open Question 1.
- **Fix**: deferred to `/10x-plan` — this is a product decision (Open
  Question 1), not a mechanical substitution like C1–C3.
