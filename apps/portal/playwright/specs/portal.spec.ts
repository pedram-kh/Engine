import { expect, test } from '@playwright/test'

import {
  Agency,
  API,
  mailsTo,
  PORTAL_ORIGIN,
  readCode,
  setFlags,
  signInThroughPage,
  tag,
  testAddress,
} from '../fixtures/stack'

/**
 * PL-4.1 stage 2 part 4: the portal in a real browser (portal.localhost) against the real API, the real database and the real
 * mail catcher. Serial. Each test makes its own agency, brand and people through the API, with made-up addresses on the reserved
 * test domain. Codes are read from the mail catcher's API and never printed.
 */

test.describe.configure({ mode: 'serial' })
test.setTimeout(30_000)

test.beforeAll(async ({ request }) => {
  await setFlags(request, true)
})
test.afterAll(async ({ request }) => {
  await setFlags(request, false)
})

async function world(request: Parameters<typeof Agency.seed>[0]) {
  const agency = await Agency.seed(request)
  const brand = await agency.brand()
  const email = testAddress('mira')
  const personId = await agency.addPerson(brand.id, 'Mira Client', email)
  return { agency, brand, email, personId }
}

test('request a code, read it in the mail, sign in, stay signed in on reload, sign out', async ({
  page,
  request,
}) => {
  const { agency, brand, email } = await world(request)
  await signInThroughPage(page, request, brand.key, email)
  await expect(page.locator('[data-test="portal-brand"]')).toContainText(brand.name)
  await expect(page.locator('[data-test="portal-person"]')).toContainText('Mira Client')
  await expect(page.locator('[data-test="home-empty"]')).toContainText(
    'Nothing has been shared yet.',
  )
  await page.reload()
  await expect(page.locator('[data-test="home-heading"]')).toBeVisible()
  await page.locator('[data-test="portal-signout"]').click()
  await expect(page.locator('[data-test="signin-heading"]')).toBeVisible()
  await page.goto(page.url().replace(/\/$/, ''))
  await expect(page.locator('[data-test="signin-heading"]')).toBeVisible()
  await agency.dispose()
})

test('a wrong code gets one plain line', async ({ page, request }) => {
  const { agency, brand, email } = await world(request)
  await page.goto(`/b/${brand.key}`)
  await page.locator('[data-test="signin-email"] input').fill(email)
  await page.locator('[data-test="signin-send"]').click()
  const real = await readCode(request, email)
  const wrong = real === '000000' ? '111111' : '000000'
  await page.locator('[data-test="code-input"] input').fill(wrong)
  await expect(page.locator('[data-test="code-error"]')).toHaveText(
    'That code did not work. Check it, or ask for a new one.',
  )
  await agency.dispose()
})

test('an old code is refused with the same plain line', async ({ page, request }) => {
  const { agency, brand, email } = await world(request)
  await page.goto(`/b/${brand.key}`)
  await page.locator('[data-test="signin-email"] input').fill(email)
  await page.locator('[data-test="signin-send"]').click()
  const code = await readCode(request, email)
  const future = new Date(Date.now() + 11 * 60_000).toISOString()
  const set = await request.post(`${API}/_test/clock`, {
    data: { at: future },
    headers: { Accept: 'application/json' },
  })
  expect(set.status()).toBe(200)
  try {
    await page.locator('[data-test="code-input"] input').fill(code)
    await expect(page.locator('[data-test="code-error"]')).toContainText('did not work')
  } finally {
    await request.post(`${API}/_test/clock/reset`, { headers: { Accept: 'application/json' } })
  }
  await agency.dispose()
})

test('the fourth code request in ten minutes is refused with "too many"', async ({
  page,
  request,
}) => {
  const { agency, brand, email } = await world(request)
  await page.goto(`/b/${brand.key}`)
  const ask = async () => {
    await page.locator('[data-test="signin-email"] input').fill(email)
    await page.locator('[data-test="signin-send"]').click()
  }
  for (let i = 0; i < 3; i++) {
    await page.goto(`/b/${brand.key}`)
    await ask()
    await page.locator('[data-test="code-input"]').waitFor()
  }
  await page.goto(`/b/${brand.key}`)
  await ask()
  await expect(page.locator('[data-test="signin-error"]')).toContainText('Too many tries')
  await agency.dispose()
})

test('an address that is not listed gets the same page and no e-mail', async ({
  page,
  request,
}) => {
  const { agency, brand } = await world(request)
  const stranger = testAddress('nobody')
  await page.goto(`/b/${brand.key}`)
  await page.locator('[data-test="signin-email"] input').fill(stranger)
  await page.locator('[data-test="signin-send"]').click()
  await expect(page.locator('[data-test="code-input"]')).toBeVisible()
  await page.waitForTimeout(500)
  expect(await mailsTo(request, stranger)).toHaveLength(0)
  await page.locator('[data-test="code-input"] input').fill('123456')
  await expect(page.locator('[data-test="code-error"]')).toContainText('did not work')
  await agency.dispose()
})

test('removing access ends the session on the next click', async ({ page, request }) => {
  const { agency, brand, email, personId } = await world(request)
  await signInThroughPage(page, request, brand.key, email)
  await agency.removeAccess(brand.id, personId)
  await page.locator('[data-test="portal-nav-home"]').click()
  await expect(page.locator('[data-test="signin-ended"]')).toBeVisible()
  await agency.dispose()
})

test("another brand's link sends a signed-in person back to their own brand", async ({
  page,
  request,
}) => {
  const { agency, brand, email } = await world(request)
  const other = await agency.brand()
  await signInThroughPage(page, request, brand.key, email)
  await page.goto(`/b/${other.key}/home`)
  await expect(page.locator('[data-test="portal-brand"]')).toContainText(brand.name)
  await expect(page).toHaveURL(new RegExp(`/b/${brand.key}`))
  await agency.dispose()
})

test('a link that does not exist shows the one neutral page', async ({ page }) => {
  await page.goto('/b/not-a-real-link')
  await expect(page.locator('[data-test="unavailable-heading"]')).toBeVisible()
})

test('an agency session is refused by the portal, and a client session by the agency API', async ({
  page,
  request,
}) => {
  const { agency, brand, email } = await world(request)
  // PL-8 R.5.1: the agency's own address is refused on portal paths before any session is read...
  expect(await agency.portalMe()).toBe(403)
  // ...and with the portal's own address, the agency's cookies sign no one in.
  expect(await agency.portalMe(PORTAL_ORIGIN)).toBe(401)
  await signInThroughPage(page, request, brand.key, email)
  const statuses = await page.evaluate(async (ulid) => {
    const get = async (p: string) =>
      (
        await fetch(`/api/v1${p}`, {
          credentials: 'include',
          headers: { Accept: 'application/json' },
        })
      ).status
    return [
      await get('/me'),
      await get(`/agencies/${ulid}/brands`),
      await get(`/agencies/${ulid}/brands/x/client-access`),
    ]
  }, agency.ulid)
  expect(statuses.every((s) => s === 401 || s === 403 || s === 404)).toBe(true)
  expect(statuses[0]).toBe(401)
  await agency.dispose()
})

test('the language follows the browser and has a switch', async ({ browser }) => {
  const context = await browser.newContext({ locale: 'de-DE' })
  const page = await context.newPage()
  await page.goto('/b/not-a-real-link')
  await expect(page.locator('[data-test="portal-language"]')).toBeVisible()
  // Found in the real browser pass: the select once stretched to the whole page height inside the column frame.
  const box = await page.locator('[data-test="portal-language"]').boundingBox()
  expect(box?.height ?? 999).toBeLessThan(80)
  await expect(page.locator('html')).toHaveAttribute('lang', /^de/)
  await context.close()
  void tag
})

test('the portal wears the platform look, in a real browser, on every page and at both widths', async ({
  page,
  request,
}) => {
  const { agency, brand, email } = await world(request)
  const measure = () =>
    page.evaluate(() => {
      const css = (s: string, props: string[]) => {
        const el = document.querySelector(s)
        if (!el) return null
        const c = getComputedStyle(el)
        const r = el.getBoundingClientRect()
        return {
          ...Object.fromEntries(props.map((p) => [p, c.getPropertyValue(p)])),
          top: r.top,
          right: r.right,
          width: r.width,
          height: r.height,
        }
      }
      return {
        card: css('[data-test="auth-card"]', ['background-color', 'border-radius', 'padding-top']),
        logo: css('[data-test="auth-shell-logo"]', []),
        label: document.querySelector('[data-test="portal-label"]')?.textContent?.trim() ?? null,
        button: css('button.v-btn--variant-flat', [
          'border-radius',
          'font-weight',
          'letter-spacing',
          'text-transform',
        ]),
        language: css('[data-test="portal-language"]', []),
        field: css('.v-field', ['border-radius']),
        text: document.body.innerText,
      }
    })
  for (const size of [
    { width: 1600, height: 1000 },
    { width: 390, height: 844 },
  ]) {
    await page.setViewportSize(size)
    await page.goto(`/b/${brand.key}?ended=1`)
    await expect(page.locator('[data-test="signin-ended"]')).toBeVisible()
    const signIn = await measure()
    // The platform sign-in card: the global dark surface, 4px corners, 24px padding, the Catalyst logo above it.
    expect(signIn.card).toMatchObject({
      'background-color': 'rgb(24, 24, 27)',
      'border-radius': '4px',
      'padding-top': '24px',
    })
    expect(signIn.logo?.height).toBe(28)
    expect(signIn.label).toBe('Client portal')
    // The app's primary button: radius 8, weight 600, no tracking, nothing upper-cased.
    expect(signIn.button).toMatchObject({
      'border-radius': '8px',
      'font-weight': '600',
      'letter-spacing': 'normal',
      'text-transform': 'none',
    })
    expect(signIn.field).toMatchObject({ 'border-radius': '8px' })
    // The language switch is a small control in the top corner of the card column, 120 wide.
    expect(signIn.language?.width).toBe(120)
    expect(signIn.language?.height).toBeLessThanOrEqual(40)
    // Signed out, the page says nothing about the brand.
    expect(signIn.text).not.toContain(brand.name)
    await page.goto('/b/not-a-link')
    await expect(page.locator('[data-test="unavailable-heading"]')).toBeVisible()
    const neutral = await measure()
    expect(neutral.label).toBe('Client portal')
    expect(neutral.language?.width).toBe(120)
    expect(neutral.language?.right).toBe(signIn.language?.right)
  }
  await page.setViewportSize({ width: 1552, height: 900 })
  await signInThroughPage(page, request, brand.key, email)
  // Frame 13:4096 / 13:5062 top bar: 72 high, the Catalyst logo 100 wide, a 32px brand tile, the brand name, one active tab.
  const bar = await page.evaluate(() => {
    const r = (s: string) => document.querySelector(s)!.getBoundingClientRect()
    const header = r('[data-test="portal-header"]')
    return {
      height: header.height,
      logo: r('[data-test="portal-logo"]').width,
      tile: r('.portal-header__tile').width,
      color: getComputedStyle(document.querySelector('[data-test="portal-header"]')!)
        .backgroundColor,
    }
  })
  expect(bar).toEqual({ height: 72, logo: 100, tile: 32, color: 'rgb(21, 21, 22)' })
  await agency.dispose()
})
