import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the admin SPA E2E suite (chunk 7.6).
 *
 * Mirror of `apps/main/playwright.config.ts` (chunk 6.8) with two
 * structurally-correct admin adaptations:
 *
 *   - Ports are offset by +1 to avoid collision when `e2e-main` and
 *     `e2e-admin` run concurrently in CI (or locally side-by-side).
 *     Admin uses Vite on `:5174` (declared in `apps/admin/vite.config.ts`)
 *     and the Laravel API on `:8001` rather than `:8000`. The
 *     `CATALYST_ADMIN_API_PORT` env var is honored if exporters need
 *     to override.
 *
 *   - `testDir` points to `./playwright/specs` (chunk 7.6) rather than
 *     `./tests/e2e` (the Group 2 hotfix placeholder). The legacy
 *     `tests/e2e/smoke.spec.ts` is replaced by real specs that drive
 *     the now-wired Laravel backend (see `docs/tech-debt.md` →
 *     "Admin SPA Playwright job runs without a Laravel backend" —
 *     this config closes that entry).
 *
 * Two `webServer` entries are started: the Laravel API (so the SPA
 * has a real backend to call) and the Vite dev server (the SPA the
 * specs drive). The API is started with `CACHE_STORE=database` —
 * the database cache driver persists across `php artisan serve`'s
 * per-request PHP processes (so cache-backed state like rate-limiter
 * counters actually accumulates across attempts) AND its TTL
 * evaluation routes through `Carbon::now()` (so the chunk-6.1
 * simulated test clock is honored). See the chunks 6.8-6.9 review's
 * post-merge addendum #3 for the discovery context.
 *
 * The `TEST_HELPERS_TOKEN` env variable MUST be set when running the
 * suite. The global setup validates it and fails loudly if missing.
 * Local dev defaults to the value from `apps/api/.env.example`
 * (`local-dev-test-helpers-token-replace-me`); CI generates a fresh
 * value per run via `openssl rand -hex 32` and exports it into both
 * the API process and the Playwright runner — see
 * `.github/workflows/ci.yml` and `apps/api/app/TestHelpers/README.md`.
 *
 * Health-probe URL contract: Playwright's `webServer.url` probe is
 * implemented in `playwright-core/lib/server/utils/network.js` as
 * `statusCode >= 200 && statusCode < 404`. The API entry below uses
 * Laravel 11's built-in `/up` health route (enabled in
 * `apps/api/bootstrap/app.php` via `health: '/up'`), a GET-200
 * endpoint with no auth or gate dependencies.
 *
 * ⚠ DB_DATABASE isolation (post-incident, retrofitted 2026-07-13).
 * The `e2e-main` suite hard-overrides `DB_DATABASE` to a dedicated
 * `catalyst_e2e` database and forces `reuseExistingServer: false` on
 * the API so a local run can never point `migrate:fresh` at the real
 * dev DB (the 2026-07-08 incident — see `apps/main/playwright.config.ts`
 * + `apps/main/playwright/global-setup.ts`). That fix was applied to
 * `e2e-main` but **not** here, and on 2026-07-13 a local admin E2E run
 * dropped a developer's dev `catalyst` DB. This suite now carries the
 * SAME isolation: the API `webServer` and `global-setup.ts` both
 * override `DB_DATABASE` (honoring CI's per-job value via the `??`
 * fallback) and force `reuseExistingServer: false`. NB the admin suite
 * shares `catalyst_e2e` with `e2e-main` locally — run them sequentially
 * (each `migrate:fresh`es at start); CI runs them in disjoint service
 * containers with their own `DB_DATABASE`, so there is no collision
 * there. An architecture test pins both suites' overrides.
 */

const TEST_HELPERS_TOKEN =
  process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'

const ADMIN_API_PORT = process.env.CATALYST_ADMIN_API_PORT ?? '8001'
const ADMIN_VITE_PORT = '5174'

// Isolation from the developer's real dev database — see the docblock
// above and the matching const in `global-setup.ts`. MUST match the
// value global-setup.ts uses for its `migrate:fresh` call, or the API
// server and the schema reset target different databases. NEVER remove.
const E2E_DB_DATABASE = process.env.DB_DATABASE ?? 'catalyst_e2e'

export default defineConfig({
  testDir: './playwright/specs',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  // Workers pinned to 1 so specs that mutate the test clock + the
  // global cache do not race each other. The `_test` surface is
  // process-global; parallel workers would step on each other's
  // simulated clock and lockout cache keys. Mirrors main's chunk-6.8
  // decision verbatim.
  workers: 1,
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: `http://127.0.0.1:${ADMIN_VITE_PORT}`,
    trace: 'retain-on-failure',
    video: 'retain-on-failure',
    screenshot: 'only-on-failure',
    extraHTTPHeaders: {
      'X-Test-Helper-Token': TEST_HELPERS_TOKEN,
    },
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  globalSetup: './playwright/global-setup.ts',
  webServer: [
    {
      command: `php artisan serve --host=127.0.0.1 --port=${ADMIN_API_PORT}`,
      cwd: '../api',
      url: `http://127.0.0.1:${ADMIN_API_PORT}/up`,
      // ⚠ Always `false` (post-incident) — NEVER `!process.env.CI`.
      // Reusing an already-running dev API server means this `env` block
      // (including the DB_DATABASE override below) is silently never
      // applied — the reused process stays bound to `apps/api/.env`, i.e.
      // the developer's real dev database. `global-setup.ts`'s
      // `migrate:fresh` runs unconditionally, so that combination wiped a
      // developer's real dev DB (2026-07-13). Forcing `false` makes a run
      // with a dev server already on :8001 fail loudly (port in use)
      // instead of quietly resetting the wrong database.
      reuseExistingServer: false,
      timeout: 60_000,
      env: {
        APP_ENV: 'local',
        CACHE_STORE: 'database',
        TEST_HELPERS_TOKEN,
        // Isolation from the developer's real dev database — see the
        // top-of-file docblock const and `global-setup.ts`. NEVER remove.
        DB_DATABASE: E2E_DB_DATABASE,
        // TEST-PERFORMANCE-ONLY bcrypt cost, same caveat as `phpunit.xml`
        // (read it before copying this anywhere). `POST /auth/2fa/confirm`
        // bcrypts ten recovery codes; at the default cost 12 that is
        // ~3.7 s on a fast laptop and 5.8 s on a CI runner, racing the 5 s
        // `expect` timeout in `admin-mandatory-mfa-enrollment.spec.ts:82`
        // (AH-102b C0.2 observation). Scoped to this throwaway E2E API
        // process only (`reuseExistingServer: false` above, isolated DB);
        // passwords use Argon2id and are unaffected. NEVER put cost 4 in
        // `.env.example`, `config/hashing.php` or any deployment manifest.
        BCRYPT_ROUNDS: '4',
        // PL-6X.1 ruling 12: portal mail is no longer held in a catcher, so every E2E stack names its mailer. `array` keeps
        // mail in memory: a developer's own `.env` can never make this stack reach a real provider. Do not remove.
        MAIL_MAILER: 'array',
      },
      ignoreHTTPSErrors: true,
    },
    {
      // The admin Vite dev server proxies `/api` + `/sanctum` to the
      // Laravel API. Override the proxy target so the same `pnpm dev`
      // command works against the admin's offset API port (8001) for
      // E2E without forking the vite config.
      command: 'pnpm dev',
      url: `http://127.0.0.1:${ADMIN_VITE_PORT}`,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
      env: {
        // Vite reads VITE_-prefixed envs at build time. The admin
        // SPA's apiClient uses the dev-server proxy by default, so
        // overriding `VITE_API_BASE_URL` is not required — the proxy
        // target is configured via the env var below.
        CATALYST_ADMIN_API_PROXY_TARGET: `http://127.0.0.1:${ADMIN_API_PORT}`,
      },
    },
  ],
})
