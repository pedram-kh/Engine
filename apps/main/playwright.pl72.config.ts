import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-7.2 checks (final ads: upload, resume, thumbnail, versions, submit, the lock after submit, the
 * deliverables for the agency and for the editor, and an editor of another job refused). SERIAL, one worker; the spec is run ALONE.
 * It starts its own stack (the walk stack on the same ports must be stopped first):
 *
 *   API   http://127.0.0.1:8000   (DB `pl72_e2e`, the PL-7.2 walk world seeded by `global-setup.ts`, flags on in that database only)
 *   main  http://127.0.0.1:5173   (the editor and agency app)
 *
 * The database is a throwaway: `global-setup.ts` refuses the databases named `catalyst` and `catalyst_demo`, prints the name it works
 * in, runs `migrate:fresh` and seeds the PL-7.2 walk there only. Final ads go to a REAL object store (MinIO): locally the walk's own
 * MinIO, in CI the job's MinIO service. Drop the database afterwards (`DROP DATABASE pl72_e2e`).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl72_e2e'

export default defineConfig({
  testDir: './playwright/pl72',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: 'list',
  timeout: 180_000,
  use: {
    baseURL: 'http://127.0.0.1:5173',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    extraHTTPHeaders: { 'X-Test-Helper-Token': TOKEN },
  },
  projects: [
    {
      name: 'desktop',
      testMatch: /pl72-.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl72/global-setup.ts',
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
        MEDIA_DISK_DRIVER: 's3',
        MAIL_MAILER: 'array',
        FRONTEND_MAIN_URL: 'http://127.0.0.1:5173',
        SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:5173,localhost:5173',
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
  ],
})
