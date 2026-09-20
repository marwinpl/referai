---
starter_id: laravel
package_manager: composer
project_name: refer-ai
hints:
  language_family: php
  team_size: solo
  deployment_target: railway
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
---

## Why this stack

Solo developer, ~3-week after-hours MVP budget, web-app product type. Laravel
is the verified recommended default for `(web, php)` and the user's explicit
preference — Laravel's ecosystem supports an Inertia + React/Vue TypeScript
frontend directly, matching the requested "Laravel with a TypeScript frontend
via Inertia" shape without a separate API service. Eloquent ORM covers the
match-folder CRUD (FR-005–FR-008) and the core clip/verdict history (FR-004)
without extra tooling. Auth (FR-001) and AI-generated verdicts (FR-003) are in
scope per PRD FRs; payments, realtime, and background jobs are not. Cloudflare
Pages was considered but is incompatible (no PHP runtime on Workers). The
starter's deployment default was Render; the later platform research
(`context/foundation/infrastructure.md`, 2026-09-20) replaced it with Railway,
which builds Laravel without a Dockerfile and keeps SQLite and uploaded clips on
a persistent volume at the lowest cost (about $5 per billing cycle). CI runs on
GitHub Actions with auto-deploy-on-merge.
