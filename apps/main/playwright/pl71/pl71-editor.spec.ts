import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import {
  E2E_PASSWORD,
  EDNA,
  ELI,
  STAFF,
  agencyAddresses,
  creatorAddresses,
  ids,
  signInMain,
} from './kit'

/**
 * PL-7.1 — the video editor's side in a real browser, against the real API and the seeded walk world (database `pl71_e2e`):
 *   - an editor signs in and lands on My jobs;
 *   - every agency address, typed by hand, shows "This page is not available" (the root "/" opens My jobs instead); a staff member
 *     opens the same kind of address (control);
 *   - two editors see the same pool job; the first claims it and lands on the job page, where a file link is made at that moment;
 *     the second, a moment later, is told another editor took it.
 * Run ALONE: `pnpm exec playwright test --config playwright.pl71.config.ts playwright/pl71/pl71-editor.spec.ts`.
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

test('an editor signs in and lands on My jobs', async ({ page }) => {
  await signInMain(page, EDNA)
  await expect(page).toHaveURL(/\/editor\/jobs$/)
  await expect(page.locator('[data-test="editor-jobs-page"]')).toBeVisible()
  await expect(page.locator('[data-test="editor-layout"]')).toBeVisible()
})

/** PL-9.1 walk fix F1: the sign-in page keeps the address somebody else had open; the next person signs in on it. */
async function signInOn(page: Page, address: string, email: string): Promise<void> {
  await page.goto(address)
  await expect(page).toHaveURL(/\/sign-in\?redirect=/)
  await page.locator('[data-test="sign-in-email"] input').fill(email)
  await page.locator('[data-test="sign-in-password"] input').fill(E2E_PASSWORD)
  await page.locator('[data-test="sign-in-submit"]').click()
  await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
}

for (const left of ['/creator/dashboard', '/creator/messages', '/onboarding', '/brands']) {
  test(`an editor who signs in where somebody else left ${left} open lands on My jobs`, async ({
    page,
  }) => {
    await signInOn(page, left, EDNA)
    await expect(page.locator('[data-test="editor-jobs-page"]')).toBeVisible()
    await expect(page).toHaveURL(/\/editor\/jobs$/)
    await expect(page.locator('[data-test="creator-layout"]')).toHaveCount(0)
  })
}

test('an editor who signs in on an address of their own still gets it (control)', async ({
  page,
}) => {
  await signInOn(page, '/editor/revisions', EDNA)
  await expect(page).toHaveURL(/\/editor\/revisions$/)
})

test('no creator page opens for an editor or for staff; a creator opens them (control)', async ({
  page,
  browser,
}) => {
  const addresses = creatorAddresses()
  expect(addresses.length).toBeGreaterThanOrEqual(12)

  await signInMain(page, EDNA)
  for (const address of addresses) {
    await page.goto(address)
    await expect(page.locator('[data-test="editor-jobs-page"]'), address).toBeVisible()
    await expect(page.locator('[data-test="creator-layout"]'), address).toHaveCount(0)
  }

  const staff = await (await browser.newContext()).newPage()
  await signInMain(staff, STAFF)
  await staff.goto('/creator/dashboard')
  await expect(staff.locator('[data-test="agency-layout"]')).toBeVisible()
  await expect(staff.locator('[data-test="creator-layout"]')).toHaveCount(0)
  await staff.context().close()

  const creator = await (await browser.newContext()).newPage()
  await signInOn(creator, '/creator/dashboard', 'filip@pl32-walk.local')
  await expect(creator).toHaveURL(/\/creator\/dashboard$/)
  await expect(creator.locator('[data-test="creator-layout"]')).toBeVisible()
  await creator.context().close()
})

test('every agency address shows "not available" to an editor (the root opens My jobs); staff open them (control)', async ({
  page,
  browser,
}) => {
  const addresses = agencyAddresses()
  expect(addresses.length).toBeGreaterThanOrEqual(35)

  await signInMain(page, EDNA)
  for (const address of addresses) {
    await page.goto(address)
    if (address === '/') {
      // The one exception, as built: an editor at the root lands on My jobs.
      await expect(page, address).toHaveURL(/\/editor\/jobs$/)
      continue
    }
    await expect(page.locator('[data-test="editor-not-available"]'), address).toBeVisible()
    await expect(page.locator('[data-test="agency-layout"]'), address).toHaveCount(0)
  }

  const staff = await (await browser.newContext()).newPage()
  await signInMain(staff, STAFF)
  for (const address of ['/', '/brands', '/campaigns']) {
    await staff.goto(address)
    await expect(staff.locator('[data-test="agency-layout"]'), address).toBeVisible()
    await expect(staff.locator('[data-test="editor-not-available"]'), address).toHaveCount(0)
  }
  await staff.context().close()
})

test('claim: the first editor gets the job and a file link; the second loses the claim', async ({
  page,
  browser,
}) => {
  const { filipJob } = ids()
  const eli = await (await browser.newContext()).newPage()
  await signInMain(page, EDNA)
  await signInMain(eli, ELI)
  await page.goto('/editor/pool')
  await eli.goto('/editor/pool')
  await expect(page.locator(`[data-test="editing-claim-${filipJob}"]`)).toBeVisible()
  await expect(eli.locator(`[data-test="editing-claim-${filipJob}"]`)).toBeVisible()

  await page.locator(`[data-test="editing-claim-${filipJob}"]`).click()
  await expect(page).toHaveURL(new RegExp(`/editor/jobs/${filipJob}$`))
  await expect(page.locator('[data-test="editor-job-title"]')).toContainText('Filip Urban')

  const link = page.waitForResponse(
    (r) =>
      r.url().includes(`/editing/jobs/${filipJob}/footage/links`) &&
      r.request().method() === 'POST',
  )
  // A clip's own Download is on every clip (walk fix A5: "Download clips: n" is only for 2 or more).
  await page.locator('[data-test^="editing-clip-download-"]').first().click()
  const answer = await link
  expect(answer.status()).toBe(200)
  const body = (await answer.json()) as { data: { url: string }[] }
  expect(body.data.length).toBeGreaterThan(0)
  expect(body.data[0]?.url).toMatch(/^https?:\/\//)

  await eli.locator(`[data-test="editing-claim-${filipJob}"]`).click()
  await expect(eli.locator('[data-test="editing-pool-taken"]')).toContainText(
    'Another editor took this job a moment ago.',
  )
  await expect(eli.locator(`[data-test="editing-claim-${filipJob}"]`)).toHaveCount(0)
  await eli.context().close()
})
