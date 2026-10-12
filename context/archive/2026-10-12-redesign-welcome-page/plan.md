# Redesign Welcome Page Implementation Plan

## Overview

Replace the public `/` page's untouched Laravel-starter mockup with a real
ReferAI landing page, and stop sending a signed-in player back to that same
mockup — they now land on a real `/dashboard` showing their own recent
analyses instead of `PlaceholderPattern` blocks. Opened via `/10x-ui`; full
two-way audit in `context/changes/redesign-welcome-page/research.md`.

## Current State Analysis

`welcome.tsx` is the stock, never-edited Laravel/Inertia starter welcome
page: 28 hardcoded hex/rgba/arbitrary-value literals, zero imports from
`@/components/ui`, content is 100% Laravel/Laracasts onboarding copy with a
"Deploy now" CTA linking to `cloud.laravel.com`. `routes/web.php:8`
(`Route::inertia('/', 'welcome')->name('home')`) has no auth branching, so a
signed-in player sees this identical content. `dashboard.tsx` is the same
starter kit's placeholder dashboard — three `PlaceholderPattern` blocks, zero
backend wiring (`Route::inertia('dashboard', 'dashboard')`, no controller, no
props) — fixed in this change per the user's explicit choice once the
redirect target became a real dependency.

This repo's design-system contract (Tailwind v4 + shadcn/ui tokens in
`resources/css/app.css`, components in `resources/js/components/ui/`) is
correctly set up and already followed by 13 of 17 other pages — nothing
needs introducing here, only using.

### Key Discoveries:

- `app/Http/Middleware` has no published `RedirectIfAuthenticated` override
  — this app uses Laravel's framework-default one
  (`vendor/laravel/framework/.../Illuminate/Auth/Middleware/RedirectIfAuthenticated.php:44-50`),
  whose `defaultRedirectUri()` already checks for a route named `dashboard`
  first and redirects there. `routes/web.php:28-31` already has a `guest`
  middleware group (used by the two Google OAuth routes) — moving `/` into
  that same group gets the authenticated-redirect for free, zero custom
  redirect code.
- `app/Http/Controllers/AnalysisController.php:102-131` (`index()`) is the
  exact pattern to mirror for `DashboardController`: `Analysis::query()->
  ownedBy($request->user())->latest()->get()`, then
  `serializeListItem()` (`:251-263`) for the per-row shape
  (`id`/`status`/`verdict`/`reasoning`/`law_reference`/`confidence`/
  `cannot_assess_reason`/`created_at`).
- `resources/js/pages/analyses/index.tsx:52-69` — `STATUS_LABEL`/
  `STATUS_BADGE_VARIANT` — the exact label/badge-variant pattern the
  dashboard's recent-analyses cards should mirror (page-local duplication is
  this codebase's established convention; see `clarify-ai-verdicts`'s plan
  on why each page keeps its own local type rather than a shared one).
- `resources/js/layouts/auth/auth-simple-layout.tsx:1-38` — proves
  `AppLogoIcon` renders correctly in both themes via `text-[var(--foreground)]
  dark:text-white` / `fill-current`; `resources/js/components/app-logo.tsx`
  is the sidebar's version. Neither needs to be imported as-is — the
  underlying `AppLogoIcon` SVG is what replaces the Laravel wordmark.
- `package.json:39` — `lucide-react` (already a dependency, already used in
  `resources/js/pages/analyses/index.tsx:2` via `MoreVertical`) covers the
  "how it works" step icons; no new dependency needed.
- `context/foundation/prd.md:18-38` — Vision & Problem Statement, Persona,
  and the "VAR na żywo" secondary success criterion are the sourced copy for
  the new hero; nothing here is invented marketing claim.
- `tests/Feature/DashboardTest.php` already covers guest→login redirect and
  authenticated 200-OK for `/dashboard` under the current `Route::inertia`
  registration; both assertions keep passing once it's a real controller
  action, since the route name/middleware group is unchanged.
- Three existing tests assert `assertRedirect(route('home'))` as a
  **target URL** after logout/account-deletion/verification-send
  (`tests/Feature/Auth/AuthenticationTest.php:74`,
  `tests/Feature/Settings/ProfileUpdateTest.php:76`,
  `tests/Feature/Auth/VerificationNotificationTest.php:31`) — none of them
  follow the redirect, and all three leave the user as a guest at that
  point, so moving `/` into the `guest` middleware group doesn't affect any
  of them. `tests/Feature/ExampleTest.php:14` hits `/` as a guest and
  `assertOk()`s — also unaffected, since `guest` middleware never blocks a
  guest.

## Desired End State

An unauthenticated visitor at `/` sees a real ReferAI page: a two-column hero
(headline + value prop + primary CTA on the left, a 3-step "how it works"
visual on the right), built entirely from this repo's own tokens and
`Button`/`Card`/`AppLogoIcon`. A signed-in player hitting `/` — bookmark,
shared link, back button — is redirected straight to `/dashboard`, which now
shows their own 5 most recent analyses as compact cards (or a real empty
state if they have none) instead of `PlaceholderPattern` blocks, plus the
existing "Wgraj klip"/"Historia" buttons.

**Verification:** `composer test` green including new/updated tests below;
a hardcoded-value scan on both `welcome.tsx` and `dashboard.tsx` returns 0
hits; a kitchen-sink or screenshot gate shows every applicable state (see
Phase 4) at desktop and one mobile width for both pages.

## What We're NOT Doing

- No new npm/composer dependency — `lucide-react`, `Button`, `Card`,
  `AppLogoIcon` all already exist in this repo.
- No pagination or "view all" link on the dashboard's recent-analyses list —
  5 items, full history stays at `/analyses` (`Historia` button).
- No change to `/analyses`' own grouping/sorting logic — `DashboardController`
  reads the same `Analysis`/`scopeOwnedBy()` data but doesn't touch that
  controller.
- No illustration/photo asset creation — the two-column layout's right panel
  is built from icons + tokens, not a new image.
- No change to the `guest` middleware's own redirect target logic — reusing
  Laravel's framework default (`defaultRedirectUri()` already resolves to
  the `dashboard` route) rather than overriding it.

## Implementation Approach

Backend first (Phase 1: the `/` → `/dashboard` redirect plumbing and
`DashboardController`'s data), then each view gets its own frontend phase
(Phase 2: `welcome.tsx`, Phase 3: `dashboard.tsx`), then a states/visual-gate
phase (Phase 4) covering both views together — matching `/10x-ui`'s phase
order (token values → one view → states) scaled to the two views this change
now covers.

## Phase 1: Backend — entry-point redirect & dashboard data

### Overview

Move `/` into the existing `guest` middleware group so Laravel's own
`RedirectIfAuthenticated` sends signed-in visitors to `/dashboard` with no
custom code. Replace `/dashboard`'s bare `Route::inertia` with a real
`DashboardController::index()` that fetches the player's 5 most recent
analyses.

### Changes Required:

#### 1. Move the `/` route into the `guest` group

**File**: `routes/web.php`

**Intent**: An authenticated visitor at `/` should be redirected to
`/dashboard` — for free, via Laravel's framework-default
`RedirectIfAuthenticated::defaultRedirectUri()`, which already resolves to
the `dashboard` named route.

**Contract**: Remove `Route::inertia('/', 'welcome')->name('home');` from
its current top-level position; add it as the first route inside the
existing `Route::middleware('guest')->group(function () { ... })` block
(`routes/web.php:28-31`), alongside the two Google OAuth routes.

#### 2. `DashboardController`

**File**: `app/Http/Controllers/DashboardController.php`

**Intent**: Render the dashboard with the player's own recent analyses —
the data `dashboard.tsx` (Phase 3) needs to stop being a placeholder.

**Contract**: `index(Request $request): Response` — `Analysis::query()->
ownedBy($request->user())->latest()->take(5)->get()`, mapped through the
same per-row shape as `AnalysisController::serializeListItem()`
(`id`/`status`/`verdict`/`reasoning`/`law_reference`/`confidence`/
`cannot_assess_reason`/`created_at`), passed to `Inertia::render('dashboard',
['recentAnalyses' => ...])`.

#### 3. Wire the route to the controller

**File**: `routes/web.php`

**Intent**: `/dashboard` now needs real data on every request, not a bare
Inertia render.

**Contract**: Replace `Route::inertia('dashboard', 'dashboard')->name
('dashboard');` with `Route::get('dashboard', [DashboardController::class,
'index'])->name('dashboard');` — same URI, same name, same `['auth',
'verified']` group position, so nothing else in the route table shifts.

### Success Criteria:

#### Automated Verification:

- `composer test` passes, including the tests below
- A new/updated test asserts an unauthenticated `GET /` renders the
  `welcome` component (200, no redirect)
- A new test asserts an authenticated `GET /` redirects to `route('dashboard')`
- `tests/Feature/DashboardTest.php`'s two existing assertions (guest →
  login redirect; authenticated → 200 OK) still pass unmodified
- A new test asserts the dashboard's `recentAnalyses` prop contains only the
  requesting user's own analyses, newest first, capped at 5
- A new test asserts a player with zero analyses gets an empty
  `recentAnalyses` array (not an error)
- `vendor/bin/pint` reports no changes needed on touched files

---

## Phase 2: Frontend — rebuild welcome.tsx

### Overview

Replace every literal with this repo's tokens, replace hand-built nav/CTA
links and the content panel with `Button`/`Card`, replace the Laravel
wordmark with `AppLogoIcon`, and write the two-column ReferAI hero: value
prop + CTA on the left, a 3-step "how it works" visual on the right.

### Changes Required:

#### 1. Rebuild the page

**File**: `resources/js/pages/welcome.tsx`

**Intent**: A real ReferAI landing page for guests only (authenticated
visitors never reach this page after Phase 1). Headline + 1-2 sentence value
prop drawn from the PRD's Vision & Problem Statement
(`context/foundation/prd.md:18-38`) and its "VAR na żywo" secondary success
criterion, with a primary CTA (`Zarejestruj się` → `register()`, secondary
`Zaloguj się` → `login()`).

**Contract**: Import `Button` from `@/components/ui/button`, `Card`/
`CardContent` from `@/components/ui/card`, `AppLogoIcon` from
`@/components/app-logo-icon`, 3 `lucide-react` icons for the "how it works"
steps (e.g. `Upload`, `Sparkles`, `ClipboardCheck` — one per step: wgraj klip
→ analiza AI → werdykt + uzasadnienie). Left column: `AppLogoIcon` mark,
headline, value-prop paragraph, both CTA buttons (`asChild` + Inertia
`Link`, mirroring `resources/js/pages/dashboard.tsx:13-18`'s existing
`<Button asChild><Link href={...}>` idiom). Right column: a `Card` (or 3
smaller `Card`s) presenting the 3 steps, each with its icon + a short label.
Page shell: `bg-background text-foreground`; drop the nav's authenticated
branch entirely — Phase 1 means only guests ever render this page. Remove
the Laravel wordmark SVG and all its literal-colour paths in full.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (no regression)
- `npm run types:check` completes with no TypeScript errors in the touched
  file
- Hardcoded-value scan (per `/10x-ui`'s grep pattern) on
  `resources/js/pages/welcome.tsx` returns 0 hits

#### Manual Verification:

- Visiting `/` as a guest shows the new ReferAI hero, not the Laravel
  starter content
- Both CTA buttons navigate to the correct route (`register()`/`login()`)
- The page matches both light and dark mode via the token system (no
  separately-maintained `dark:` literals)
- Layout holds at desktop and one mobile width (two columns stack
  sensibly on mobile)

---

## Phase 3: Frontend — rebuild dashboard.tsx

### Overview

Replace the three `PlaceholderPattern` blocks with the player's recent
analyses as compact cards, reusing `analyses/index.tsx`'s status-label/badge
pattern, plus a real empty state for a brand-new player.

### Changes Required:

#### 1. Rebuild the page

**File**: `resources/js/pages/dashboard.tsx`

**Intent**: Give a returning player something real at a glance instead of
placeholder blocks — their last few verdicts, same place as the existing
"Wgraj klip"/"Historia" buttons (`resources/js/pages/dashboard.tsx:12-19`,
unchanged).

**Contract**: Add a local `RecentAnalysis` type (this page's own local type,
matching the established per-page-local-type convention — see
`resources/js/pages/analyses/index.tsx`'s `AnalysisListItem`) covering the
`recentAnalyses` prop's shape (Phase 1's `DashboardController` contract).
Replace the three `PlaceholderPattern` `<div>`s with a list of `Card`s (one
per recent analysis), each showing its date, a `Badge` using the same
`STATUS_LABEL`/`STATUS_BADGE_VARIANT` mapping as
`resources/js/pages/analyses/index.tsx:52-69`, and — for `succeeded`
analyses — the verdict text. When `recentAnalyses` is empty, render a short
empty-state message (e.g. "Brak analiz — wgraj swój pierwszy klip.") instead
of an empty list.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (no regression)
- `npm run types:check` completes with no TypeScript errors in the touched
  file
- Hardcoded-value scan on `resources/js/pages/dashboard.tsx` returns 0 hits

#### Manual Verification:

- Visiting `/dashboard` as a player with analyses shows up to 5 real recent
  analyses as cards, newest first
- Visiting `/dashboard` as a brand-new player (zero analyses) shows the
  empty state, not blank/placeholder blocks
- "Wgraj klip" and "Historia" buttons still work unchanged

---

## Phase 4: States, visual gate & guardrail rule

### Overview

Verify both rebuilt pages against the 7-state matrix (most states N/A with
a stated reason — neither page has a form or client-side async loading),
set up the visual gate, and add the first UI rule to `CLAUDE.md` so the next
agent doesn't reintroduce literals.

### Changes Required:

#### 1. 7-state matrix verification

**File**: N/A (verification pass, not a code change — see Manual criteria)

**Intent**: Confirm every state cell is either shown or explicitly marked
N/A with a reason, per `/10x-ui`'s Definition of Done.

**Contract**: For both `welcome.tsx` and `dashboard.tsx`: `default` and
`hover`/`focus-visible` apply to every `Button`/`Card`-as-link element and
must be token-driven (`Button`'s own `focus-visible:ring-ring/50` already
covers this). `disabled` and `error` are N/A on both pages (no forms).
`empty` is N/A on `welcome.tsx` (no user data) and real on `dashboard.tsx`
(Phase 3's empty state). `loading` is N/A on both (Inertia server-renders
props directly; no client-side fetch to show a spinner for).

#### 2. Visual gate

**File**: a kitchen-sink page (e.g. `resources/js/pages/dev/ui-states.tsx`,
dev-only) or a Playwright `toHaveScreenshot` spec if this repo already has
one wired up — check `package.json`/`tests/` for an existing screenshot-test
setup before adding a new tool.

**Intent**: One place to see every applicable state at once, at desktop and
one mobile width, for both pages.

**Contract**: Render `welcome.tsx`'s and `dashboard.tsx`'s applicable states
side by side (default + hover/focus-visible for both; empty + populated for
dashboard). Screenshot both viewport widths.

#### 3. Guardrail rule

**File**: `CLAUDE.md`

**Intent**: The fix lasts one session unless the next agent is told where to
look — this repo's `CLAUDE.md` currently carries zero UI guidance.

**Contract**: Add a short new `## UI` section (outside any CLI-managed
block) stating: tokens live in `resources/css/app.css` (`:root`/`.dark` →
`@theme`), shared components live in `resources/js/components/ui/` (check
there / `npx shadcn add <name>` before building a new primitive), "no
literal colours or arbitrary values in views — use tokens," and where the
kitchen sink (or screenshot spec) from Changes Required #2 lives.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (no regression)
- `npm run types:check` completes with no TypeScript errors
- Hardcoded-value scan on both `welcome.tsx` and `dashboard.tsx` returns 0
  hits (re-run, confirming Phases 2–3 held)

#### Manual Verification:

- Kitchen sink (or screenshot spec) shows every applicable state for both
  pages at desktop and one mobile width
- Keyboard tab order reaches every interactive element on both pages with a
  visible focus ring
- `CLAUDE.md`'s new UI section is accurate and findable

---

## Testing Strategy

### Unit Tests:

- None beyond the Feature tests below — no new standalone business logic.

### Integration Tests:

- Phase 1: guest `/` renders welcome; authenticated `/` redirects to
  dashboard; dashboard's `recentAnalyses` prop is owner-scoped, newest-first,
  capped at 5, and empty-safe for a new player.

### Manual Testing Steps:

1. Visit `/` logged out — see the new ReferAI hero, not Laravel starter
   content; both CTAs work.
2. Log in, then visit `/` directly (type the URL) — land on `/dashboard`,
   not the hero.
3. On `/dashboard` with existing analyses — see up to 5 recent ones as
   cards, newest first.
4. On `/dashboard` as a brand-new account — see the empty state, not blank
   placeholder blocks.
5. Tab through both pages with the keyboard — every button/card-link shows
   a visible focus ring.
6. Toggle light/dark mode (`/settings/appearance`) — both pages follow the
   toggle with no page-specific dark-mode glitches.

## Migration Notes

None — no schema change. `DashboardController` reads existing `Analysis`
rows; no new table/column.

## References

- Research: `context/changes/redesign-welcome-page/research.md`
- PRD vision/persona/success-criteria copy source: `context/foundation/prd.md:18-38`
- Pattern mirrored for `DashboardController`: `app/Http/Controllers/AnalysisController.php:102-131,251-263`
- Pattern mirrored for dashboard status labels: `resources/js/pages/analyses/index.tsx:52-69`
- Existing unauthenticated-page visual precedent: `resources/js/layouts/auth/auth-simple-layout.tsx`
- Existing redirect-on-GET precedent: `routes/web.php:28-31` (`guest` middleware group)

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Backend — entry-point redirect & dashboard data

#### Automated

- [x] 1.1 `composer test` passes, including the tests below — c37a58e
- [x] 1.2 Unauthenticated `GET /` renders the `welcome` component (200, no redirect) — c37a58e
- [x] 1.3 Authenticated `GET /` redirects to `route('dashboard')` — c37a58e
- [x] 1.4 `tests/Feature/DashboardTest.php`'s two existing assertions still pass unmodified — c37a58e
- [x] 1.5 Dashboard's `recentAnalyses` prop contains only the requesting user's own analyses, newest first, capped at 5 — c37a58e
- [x] 1.6 A player with zero analyses gets an empty `recentAnalyses` array — c37a58e
- [x] 1.7 `vendor/bin/pint` reports no changes needed on touched files — c37a58e

### Phase 2: Frontend — rebuild welcome.tsx

#### Automated

- [x] 2.1 `composer test` passes (no regression) — 11807fd
- [x] 2.2 `npm run types:check` completes with no TypeScript errors in the touched file — 11807fd
- [x] 2.3 Hardcoded-value scan on `resources/js/pages/welcome.tsx` returns 0 hits — 11807fd

#### Manual

- [x] 2.4 Visiting `/` as a guest shows the new ReferAI hero, not the Laravel starter content — 11807fd
- [x] 2.5 Both CTA buttons navigate to the correct route (register/login) — 11807fd
- [x] 2.6 The page matches both light and dark mode via the token system — 11807fd
- [x] 2.7 Layout holds at desktop and one mobile width — 11807fd

### Phase 3: Frontend — rebuild dashboard.tsx

#### Automated

- [x] 3.1 `composer test` passes (no regression) — 76b38a1
- [x] 3.2 `npm run types:check` completes with no TypeScript errors in the touched file — 76b38a1
- [x] 3.3 Hardcoded-value scan on `resources/js/pages/dashboard.tsx` returns 0 hits — 76b38a1

#### Manual

- [x] 3.4 Visiting `/dashboard` with analyses shows up to 5 real recent analyses as cards, newest first — 76b38a1
- [x] 3.5 Visiting `/dashboard` as a brand-new player shows the empty state — 76b38a1
- [x] 3.6 "Wgraj klip" and "Historia" buttons still work unchanged — 76b38a1

### Phase 4: States, visual gate & guardrail rule

#### Automated

- [x] 4.1 `composer test` passes (no regression) — 9e054a2
- [x] 4.2 `npm run types:check` completes with no TypeScript errors — 9e054a2
- [x] 4.3 Hardcoded-value scan on both `welcome.tsx` and `dashboard.tsx` returns 0 hits (re-run) — 9e054a2

#### Manual

- [x] 4.4 Kitchen sink (or screenshot spec) shows every applicable state for both pages at desktop and one mobile width — 9e054a2
- [x] 4.5 Keyboard tab order reaches every interactive element on both pages with a visible focus ring — 9e054a2
- [x] 4.6 `CLAUDE.md`'s new UI section is accurate and findable — 9e054a2
