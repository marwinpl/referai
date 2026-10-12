# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Laravel 13 / PHP 8.4+ app (`refer-ai`), SQLite, Vite 8 + Tailwind 4. Stack rationale: @context/foundation/tech-stack.md

## Commands
- `composer setup` — one-shot install: deps, `.env`, key, migrate, `npm install --ignore-scripts`, build
- `composer dev` — runs `php artisan dev` (Laravel 13 built-in, not the old `concurrently` script), with `PHP_INI_SCAN_DIR` pointed at `php.d/` so the built-in server picks up `php.d/local-dev.ini`'s upload-size overrides (see Gotchas)
- `composer test` — clears config cache, then `php artisan test`. Always use this instead of bare `phpunit`, or a cached config leaks into tests
- `vendor/bin/pint` — formatter, Laravel preset defaults. No composer script or `pint.json` exists

## Gotchas
- `.npmrc` sets `ignore-scripts=true`. Install with `npm install --ignore-scripts`; don't rely on npm lifecycle scripts
- Session, queue and cache all use the `database` driver. Run `php artisan migrate` before starting the app or a worker
- Tests use in-memory SQLite (`phpunit.xml`), so they never touch `database/database.sqlite`
- Tests are PHPUnit class-style (`test_*` methods), not Pest
- `php artisan serve`'s built-in server inherits whatever `upload_max_filesize`/`post_max_size` your local PHP install's own `php.ini` has — typically far below the 50MB clip limit `StoreAnalysisRequest` validates against (Homebrew's default `upload_max_filesize` is 2M), so an upload over that fails as a raw `PostTooLargeException` before Laravel ever sees the request. `composer dev` fixes this via `php.d/local-dev.ini` (loaded additively through `PHP_INI_SCAN_DIR`, not a full `php.ini` swap). Running `php artisan serve` directly (bypassing `composer dev`) skips that override — prefix it the same way: `PHP_INI_SCAN_DIR=":${PWD}/php.d" php artisan serve`. The repo-root `php.ini` is a *different* file — Railway/Railpack's full production `php.ini`, not used locally at all

## UI
- Tokens live in `resources/css/app.css` (`:root`/`.dark` → `@theme`). No
  literal colours or arbitrary values in views — use tokens.
- Shared components live in `resources/js/components/ui/` — check there, or
  run `npx shadcn add <name>`, before building a new primitive.
- `tests/Browser/WelcomeAndDashboardStatesTest.php` is the visual gate for
  `welcome.tsx`/`dashboard.tsx`: default/hover/focus-visible at desktop and
  mobile widths, plus dashboard's empty/populated states.

<!-- BEGIN @przeprogramowani/10x-cli -->

## 10xDevs AI Toolkit - Module 4, Lesson 5 (DDD Modernisation)

Surface the domain the legacy code never named, then use it as input for the next cycle.

```
domain distillation -> invariant aggregate / anti-corruption layer -> /10x-shape -> /10x-roadmap -> /10x-research -> /10x-plan
```

### Task Router - Where to start

| Skill / prompt | Use it when |
| --- | --- |
| `/10x-domain-distillation` | One-run domain map. It writes the ubiquitous language with its sources, Core/Supporting/Generic subdomains, invariants and whether the code enforces them, model-vs-code drift, and a fix-first ranking to `context/domain/domain-distillation.md`, plus `context/domain/glossary.md`. Use `--replace` to refresh; the previous run moves to `context/archive/`. |
| `m4l5-1-domain-distillation` | The same distillation as a single prompt, run step by step. |
| `m4l5-2-invariant-aggregate-refactor` | A core business rule is enforced in many places or not at all. Plans a guardian aggregate that owns it. |
| `m4l5-3-anti-corruption-layer` | An external dependency leaks into the domain. Plans an Anti-Corruption Layer around it. |
| `/10x-shape` -> `/10x-roadmap` -> `/10x-research` -> `/10x-plan` | Feeding the `context/domain/` artifacts into the next cycle. |

### Hard rules

- **Discover the domain; don't assume it.** Start with no entity names, aggregates or paths, and cite where every term comes from (a document or the code).
- **Produce a map or a plan, not code.** These artifacts don't modify production code; the change happens later through `/10x-plan` -> `/10x-implement`.
- **Use the glossary's terms.** Once `context/domain/glossary.md` exists, use its terms in code, plans and conversations, and avoid the names it marks "don't call it".

<!-- END @przeprogramowani/10x-cli -->
