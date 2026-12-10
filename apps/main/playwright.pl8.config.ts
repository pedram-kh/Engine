process.env.CATALYST_PORTAL_API_PORT = process.env.CATALYST_PORTAL_API_PORT ?? '8000'

import { defineConfig, devices } from '@playwright/test'

/**
 * Playwright configuration for the PL-8 checks on the AGENCY side (send to the client, the client's feedback, send to the editor, send
 * again, the brand's ad library), with the client (Anna) answering in the real portal in between. SERIAL, one worker, one spec, run
 * ALONE. It starts its own stack (the walk stack on the same ports must be stopped first):
 *
 *   API    http://127.0.0.1:8000   (DB `pl8a_e2e`, the PL-8 walk world WITHOUT the sent batch, client ad review on in that database only)
 *   main   http://127.0.0.1:5173   (the agency and editor app)
 *   portal http://portal.localhost:5175   (Anna's review)
 *
 * The database is a throwaway: `global-setup.ts` refuses the databases named `catalyst` and `catalyst_demo`, prints the name it works
 * in, runs `migrate:fresh` and `walk:seed-pl8 --without-batch` there only. Videos go to a REAL object store (MinIO) and the sign-in
 * codes to a real mail catcher: both come from the caller (`AWS_*`, `CATALYST_MAIL_SMTP_PORT`, `CATALYST_MAIL_API_PORT`), as do the
 * database server's `DB_*`. Drop the database afterwards (`DROP DATABASE pl8a_e2e`).
 */
const TOKEN = process.env.TEST_HELPERS_TOKEN ?? 'local-dev-test-helpers-token-replace-me'
const DB = process.env.DB_DATABASE ?? 'pl8a_e2e'
const PORTAL_ORIGIN = 'http://portal.localhost:5175'

export default defineConfig({
  testDir: './playwright/pl8',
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
      testMatch: /pl8-agency\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 900 } },
    },
  ],
  globalSetup: './playwright/pl8/global-setup.ts',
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
        MAIL_MAILER: 'smtp',
        MAIL_HOST: '127.0.0.1',
        MAIL_PORT: process.env.CATALYST_MAIL_SMTP_PORT ?? '1025',
        FRONTEND_MAIN_URL: 'http://127.0.0.1:5173',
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
      cwd: '../portal',
      url: 'http://127.0.0.1:5175',
      reuseExistingServer: false,
      timeout: 120_000,
      env: {
        CATALYST_PORTAL_PORT: '5175',
        CATALYST_PORTAL_API_PROXY_TARGET: 'http://127.0.0.1:8000',
        CATALYST_PORTAL_STORAGE_ORIGIN: process.env.AWS_ENDPOINT_URL ?? '',
      },
    },
  ],
})
