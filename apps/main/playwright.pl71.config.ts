import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-7.1 checks (the video editor's side and the platform admin's member removal). SERIAL, one
 * worker; each spec is run ALONE (`--grep`-free: pass the spec file), and each run seeds its own fresh world.
 * It starts its own stack (the walk stack on the same ports must be stopped first):
 *
 *   API   http://127.0.0.1:8000   (DB `pl71_e2e`, the PL-7.1 walk world seeded by `global-setup.ts`, flags on in that database only)
 *   main  http://127.0.0.1:5173   (the editor and agency app)
 *   admin http://127.0.0.1:5174   (the platform admin app, proxying to the API above)
 *
 * The database is a throwaway: `global-setup.ts` refuses the databases named `catalyst` and `catalyst_demo`, prints the name it works
 * in, runs `migrate:fresh` and seeds the PL-7.1 walk there only. The job page's file links and the brand kit need a REAL object store
 * (MinIO): locally the walk's own MinIO, in CI the job's MinIO service. Drop the database afterwards (`DROP DATABASE pl71_e2e`).
 * Mail stays in memory unless PL71_MAIL_SMTP_PORT is set (the mails spec: locally the walk's Mailpit, in CI the job's Mailpit).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl71_e2e'
// Walk fix A2: with PL71_MAIL_SMTP_PORT set the API sends its mail to a real catcher on that port (Mailpit; `pl71-mails.spec.ts`
// reads it); without it the mail stays in memory, as before.
const MAIL_SMTP_PORT = process.env.PL71_MAIL_SMTP_PORT ?? ''
const MAIL: Record<string, string> =
  MAIL_SMTP_PORT === ''
    ? { MAIL_MAILER: 'array' }
    : { MAIL_MAILER: 'smtp', MAIL_HOST: '127.0.0.1', MAIL_PORT: MAIL_SMTP_PORT }

export default defineConfig({
  testDir: './playwright/pl71',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: 'list',
  timeout: 90_000,
  use: {
    baseURL: 'http://127.0.0.1:5173',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    extraHTTPHeaders: { 'X-Test-Helper-Token': TOKEN },
  },
  projects: [
    {
      name: 'desktop',
      testMatch: /pl71-.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl71/global-setup.ts',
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
        ...MAIL,
        // The API tells the admin app's requests by their origin: pinned here so the caller's shell cannot point it elsewhere.
        FRONTEND_MAIN_URL: 'http://127.0.0.1:5173',
        FRONTEND_ADMIN_URL: 'http://127.0.0.1:5174',
        SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:5173,localhost:5173,127.0.0.1:5174,localhost:5174',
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
      command: 'pnpm exec vite --port 5174 --strictPort --host 127.0.0.1',
      cwd: '../admin',
      url: 'http://127.0.0.1:5174',
      reuseExistingServer: false,
      timeout: 120_000,
      env: { CATALYST_ADMIN_API_PROXY_TARGET: 'http://127.0.0.1:8000' },
    },
  ],
})
