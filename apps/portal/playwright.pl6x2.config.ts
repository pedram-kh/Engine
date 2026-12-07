// The specs' helpers read the API port from here (the portal's own config uses 8002).
process.env.CATALYST_PORTAL_API_PORT = process.env.CATALYST_PORTAL_API_PORT ?? '8000'

import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-6X.2 checks (the portal's Home, Team and Files, file requests, and the agency side of them). SERIAL, one worker, one spec.
 * It starts its own stack (the walk stack on the same ports must be stopped first):
 *
 *   API  http://127.0.0.1:8000   (DB `pl6x2_e2e`, flags switched on through the test helpers, mail to the catcher on the catcher)
 *   main http://127.0.0.1:5173   (the agency app, proxying to the API above)
 *   portal http://portal.localhost:5175
 *
 * The database is a throwaway: `global-setup.ts` refuses the database named `catalyst`, prints the name it works in, runs `migrate:fresh`
 * and seeds `Pl6x2WalkSeeder` there only. Drop it afterwards (`DROP DATABASE pl6x2_e2e`).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl6x2_e2e'
const PORTAL_ORIGIN = 'http://portal.localhost:5175'

export default defineConfig({
  testDir: './playwright/pl6x2',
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
    // One spec, two viewports inside it: the screens are photographed at 1600 and at 390.
    {
      name: 'desktop',
      testMatch: /pl6x2\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl6x2/global-setup.ts',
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
        // The footage goes to a REAL object store: a browser upload cannot work on the local disk. Locally the AWS_* variables point at a
        // throwaway MinIO (the walk's own MinIO); in CI at the job's MinIO service container. Passed through from the caller's environment.
        MEDIA_DISK_DRIVER: 's3',
        MAIL_MAILER: 'smtp',
        MAIL_HOST: '127.0.0.1',
        MAIL_PORT: process.env.CATALYST_MAIL_SMTP_PORT ?? '1025',
        FRONTEND_PORTAL_URL: PORTAL_ORIGIN,
        SANCTUM_STATEFUL_DOMAINS:
          '127.0.0.1:5173,localhost:5173,127.0.0.1:5175,portal.localhost:5175',
        FCM_SERVICE_ACCOUNT_JSON_B64: '',
        AWS_ENDPOINT_URL: process.env.AWS_ENDPOINT_URL ?? '',
        AWS_USE_PATH_STYLE_ENDPOINT: 'true',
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
        // The browser sends the file parts straight to the bucket: the page's connect-src names that one origin.
        CATALYST_PORTAL_STORAGE_ORIGIN: process.env.AWS_ENDPOINT_URL ?? '',
      },
    },
  ],
})
