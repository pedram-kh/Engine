// The specs' helpers read the API port from here (the portal's own config uses 8002).
process.env.CATALYST_PORTAL_API_PORT = process.env.CATALYST_PORTAL_API_PORT ?? '8000'

import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-5.1 checks (what the agency shares and what the brand's people see). SERIAL, one worker, one spec
 * at a time. It needs all three pieces at once, so it starts its own stack:
 *
 *   API  http://127.0.0.1:8000   (DB `pl51_e2e`, flags switched on through the test helpers, mail to the catcher on 1025/8025)
 *   main http://127.0.0.1:5173   (the agency app, proxying to the API above)
 *   portal http://portal.localhost:5175
 *
 * The database is a throwaway: `global-setup.ts` refuses the database named `catalyst`, prints the name it works in, runs `migrate:fresh`
 * and seeds `Pl51WalkSeeder` there only. Drop it afterwards (`DROP DATABASE pl51_e2e`).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl51_e2e'
const PORTAL_ORIGIN = 'http://portal.localhost:5175'

export default defineConfig({
  testDir: './playwright/pl51',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: 'list',
  timeout: 90_000,
  use: {
    baseURL: PORTAL_ORIGIN,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    extraHTTPHeaders: { 'X-Test-Helper-Token': TOKEN },
  },
  projects: [
    // One seeded world, shared by both specs, so the ORDER matters: the portal spec first (it answers as the brand's people), then the
    // agency spec (it records on a client's behalf on the concept the portal spec has already finished with).
    {
      name: 'desktop',
      testMatch: /portal\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
    {
      name: 'desktop-agency',
      testMatch: /agency\.spec\.ts/,
      dependencies: ['desktop'],
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
    // PL-6.1 walk fix F7: a read-only check (changing section keeps the content's height), so it needs no order.
    {
      name: 'desktop-sectionswitch',
      testMatch: /sectionswitch\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl51/global-setup.ts',
  webServer: [
    {
      command: 'php artisan serve --host=127.0.0.1 --port=8000',
      cwd: '../api',
      url: 'http://127.0.0.1:8000/up',
      reuseExistingServer: false,
      timeout: 60_000,
      env: {
        APP_ENV: 'local',
        APP_URL: 'http://127.0.0.1:8000',
        CACHE_STORE: 'database',
        QUEUE_CONNECTION: 'sync',
        TEST_HELPERS_TOKEN: TOKEN,
        DB_DATABASE: DB,
        BCRYPT_ROUNDS: '4',
        // PL51_MEDIA=s3 uses the dev object store (MinIO), the only way a browser upload can really work (A5).
        MEDIA_DISK_DRIVER: process.env.PL51_MEDIA === 's3' ? '' : 'local',
        MAIL_MAILER: 'smtp',
        MAIL_HOST: '127.0.0.1',
        MAIL_PORT: process.env.CATALYST_MAIL_SMTP_PORT ?? '1025',
        FRONTEND_PORTAL_URL: PORTAL_ORIGIN,
        SANCTUM_STATEFUL_DOMAINS:
          '127.0.0.1:5173,localhost:5173,127.0.0.1:5175,portal.localhost:5175',
      },
    },
    {
      command: 'pnpm dev',
      cwd: '../main',
      url: 'http://127.0.0.1:5173',
      reuseExistingServer: false,
      timeout: 120_000,
    },
    {
      command: 'pnpm dev',
      url: 'http://127.0.0.1:5175',
      reuseExistingServer: false,
      timeout: 120_000,
      env: {
        CATALYST_PORTAL_PORT: '5175',
        CATALYST_PORTAL_API_PROXY_TARGET: 'http://127.0.0.1:8000',
      },
    },
  ],
})
