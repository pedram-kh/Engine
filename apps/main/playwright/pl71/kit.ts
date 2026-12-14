import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { expect, type Page } from '@playwright/test'

import { mintTotpCodeForEmail, mintTotpFromSecret } from '../fixtures/test-helpers'

/** The E2E-only password of every walk account in the throwaway `pl71_e2e` database (a test value; never used anywhere else). */
export const E2E_PASSWORD = 'Pl71-e2e-walk-only-9'

export const EDNA = 'edna@pl71-walk.example.test'
export const ELI = 'eli@pl71-walk.example.test'
export const STAFF = 'staff@pl32-walk.local'
export const MANAGER = 'manager@pl32-walk.local'
export const ADA = 'admin@pl32-walk.local'
/** Agency A's second admin (Pedram's ruling of 2026-12-08), so a removed admin can be tested. */
export const AVA = 'ava@pl71-walk.example.test'

export const ADMIN = 'http://127.0.0.1:5174'
export const API = 'http://127.0.0.1:8000'
const ADMIN_PASSWORD = 'Pl71-e2e-admin-only-9'

export interface Ids {
  agencyA: string
  agencyB: string
  edna: string
  eli: string
  ava: string
  manager: string
  staff: string
  bea: string
  filipJob: string
  hanaJob: string
  brand: string
  wave: string
  campaign: string
}

export function ids(): Ids {
  return JSON.parse(readFileSync('/tmp/pl71/ids.json', 'utf8')) as Ids
}

/** No signed link anywhere in the page's markup (PL-8X, tech-debt 189: thumbnails on a canvas, players' links set by script). */
export async function noSignedLink(page: Page): Promise<void> {
  expect(await page.content()).not.toMatch(/X-Amz-|Signature=/)
}

/** At least one of the matching thumbnails is drawn (a loaded picture, not the placeholder), and its link is not in the page. */
export async function thumbnailsDrawn(page: Page, within: string): Promise<void> {
  await expect(
    page.locator(`${within} [data-test="ad-thumb-image"][data-drawn="yes"]`).first(),
  ).toBeVisible({ timeout: 30_000 })
  await noSignedLink(page)
}

/** The player has a picture to show and moves on from its start, and its link is not in the page. */
export async function playsUnlinked(page: Page, video: string): Promise<void> {
  const v = page.locator(video)
  await expect(v).toBeVisible({ timeout: 30_000 })
  await expect
    .poll(() => v.evaluate((e) => (e as HTMLVideoElement).readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(2)
  await noSignedLink(page)
  await v.evaluate((e) => (e as HTMLVideoElement).play())
  await expect
    .poll(() => v.evaluate((e) => (e as HTMLVideoElement).currentTime), { timeout: 20_000 })
    .toBeGreaterThan(0)
  await noSignedLink(page)
}

export async function signInMain(page: Page, email: string): Promise<void> {
  await page.goto('/sign-in')
  await page.locator('[data-test="sign-in-email"] input').fill(email)
  await page.locator('[data-test="sign-in-password"] input').fill(E2E_PASSWORD)
  await page.locator('[data-test="sign-in-submit"]').click()
  await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
}

/**
 * Sign in an agency member who may need two-step (walk fixes 2026-12-08): a code is made from the stored secret when the sign-in asks
 * for one; when the app asks the person to set two-step up, the new secret is read from the page and the set-up is finished.
 */
export async function signInAgency(page: Page, email: string): Promise<void> {
  await page.goto('/sign-in')
  await page.locator('[data-test="sign-in-email"] input').fill(email)
  await page.locator('[data-test="sign-in-password"] input').fill(E2E_PASSWORD)
  await page.locator('[data-test="sign-in-submit"]').click()
  const totp = page.locator('[data-test="sign-in-totp"] input')
  await page.waitForFunction(
    () =>
      !location.pathname.startsWith('/sign-in') ||
      document.querySelector('[data-test="sign-in-totp"]') !== null,
    null,
    { timeout: 30_000 },
  )
  if (await totp.isVisible()) {
    const code = await mintTotpCodeForEmail(page.context().request, email)
    await totp.fill(code.code)
    await page.locator('[data-test="sign-in-submit"]').click()
    await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'), { timeout: 30_000 })
  }
  // Wait until the app has settled on a shell or on the two-step set-up (it may move there only after its first request).
  await page.waitForFunction(
    () =>
      ['enable-totp-page', 'agency-layout', 'editor-layout', 'no-workspace-page'].some(
        (id) => document.querySelector(`[data-test="${id}"]`) !== null,
      ),
    null,
    { timeout: 30_000 },
  )
  await enrolIfAsked(page)
}

/**
 * Opens an agency address; when the app asks for two-step set-up first (an agency admin's pages do), finishes it and opens the
 * address again.
 */
export async function gotoAgency(page: Page, path: string, ready: string): Promise<void> {
  await page.goto(path)
  const target = page.locator(`[data-test="${ready}"]`)
  const setup = page.locator('[data-test="enable-totp-page"]')
  await expect(target.or(setup)).toBeVisible({ timeout: 30_000 })
  if (await setup.isVisible()) {
    await enrolIfAsked(page)
    await page.goto(path)
  }
  await expect(target).toBeVisible()
}

async function enrolIfAsked(page: Page): Promise<void> {
  if (await page.locator('[data-test="enable-totp-page"]').isVisible()) {
    const key = page.locator('[data-test="enable-totp-manual-key"]')
    await expect(key).toBeVisible()
    const secret = (await key.innerText()).trim()
    const code = await mintTotpFromSecret(page.context().request, secret)
    await page.locator('[data-test="enable-totp-code"] input').fill(code.code)
    await page.locator('[data-test="enable-totp-submit"]').click()
    await expect(page.locator('[data-test="recovery-codes-confirm"]')).toBeEnabled({
      timeout: 10_000,
    })
    await page.locator('[data-test="recovery-codes-confirm"]').click()
    await page.waitForURL((u) => !u.pathname.startsWith('/auth/2fa'), { timeout: 30_000 })
  }
}

/** A fresh platform admin, enrolled in two-step, signed in to the admin app. */
export async function signInAdmin(page: Page): Promise<void> {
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

/** The platform admin removes one member from an agency, with a reason, through the admin app's dialog. */
export async function openRemove(
  page: Page,
  agency: string,
  user: string,
  reason: string,
): Promise<void> {
  await page.goto(`${ADMIN}/agencies/${agency}`)
  await page.locator(`[data-testid="admin-agency-members-menu-${user}"]`).click()
  await page.locator(`[data-testid="admin-agency-members-remove-${user}"]`).click()
  await page.locator('[data-testid="admin-member-mfa-dialog-reason"] textarea').first().fill(reason)
  await page.locator('[data-testid="admin-member-mfa-dialog-confirm"]').click()
}

/** Removes the member and waits for the page to say so. */
export async function removeMember(
  page: Page,
  agency: string,
  user: string,
  reason: string,
): Promise<void> {
  await openRemove(page, agency, user, reason)
  await expect(page.getByText('Member removed. They have been emailed.')).toBeVisible()
  await expect(page.locator(`[data-testid="admin-agency-members-menu-${user}"]`)).toHaveCount(0)
}

const DUMMY = '01HZZZZZZZZZZZZZZZZZZZZZZZ'

/**
 * Every address of the agency shell (each route whose guards carry `requireAgencyMember`, named `requireNotEditor` before the walk
 * fix A1), read from the router file itself so a new agency route is covered without editing this spec. A child path is joined to
 * its parent; every `:param` becomes a made-up ULID.
 */
export function agencyAddresses(): string[] {
  return addressesCarrying('requireAgencyMember')
}

/** Every address of the editor workspace (each route whose guards carry `requireEditor`). */
export function editorAddresses(): string[] {
  return addressesCarrying('requireEditor')
}

/** Every address of a creator's own pages, read from their router file, so a new creator page is covered without editing this spec. */
export function creatorAddresses(): string[] {
  return addressesCarrying('requireAuth', '../../src/modules/creators/routes.ts')
}

function addressesCarrying(guard: string, file = '../../src/modules/auth/routes.ts'): string[] {
  const source = readFileSync(fileURLToPath(new URL(file, import.meta.url)), 'utf8')
  const out: string[] = []
  let parent = ''
  const re = /path: '([^']*)'/g
  const hits = [...source.matchAll(re)]
  hits.forEach((m, i) => {
    const path = m[1] ?? ''
    if (path.startsWith('/')) parent = path
    const end = hits[i + 1]?.index ?? source.length
    const block = source.slice(m.index ?? 0, end)
    if (!block.includes(`'${guard}'`)) return
    const full = path.startsWith('/') ? path : `${parent}/${path}`
    out.push(full.replace(/:[A-Za-z]+/g, DUMMY))
  })
  return out
}
