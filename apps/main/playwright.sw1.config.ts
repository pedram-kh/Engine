import { defineConfig, devices } from '@playwright/test'

import pl8 from './playwright.pl8.config'

/**
 * Playwright configuration for the staging walk build of 2026-12-21 (`docs/reviews/staging-walk-build-plan.md`): the PL-8 stack as it is
 * (API 8000, main 5173, portal 5175, a real object store and a real mail catcher, all from the caller), with its own world and spec.
 * SERIAL, one worker, run ALONE. `DB_DATABASE` is required: a throwaway database, created before and dropped after.
 */
if (!process.env.DB_DATABASE)
  throw new Error('DB_DATABASE is required: the name of a throwaway database (e.g. sw1_e2e).')

export default defineConfig({
  ...pl8,
  testDir: './playwright/sw1',
  globalSetup: './playwright/sw1/global-setup.ts',
  projects: [
    {
      name: 'desktop',
      testMatch: /sw1-faults\.spec\.ts/,
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 900 },
        actionTimeout: 20_000,
      },
    },
  ],
})
