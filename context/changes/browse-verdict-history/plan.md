# Browse Own Verdict History Implementation Plan

## Overview

Add a history list so a player can browse all of their own past clip
analyses — any status, not only resolved verdicts — newest first, with a
link from each row into the existing single-analysis page. Fulfills roadmap
slice S-02 (`context/foundation/roadmap.md`) and PRD FR-004 ("Gracz może
przeglądać historię swoich wcześniejszych analiz").

## Current State Analysis

`AnalysisController` (`app/Http/Controllers/AnalysisController.php`) has
`create`/`store`/`show`/`status`/`clip`/`retry` but no list action — there is
no way today to see more than one analysis without knowing its URL.
`AnalysisPolicy::view()` (`app/Policies/AnalysisPolicy.php:18`) already
centralizes the ownership rule (`$user->id === $analysis->user_id`), and
`show()`/`status()`/`clip()`/`retry()` all consult it the same way:
`abort_unless(Gate::forUser($request->user())->allows('view', $analysis),
404)` — never `$this->authorize()`, which would map to 403 and leak that a
stranger's analysis exists (documented in the policy's own docblock,
decided in `testing-guardrail-ownership-lock`).

`resources/js/pages/analyses/show.tsx` and `create.tsx` are the only two
analyses pages; neither uses a shared layout — each page renders its own
`<Head>` + manual "back" link. `dashboard.tsx` is still the starter-kit
placeholder scaffold with a single "Wgraj klip" button and no data-driven
content. No page in the app renders a paginated list today, and the shadcn
`Badge` component (`resources/js/components/ui/badge.tsx`) exists but is
not imported anywhere yet.

### Key Discoveries:

- `app/Http/Controllers/AnalysisController.php:89-96` — the ownership
  pattern every existing action follows: `abort_unless(Gate::forUser(...)
  ->allows('view', $analysis), 404)`. A list has no single `$analysis` to
  gate, so the equivalent for `index()` is a `where('user_id', ...)` query
  scope expressing the same rule, not a Gate call per row.
- `database/migrations/*_create_analyses_table.php` — the table already has
  an index starting with `user_id` (`['user_id', 'sha256']`), so
  `where('user_id', ...)->latest()` on `created_at` needs no new migration;
  all columns a list row needs (`status`, `verdict`, `reasoning`,
  `law_reference`, `cannot_assess_reason`, `created_at`) already exist.
- `resources/js/pages/analyses/show.tsx:12-52` — the status/verdict text
  branches (`succeeded` → Faul/Brak faulu, `cannot_assess`, `failed`,
  pending/processing) are the copy this list must stay consistent with; the
  list reuses the same wording, not a second vocabulary.
- `vite.config.ts:2,27` + `package.json` — `@laravel/vite-plugin-wayfinder`
  regenerates `resources/js/routes/analyses/index.ts` automatically as part
  of the normal Vite build/dev run (`composer dev`); no separate generator
  command.
- No pagination exists anywhere in the codebase yet — this is the first
  page to call Eloquent's `paginate()` and the first to consume Laravel's
  paginator shape on the frontend.

## What We're NOT Doing

- No clip thumbnails or inline video in the list — there is no generated
  thumbnail asset, and rendering a full `<video>` per row is out of scope;
  the clip still only plays on the existing show page.
- No filtering or sorting controls (by status, date range) — PRD only
  requires browsing; newest-first is the only ordering.
- No match-folder grouping — that is roadmap slice S-03
  (`group-clips-by-match`), a separate change.
- No search.
- No infinite scroll / client-side fetch pagination — classic Inertia
  full-page paginate links only.
- No changes to `AnalysisPolicy` itself — its existing `view` rule is
  reused as a query scope, not rewritten or extended.

## Implementation Approach

Add one new route + controller action that scopes `Analysis` to the
authenticated user, orders newest-first, and paginates at 15/page using
Eloquent's `paginate()` — Laravel's paginator already serializes to the
`{ data, links, ... }` shape Inertia needs with no extra plumbing. Render a
new `analyses/index` Inertia page that lists each row as a card (reusing
the existing status/verdict copy from `show.tsx` and the previously-unused
`Badge` component for the status), with paginator-driven prev/next links
and an empty state. Wire two entry points into the existing pages
(`dashboard.tsx`, `show.tsx`) so the page is reachable without typing the
URL.

## Critical Implementation Details

**Paginator shape crossing the Inertia boundary.** `Analysis::query()->...
->paginate(15)` returns a `LengthAwarePaginator`, which Laravel/Inertia
serializes as `{ data: [...], links: [{url, label, active}, ...],
current_page, last_page, ... }` — `links` already includes "Previous"/"Next"
and every numbered page as one flat array (not separate prev/next props).
The frontend renders that array directly as a row of `Link`s (disabling the
one with `active: true` and any entry whose `url` is `null`), rather than
hand-rolling prev/next buttons from `current_page`/`last_page`. Pass the
list rows through `$paginated->through(fn ($analysis) => ...)` so pagination
metadata and row serialization are both applied in one pass.

## Phase 1: Backend — history endpoint

### Overview

Add the `analyses.index` route, the controller action that scopes/paginates
the authenticated user's own analyses, and the Feature test locking
ownership + pagination behavior.

### Changes Required:

#### 1. Route

**File**: `routes/web.php`

**Intent**: Expose the history list under the same `auth`/`verified` group
the other `analyses.*` routes already live in.

**Contract**: `Route::get('analyses', [AnalysisController::class,
'index'])->name('analyses.index');`, added inside the existing `Route::
middleware(['auth', 'verified'])->group(...)` block (placement relative to
`analyses/create` doesn't matter — distinct literal segments can't collide
with `analyses/{analysis}`).

#### 2. Controller

**File**: `app/Http/Controllers/AnalysisController.php`

**Intent**: Return the authenticated user's own analyses, newest first,
paginated, rendered as the new Inertia page. The ownership boundary is the
query scope `where('user_id', $request->user()->id)` — the same rule
`AnalysisPolicy::view()` expresses for a single model, applied here as a
`WHERE` clause instead of a per-row Gate call, since there is no
`$this->authorize()`-style check that scopes a query.

**Contract**: new `public function index(Request $request): Response`
calling `Analysis::query()->where('user_id', $request->user()->id)
->latest()->paginate(15)->through(fn (Analysis $a) =>
$this->serializeListItem($a))`, rendered via `Inertia::render('analyses/
index', ['analyses' => $paginated])`. New private `serializeListItem
(Analysis $analysis): array` returns `id`, `status`, `verdict`, `reasoning`,
`law_reference`, `cannot_assess_reason`, `created_at` (ISO 8601 string via
`->toISOString()`) — a narrower shape than the existing `serialize()` used
by `show`/`status`, which also includes `error_code`/`retryable` that a
list row doesn't act on directly.

#### 3. Feature test

**File**: `tests/Feature/Analyses/BrowseVerdictHistoryTest.php`

**Intent**: Lock the ownership boundary (own analyses visible, another
user's absent), the ordering, the pagination split, and the empty state —
following the class-style/`RefreshDatabase`/`actingAs`/`route()` convention
of `UploadClipTest.php` and `RetryAnalysisTest.php`.

**Contract**: no `tearDown()`/`Cache::flush()` needed — unlike
`UploadClipTest`, this endpoint is a plain `GET` with no
`analyses-upload` throttle middleware, so it can't leak or be leaked on by
the shared rate-limiter state those sibling tests guard against.

### Success Criteria:

#### Automated Verification:

- `composer test` passes (full suite)
- `vendor/bin/pint` passes with no diffs on changed files
- `BrowseVerdictHistoryTest` passes: own analyses visible, another user's
  analysis absent from the response, newest-first ordering, 15/page split
  across 16+ rows, empty response for a user with zero analyses

#### Manual Verification:

- Hit `GET /analyses` while logged in as a user with existing analyses
  (before Phase 2's page exists) and confirm a 200 Inertia response whose
  `props.analyses.data` contains that user's rows only

---

## Phase 2: Frontend — history page and entry points

### Overview

Render the paginated list as a new Inertia page and make it reachable from
the dashboard and from the single-analysis page.

### Changes Required:

#### 1. History page

**File**: `resources/js/pages/analyses/index.tsx`

**Intent**: Render each analysis as a card — date, a `Badge` for `status`,
and the same verdict/outcome copy `show.tsx` already uses per status — each
linking to `analyses.show`. Render the paginator's `links` array as a row
of `Link`s (skip rendering a link when `url` is `null`; mark the `active`
one as current/non-clickable). Render an empty state ("Brak analiz w
historii." plus a link to `analyses.create`) when `data` is empty.

**Contract**: default export `AnalysesIndex({ analyses }: { analyses:
{ data: AnalysisListItem[]; links: { url: string | null; label: string;
active: boolean }[] } })`, where `AnalysisListItem` mirrors
`serializeListItem()`'s shape (`id`, `status`, `verdict`, `reasoning`,
`law_reference`, `cannot_assess_reason`, `created_at`).

#### 2. Dashboard entry point

**File**: `resources/js/pages/dashboard.tsx`

**Intent**: Add a second action next to "Wgraj klip" linking to the new
page, so the history is reachable right after login.

**Contract**: one additional `<Button asChild><Link href={index()}>
Historia</Link></Button>` (import `index` from `@/routes/analyses`),
alongside the existing "Wgraj klip" button.

#### 3. Show-page entry point

**File**: `resources/js/pages/analyses/show.tsx`

**Intent**: Give a user who just finished viewing one analysis a direct way
back to the list, without removing the existing dashboard link.

**Contract**: add a second link "Historia analiz" → `index()` next to the
existing "&larr; Panel" link (both stay — this is "next to", not
"instead of").

### Success Criteria:

#### Automated Verification:

- `composer test` passes (full suite, confirms no backend regression)
- `vendor/bin/pint` passes with no diffs on changed files
- `npx tsc --noEmit` reports no new errors introduced by the new page or the
  two edited pages

#### Manual Verification:

- As a logged-in user with 16+ analyses across different statuses: visiting
  `/analyses` shows 15 cards newest-first, each with a status badge and the
  same verdict wording as the show page, a working "next page" link shows
  the 16th; clicking a card opens that analysis's show page
- As a logged-in user with zero analyses: `/analyses` shows the empty state,
  not an error or a blank page
- As user B: visiting `/analyses` never shows a card belonging to user A
- "Historia" is visible and working from `dashboard.tsx`; "Historia analiz"
  is visible and working from `show.tsx`, alongside the existing "Panel"
  link

---

## Testing Strategy

### Integration Tests:

- `BrowseVerdictHistoryTest` (Phase 1) is the only new automated test file —
  a Feature test is the cheapest layer that actually exercises the
  ownership scope + pagination through a real HTTP request, matching
  `test-plan.md` §1's cost × signal principle and §6.4's established
  ownership-check pattern. No Dusk/e2e layer is added: this is a read-only
  list view, and `test-plan.md` §1 explicitly calls out promoting to e2e
  "because it feels safer" as the anti-pattern to avoid.

### Manual Testing Steps:

1. Create 16+ analyses across at least two statuses for one user (e.g. via
   the existing upload flow or factory/tinker), confirm the list, badges,
   ordering, and pagination described in Phase 2's Manual Verification.
2. Confirm cross-user isolation as a second user.
3. Confirm both new entry-point links.

## References

- Roadmap slice: `context/foundation/roadmap.md` S-02
  (`browse-verdict-history`)
- PRD requirement: `context/foundation/prd.md` FR-004
- Ownership pattern precedent: `app/Http/Controllers/AnalysisController.php`
  (`show`/`status`/`clip`/`retry`), `app/Policies/AnalysisPolicy.php`
- Ownership test precedent: `tests/Feature/Analyses/UploadClipTest.php`,
  `tests/Feature/Analyses/RetryAnalysisTest.php`
- Status/verdict copy precedent: `resources/js/pages/analyses/show.tsx`
- Test rollout cost×signal + anti-pattern guidance:
  `context/foundation/test-plan.md` §1, §6.4

## Progress

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Backend — history endpoint

#### Automated

- [x] 1.1 `composer test` passes (full suite) — 76715de
- [x] 1.2 `vendor/bin/pint` passes with no diffs on changed files — 76715de
- [x] 1.3 `BrowseVerdictHistoryTest` passes (ownership, ordering, pagination, empty state) — 76715de

#### Manual

- [x] 1.4 `GET /analyses` while logged in returns 200 with only that user's rows in `props.analyses.data` — f254765

### Phase 2: Frontend — history page and entry points

#### Automated

- [x] 2.1 `composer test` passes (full suite) — f254765
- [x] 2.2 `vendor/bin/pint` passes with no diffs on changed files — f254765
- [x] 2.3 `npx tsc --noEmit` reports no new errors — f254765

#### Manual

- [x] 2.4 16+ analyses: list shows 15 newest-first with correct badges/copy, pagination to the 16th works, card click opens show page — f254765
- [x] 2.5 Zero analyses: empty state renders, no error — f254765
- [x] 2.6 Cross-user isolation holds for `/analyses` as well as the show/status/clip/retry routes — f254765
- [x] 2.7 "Historia" link works from `dashboard.tsx`; "Historia analiz" link works from `show.tsx` alongside the existing "Panel" link — f254765
