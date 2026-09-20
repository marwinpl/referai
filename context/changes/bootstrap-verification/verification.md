---
bootstrapped_at: 2026-09-19T16:47:17Z
starter_id: laravel
starter_name: Laravel
project_name: refer-ai
language_family: php
package_manager: composer
cwd_strategy: subdir-then-move
bootstrapper_confidence: verified
phase_3_status: ok
audit_command: "null"
---

## Hand-off

```yaml
starter_id: laravel
package_manager: composer
project_name: refer-ai
hints:
  language_family: php
  team_size: solo
  deployment_target: render
  ci_provider: github-actions
  ci_default_flow: auto-deploy-on-merge
  bootstrapper_confidence: verified
  path_taken: standard
  quality_override: false
  self_check_answers: null
  has_auth: true
  has_payments: false
  has_realtime: false
  has_ai: true
  has_background_jobs: false
```

## Why this stack

Solo developer, ~3-week after-hours MVP budget, web-app product type. Laravel
is the verified recommended default for `(web, php)` and the user's explicit
preference — Laravel's ecosystem supports an Inertia + React/Vue TypeScript
frontend directly, matching the requested "Laravel with a TypeScript frontend
via Inertia" shape without a separate API service. Eloquent ORM covers the
match-folder CRUD (FR-005–FR-008) and the core clip/verdict history (FR-004)
without extra tooling. Auth (FR-001) and AI-generated verdicts (FR-003) are in
scope per PRD FRs; payments, realtime, and background jobs are not. Cloudflare
Pages was considered but is incompatible (no PHP runtime on Workers), so
deployment lands on Render — a stack-compatible alternative from the starter's
deployment defaults. CI runs on GitHub Actions with auto-deploy-on-merge.

## Pre-scaffold verification

| Signal             | Value                              | Severity | Notes                              |
| ------------------- | ----------------------------------- | -------- | ------------------------------------ |
| npm package        | not run                            | n/a      | `hints.language_family` is `php`, not `js` — no npm-distributed CLI in play |
| GitHub repo        | not run                            | n/a      | `docs_url` (`https://laravel.com/docs`) is not a `github.com/<owner>/<repo>` URL — no recency signal available |

## Scaffold log

**Resolved invocation**: `composer create-project laravel/laravel .bootstrap-scaffold --no-interaction --prefer-dist`
**Strategy**: subdir-then-move
**Exit code**: 0
**Files moved**: 24 top-level entries (`AGENTS.md`, `app/`, `artisan`, `bootstrap/`, `composer.json`, `composer.lock`, `config/`, `database/`, `package.json`, `phpunit.xml`, `public/`, `README.md`, `resources/`, `routes/`, `storage/`, `tests/`, `vendor/`, `vite.config.js`, `.editorconfig`, `.env`, `.env.example`, `.gitattributes`, `.gitignore`, `.npmrc`)
**Conflicts (.scaffold siblings)**: CLAUDE.md
**.gitignore handling**: moved silently (cwd had no pre-existing `.gitignore`)
**.bootstrap-scaffold cleanup**: deleted

## Post-scaffold audit

**Tool**: skipped — no built-in audit tool for php
**Recommended external tool**: Roave's `security-advisories` Composer plugin, or `local-php-security-checker`

(Note: `composer create-project` itself ran an informational advisory check during install — "No security vulnerability advisories found" — but this is Composer's own install-time check, not the Step 3 audit slot, and is logged here for completeness only.)

## Hints recorded but not acted on

| Hint                       | Value                              |
| -------------------------- | ----------------------------------- |
| bootstrapper_confidence    | verified                            |
| quality_override           | false                               |
| path_taken                 | standard                            |
| self_check_answers         | null                                |
| team_size                  | solo                                |
| deployment_target          | render                              |
| ci_provider                | github-actions                      |
| ci_default_flow            | auto-deploy-on-merge                |
| has_auth                   | true                                 |
| has_payments               | false                                |
| has_realtime                | false                                |
| has_ai                     | true                                 |
| has_background_jobs        | false                                |

## Next steps

Next: a future skill will set up agent context (CLAUDE.md, AGENTS.md). For now, your project is scaffolded and verified — happy hacking.

Useful manual steps in the meantime:
- `git init` (if you have not already) to start your own repo history.
- Review the `CLAUDE.md.scaffold` sibling and decide which version to keep — your existing `CLAUDE.md` (this lesson's project instructions) was preserved as-is; Laravel's starter `CLAUDE.md` landed alongside it as `.scaffold`.
- Address audit findings per your project's risk tolerance — consider adding Roave's `security-advisories` Composer plugin or running `local-php-security-checker` periodically since PHP has no built-in audit tool in v1.
