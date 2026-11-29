import { execSync } from 'node:child_process'
import { rmSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/**
 * Global setup for the chunk-6.8 Playwright suite.
 *
 * Two responsibilities:
 *
 *   1. Validate `TEST_HELPERS_TOKEN` is present in the environment.
 *      The specs are useless without it — every `/_test/*` call would
 *      bounce off the gate as a bare 404, and the failure mode would
 *      be a confusing "selector never appeared" instead of a clear
 *      "the test-helpers surface is closed". Failing here makes the
 *      misconfiguration loud at suite start.
 *
 *   2. Run `php artisan migrate:fresh` against the API working
 *      directory so each suite execution starts from a clean database
 *      state. The Pest suite is hermetic via `RefreshDatabase`; the
 *      Playwright suite is hermetic via this single migrate:fresh
 *      plus the per-test `afterEach` clock reset (see
 *      `playwright/fixtures/test-helpers.ts`).
 *
 * Setup runs once per `pnpm test:e2e` invocation. It does NOT touch
 * the test clock — the per-spec fixtures own the clock lifecycle.
 *
 * ⚠ DB_DATABASE isolation (post-incident, 2026-07-08). This used to
 * inherit `DB_DATABASE` from `apps/api/.env` unchanged — i.e. the
 * SAME Postgres database as `pnpm dev`. A local `pnpm test:e2e` run
 * therefore ran `migrate:fresh` (drop + recreate every table) against
 * a developer's real dev data, with no confirmation prompt, because
 * `--force` is required for a non-interactive `migrate:fresh` and this
 * script always passes it. That incident deleted a developer's local
 * accounts. `DB_DATABASE` is now hard-overridden to a dedicated
 * `catalyst_e2e` database (never the dev DB), unless CI has already
 * set `DB_DATABASE` to its own throwaway per-job Postgres service
 * (`.github/workflows/ci.yml`), which is honored via the `??`
 * fallback below. The same override MUST be applied everywhere else
 * the API process's env is constructed for E2E — see the matching
 * `DB_DATABASE` line in the API `webServer` block in
 * `playwright.config.ts`, which also forces `reuseExistingServer:
 * false` so a stray already-running dev server (which reads the real
 * `.env` unmodified) can never silently absorb the E2E run instead of
 * this isolated one.
 */
const E2E_DB_DATABASE = process.env.DB_DATABASE ?? 'catalyst_e2e'
// PL-4.1 0.3: a database named exactly `catalyst` is only ever the CI service's throwaway database (CI=true). On a developer machine it
// is the real dev database, and this suite runs migrate:fresh, so refuse it.
if (E2E_DB_DATABASE === 'catalyst' && process.env.CI !== 'true') {
  throw new Error(
    'Refusing to run migrate:fresh against a database named "catalyst" outside CI. Use a throwaway database such as catalyst_e2e.',
  )
}
export default async function globalSetup(): Promise<void> {
  if (process.env.TEST_HELPERS_TOKEN === undefined || process.env.TEST_HELPERS_TOKEN === '') {
    throw new Error(
      [
        'TEST_HELPERS_TOKEN is required to run the Playwright suite.',
        '',
        'Local dev:  export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me',
        '            (matches the value in apps/api/.env.example so the API gate opens)',
        '',
        'CI:         the workflow generates a fresh value per run via',
        '            `openssl rand -hex 32` and exports it into both the',
        '            API process and the Playwright runner. See',
        '            apps/api/app/TestHelpers/README.md for the operator runbook.',
      ].join('\n'),
    )
  }

  // ESM-safe equivalent of `path.resolve(__dirname, '../../api')`.
  // `apps/main/package.json` declares `"type": "module"`, so this
  // file is loaded as ESM and the CommonJS `__dirname` global is
  // undefined here. The `fileURLToPath(new URL(rel, import.meta.url))`
  // idiom matches `apps/main/vite.config.ts` and the vitest configs.
  // Vitest polyfills `__dirname` for transformed test modules (which
  // is why the architecture tests under `tests/unit/architecture/`
  // can keep using it) but Playwright's TS loader does not — see the
  // chunks 6.8-6.9 review's post-merge addendum #2 for the
  // CI-discovery context.
  const apiDir = fileURLToPath(new URL('../../api', import.meta.url))
  // `--force` skips the production-environment confirmation prompt;
  // the gate above already asserts we're in a test-friendly env.
  // `migrate:fresh` drops + recreates the schema, then seeds nothing
  // (no seeders are needed — every spec creates its own user via
  // the SignUpController).
  execSync('php artisan migrate:fresh --force', {
    cwd: apiDir,
    stdio: 'inherit',
    env: {
      ...process.env,
      // Same hermeticity contract the webServer block in
      // `playwright.config.ts` documents — keep both in lock-step.
      APP_ENV: 'local',
      CACHE_STORE: 'array',
      // Isolation from the developer's real dev database — see the
      // docblock above. NEVER remove this override.
      DB_DATABASE: E2E_DB_DATABASE,
    },
  })

  // The E2E `media` disk is the local filesystem (AH-053 — see the
  // `MEDIA_DISK_DRIVER` note in `playwright.config.ts`). `migrate:fresh`
  // resets the rows that point at those objects, so the objects themselves
  // are reset here for the same reason: otherwise every run leaves its
  // uploads behind and the directory grows without bound. Scoped to the
  // dedicated E2E root, never `storage/app` at large.
  rmSync(path.join(apiDir, 'storage/app/e2e-media'), { recursive: true, force: true })
}
