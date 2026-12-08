import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { mintTotpFromSecret, neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import { EDNA, ELI, ids, signInMain } from './kit'

/**
 * PL-7.1 Part R — the platform admin removes a member, in a real browser (admin app), against the real API and the seeded walk world
 * (database `pl71_e2e`, `member_removal_enabled` on there only):
 *   - remove Edna (an editor) from agency A with a reason: the row leaves the table and the page says so;
 *   - Edna, signed in before, is refused at once (her editing request answered 200 before the removal: the control);
 *   - Hana's job, which was Edna's, is back in the pool for another editor;
 *   - agency B's only admin cannot be removed: the dialog says so and the row stays.
 * Run ALONE: `pnpm exec playwright test --config playwright.pl71.config.ts playwright/pl71/pl71-admin.spec.ts`.
 */

test.describe.configure({ mode: 'serial' })

const ADMIN = 'http://127.0.0.1:5174'
const API = 'http://127.0.0.1:8000'
const ADMIN_PASSWORD = 'Pl71-e2e-admin-only-9'

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

async function signInAdmin(page: Page): Promise<void> {
  const email = `pl71-admin-${Date.now()}@pl71-e2e.example.test`
  const made = await page.context().request.post(`${API}/api/v1/_test/users/admin`, {
    data: { email, password: ADMIN_PASSWORD, name: 'PL71 Admin', enrolled: true },
  })
  expect(made.status()).toBe(201)
  const secret = ((await made.json()) as { data: { two_factor_secret: string } }).data
    .two_factor_secret
  await page.goto(`${ADMIN}/sign-in`)
  await page.locator('[data-test="sign-in-email"] input').fill(email)
  await page.locator('[data-test="sign-in-password"] input').fill(ADMIN_PASSWORD)
  await page.locator('[data-test="sign-in-submit"]').click()
  await expect(page.locator('[data-test="sign-in-totp"]')).toBeVisible()
  const code = await mintTotpFromSecret(page.context().request, secret)
  await page.locator('[data-test="sign-in-totp"] input').fill(code.code)
  await page.locator('[data-test="sign-in-submit"]').click()
  await expect(page).toHaveURL(/127\.0\.0\.1:5174\/$/)
}

/** The answer status of one editing request made from inside the editor's own signed-in page. */
async function editingStatus(page: Page, agency: string): Promise<number> {
  return page.evaluate(async (a) => {
    const r = await fetch(`/api/v1/agencies/${a}/editing/jobs/counts`, {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
    return r.status
  }, agency)
}

async function openRemove(page: Page, agency: string, user: string, reason: string): Promise<void> {
  await page.goto(`${ADMIN}/agencies/${agency}`)
  await page.locator(`[data-testid="admin-agency-members-menu-${user}"]`).click()
  await page.locator(`[data-testid="admin-agency-members-remove-${user}"]`).click()
  await page.locator('[data-testid="admin-member-mfa-dialog-reason"] textarea').first().fill(reason)
  await page.locator('[data-testid="admin-member-mfa-dialog-confirm"]').click()
}

test('remove an editor with a reason: refused at once, the job goes back to the pool', async ({
  page,
  browser,
}) => {
  const { agencyA, edna, hanaJob } = ids()
  const ednaPage = await (await browser.newContext()).newPage()
  await signInMain(ednaPage, EDNA)
  expect(await editingStatus(ednaPage, agencyA)).toBe(200)

  await signInAdmin(page)
  await openRemove(page, agencyA, edna, 'Contract ended in November (E2E).')
  await expect(page.getByText('Member removed. They have been emailed.')).toBeVisible()
  await expect(page.locator(`[data-testid="admin-agency-members-menu-${edna}"]`)).toHaveCount(0)

  expect(await editingStatus(ednaPage, agencyA)).toBe(404)
  await ednaPage.context().close()

  const eli = await (await browser.newContext()).newPage()
  await signInMain(eli, ELI)
  await eli.goto('/editor/pool')
  await expect(eli.locator(`[data-test="editing-claim-${hanaJob}"]`)).toBeVisible()
  await eli.context().close()
})

test('the last admin of an agency cannot be removed; the row stays', async ({ page }) => {
  const { agencyB, bea } = ids()
  await signInAdmin(page)
  await openRemove(page, agencyB, bea, 'Leaving the company this week (E2E).')
  await expect(page.locator('[data-testid="admin-member-mfa-dialog-error"]')).toContainText(
    "This is the agency's only admin, so they can't be removed.",
  )
  await page.locator('[data-testid="admin-member-mfa-dialog-cancel"]').click()
  await expect(page.locator(`[data-testid="admin-agency-members-menu-${bea}"]`)).toBeVisible()
})
