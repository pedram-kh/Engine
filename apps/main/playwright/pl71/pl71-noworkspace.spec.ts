import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import {
  AVA,
  ELI,
  MANAGER,
  STAFF,
  agencyAddresses,
  editorAddresses,
  gotoAgency,
  ids,
  removeMember,
  signInAdmin,
  signInAgency,
  signInMain,
} from './kit'

/**
 * PL-7.1 walk fix A1 in a real browser: a person removed from their only agency, by role (editor, manager, staff, and an admin: Ava,
 * agency A's second admin, Pedram's ruling of 2026-12-08; the only admin can never be removed). Before the removal
 * each opens their own workspace (the control). After it, signed in again, every agency address, every editor address and the root
 * show the one plain "no workspace" page, with no agency or editor shell. Every API request the browser makes is recorded; none may
 * go to an agency's or the editing module's addresses. Sign out from the page works.
 * Run ALONE: `pnpm exec playwright test --config playwright.pl71.config.ts playwright/pl71/pl71-noworkspace.spec.ts`.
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

type Role = 'editor' | 'admin' | 'manager' | 'staff'
const PEOPLE: Record<Role, { email: string; id: () => string; shell: string; home: string }> = {
  editor: { email: ELI, id: () => ids().eli, shell: 'editor-layout', home: '/editor/jobs' },
  admin: { email: AVA, id: () => ids().ava, shell: 'agency-layout', home: '/brands' },
  manager: { email: MANAGER, id: () => ids().manager, shell: 'agency-layout', home: '/brands' },
  staff: { email: STAFF, id: () => ids().staff, shell: 'agency-layout', home: '/brands' },
}

/** The path of every API request this page makes from now on, without its query. */
function recordRequests(page: Page): string[] {
  const seen: string[] = []
  page.on('request', (r) => {
    const u = new URL(r.url())
    if (u.port === '8000' || u.pathname.startsWith('/api/') || u.pathname.startsWith('/sanctum/'))
      seen.push(`${r.method()} ${u.pathname}`)
  })
  return seen
}

for (const role of ['editor', 'admin', 'manager', 'staff'] as const) {
  test(`A1 (${role}): removed from the only agency, every address shows the no-workspace page`, async ({
    page,
    browser,
  }) => {
    test.setTimeout(600_000)
    const person = PEOPLE[role]
    const signIn = role === 'editor' ? signInMain : signInAgency

    // The control: before the removal the same person opens their own workspace.
    const before = await (await browser.newContext()).newPage()
    const beforeRequests = recordRequests(before)
    await signIn(before, person.email)
    // An admin's pages may ask for two-step set-up first; gotoAgency finishes it and opens the page again.
    if (role === 'editor') await before.goto(person.home)
    else await gotoAgency(before, person.home, person.shell)
    await expect(before.locator(`[data-test="${person.shell}"]`)).toBeVisible()
    await expect(before.locator('[data-test="no-workspace-page"]')).toHaveCount(0)
    await before.waitForLoadState('networkidle')
    // The control for the leak check below: the same recorder sees the agency's requests while the person is a member.
    expect(beforeRequests.some((r) => /\/agencies\//.test(r))).toBe(true)
    await before.context().close()

    await signInAdmin(page)
    await removeMember(page, ids().agencyA, person.id(), `Left the agency (E2E, ${role}).`)

    const after = await (await browser.newContext()).newPage()
    const requests = recordRequests(after)
    // Signed in again the same way (a person with two-step set up is asked for a code).
    await signIn(after, person.email)
    const addresses = ['/', ...agencyAddresses(), ...editorAddresses()]
    expect(addresses.length).toBeGreaterThanOrEqual(40)
    for (const address of addresses) {
      await after.goto(address)
      await expect(after.locator('[data-test="no-workspace-page"]'), address).toBeVisible()
      await expect(after, address).toHaveURL(/\/no-workspace$/)
      await expect(after.locator('[data-test="agency-layout"]'), address).toHaveCount(0)
      await expect(after.locator('[data-test="editor-layout"]'), address).toHaveCount(0)
    }

    const unique = [...new Set(requests)].sort()
    console.log(
      `[pl71 A1 ${role}] ${addresses.length} addresses; API requests: ${unique.join(' | ')}`,
    )
    const leaks = unique.filter((r) => /\/agencies\/|\/editing\//.test(r))
    expect(leaks, 'requests to an agency or the editing module').toEqual([])

    await after.locator('[data-test="no-workspace-sign-out"]').click()
    await expect(after).toHaveURL(/\/sign-in/)
    await after.context().close()
  })
}
