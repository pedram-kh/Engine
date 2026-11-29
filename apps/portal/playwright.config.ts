import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the client portal (PL-4.1 stage 2, part 4).
 *
 * Same shape as `apps/admin/playwright.config.ts`: the Laravel API and the Vite dev server are both started by the config,
 * ports are offset so the three E2E stacks can exist side by side (main 8000/5173, admin 8001/5174, portal 8002/5175), workers
 * are pinned to 1 (the `_test` surface and the cache are process-global) and the API is never reused.
 *
 * The portal is opened at `portal.localhost`, not `127.0.0.1`: agency sessions (cookies on 127.0.0.1) and portal sessions
 * (cookies on portal.localhost) then live in separate cookie jars, as they do in production.
 *
 * The one thing this suite needs that the others do not is to READ the sign-in e-mails: the API sends through SMTP to a
 * mail catcher (MailHog: SMTP 1025, HTTP API 8025) and the specs read the code from its API. Locally the stack uses the
 * mail catcher the walk stack already runs; CI starts one as a service container.
 *
 * DB_DATABASE isolation: the same rule as the other two suites. The default is `catalyst_e2e`, `global-setup.ts` refuses a
 * database named `catalyst` outside CI, and `reuseExistingServer` is false for the API.
 */

const TEST_HELPERS_TOKEN =
  process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'

const PORTAL_API_PORT = process.env.CATALYST_PORTAL_API_PORT ?? '8002'
const PORTAL_VITE_PORT = process.env.CATALYST_PORTAL_PORT ?? '5175'
const PORTAL_ORIGIN = `http://portal.localhost:${PORTAL_VITE_PORT}`
const E2E_DB_DATABASE = process.env.DB_DATABASE ?? 'catalyst_e2e'

export default defineConfig({
  testDir: './playwright/specs',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: 1,
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: PORTAL_ORIGIN,
    trace: 'retain-on-failure',
    video: 'retain-on-failure',
    screenshot: 'only-on-failure',
    extraHTTPHeaders: { 'X-Test-Helper-Token': TEST_HELPERS_TOKEN },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  globalSetup: './playwright/global-setup.ts',
  webServer: [
    {
      command: `php artisan serve --host=127.0.0.1 --port=${PORTAL_API_PORT}`,
      cwd: '../api',
      url: `http://127.0.0.1:${PORTAL_API_PORT}/up`,
      reuseExistingServer: false,
      timeout: 60_000,
      env: {
        APP_ENV: 'local',
        APP_URL: `http://127.0.0.1:${PORTAL_API_PORT}`,
        CACHE_STORE: 'database',
        QUEUE_CONNECTION: 'sync',
        TEST_HELPERS_TOKEN,
        DB_DATABASE: E2E_DB_DATABASE,
        BCRYPT_ROUNDS: '4',
        MAIL_MAILER: 'smtp',
        MAIL_HOST: '127.0.0.1',
        MAIL_PORT: process.env.CATALYST_MAIL_SMTP_PORT ?? '1025',
        FRONTEND_PORTAL_URL: PORTAL_ORIGIN,
        SANCTUM_STATEFUL_DOMAINS: `portal.localhost:${PORTAL_VITE_PORT},127.0.0.1:${PORTAL_VITE_PORT}`,
      },
    },
    {
      command: 'pnpm dev',
      url: `http://127.0.0.1:${PORTAL_VITE_PORT}`,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
      env: {
        CATALYST_PORTAL_PORT: PORTAL_VITE_PORT,
        CATALYST_PORTAL_API_PROXY_TARGET: `http://127.0.0.1:${PORTAL_API_PORT}`,
      },
    },
  ],
})
