# Runbook — Local development

> Operational reference for engineers working on Catalyst Engine locally.
> Keep this short, accurate, and current. The first-run setup script
> (`scripts/setup.sh`) is the canonical onboarding path — this document
> explains the rationale and shows how to debug when something goes wrong.

---

## 1. The two-SPA local layout

In Phase 1 the platform ships **two browser SPAs** that talk to the **same Laravel API**:

| App     | Vite port | Default URL             |
| ------- | --------- | ----------------------- |
| `main`  | 5173      | `http://127.0.0.1:5173` |
| `admin` | 5174      | `http://127.0.0.1:5174` |
| `api`   | 8000      | `http://127.0.0.1:8000` |

**Always browse the SPAs at `http://127.0.0.1:<port>`, never `http://localhost:<port>`.** Sign-in from `http://localhost:5174` fails locally with "Something went wrong" (seen 2026-11-14, AH-121 admin trial); `127.0.0.1` works. `localhost` is not one of the origins and hosts the cookie and CORS settings below are written for (`FRONTEND_*_URL`, `SANCTUM_STATEFUL_DOMAINS` list `127.0.0.1:<port>` entries). Cause not diagnosed further; local dev only.

In production the two SPAs live on `app.catalystengine.com` and `admin.catalystengine.com`. **Hosts isolate cookies in production**; Phase 1 local dev needs explicit help because **browsers do NOT isolate cookies by port** — both Vite dev servers share the `127.0.0.1` origin from the cookie jar's perspective.

---

## 2. Cookie isolation in local dev

To stop the two SPAs from clobbering each other's session cookies, the API uses **distinct cookie names per guard**:

| Guard       | SPA   | Cookie name              | XSRF cookie name           |
| ----------- | ----- | ------------------------ | -------------------------- |
| `web`       | main  | `catalyst_main_session`  | `XSRF-TOKEN` (shared name) |
| `web_admin` | admin | `catalyst_admin_session` | `XSRF-TOKEN` (shared name) |

The `catalyst_main_session` name is the default — set in `config/session.php` and reachable via `SESSION_COOKIE`. The admin override is applied at runtime by [`UseAdminSessionCookie`](../../apps/api/app/Modules/Identity/Http/Middleware/UseAdminSessionCookie.php), which is **registered globally** in `bootstrap/app.php` so it executes before Sanctum's stateful injection (the thing that triggers `StartSession`).

The middleware fires under **two** conditions:

1. **Path-based** — any request whose path starts with `api/v1/admin/`. Every admin-side controller lives under that prefix by convention.
2. **Origin-based for the Sanctum CSRF preflight** — `GET /sanctum/csrf-cookie` is a top-level Sanctum route, _not_ under the admin prefix. When the request's `Origin` (or `Referer`, as a fallback) matches `FRONTEND_ADMIN_URL`, the middleware still flips to the admin session cookie. Without this widening, an admin-SPA preflight would store the CSRF token in the _main_ session, and the follow-up `POST /api/v1/admin/auth/login` (which runs under the _admin_ session) would 419 every time. The Sprint 3 Chunk 6 review has the full root-cause writeup.

Everything else flows through with `catalyst_main_session`.

> **Note about XSRF-TOKEN cookie sharing**: Sanctum uses a single `XSRF-TOKEN` cookie name regardless of guard. The _value_ is bound to the session that created it (Laravel CSRF tokens are stored _in the session_), so the per-guard session-cookie split also means a per-guard CSRF-token split — even though the cookie _name_ is shared. The CSRF preflight must therefore land on the right session for the SPA making the call, which is exactly what the origin-based middleware rule above ensures. ~~In production each subdomain gets its own `XSRF-TOKEN` cookie naturally and the rule becomes a no-op.~~ **Corrected 2026-12-09 (PL-8 Part P):** that sentence is wrong when `SESSION_DOMAIN` is the parent domain (staging and production): the API then writes ONE `XSRF-TOKEN` cookie on the parent domain, shared by main and admin. They survive it only because both fetch a fresh token before every write (`packages/api-client/src/http.ts`). Giving them their own names is tech-debt row 171. The client portal has its own name, `PORTAL-XSRF-TOKEN`, and its own domain setting `PORTAL_COOKIE_DOMAIN` (PL-8 Part P).

---

## 3. Session domain by environment

| Environment | `SESSION_DOMAIN` value        | Why                                                                                      |
| ----------- | ----------------------------- | ---------------------------------------------------------------------------------------- |
| Local       | unset (`null`)                | Cookie binds to the request host (`127.0.0.1`). Distinct cookie names handle isolation.  |
| Staging     | `.staging.catalystengine.com` | Both `app.staging.*` and `admin.staging.*` need to read each others' cookies — same name |
| Production  | `.catalystengine.com`         | Same logic as staging                                                                    |

The two-SPA isolation in production happens via the host axis, not the cookie name. The cookie name override is therefore harmless in those environments — you can leave the global middleware enabled.

---

## 4. Stateful domains (CORS + Sanctum)

Two env variables drive the trust boundary:

```env
# config/cors.php — origins allowed to make CORS requests
FRONTEND_MAIN_URL=http://127.0.0.1:5173
FRONTEND_ADMIN_URL=http://127.0.0.1:5174
FRONTEND_EXTRA_ORIGINS=

# config/sanctum.php — origins that get session cookies attached
SANCTUM_STATEFUL_DOMAINS=localhost,127.0.0.1,127.0.0.1:5173,127.0.0.1:5174
```

If you change ports (e.g., add a Storybook server on 6006), update **both** lists. CORS misconfiguration shows up as preflight 403; Sanctum stateful misconfiguration shows up as session not being attached (login appears to "succeed" but the next request is unauthenticated).

---

## 5. Debugging auth issues locally

1. **Open DevTools → Application → Cookies → `http://127.0.0.1`.** You should see the cookie that matches the SPA you're using:
   - main SPA logged in → `catalyst_main_session`, `XSRF-TOKEN`
   - admin SPA logged in → `catalyst_admin_session`, `XSRF-TOKEN`

2. **If logging in to one SPA logs you out of the other**, the cookie isolation broke. Check:
   - The middleware `App\Modules\Identity\Http\Middleware\UseAdminSessionCookie` is still in `bootstrap/app.php` as a global `prepend(...)` (not just an alias).
   - The admin SPA's API base URL begins with `/api/v1/admin/`. If it doesn't, the middleware never fires and the admin session uses the main cookie.

3. **If the SPA receives a 419 (`CSRF token mismatch`)** on the first POST after login:
   - Confirm the SPA fetches `GET /sanctum/csrf-cookie` before the POST.
   - Confirm the SPA sends the `X-XSRF-TOKEN` header on the POST.
   - In Vite, `axios.defaults.withCredentials = true`.
   - For the **admin SPA specifically**, confirm `FRONTEND_ADMIN_URL` matches the actual admin Vite origin. The CSRF preflight is origin-detected: if `Origin: http://127.0.0.1:5174` doesn't match the configured admin URL, the preflight lands on the main session and the admin login POST 419s every time. See §2.

4. **If the SPA receives a 401 unexpectedly after login**:
   - Confirm `SANCTUM_STATEFUL_DOMAINS` includes the SPA's exact `host:port`.
   - Confirm the SPA sends `withCredentials: true` so the session cookie comes back.

5. **If `php artisan route:list` shows zero auth routes**, the `IdentityServiceProvider` isn't booted. Check `bootstrap/providers.php`.

6. **If `pnpm test` works but `php artisan migrate` fails** with a port-mismatch error, your local `apps/api/.env` was regenerated by `scripts/setup.sh` from the example without your custom ports. Copy `DB_PORT` / `REDIS_PORT` from your root `.env` (or the docker-compose file) into `apps/api/.env`.

---

## 6. MinIO (S3-compatible storage) — Sprint 3 Chunk 1

The Creators module uses four named Laravel disks backed by MinIO in
local dev:

| Disk           | Bucket               | Visibility | Purpose                                                  |
| -------------- | -------------------- | ---------- | -------------------------------------------------------- |
| `media`        | `catalyst-media`     | private    | Avatars, portfolio uploads, anything served via API auth |
| `media-public` | `catalyst-public`    | public     | Public assets (avatars served via CDN; future use)       |
| `contracts`    | `catalyst-contracts` | private    | Signed master contracts (Sprint 4+)                      |
| `exports`      | `catalyst-exports`   | private    | GDPR exports + per-agency archives (Sprint 14)           |

The new MinIO disk is named `media-public` (NOT `public`) to avoid
colliding with Laravel's default `public` disk. The collision would
silently re-route any `Storage::disk('public')` consumer to S3 — which
breaks Sprint 1 features that legitimately use the local-filesystem
`public` disk. See [`docs/reviews/sprint-3-chunk-1-review.md`](../reviews/sprint-3-chunk-1-review.md)
"D-pause-5" for the rationale.

### 6.1 Bootstrap (one-time)

Local-dev uses the `minio/mc` CLI in a sidecar container to create the
four buckets once on first `docker compose up`:

```bash
docker compose run --rm mc \
  mb \
  catalyst/catalyst-media \
  catalyst/catalyst-public \
  catalyst/catalyst-contracts \
  catalyst/catalyst-exports
```

The `media-public` bucket is then made publicly readable:

```bash
docker compose run --rm mc anonymous set download catalyst/catalyst-public
```

### 6.2 Connection settings

The Laravel disks read from these env vars (defaults wired in
`apps/api/.env.example`):

```env
AWS_ACCESS_KEY_ID=catalyst-local
AWS_SECRET_ACCESS_KEY=catalyst-local-secret
AWS_DEFAULT_REGION=us-east-1
AWS_ENDPOINT_URL=http://minio:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
AWS_BUCKET_MEDIA=catalyst-media
AWS_BUCKET_PUBLIC=catalyst-public
AWS_BUCKET_CONTRACTS=catalyst-contracts
AWS_BUCKET_EXPORTS=catalyst-exports
```

If the API runs OUTSIDE docker (e.g. via `php artisan serve` against a
dockerised MinIO), set `AWS_ENDPOINT_URL=http://127.0.0.1:9000` instead.

### 6.3 Troubleshooting

- **`PutObject failed: SignatureDoesNotMatch`**: clock skew between
  the API container and MinIO. `docker compose restart` fixes it
  (re-syncs container clocks).
- **`The specified bucket does not exist`**: run the bootstrap step
  above; check the bucket actually exists with
  `docker compose run --rm mc ls catalyst/`.
- **Avatar uploads succeed but the SPA can't load them**: the SPA
  fetches via authenticated API proxy, NOT via direct MinIO URL.
  Avatars live on the `media` (private) disk by design — see
  `app/Modules/Creators/Services/AvatarUploadService.php`.

---

## 7. Queue worker

Several async features dispatch jobs to a queue rather than running
inline. Bulk creator-invitation (`/creator-invitations/bulk`) is the
most visible example; the hybrid-completion saga that powers the
creator wizard's vendor-gated steps (KYC / payout / contract) also
dispatches saga jobs. **Local dev must run a worker** or these flows
appear to hang on the initial `queued` status with 0% progress.

### 7.1 Default driver

`apps/api/.env.example` sets `QUEUE_CONNECTION=redis`. The fallback in
`config/queue.php` is `database`. Both require a worker process —
neither runs jobs inline.

Two surfaces bypass this for automated tests:

- `apps/api/phpunit.xml` overrides `QUEUE_CONNECTION=sync` → Pest
  dispatches synchronously.
- Playwright specs that exercise async flows call
  `setQueueMode(request, 'sync')` via the chunk-6.1 helper-token
  middleware → E2E bypass too.

This is why the test suites stay green even when no worker is running
locally. The runtime gap only shows up when a human drives the SPA
against a real (non-sync) queue.

### 7.2 Running the worker

`pnpm dev` from the repo root spawns a worker alongside the API + SPAs
via `concurrently` (process labelled `queue` in the multiplexed output).
To run a worker standalone (e.g. when iterating on the API without the
SPAs):

```bash
cd apps/api && php artisan queue:work --memory=768
```

> **Worker memory (AH-004).** `ProcessPortfolioImageJob` decodes full-resolution
> portfolio images (up to `PortfolioImageProcessor::MAX_MEGAPIXELS` = 50 MP). A
> near-cap decode needs well over the default 128 MB, so the worker is launched
> with `--memory=768`. This is the production counterpart of the `composer test`
> `-d memory_limit=512M` pin: the **test ceiling and the cap are a matched pair**
> (see `docs/reviews/ah-004-portfolio-overhaul-plan.md` §6). If `MAX_MEGAPIXELS`
> is ever raised toward 100 MP, both the test pin and this `--memory` value must
> rise to ~1 GB+ **together** — and any production process manager (supervisor /
> container / Horizon) must size the worker container the same way.

### 7.3 Symptom of a missing worker

Any tracked-job-driven flow stays on the initial `queued` status
indefinitely. The bulk-invite UI surfaces this as a "Queued — waiting
to start / 0% complete" card that never advances.

If you see this:

1. Confirm the `queue` line is present in your `pnpm dev` output.
2. If you started the API standalone, open a second terminal and run
   `php artisan queue:work` from `apps/api`.
3. The pending `TrackedJob` row drains within seconds and the SPA's
   next 3-second poll cycle picks up the terminal status.

### 7.4 Restart on Job-class changes

Workers resolve Job classes at boot and cache them. After editing any
class under `apps/api/app/Modules/*/Jobs/`, restart the worker (Ctrl-C
→ re-run). For the `pnpm dev` workflow, stopping and restarting
`pnpm dev` restarts the worker along with the rest of the stack.

### 7.5 Stale jobs after `db:reset`

`pnpm db:reset <database>` is guarded (PL-4.1): you must pass the database name, it must equal the one the API is connected to
(`DB_DATABASE`, from the environment or `apps/api/.env`), and it never runs when `APP_ENV` is `production`. `pnpm db:reset` with no
name, or with a different name, refuses and changes nothing.

Mail jobs and any job that uses `SerializesModels` (the Laravel
default) pass Eloquent models by ID through the queue. Redis survives
`db:reset` / `migrate:fresh --seed`, so jobs queued before a reset
reference user IDs that no longer exist after it. When the worker
eventually processes them, they fail with:

> `ModelNotFoundException: No query results for model [App\Modules\Identity\Models\User]`

This is not a code bug — it's a queue-vs-database lifecycle mismatch
specific to local dev. Clear the wreckage with:

```bash
cd apps/api && php artisan queue:clear redis --queue=default  # drop pending jobs
cd apps/api && php artisan queue:flush                          # drop failed-job entries
```

Production isn't affected: users aren't deleted between mail dispatch
and the worker picking the job up within seconds, and production never
runs `db:reset`.

---

## 8. Where this is enforced

| Concern                     | Component                                                                 |
| --------------------------- | ------------------------------------------------------------------------- |
| Cookie name flip            | `apps/api/app/Modules/Identity/Http/Middleware/UseAdminSessionCookie.php` |
| Stateful API wiring         | `bootstrap/app.php` → `$middleware->statefulApi()`                        |
| Allowed origins (CORS)      | `config/cors.php`                                                         |
| Stateful domains (Sanctum)  | `config/sanctum.php`                                                      |
| Two-SPA-cookie test         | `apps/api/tests/Feature/Modules/Identity/TwoSpaCookieIsolationTest.php`   |
| Integration tests for login | `apps/api/tests/Feature/Modules/Identity/LoginTest.php`                   |

The tests above are the single source of truth for the cookie-isolation contract. If you change the middleware, the contract test must change in the same commit.
