// The specs' helpers read the API port from here (the portal's own config uses 8002).
process.env.CATALYST_PORTAL_API_PORT = process.env.CATALYST_PORTAL_API_PORT ?? '8000'

import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-6.2 checks (the hand-off: "not selected" and the candidate words). SERIAL, one worker, one spec.
 * It starts its own stack (the walk stack on the same ports must be stopped first):
 *
 *   API  http://127.0.0.1:8000   (DB `pl62_e2e`, flags switched on through the test helpers, mail to the catcher on 1025/8025)
 *   main http://127.0.0.1:5173   (the agency app, proxying to the API above)
 *   portal http://portal.localhost:5175
 *
 * The database is a throwaway: `global-setup.ts` refuses the database named `catalyst`, prints the name it works in, runs `migrate:fresh`
 * and seeds `Pl62WalkSeeder` there only. Drop it afterwards (`DROP DATABASE pl62_e2e`).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl62_e2e'
const PORTAL_ORIGIN = 'http://portal.localhost:5175'

export default defineConfig({
  testDir: './playwright/pl62',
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
    // One spec, two viewports inside it: the agency and creator screens are photographed at 1600 and at 390.
    {
      name: 'desktop',
      testMatch: /pl62\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
    // Fix of 2026-12-17: the brief for an applicant not told yet. Its own seeded world: run it alone, `--project=applicant`.
    {
      name: 'applicant',
      testMatch: /pl62-applicant\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl62/global-setup.ts',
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
        // PL62_MEDIA=s3 uses the dev object store (MinIO), the only way a browser upload can really work (A5).
        MEDIA_DISK_DRIVER: process.env.PL62_MEDIA === 's3' ? '' : 'local',
        MAIL_MAILER: 'smtp',
        MAIL_HOST: '127.0.0.1',
        MAIL_PORT: process.env.CATALYST_MAIL_SMTP_PORT ?? '1025',
        FRONTEND_PORTAL_URL: PORTAL_ORIGIN,
        SANCTUM_STATEFUL_DOMAINS:
          '127.0.0.1:5173,localhost:5173,127.0.0.1:5175,portal.localhost:5175',
        FCM_SERVICE_ACCOUNT_JSON_B64: '',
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
