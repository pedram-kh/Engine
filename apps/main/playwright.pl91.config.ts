import { defineConfig, devices } from '@playwright/test'

import pl8 from './playwright.pl8.config'

/**
 * Playwright configuration for PL-9.1 (the AI drafts and the AI limits): the PL-8 stack (API 8000, main 5173, portal 5175, a real object
 * store and a real mail catcher, all from the caller), the admin app on 5174, and a second API on 8010 that has no AI provider (for "AI is
 * not set up"). Two specs, each run ALONE on its own throwaway database. SERIAL, one worker.
 *
 * THE PRETEND PROVIDER ONLY: `AI_PROVIDER` and an empty key are pinned here for every process, so a developer's own settings can never
 * make this suite call the real one. No worker runs by itself: the specs run it when they want an answer (`pl91/kit.ts`).
 */
if (!process.env.DB_DATABASE)
  throw new Error('DB_DATABASE is required: the name of a throwaway database (e.g. pl91_e2e).')

const AI = { AI_PROVIDER: 'fake', AI_MODEL: '', AI_ANTHROPIC_API_KEY: '' }
const ORIGINS = ['5173', '5174', '5175'].map((p) => `127.0.0.1:${p},localhost:${p}`).join(',')
const [api, ...apps] = pl8.webServer as Array<{ env?: Record<string, string> }>
const env = {
  ...api?.env,
  ...AI,
  // As in the PL-8 stack, written out: `PortalMailerConfigTest` wants every configuration that starts the API to name its catcher.
  MAIL_MAILER: 'smtp',
  MAIL_HOST: '127.0.0.1',
  FRONTEND_ADMIN_URL: 'http://127.0.0.1:5174',
  SANCTUM_STATEFUL_DOMAINS: `${ORIGINS},portal.localhost:5175`,
}

export default defineConfig({
  ...pl8,
  testDir: './playwright/pl91',
  globalSetup: './playwright/pl91/global-setup.ts',
  projects: [
    {
      name: 'desktop',
      testMatch: /pl91-[a-z]+\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 1000 } },
    },
  ],
  webServer: [
    { ...api, env },
    {
      command: 'php artisan serve --host=127.0.0.1 --port=8010',
      cwd: '../api',
      url: 'http://127.0.0.1:8010/up',
      reuseExistingServer: false,
      timeout: 60_000,
      env: { ...env, AI_PROVIDER: 'off' },
    },
    ...apps,
    {
      command: 'pnpm exec vite --port 5174 --strictPort --host 127.0.0.1',
      cwd: '../admin',
      url: 'http://127.0.0.1:5174',
      reuseExistingServer: false,
      timeout: 120_000,
      env: { CATALYST_ADMIN_API_PROXY_TARGET: 'http://127.0.0.1:8000' },
    },
  ] as typeof pl8.webServer,
})
