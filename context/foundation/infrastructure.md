---
project: refer-ai
researched_at: 2026-09-20
recommended_platform: Railway
runner_up: Render
context_type: mvp
tech_stack:
  language: php
  framework: laravel 13 (locked v13.32.0)
  runtime: php ^8.4 (local 8.4.8)
---

## Recommendation

**Deploy on Railway.**

Railway builds Laravel with Railpack, with no Dockerfile, and offers volumes, Postgres, Redis and S3-compatible buckets inside the same platform. That fits a solo developer on a 3-week after-hours MVP who chose "minimize cost" and "co-location preferred". Requests can run up to 15 minutes, so the ~30 s Gemini call and the video upload are comfortably inside the limit.

**Deep-dive update (2026-09-20).** The data layer is **SQLite on a Railway Volume** mounted at `/data`, with clips stored on the same volume (no separate database service, no bucket). Cost, from Railway's published unit rates and the research agent's usage assumptions: Hobby is a $5/month minimum commitment and the estimated usage (about $3.40/month) stays under it, so the bill is $5 per billing cycle. A run from 2026-10-01 to 2026-11-04 costs $5, or $10 if it straddles two cycles (cancel before the renewal). Prices exclude VAT. The Free and Trial plans cap volumes at 0.5 GB and restrict outbound network, so Hobby is required. Set a hard usage limit of about $8. Railway is not in the GitHub Student Pack, and no student credits exist.

Note (corrected 2026-09-21): `context/foundation/tech-stack.md` now records `deployment_target: railway` — this was updated when Railway was chosen. The stale `render` value only survives in `context/changes/bootstrap-verification/verification.md` (an earlier, now-superseded snapshot). Render remains the runner-up, and the choice between them was close (see the comparison).

## Platform Comparison

Interview answers used as weights:
- **Persistent connections:** "Yes, if an LLM request counts". The real need is long-running requests (an outbound Gemini call up to ~30 s plus a video upload), not WebSockets or a permanent worker. It was applied as a filter against platforms with short request limits or no PHP runtime.
- **Trade-off:** minimize cost.
- **Familiarity:** none. Nothing was used as a tie-breaker.
- **Geography:** single region.
- **Co-location:** preferred.

Scoring: Pass = 2, Partial = 1, Fail = 0, out of 10. Netlify and Vercel were dropped by the runtime filter (PHP).

| Platform | CLI-first | Managed | Agent docs | Deploy API | MCP | Total |
|---|---|---|---|---|---|---|
| Cloudflare (Containers) | Pass | Partial | Pass | Pass | Pass | 9 |
| Railway | Partial | Pass | Pass | Partial | Pass | 8 |
| Render | Partial | Partial | Pass | Pass | Pass | 8 |
| Fly.io | Pass | Partial | Partial | Pass | Pass | 8 |
| Vercel (dropped) | Pass | Partial | Pass | Pass | Partial | 8 |
| Netlify (dropped) | Partial | Pass | Pass | Partial | Partial | 7 |

All statuses below were checked on 2026-09-20.

- **Cloudflare:** PHP runs only through Containers (GA since 2026-04-13). The community PHP-on-Workers runtime cannot make outbound HTTP, so it cannot call Gemini. Containers need the $5/month paid plan, about $12/month for one warm container (agent estimate), and have an ephemeral disk. D1 and R2 are Worker bindings, so Laravel needs REST/S3 access or a proxy Worker. Highest raw score, but a poor fit once cost and co-location are weighted. Its edge advantage is irrelevant for a single region.
- **Vercel:** no official PHP runtime, only community `vercel-php` or a `Dockerfile.vercel` container whose status is contradictory (changelog says GA on 2026-06-30, docs page still says Beta). Request bodies are capped at 4.5 MB, SQLite does not work in production, and Hobby is non-commercial only. MCP server is beta.
- **Netlify:** no PHP runtime (PHP exists at build time only). Functions are JS/TS or Go. Not viable for this stack. MCP server is beta.
- **Fly.io:** official Laravel support through `fly launch`. Cheapest with SQLite on a volume (about $4–8/month, agent estimate), but Managed Postgres starts at $38/month and is region-limited. Tigris storage is beta. No total request timeout is documented and there is no `fly rollback` (redeploy an old image). Not documented for Laravel 13, and the scanner has a hardcoded PHP 8.1 floor.
- **Render:** PHP is Docker-only. The official Laravel guide targets Laravel 11. About $13/month flat ($7 web service plus $6 Postgres). Object storage is alpha, so videos would need a paid disk (single instance, no zero-downtime deploys) or an external bucket. No CLI rollback, and a dashboard rollback disables auto-deploys.

### Shortlisted Platforms

#### 1. Railway (Recommended)

Railpack detects `composer.json` and `artisan`, uses PHP from `composer.json` (default 8.4, minimum 8.2), builds the Vite assets, and serves the app. Postgres, Redis, volumes and buckets ($0.015/GB-month, free egress) are in the same project. It is the cheapest option with a managed-feeling data layer and needs no Dockerfile. Its weaknesses are dashboard-only rollback and self-managed databases.

#### 2. Render

Matches the current `tech-stack.md` hint. Predictable flat pricing, hosted MCP server with OAuth, deploy hooks and an API for scripted deploys. It loses to Railway because PHP is Docker-only and the official guide is outdated, and because object storage is alpha.

#### 3. Fly.io

Best raw price if SQLite on a volume is acceptable, and strong CLI and MCP. It loses because a managed database is costly, storage is beta, timeouts are undocumented, and it needs the most operational work from a solo developer.

## Anti-Bias Cross-Check: Railway

### Devil's Advocate — Weaknesses

1. Rollback is dashboard-only and limited to image retention (72 h on Hobby). This fails the CLI-first criterion for the operation most worth automating.
2. Railpack runs migrations at every start by default. A bad migration puts the app in a crash loop, and there is no automatic schema rollback.
3. Railway's Postgres is a template you operate yourself, described as "unmanaged", with no HA. Backups are your responsibility.
4. Billing is usage-based (RAM $10/GB-month, egress $0.05/GB). Video playback or a forgotten service can produce surprise bills unless a hard usage limit is set.
5. Railway's docs do not mention Laravel 13. That it works rests on PHP >= 8.2 support (inference).

### Pre-Mortem — How This Could Fail

The MVP ships on Railway in week three. Clips are uploaded to Laravel's default local disk, which is ephemeral, so they survive until the next deploy and then vanish. Users find their history empty, and every verdict refers to a clip that no longer exists. The database is still SQLite from local dev, on an ephemeral disk, so accounts and folders vanish the same way. After a fix, a bad migration ships. Railpack runs it at start, the app crash-loops, and rollback needs the dashboard, which is outside the agent's reach. The 72-hour image window is fine, but the fix takes an evening. The trial account's restricted outbound network blocks the Gemini calls until someone notices. The bill is small, but the MVP's core promise, a private clip history, was broken on day one.

### Unknown Unknowns

- **Uploads:** the container filesystem is ephemeral, and `FILESYSTEM_DISK=local` in `.env.example` writes under `storage/app`, which does not survive a deploy. Store clips on the volume (for example `/data/videos`, through a dedicated `local`-driver disk rooted there). The Hobby volume cap is 5 GB (Trial/Free is 0.5 GB — confirmed live on this project, see `deployment-plan.md` Faza 2). **Corrected 2026-09-21: cap uploads at ~50 MB, not ~90 MB** — inline base64 for the Gemini pipeline adds ~33% overhead on top of the raw file, and `max_input_time` plus phone-upload realities make 90 MB impractical anyway. Because clips are private to the uploader (PRD NFR), serve them through the app, not public URLs. A Railway Bucket (`league/flysystem-aws-s3-v3`, not installed) remains an option if volume space runs out.
- **Database:** sessions, queue and cache all use the `database` driver, so they contend for the one SQLite file. `config/database.php` now sets WAL, `busy_timeout` 5000 and `synchronous` NORMAL (verified on a real file). The volume allows one per service, no replicas, and a short downtime on every redeploy.
- **Seeder at startup:** Railpack's docs say the start script "seeds", but its source (`start-container.sh`) runs `migrate --force`, `storage:link`, `optimize:clear` and `optimize` with no `--seed`, so seeding does not happen (an earlier version of this note assumed it did). `DatabaseSeeder` still creates a fixed `Test User`, so never seed production.
- **Docs conflict (version-driven):** Railway's Laravel guide says php-fpm and Caddy. Railpack's PHP page and source say FrankenPHP, so trust the source and do not copy nginx or php-fpm snippets from older guides.
- **Pre-deploy has no volume:** the pre-deploy command runs in a separate container without the volume and without retry. Do not run SQLite migrations there. Railpack's start script already runs `migrate --force` at runtime, where the volume is mounted.
- **Stale config cache (Railpack issue #719, open):** `config:cache` runs at build time, and the first-boot migrate can read that stale cache and migrate the wrong SQLite file. Set `DB_DATABASE=/data/database.sqlite` as a service variable before the first build, or ship a `start-container.sh` that starts with `config:clear`.
- **PHP limits:** Railpack's `php.ini` sets `max_execution_time=30`, `post_max_size=0`, `upload_max_filesize=0` and `memory_limit=-1`. FrankenPHP may apply wall-clock timers (inference), which puts the ~30 s Gemini call at risk. A big upload can also OOM a 512 MB container. Wrap the Gemini call with `set_time_limit(120)` and an `Http::timeout`, and cap upload size. **Verified 2026-09-21:** `max_input_time` is actually **60**, separate from `max_execution_time` — it caps how long PHP waits to *finish receiving* the request body, so it caps upload time on a slow connection (e.g. ~4 min for 60 MB at 2 Mb/s LTE), not just script execution. Override via a custom `/php.ini` in the repo root (Railpack picks it up; it replaces the whole file, not just the changed keys).
- **Volume ownership:** **verified 2026-09-21** — Railway volumes mount as **root**. `RAILWAY_RUN_UID=0` doesn't reliably fix write permission for the app process; the start script needs an explicit `mkdir`/`chown` step for any directory it writes to (e.g. `/data/videos`), tested once against a real deploy, not assumed.
- **Railpack start-script behavior (verified 2026-09-21, source read directly):** actual order is `migrate --force` → `storage:link` → `optimize:clear` → `optimize`, no seeding despite what some docs imply. Two relevant open Railpack issues at the time of writing: **#555** — `optimize:clear` runs on every start, which clears the cache store on every redeploy (matters if `CACHE_STORE=database` backs rate limiters); **#719** — the first migrate can read a stale `config:cache` from build time (see the stale-config-cache note above). Both are worked around by a custom `start-container.sh` that clears config before migrating and skips the blanket `optimize:clear`.
- **Trial:** the free trial restricts outbound network access until GitHub verification. Use Hobby for anything that calls Gemini.
- **npm:** `.npmrc` sets `ignore-scripts=true`. `npm run build` is an explicit script and should still run, but confirm the Vite build succeeds on Railpack.
- **Logs:** must go to stderr (`LOG_CHANNEL=stderr`).

## Operational Story

- **Preview deploys:** not confirmed in the research. Do not rely on PR previews for the MVP. Verify Railway's PR-environment support before adding it to the workflow.
- **Secrets:** Railway service Variables. `APP_KEY` and the Gemini API key live there and nowhere in the repo. **Verified 2026-09-21 (see `deployment-plan.md`, ustalenie 2):** no CI deploy token is actually needed for this project — auto-deploy uses GitHub's native integration plus Railway's "Wait for CI" gate (deploy is skipped if GitHub Actions doesn't report green within 2 h). If a token is ever needed for something CI-triggered, it should be a scoped **project token** (one environment) in GitHub Secrets, never a full account token. Rotation of any secret is manual: change the variable and redeploy.
- **Rollback:** dashboard only, within 72 h of image retention. There is no CLI rollback. The agent-friendly path is `git revert` plus auto-deploy on merge (`railway redeploy` needs a human to trigger it, not the agent unattended — see Approval below). Database migrations do not roll back automatically. Write reversible migrations. A rollback does not revert the volume. **Corrected 2026-09-21: Railway volume backups need the Pro plan, not Hobby** — this project stays on Trial/Hobby, so **there is no backup mechanism at all** (accepted risk for a hobby-scale MVP; see `context/changes/deployment/runbook.md`). Where backups do exist (on Pro), they're documented as manual, capped at ~50% of volume size, with no CLI/API and undocumented consistency guarantees for a live SQLite file — not something to lean on as the only safety net even if the plan is upgraded later.
- **Deploy verification:** **verified 2026-09-21** — `railway up --ci` returns as soon as the *build* finishes, not after a passing health check; a green CI run and a successful `railway up` are not proof the app is actually healthy in production. This project uses GitHub's native auto-deploy with Railway's "Wait for CI" gate instead (deploy only starts after GitHub Actions reports success), and verifies health separately via `/up` after the deploy settles.
- **Approval:** a human does account creation and GitHub verification, moving to Hobby, setting the hard usage limit, rotating production secrets, dashboard rollback, and deleting a service or database. The agent may run `railway up`, `railway redeploy` and `railway logs` unattended.
- **Logs:** `railway logs` (with `--build` and `-n`) for read-only tailing, or the Railway MCP server (`railway mcp`, CLI >= 5.44, no beta label). Laravel logs go to stderr as JSON.

## Risk Register

| Risk | Source | Likelihood | Impact | Mitigation |
|---|---|---|---|---|
| Rollback is dashboard-only and time-limited | Devil's advocate | M | M | Use `git revert` plus auto-deploy. Keep migrations reversible. Note the 72 h window. |
| Bad migration crash-loops the app at start | Devil's advocate | M | H | Write reversible migrations. Snapshot the volume before risky deploys. Migrations run in the start script, not pre-deploy (no volume there). |
| SQLite on one volume: no HA, brief downtime per redeploy | Devil's advocate | M | M | Accept for MVP scale (measured 2026-09-21: ~11 s downtime per redeploy). **Corrected 2026-09-21: no backup exists** — Railway volume backups need Pro (not this project's plan), and a custom snapshot command was judged too much overhead for a hobby project. Downtime is accepted; permanent data loss from a volume failure is also accepted (see runbook). |
| Usage-based billing surprises | Devil's advocate | L | M | Set a hard usage limit on day one. (Corrected 2026-09-21: clips live on the Railway volume alongside the SQLite file, not in a bucket — there is no bucket in this architecture. The original wording contradicted the volume-only decision above.) |
| Laravel 13 not named in Railway docs | Devil's advocate | L | M | Deploy a blank Laravel 13 app first and confirm the Railpack build. |
| Clips lost on deploy (ephemeral disk) | Pre-mortem | H | H | Store clips under `/data` on the volume. Run the persistence check in Getting Started before building features. |
| Data lost on SQLite in ephemeral disk | Pre-mortem | H | H | Mount a volume at `/data` and set `DB_DATABASE=/data/database.sqlite` before the first deploy. |
| Trial network limits block Gemini | Pre-mortem | M | H | Move to Hobby before testing the verdict flow. |
| Seeder creates a test account | Unknown unknowns | L | M | Source shows no startup seeding. Never run `DatabaseSeeder` in production. |
| Docs conflict on the web server (php-fpm vs FrankenPHP) | Unknown unknowns | M | L | Check the build log. Avoid pasted server configs. |
| `ignore-scripts=true` breaks the asset build | Unknown unknowns | L | M | Check the first Railway build log. |
| Railway VM/sandbox pricing is beta | Research finding | L | L | Not used by this app. |
| Trial and Free plans are not viable for an always-on app | Research finding | M | M | Use Hobby ($5/month with $5 credit) once the app needs it. **Corrected 2026-09-21:** in practice this project runs fine on **Trial** for the infra/deploy scope actually built (no Gemini calls yet — Trial's outbound-network restriction only matters once something calls out to Gemini). Upgrade to Hobby is deferred until that work resumes, not done pre-emptively. |
| Cost figures are agent estimates | Research finding | M | L | Re-check after the first month's bill. |
| PHP version mismatch (`composer.json` `^8.3`, lock needs 8.4.1+) | Research finding | H | H | Fixed 2026-09-20: `composer.json` is now `^8.4` and the lock is regenerated. |
| Stale config cache makes the first migrate hit the wrong SQLite file (Railpack #719) | Research finding | M | H | Set `DB_DATABASE` before the first build, or use a custom `start-container.sh` with `config:clear` first. |
| Gemini call cut by `max_execution_time=30` under FrankenPHP | Research finding | M | H | `set_time_limit(120)` around the call and an `Http::timeout`. Test a real 30 s call. |
| Two billing cycles ($10 instead of $5) | Research finding | M | L | Upgrade to Hobby close to the start and cancel before the renewal. Set a hard usage limit of about $8. |

## Getting Started

Checked against the pinned stack (Laravel v13.32.0, PHP 8.4.8 locally, `^8.4` required) and Railpack's current PHP docs and source. Do not use `composer dev` (`php artisan dev`) or the old `concurrently` workflow on Railway. That is a local development command.

1. Already done in this repo (2026-09-20): `composer.json` requires `^8.4` with a regenerated lock, `bootstrap/app.php` calls `trustProxies(at: '*')`, and `config/database.php` sets WAL, `busy_timeout` 5000 and `synchronous` NORMAL for SQLite.
2. Create a Railway project on the Hobby plan and deploy from the GitHub repository (or `railway init` then `railway up`). Add a Volume to the web service, mounted at `/data`. Generate a public domain under Networking. Set a hard usage limit of about $8.
3. Set variables before the first build: `APP_KEY` (from `php artisan key:generate --show`), `APP_ENV=production`, `APP_URL=https://<your-domain>`, `APP_DEBUG=false`, `DB_CONNECTION=sqlite`, `DB_DATABASE=/data/database.sqlite`, `LOG_CHANNEL=stderr`, `LOG_STDERR_FORMATTER=\Monolog\Formatter\JsonFormatter`. Leave `RAILPACK_SKIP_MIGRATIONS` unset, so the start script runs the migrations. Do not add a pre-deploy command for SQLite, and do not seed.
4. Point a dedicated filesystem disk for clips at `/data/videos` and create the directory on start. Cap upload size at about 50 MB (corrected 2026-09-21, was 90 MB) and raise the PHP upload limits to match.
5. Check persistence before building features: create one user and upload one small test file, then redeploy (for example by changing a variable) and confirm both still exist. Then check the build log for the PHP version (8.4) and the Vite build, and run one real 30 s Gemini call.

## Out of Scope

The following were not evaluated in this research:
- Docker image configuration
- CI/CD pipeline setup
- Production-scale architecture (multi-region, HA, DR)
