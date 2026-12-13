import { defineConfig, devices } from '@playwright/test'

import pl8 from './playwright.pl8.config'

/**
 * Playwright configuration for the PL-8X check (the Progress view of a wave): the PL-8 stack as it is (API 8000, main 5173, portal 5175,
 * a real object store and a real mail catcher, all from the caller), with its own world and its own spec. SERIAL, one worker, run ALONE.
 *
 * `DB_DATABASE` is required, so that the API and the set-up can never disagree about the database: a throwaway one, created before and
 * dropped after. `pl8x/global-setup.ts` refuses the databases named `catalyst` and `catalyst_demo` and prints the name it works in.
 */
if (!process.env.DB_DATABASE)
  throw new Error('DB_DATABASE is required: the name of a throwaway database (e.g. pl8x_e2e).')

export default defineConfig({
  ...pl8,
  testDir: './playwright/pl8x',
  globalSetup: './playwright/pl8x/global-setup.ts',
  projects: [
    {
      name: 'desktop',
      testMatch: /pl8x-progress\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 1000 } },
    },
  ],
})
