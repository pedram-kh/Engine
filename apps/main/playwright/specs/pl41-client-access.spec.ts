import type { APIRequestContext, Page } from '@playwright/test'
import { expect, test } from '../fixtures/test'
import {
  neutralizeThrottle,
  restoreThrottle,
  seedAgencyAdmin,
  setFeatureFlag,
} from '../fixtures/test-helpers'
import { dt, testIds } from '../helpers/selectors'

/**
 * PL-4.1 stage 2 part 4 (agency side): the "Client access" card on the Brand page in a real browser, against the real API and
 * database. Add, send again, copy the link, remove access, give it back, delete; what each role sees; the card absent with the
 * portal flag off; no sideways scroll on a phone. Each test makes its own agency and brand through the API, with made-up addresses
 * on the reserved test domain. Serial; the four flags are switched on for the run and off again after.
 */

test.describe.configure({ mode: 'serial' })
test.setTimeout(20_000)

const FLAGS = ['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled']
const PHONE = { width: 390, height: 844 }
const DESKTOP = { width: 1600, height: 1000 }

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Json = any

test.beforeAll(async ({ request }) => {
  for (const f of FLAGS) await setFeatureFlag(request, f, true)
})
test.afterAll(async ({ request }) => {
  for (const f of FLAGS) await setFeatureFlag(request, f, false)
})
test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

async function api(page: Page, method: string, path: string, body?: unknown): Promise<Json> {
  return page.evaluate(
    async ({ method, path, body }) => {
      const token = decodeURIComponent(
        document.cookie
          .split('; ')
          .find((row) => row.startsWith('XSRF-TOKEN='))
          ?.slice('XSRF-TOKEN='.length) ?? '',
      )
      const response = await fetch(`/api/v1${path}`, {
        method,
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': token,
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      })
      if (!response.ok) throw new Error(`${method} ${path} failed: ${response.status}`)
      const text = await response.text()
      return text === '' ? {} : JSON.parse(text)
    },
    { method, path, body },
  )
}

async function signIn(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/sign-in')
  await page.locator(dt(testIds.signInEmail)).locator('input').fill(email)
  await page.locator(dt(testIds.signInPassword)).locator('input').fill(password)
  await page.locator(dt(testIds.signInSubmit)).click()
  await expect(page.locator(dt(testIds.agencyLayout))).toBeVisible()
}

/** An agency with one brand; the page is signed in as `role` and on the brand page. */
async function setup(
  page: Page,
  request: APIRequestContext,
  role: 'admin' | 'agency_manager' | 'agency_staff',
  size = DESKTOP,
) {
  const admin = await seedAgencyAdmin(request)
  let email = admin.email
  let password = admin.password
  if (role !== 'admin') {
    email = `${role}-${Math.random().toString(36).slice(2, 8)}@example.test`
    password = 'Cata1yst-E2E-Role!'
    const res = await request.post('http://127.0.0.1:8000/api/v1/_test/agencies/setup', {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      data: { email, password, name: 'Role User', agency_ulid: admin.agencyUlid, role },
    })
    if (res.status() !== 201) throw new Error(`seed ${role} -> ${res.status()}`)
  }
  await page.setViewportSize(size)
  // The brand is made by the admin session, then the page signs in as the role under test.
  await signIn(page, admin.email, admin.password)
  const tag = Math.random().toString(36).slice(2, 8)
  const brand = await api(page, 'POST', `/agencies/${admin.agencyUlid}/brands`, {
    name: `Access Bolt ${tag}`,
    slug: `access-bolt-${tag}`,
    description: 'A brand for the client access check.',
    industry: 'Food',
    website_url: 'https://example.com',
  })
  const brandId = brand.data.id as string
  if (role !== 'admin') {
    await api(page, 'POST', '/auth/logout')
    await signIn(page, email, password)
  }
  await page.goto(`/brands/${brandId}`)
  await expect(page.locator(dt('client-access-panel'))).toBeVisible()
  return { admin, brandId, agencyUlid: admin.agencyUlid }
}

async function addPerson(page: Page, name: string, email: string): Promise<void> {
  await page.locator(dt('client-access-add-btn')).click()
  await page.locator(dt('client-access-name-input')).locator('input').fill(name)
  await page.locator(dt('client-access-email-input')).locator('input').fill(email)
  await page.locator(dt('client-access-add-save')).click()
}

const address = (p: string) => `${p}.${Math.random().toString(36).slice(2, 8)}@example.test`

test('empty state, then add a person: the list shows name, email and "Invited"', async ({
  page,
  request,
}) => {
  await setup(page, request, 'admin')
  await expect(page.locator(dt('client-access-empty'))).toContainText('No one has access yet')
  await expect(page.locator(dt('client-access-copy-btn'))).toBeDisabled()
  const email = address('anna')
  await addPerson(page, 'Anna Client', email)
  const row = page.locator('[data-test^="client-access-row-"]').first()
  await expect(row).toContainText('Anna Client')
  await expect(row).toContainText(email)
  await expect(row.locator(dt('client-access-status'))).toHaveText('Invited')
  await expect(row.locator(dt('client-access-last'))).toContainText('Never signed in')
  await expect(page.locator(dt('client-access-copy-btn'))).toBeEnabled()
})

test('the same address twice is refused with a plain line', async ({ page, request }) => {
  await setup(page, request, 'admin')
  const email = address('twice')
  await addPerson(page, 'First Person', email)
  await expect(page.locator('[data-test^="client-access-row-"]')).toHaveCount(1)
  await addPerson(page, 'Second Person', email)
  await expect(page.locator(dt('client-access-add-error'))).toContainText('already on this brand')
})

test('send the email again, and copy the link', async ({ page, context, request }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await setup(page, request, 'admin')
  await addPerson(page, 'Bea Client', address('bea'))
  const row = page.locator('[data-test^="client-access-row-"]').first()
  await row.locator(dt('client-access-send')).click()
  await expect(page.locator(dt('client-access-notice'))).toContainText('Email sent.')
  await page.locator(dt('client-access-copy-btn')).click()
  await expect(page.locator(dt('client-access-notice'))).toContainText('Link copied.')
  const copied = await page.evaluate(() => navigator.clipboard.readText())
  expect(copied).toMatch(/\/b\/[A-Za-z0-9_-]+$/)
})

test('remove access, give it back, delete (admin)', async ({ page, request }) => {
  await setup(page, request, 'admin')
  await addPerson(page, 'Cleo Client', address('cleo'))
  const row = page.locator('[data-test^="client-access-row-"]').first()
  await row.locator(dt('client-access-remove')).click()
  await expect(page.locator(dt('client-access-remove-message'))).toContainText('signed out at once')
  await page.locator(dt('client-access-remove-confirm')).click()
  await expect(row.locator(dt('client-access-status'))).toHaveText('Access removed')
  await expect(row.locator(dt('client-access-remove'))).toHaveCount(0)
  await row.locator(dt('client-access-restore')).click()
  await expect(row.locator(dt('client-access-status'))).toHaveText('Invited')
  // Delete is offered only for a person whose access was removed first.
  await expect(row.locator(dt('client-access-delete'))).toHaveCount(0)
  await row.locator(dt('client-access-remove')).click()
  await page.locator(dt('client-access-remove-confirm')).click()
  await expect(row.locator(dt('client-access-status'))).toHaveText('Access removed')
  await row.locator(dt('client-access-delete')).click()
  await page.locator(dt('client-access-delete-confirm')).click()
  await expect(page.locator('[data-test^="client-access-row-"]')).toHaveCount(0)
  await expect(page.locator(dt('client-access-empty'))).toBeVisible()
})

test('a manager can add, send and remove, but not delete', async ({ page, request }) => {
  await setup(page, request, 'agency_manager')
  await expect(page.locator(dt('client-access-add-btn'))).toBeVisible()
  await addPerson(page, 'Dan Client', address('dan'))
  const row = page.locator('[data-test^="client-access-row-"]').first()
  await expect(row.locator(dt('client-access-send'))).toBeVisible()
  await expect(row.locator(dt('client-access-remove'))).toBeVisible()
  await row.locator(dt('client-access-remove')).click()
  await page.locator(dt('client-access-remove-confirm')).click()
  await expect(row.locator(dt('client-access-status'))).toHaveText('Access removed')
  await expect(row.locator(dt('client-access-restore'))).toBeVisible()
  await expect(row.locator(dt('client-access-delete'))).toHaveCount(0)
})

test('staff see the list and can copy the link, with no buttons that change anything', async ({
  page,
  request,
}) => {
  const { admin, brandId } = await setup(page, request, 'agency_staff')
  void admin
  void brandId
  await expect(page.locator(dt('client-access-add-btn'))).toHaveCount(0)
  await expect(page.locator(dt('client-access-copy-btn'))).toBeVisible()
  await expect(page.locator(dt('client-access-explain'))).toContainText('safe to share')
  await expect(page.locator(dt('client-access-send'))).toHaveCount(0)
  await expect(page.locator(dt('client-access-remove'))).toHaveCount(0)
  await expect(page.locator(dt('client-access-delete'))).toHaveCount(0)
})

test('with the portal flag off the card is not on the page at all', async ({ page, request }) => {
  await setFeatureFlag(request, 'portal_enabled', false)
  try {
    const admin = await seedAgencyAdmin(request)
    await signIn(page, admin.email, admin.password)
    const tag = Math.random().toString(36).slice(2, 8)
    const brand = await api(page, 'POST', `/agencies/${admin.agencyUlid}/brands`, {
      name: `Off Bolt ${tag}`,
      slug: `off-bolt-${tag}`,
      description: 'A brand with the portal flag off.',
      industry: 'Food',
      website_url: 'https://example.com',
    })
    await page.goto(`/brands/${brand.data.id}`)
    await expect(page.locator(dt(testIds.agencyLayout))).toBeVisible()
    await expect(page.locator(dt('client-access-panel'))).toHaveCount(0)
    await expect(page.locator('body')).not.toContainText('Client access')
  } finally {
    await setFeatureFlag(request, 'portal_enabled', true)
  }
})

test('on a phone nothing inside the card sticks out of the card', async ({ page, request }) => {
  await setup(page, request, 'admin', PHONE)
  await addPerson(page, 'Eli With A Rather Long Name Client', address('eli.with.a.long.address'))
  await expect(page.locator('[data-test^="client-access-row-"]')).toHaveCount(1)
  // The agency shell keeps its 280 px menu open next to the page at 390 wide, and the whole Brand page is already wider than a phone
  // with the card off (measured: 125 px, tech-debt 79). So the page's own scroll width cannot be the test: close the menu, then check
  // that none of the card's own parts leave the card's box.
  await page.locator('.v-app-bar-nav-icon').click()
  await page.waitForTimeout(500)
  const outside = await page.evaluate(() => {
    const panel = document.querySelector('[data-test="client-access-panel"]') as HTMLElement
    const box = panel.getBoundingClientRect()
    return [...panel.querySelectorAll('*')]
      .filter((e) => {
        const r = e.getBoundingClientRect()
        return r.width > 0 && (r.right > box.right + 1 || r.left < box.left - 1)
      })
      .map((e) => e.tagName + ' ' + (e.getAttribute('data-test') ?? ''))
  })
  expect(outside).toEqual([])
})

for (const [label, size] of [
  ['1600 wide', DESKTOP],
  ['390 wide', PHONE],
] as const) {
  test(`the status pills line up at one left edge in every row (${label})`, async ({
    page,
    request,
  }) => {
    await setup(page, request, 'admin', size)
    await addPerson(page, 'Ann Short', address('ann'))
    await addPerson(
      page,
      'Bertram A Rather Long Name Client',
      address('bertram.with.a.long.address'),
    )
    await addPerson(page, 'Cy', address('cy'))
    const rows = page.locator('[data-test^="client-access-row-"]')
    await expect(rows).toHaveCount(3)
    // Two different pill texts, so two different pill widths: "Invited" and "Access removed".
    await rows.nth(1).locator(dt('client-access-remove')).click()
    await page.locator(dt('client-access-remove-confirm')).click()
    await expect(rows.nth(1).locator(dt('client-access-status'))).toHaveText('Access removed')
    const edges = await rows.evaluateAll((list) =>
      list.map((row) => {
        const left = (selector: string) =>
          Math.round(row.querySelector(selector)!.getBoundingClientRect().left * 10) / 10
        return {
          pill: left('[data-test="client-access-status"]'),
          last: left('[data-test="client-access-last"]'),
        }
      }),
    )
    expect(new Set(edges.map((e) => e.pill)).size).toBe(1)
    expect(new Set(edges.map((e) => e.last)).size).toBe(1)
  })
}
