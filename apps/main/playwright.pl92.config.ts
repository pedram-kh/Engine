import { defineConfig, devices } from '@playwright/test'

import pl91 from './playwright.pl91.config'

/**
 * Playwright configuration for PL-9.2 (AI drafts of concepts, scripts and translations): the PL-9.1 stack as it is, with its PRETEND provider
 * and empty key pinned for every process, and a seed with six more waves. Two specs, each run ALONE on its own throwaway database. SERIAL.
 */
export default defineConfig({
  ...pl91,
  testDir: './playwright/pl92',
  globalSetup: './playwright/pl92/global-setup.ts',
  projects: [
    {
      name: 'desktop',
      testMatch: /pl92-[a-z]+\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 1000 } },
    },
  ],
})
