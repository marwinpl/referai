# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Laravel 13 / PHP 8.4+ app (`refer-ai`), SQLite, Vite 8 + Tailwind 4. Stack rationale: @context/foundation/tech-stack.md

## Commands
- `composer setup` — one-shot install: deps, `.env`, key, migrate, `npm install --ignore-scripts`, build
- `composer dev` — runs `php artisan dev` (Laravel 13 built-in, not the old `concurrently` script)
- `composer test` — clears config cache, then `php artisan test`. Always use this instead of bare `phpunit`, or a cached config leaks into tests
- `vendor/bin/pint` — formatter, Laravel preset defaults. No composer script or `pint.json` exists

## Gotchas
- `.npmrc` sets `ignore-scripts=true`. Install with `npm install --ignore-scripts`; don't rely on npm lifecycle scripts
- Session, queue and cache all use the `database` driver. Run `php artisan migrate` before starting the app or a worker
- Tests use in-memory SQLite (`phpunit.xml`), so they never touch `database/database.sqlite`
- Tests are PHPUnit class-style (`test_*` methods), not Pest

<!-- BEGIN @przeprogramowani/10x-cli -->

## 10xDevs AI Toolkit - Module 4, Lesson 2 (Project Map)

Get up to speed in an unfamiliar or legacy repo from evidence, not from directory trees: **Wide Scan first, Deep Focus later.**

```
git history + dependency graph + contributors -> context/map/repo-map.md -> focused /10x-research
```

### Task Router - Where to start

| Skill / prompt | Use it when |
| --- | --- |
| `/10x-repo-map` | One-run Project Map. It ranks business capabilities by criticality × buzz, keeps its evidence in `context/map/evidence/`, and writes `context/map/repo-map.md` with risk zones, a first-day reading list and explicit unknowns. Use `--replace` to refresh; the previous run moves to `context/archive/`. |
| `m4l2-1-territory-git-history` -> `m4l2-2-structure-dependency-cruiser` -> `m4l2-3-contributors-git` -> `m4l2-repo-map-synthesis` | The same map built step by step, one artifact at a time, so you can see what each evidence source adds. |
| `/10x-research` | A question about one feature or area. The map covers breadth and takes no target; depth belongs to research. |

### Hard rules

- **Let tools collect evidence outside the context window.** Use git, the forge and graph tools to gather data, then interpret only their condensed output. Never read the repo file by file.
- **Exclude the noise.** Leave out lockfiles, generated code, bulk formatting commits, bot commits and agent-authored commits when ranking activity.
- **Unknowns are part of the map.** Mark what the evidence can't show as unknown instead of filling the gap with a guess.

<!-- END @przeprogramowani/10x-cli -->
