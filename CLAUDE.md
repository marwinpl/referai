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

## 10xDevs AI Toolkit - Module 3, Lesson 4 (E2E Tests)

**For E2E tests, use the two M3L4 skills in this order:**

1. **`/10x-e2e-setup`** — one-time setup: Playwright config (`webServer`,
   auth `setup` project, `storageState`), a green seed test, and `context/foundation/test-stack.md`.
2. **`/10x-e2e`** — the per-risk loop: risk → explore the running app with
   `playwright-cli` → generate → review against the five anti-patterns →
   re-prompt by name → verify with a deliberate break.

The skills' `references/` carry the full rules, anti-patterns, seed pattern, and
prompt-template.

A few hard rules that hold even before you invoke the skill:

- **Locators:** `getByRole` / `getByLabel` / `getByText` first; `getByTestId`
  only when accessibility attributes are ambiguous. Never CSS selectors, XPath,
  or DOM structure.
- **Never `page.waitForTimeout()`.** Wait for state: `toBeVisible()`,
  `waitForURL()`, `waitForResponse()`.
- **Test independence + cleanup.** Each test runs standalone — its own setup,
  action, assertion, and cleanup; unique ids (timestamp suffix) so parallel runs
  and re-runs don't collide.

Two boundaries to keep straight:

- **DOM (snapshot) is the default.** Vision (`--caps=vision`) is a supplement for
  visual-only risks (layout, z-index, animation); for pixel regression prefer
  deterministic tools (`toHaveScreenshot`, Argos, Lost Pixel). VLM model
  selection/cost is a debugging topic (Lesson 5), not testing.
- **A red test is a signal, not a chore.** A changed selector → update the
  locator in a reviewed diff. A changed business behavior → the test caught a
  bug; never edit the assertion to match it. Fixing failing tests is Lesson 5.

<!-- END @przeprogramowani/10x-cli -->
