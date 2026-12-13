import { mkdirSync } from 'node:fs'

import { expect, test, type BrowserContext, type Page } from '@playwright/test'

import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, ADMIN, signInAdmin, signInAgency } from '../pl71/kit'
import { ask, openDialog, openStep, setUsed, T, uspsPath, worker } from './kit'

/**
 * PL-9.1 — the admin page "AI limits" in a real browser, and what it does on the agency's side: nothing set (no run is possible anywhere),
 * each limit set with a reason, the first run, an agency's own amount, the last changes, and the flag switched off.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.pl91.config.ts playwright/pl91/pl91-limits.spec.ts`.
 */
const SHOTS = process.env.PL91_SHOTS ?? 'test-results/pl91-shots'
const A = (id: string): string => `[data-testid="admin-ai-limit${id}"]`
const FLAG = 'http://127.0.0.1:8000/api/v1/_test/feature-flag/ai_enabled'
const JSON_ONLY = { headers: { Accept: 'application/json' } }

test.describe.configure({ mode: 'serial' })

let adminCtx: BrowserContext
let adaCtx: BrowserContext
let admin: Page
let ada: Page

async function shot(page: Page, name: string): Promise<void> {
  await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true, animations: 'disabled' })
}
async function fill(amount: string | null, reason: string): Promise<void> {
  if (amount !== null) await admin.locator(`${A('-amount')} input`).fill(amount)
  await admin
    .locator(`${A('-reason')} textarea`)
    .first()
    .fill(reason)
  await admin.locator(A('-save')).click()
  await expect(admin.locator(A('-dialog'))).toHaveCount(0, { timeout: 15_000 })
}

test.beforeAll(async ({ browser, request }) => {
  test.setTimeout(240_000)
  mkdirSync(SHOTS, { recursive: true })
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  const size = { viewport: { width: 1600, height: 1000 } }
  // The admin's set-up calls the test helpers, as the PL-7.1 admin specs do.
  adminCtx = await browser.newContext({
    ...size,
    extraHTTPHeaders: { 'X-Test-Helper-Token': process.env.TEST_HELPERS_TOKEN ?? '' },
  })
  adaCtx = await browser.newContext(size)
  admin = await adminCtx.newPage()
  ada = await adaCtx.newPage()
  await signInAdmin(admin)
  await signInAgency(ada, ADA)
})
test.afterAll(async ({ request }) => {
  await adminCtx.close()
  await adaCtx.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('nothing set: the page says that no AI run is possible, and the plan’s figures are only greyed examples', async () => {
  await admin.goto(`${ADMIN}/ai-limits`)
  await expect(admin.locator(A('s-none'))).toContainText(
    'No AI run is possible until a limit is set',
    {
      timeout: 30_000,
    },
  )
  for (const scope of ['platform', 'agency_default', 'run'])
    await expect(admin.locator(A(`-amount-${scope}`))).toHaveText('Not set')
  await expect(admin.locator(A('s-no-agency'))).toBeVisible()
  await expect(admin.locator(A('s-no-change'))).toBeVisible()
  await expect(admin.locator(A('s-service'))).toContainText('Sample texts, no AI service')
  await shot(admin, 'a1-limits-nothing-set')

  await admin.locator(A('-change-platform')).click()
  const field = admin.locator(`${A('-amount')} input`)
  await expect(field).toHaveValue('')
  await expect(field).toHaveAttribute('placeholder', '250')
  await expect(admin.locator(A('-save'))).toBeDisabled()
  // A reason alone does not send the example.
  await admin
    .locator(`${A('-reason')} textarea`)
    .first()
    .fill('An invented reason for the walk.')
  await expect(admin.locator(A('-save'))).toBeDisabled()
  await shot(admin, 'a2-limit-dialog-empty')
  await field.fill('250')
  await admin
    .locator(`${A('-reason')} textarea`)
    .first()
    .fill('short')
  await expect(admin.locator(A('-save'))).toBeDisabled()
  await fill('250', 'The first amount, for the browser spec.')
  await expect(admin.locator(A('-amount-platform'))).toHaveText('$250.00')
  await expect(admin.locator(A('s-none'))).toBeVisible()

  // Two of three are not enough: the agency is still refused.
  await openStep(ada, uspsPath(1))
  await openDialog(ada)
  await expect(ada.locator(T('ai-ask-refused'))).toContainText('No spending limit is set yet')
  await ada.locator(T('ai-ask-cancel')).click()
})

test('with the three amounts set a run is possible, and what it cost is on the page', async () => {
  await admin.locator(A('-change-agency_default')).click()
  await fill('50', 'The default, for the browser spec.')
  await admin.locator(A('-change-run')).click()
  await fill('0.50', 'The most for one draft, for the browser spec.')
  await expect(admin.locator(A('s-none'))).toHaveCount(0)
  await expect(admin.locator(A('-amount-run'))).toHaveText('$0.50')
  await expect(admin.locator(A('-change'))).toHaveCount(3)

  await ask(ada)
  worker()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(6, { timeout: 15_000 })
  await admin.reload()
  const row = admin.locator(A('-agency'))
  await expect(row).toHaveCount(1, { timeout: 30_000 })
  await expect(row).toContainText('PL-3.2 Walk Agency A')
  // Rounded up to a cent: something was used, and it is never shown as nothing.
  await expect(row.locator(A('-agency-used'))).not.toHaveText('$0.00')
  setUsed(1_234)
  await admin.reload()
  await expect(admin.locator(A('s-used'))).toContainText('$12.34 of $250.00', { timeout: 30_000 })
  await shot(admin, 'a3-limits-set-and-used')
})

test('an agency’s own amount: picked by name, shown, kept in the changes, taken away again', async () => {
  await admin.locator(A('-add-agency')).click()
  await admin.locator(`${A('-agency-pick')} input`).fill('Walk Agency B')
  await admin.getByRole('option', { name: 'PL-3.2 Walk Agency B' }).click()
  await shot(admin, 'a4-own-amount-dialog')
  await fill('10', 'A small amount for a small agency.')
  const b = admin.locator(A('-agency')).filter({ hasText: 'Walk Agency B' })
  await expect(b.locator(A('-agency-own'))).toHaveText('$10.00')
  await expect(b.locator(A('-agency-used'))).toHaveText('$0.00')
  await expect(admin.locator(A('-change')).first()).toContainText(
    'A small amount for a small agency.',
  )
  await shot(admin, 'a5-own-amount')
  await b.locator(A('-agency-remove')).click()
  await fill(null, 'Back to the default, for the spec.')
  await expect(b).toHaveCount(0)
  await expect(admin.locator(A('-change'))).toHaveCount(5)
  await admin.setViewportSize({ width: 1280, height: 800 })
  expect(
    await admin.evaluate(() => document.documentElement.scrollWidth - window.innerWidth),
  ).toBeLessThanOrEqual(0)
  await shot(admin, 'a6-limits-laptop')
  await admin.setViewportSize({ width: 1600, height: 1000 })
})

test('flag off: no menu entry and no request; the address itself says so in one sentence', async ({
  request,
}) => {
  const entry = admin.getByRole('link', { name: 'AI limits' })
  await admin.goto(`${ADMIN}/`)
  await expect(entry).toBeVisible({ timeout: 30_000 })
  await shot(admin, 'a7-menu-flag-on')
  expect((await request.delete(FLAG, JSON_ONLY)).status()).toBe(200)
  const calls: string[] = []
  admin.on('request', (r) => {
    if (r.url().includes('/ai-limits') && r.url().includes('/api/')) calls.push(r.url())
  })
  await admin.goto(`${ADMIN}/`)
  await expect(admin.getByRole('link', { name: 'Feature flags' })).toBeVisible({ timeout: 30_000 })
  await expect(entry).toHaveCount(0)
  expect(calls).toEqual([])
  await admin.goto(`${ADMIN}/ai-limits`)
  await expect(admin.locator(A('s-off'))).toBeVisible({ timeout: 30_000 })
  await shot(admin, 'a8-limits-flag-off')
})
