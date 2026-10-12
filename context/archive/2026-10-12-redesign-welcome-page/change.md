---
change_id: redesign-welcome-page
title: Replace the public "/" page's Laravel starter mockup with a real ReferAI page
status: archived
created: 2026-10-12
updated: 2026-10-12
archived_at: 2026-10-12T13:13:07Z
---

## Notes

Opened via `/10x-ui`. chce zmodyfikować wygląd strony głównej, bo teraz
wyświetla się tam jakiś mockup a chce tam stronę dashboarda.

**Target view**: `resources/js/pages/welcome.tsx` (route `home`, `/`,
public — unauthenticated and authenticated visitors both land here
today). Confirmed with the user via AskUserQuestion: this is the public
`/` page, not the authenticated `/dashboard` page (`dashboard.tsx`),
which is a separate, also-still-placeholder view out of scope for this
change.

**Token source**: `resources/css/app.css` — Tailwind v4 + shadcn/ui
variant already set up correctly (`:root`/`.dark` values published
through `@theme`/`@theme inline`; full semantic palette already defined
— primary/secondary/muted/accent/destructive/card/border/ring/sidebar).
This is the "fresh starter with a dead token file" case: the tokens and
`resources/js/components/ui/` already exist and are used elsewhere in
the app (e.g. `resources/js/pages/analyses/index.tsx`), but
`welcome.tsx` reads none of them.

**Pre-audit findings** (hardcoded-value scan on `welcome.tsx`):
- 28 hits — every colour is a literal hex (`#FDFDFC`, `#1b1b18`,
  `#19140035`, `#f53003`, …), several literal `rgba(...)` shadows, and
  arbitrary px/rem sizes (`text-[13px]`, `leading-[20px]`).
- Zero imports from `@/components/ui` — no shared Button/Card, just raw
  `<a>`/`<div>` with hand-built classes.
- Content is 100% Laravel/Laracasts boilerplate ("Let's get started",
  docs/Laracasts links, "Deploy now" → cloud.laravel.com, the animated
  Laravel wordmark SVG) — has nothing to do with ReferAI.
- Agent rules (`CLAUDE.md`, `AGENTS.md`) carry no UI guidance yet and no
  rule that invites one-off values — nothing to fix there, but the
  "Make it stick" rule this change adds will be the first one.

**What "dashboard page" means here** — still open, to resolve in
`/10x-plan`: whether an authenticated visitor hitting `/` should see
real ReferAI content inline (recent analyses / quick upload, i.e.
merging into what `/dashboard` is meant to become) or redirect to
`/dashboard`, and what an unauthenticated visitor should see instead of
the Laravel starter copy. `dashboard.tsx` itself is also unmodified
placeholder content (`PlaceholderPattern` blocks) — not a source to copy
from as-is.
