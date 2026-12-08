import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import { ADA, EDNA, gotoAgency, ids, removeMember, signInAdmin, signInAgency } from './kit'

/**
 * PL-7.1 walk fix A2: the two mails reach a real mail catcher (Mailpit) through the real screens.
 *   1. the platform admin removes Edna from agency A: "Your access to … has ended." arrives for her;
 *   2. Ada, the agency's admin, invites Edna again as an editor: the invitation arrives for her.
 * The API sends by SMTP to the catcher only when PL71_MAIL_SMTP_PORT is set (`playwright.pl71.config.ts`); this spec reads the
 * catcher's API at PL71_MAIL_API and fails at once when either is missing. Only messages made after the spec started count, so a
 * catcher that already holds mail (a developer's own) is read, never emptied.
 * Run ALONE: `PL71_MAIL_SMTP_PORT=… PL71_MAIL_API=… pnpm exec playwright test --config playwright.pl71.config.ts
 * playwright/pl71/pl71-mails.spec.ts`.
 */

test.describe.configure({ mode: 'serial' })

const MAIL_API = process.env.PL71_MAIL_API ?? ''

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

interface Summary {
  Subject: string
  Created: string
  To: Array<{ Address: string }>
}

/** The subjects of the messages to this address made at or after `since`, read from the catcher's search. */
async function subjectsTo(
  request: APIRequestContext,
  address: string,
  since: number,
): Promise<string[]> {
  const res = await request.get(
    `${MAIL_API}/api/v1/search?query=${encodeURIComponent(`to:${address}`)}&limit=50`,
  )
  expect(res.status()).toBe(200)
  const list = (await res.json()) as { messages: Summary[] }
  return list.messages
    .filter((m) => Date.parse(m.Created) >= since)
    .filter((m) => m.To.some((t) => t.Address.toLowerCase() === address))
    .map((m) => m.Subject)
}

async function waitForSubject(
  request: APIRequestContext,
  address: string,
  since: number,
  pattern: RegExp,
): Promise<void> {
  await expect
    .poll(async () => (await subjectsTo(request, address, since)).some((s) => pattern.test(s)), {
      timeout: 20_000,
    })
    .toBe(true)
}

test('A2: the removal mail and the new invitation both arrive in the catcher', async ({
  page,
  browser,
  request,
}) => {
  expect(
    process.env.PL71_MAIL_SMTP_PORT,
    'PL71_MAIL_SMTP_PORT (the API sends to the catcher)',
  ).toBeTruthy()
  expect(MAIL_API, 'PL71_MAIL_API (the catcher to read)').not.toBe('')
  // Started a second early, so a clock that rounds down still counts the messages below.
  const since = Date.now() - 1000
  const { agencyA, edna } = ids()

  // The control: before anything is done, neither message is there for this run.
  expect(await subjectsTo(request, EDNA, since)).toEqual([])

  await signInAdmin(page)
  await removeMember(page, agencyA, edna, 'Contract ended in November (E2E mails).')
  await waitForSubject(request, EDNA, since, /^Your access to .+ has ended\.$/)

  const ada = await (await browser.newContext()).newPage()
  await signInAgency(ada, ADA)
  await gotoAgency(ada, '/agency-users', 'invite-user-btn')
  await ada.locator('[data-test="invite-user-btn"]').click()
  await ada.locator('[data-test="invite-email"] input').fill(EDNA)
  await ada.locator('[data-test="invite-role"]').click()
  await ada.getByRole('option', { name: 'Editor', exact: true }).click()
  await ada.locator('[data-test="invite-submit"]').click()
  await expect(ada.locator('[data-test="invite-success-alert"]')).toBeVisible()
  await ada.context().close()

  await waitForSubject(request, EDNA, since, /^You've been invited to join .+/)
  const subjects = await subjectsTo(request, EDNA, since)
  console.log(
    `[pl71 A2] messages to Edna in this run: ${subjects.length} (${subjects.join(' | ')})`,
  )
})
