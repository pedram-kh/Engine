import { execSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

/**
 * Global setup for the portal Playwright suite (PL-4.1 stage 2, part 4). Mirror of the admin one:
 * the token must be present, and `migrate:fresh` runs in the throwaway database only.
 *
 * A database named exactly `catalyst` is only ever the CI service's throwaway database (CI=true). On a developer machine it is
 * the real dev database and this setup wipes it, so it is refused.
 */
const E2E_DB_DATABASE = process.env.DB_DATABASE ?? 'catalyst_e2e'
if (E2E_DB_DATABASE === 'catalyst' && process.env.CI !== 'true') {
  throw new Error(
    'Refusing to run migrate:fresh against a database named "catalyst" outside CI. Use a throwaway database such as catalyst_e2e.',
  )
}

export default async function globalSetup(): Promise<void> {
  if (process.env.TEST_HELPERS_TOKEN === undefined || process.env.TEST_HELPERS_TOKEN === '') {
    throw new Error(
      'TEST_HELPERS_TOKEN is required to run the portal Playwright suite (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  }
  console.log(`[portal e2e] database: ${E2E_DB_DATABASE}`)
  const apiDir = fileURLToPath(new URL('../../api', import.meta.url))
  execSync('php artisan migrate:fresh --force', {
    cwd: apiDir,
    stdio: 'inherit',
    env: { ...process.env, APP_ENV: 'local', CACHE_STORE: 'array', DB_DATABASE: E2E_DB_DATABASE },
  })
}
