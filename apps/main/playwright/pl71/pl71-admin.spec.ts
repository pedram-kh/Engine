import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import { EDNA, ELI, ids, openRemove, signInAdmin, signInMain } from './kit'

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

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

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
