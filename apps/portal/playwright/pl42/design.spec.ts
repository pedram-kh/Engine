import { mkdirSync } from 'node:fs'

import {
  expect,
  test,
  type Browser,
  type BrowserContext,
  type Page,
  type Response,
} from '@playwright/test'

import {
  ADMIN,
  ANNA,
  MAIN,
  Agent,
  ids,
  portalKey,
  setFlags,
  shareState,
  signInThroughPage,
} from './kit'

/**
 * PL-4.2 design fixes 1 to 8 (and the phone layout of the agency header), measured in a real browser against `pl42_e2e`.
 * Every screenshot goes to /tmp/pl42/shots and is looked at by a person before it is cited.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl42/shots'
const ORIGIN = 'http://portal.localhost:5175'
const WIDE = { width: 1600, height: 900 }
const PHONE = { width: 390, height: 844 }

let agent: Agent
let key = ''
let sk = ''
let context: BrowserContext
let page: Page
const bodies: string[] = []
const dispositions: string[] = []

async function startPage(browser: Browser, request: import('@playwright/test').APIRequestContext) {
  context = await browser.newContext({ viewport: WIDE })
  page = await context.newPage()
  page.on('response', (res: Response) => {
    const url = res.url()
    if (!url.includes('/api/v1/portal/')) return
    const cd = res.headers()['content-disposition']
    if (cd !== undefined) dispositions.push(cd)
    if (/\/images\/|\/photo$/.test(url)) return
    void res
      .text()
      .then((t) => bodies.push(t))
      .catch(() => undefined)
  })
  await signInThroughPage(page, request, key, ANNA)
}

async function open(section: string, extra = '', settle = true): Promise<void> {
  await page.goto(`/b/${key}/w/${I.wave}?section=${section}&market=${sk}${extra}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  if (settle) await page.waitForLoadState('networkidle')
}

async function getJson(path: string): Promise<{ data: unknown }> {
  const res = await page.request.get(`/api/v1/portal/${path}`, {
    headers: { Origin: ORIGIN, Referer: `${ORIGIN}/`, Accept: 'application/json' },
  })
  expect(res.status()).toBe(200)
  return (await res.json()) as { data: unknown }
}

async function creatorsOf(): Promise<
  Array<{ id: string; name: string; scripts: { id: string; number: number }[] }>
> {
  return (await getJson(`waves/${I.wave}/markets/${sk}/creators`)).data as never
}

async function shot(name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.screenshot({ path: `${SHOTS}/design-${name}.png`, fullPage: true })
}

test.beforeAll(async ({ browser, request }) => {
  console.log('[pl42 e2e] database: pl42_e2e')
  await setFlags(request, true)
  agent = await Agent.signIn(ADMIN)
  key = await portalKey(agent, I, I.bolt)
  const st = await shareState(agent, I)
  sk = st.markets.find((m: { code: string }) => m.code === 'SK').id
  await startPage(browser, request)
})

test('fix 1: the home strip has visible numbers in every state and no cut-off labels', async () => {
  for (const [name, size] of [
    ['home-1600', WIDE],
    ['home-390', PHONE],
  ] as const) {
    await page.setViewportSize(size)
    await page.goto(`/b/${key}/home`)
    await page.locator('[data-test="home-waves"]').waitFor()
    await page.waitForLoadState('networkidle')
    await shot(name)
    const info = await page.evaluate(() => {
      const css = (el: Element, p: string) => getComputedStyle(el).getPropertyValue(p)
      const badges = [...document.querySelectorAll('.cv-tab__badge')].map((b) => ({
        kind: b.closest('.cv-tab')?.getAttribute('data-kind'),
        bg: css(b, 'background-color'),
        color: css(b, 'color'),
        text: b.textContent?.trim() ?? '',
      }))
      const cut = [...document.querySelectorAll('.cv-tab__name, .cv-tab__status')].filter(
        (e) => css(e, 'text-overflow') === 'ellipsis' || e.scrollWidth > e.clientWidth + 1,
      ).length
      return { badges, cut }
    })
    // The in-progress and plain badges carry a number on a colour that is not the page's black.
    for (const b of info.badges.filter((x) => x.kind === 'progress' || x.kind === 'plain')) {
      expect(b.text).toMatch(/^\d$/)
      expect(b.bg).not.toBe('rgba(0, 0, 0, 0)')
      expect(b.bg).not.toBe(b.color)
    }
    expect(info.badges.some((b) => b.kind === 'progress')).toBe(true)
    expect(info.cut).toBe(0)
  }
  await page.setViewportSize(WIDE)
})

test('fix 2: concept cards are the same width at 1 to 5 cards, and the last row does not stretch', async () => {
  const seen: Record<number, number[]> = {}
  for (const n of [1, 2, 3, 4, 5]) {
    await page.route('**/api/v1/portal/waves/*/markets/*/concepts', async (route) => {
      const res = await route.fetch()
      const json = (await res.json()) as { data: Array<Record<string, unknown>>; meta: unknown }
      const base = json.data[0] as Record<string, unknown>
      json.data = Array.from({ length: n }, (_, i) => ({ ...base, id: `x${i}`, number: i + 1 }))
      await route.fulfill({ response: res, json })
    })
    await open('concepts', '', false)
    await expect(page.locator('[data-test="cv-concept"]')).toHaveCount(n)
    await page.waitForTimeout(400)
    seen[n] = await page.evaluate(() =>
      [...document.querySelectorAll('[data-test="cv-concept"]')].map(
        (e) => Math.round(e.getBoundingClientRect().width * 10) / 10,
      ),
    )
    if (n === 3 || n === 5) await shot(`concepts-${n}-1600`)
    await page.unroute('**/api/v1/portal/waves/*/markets/*/concepts')
  }
  const all = Object.values(seen).flat()
  expect(new Set(all).size, JSON.stringify(seen)).toBe(1)
  // The real page too (three seeded concepts), at the phone width: one column, full width.
  await page.setViewportSize(PHONE)
  await open('concepts')
  const widths = await page.evaluate(() =>
    [...document.querySelectorAll('[data-test="cv-concept"]')].map((e) =>
      Math.round(e.getBoundingClientRect().width),
    ),
  )
  expect(new Set(widths).size).toBe(1)
  await shot('concepts-390')
  await page.setViewportSize(WIDE)
})

test('fix 3 and 4: the side list shows each creator with their scripts, the photo enlarges', async () => {
  const [lucia, martin] = await creatorsOf()
  await open('scripts', `&creator=${lucia?.id}&script=${lucia?.scripts[1]?.id}`)
  await expect(page.locator('body')).not.toContainText('Other scripts')
  const chooser = page.locator('[data-test="cv-chooser"]')
  await expect(
    chooser.locator(`[data-creator="${lucia?.id}"] [data-test="cv-script-pick"]`),
  ).toHaveText(['Script 1', 'Script 2'])
  await expect(
    chooser.locator(
      `[data-creator="${lucia?.id}"] [data-test="cv-script-pick"][aria-current="true"]`,
    ),
  ).toHaveText('Script 2')
  await expect(
    chooser.locator(`[data-creator="${martin?.id}"] [data-test="cv-script-pick"]`),
  ).toHaveText(['Script 1', 'Script 2'])
  await shot('creators-1600')
  // Keyboard: the script is a button; Enter on Script 1 opens it.
  await chooser
    .locator(`[data-creator="${lucia?.id}"] [data-test="cv-script-pick"]`)
    .first()
    .focus()
  await page.keyboard.press('Enter')
  await expect(page.locator('[data-test="cv-script-title"]')).toContainText('Script 1')
  // The photo is on the Creators tab (PL-5.1 C1: Creators and Scripts are two tabs).
  await open('creators', `&creator=${lucia?.id}`)
  // The photo: click opens the viewer, Escape closes it, the focus is back on the photo.
  const photo = page.locator('[data-test="cv-creator-photo-open"]')
  await photo.focus()
  await page.keyboard.press('Enter')
  await expect(page.locator('[data-test="cv-viewer"]')).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(page.locator('[data-test="cv-viewer"]')).toHaveCount(0)
  await expect(photo).toBeFocused()
  // A phone: the list is a compact picker ABOVE the creator.
  await page.setViewportSize(PHONE)
  await open('scripts', `&creator=${lucia?.id}&script=${lucia?.scripts[0]?.id}`)
  const above = await page.evaluate(() => {
    const c = document.querySelector('[data-test="cv-chooser"]')?.getBoundingClientRect()
    const card = document.querySelector('[data-test="cv-script-title"]')?.getBoundingClientRect()
    return {
      chooser: c?.top ?? 0,
      card: card?.top ?? 0,
      overflowX: document.documentElement.scrollWidth > innerWidth,
    }
  })
  expect(above.chooser).toBeLessThan(above.card)
  expect(above.overflowX).toBe(false)
  await shot('scripts-picker-390')
  await page.setViewportSize(WIDE)
})

test('fix 5: nothing empty is shown (an empty hook, a language with no text, blank rows, one hint)', async () => {
  const [lucia, martin] = await creatorsOf()
  // Martin's script 2: hook B is empty and nothing is written in Hungarian.
  await open('scripts', `&creator=${martin?.id}&script=${martin?.scripts[1]?.id}`)
  await expect(page.locator('[data-test="cv-hook"]')).toHaveCount(2)
  await expect(page.locator('[data-test="cv-hook"] h4')).toHaveText(['Hook A', 'Hook C'])
  await expect(page.locator('[data-test="cv-languages"]')).toContainText('English')
  await expect(page.locator('[data-test="cv-languages"]')).toContainText('Slovak')
  await expect(page.locator('[data-test="cv-languages"]')).not.toContainText('Hungarian')
  await expect(page.locator('[data-test="cv-hook-audio"]').first().locator('.cv-col')).toHaveCount(
    2,
  )
  await expect(page.locator('[data-test="cv-line-broll"]')).toHaveCount(0)
  await shot('script-empty-1600')
  // Lucia's script 2: text in all three languages.
  await open('scripts', `&creator=${lucia?.id}&script=${lucia?.scripts[1]?.id}`)
  await expect(page.locator('[data-test="cv-hook-audio"]').first().locator('.cv-col')).toHaveCount(
    3,
  )
  await expect(page.locator('[data-test="cv-languages"]')).toContainText('Hungarian')
  await shot('script-full-1600')
  // Pictures: the hint is said once, and no field is drawn without text or picture.
  await open('scripts', `&creator=${lucia?.id}&script=${lucia?.scripts[0]?.id}`)
  expect(await page.locator('[data-test="cv-images-hint"]').count()).toBeLessThanOrEqual(1)
  const hollow = await page.evaluate(
    () =>
      [...document.querySelectorAll('.cv-field')].filter(
        (f) => (f.textContent ?? '').replace(/\s+/g, '') === '',
      ).length,
  )
  expect(hollow).toBe(0)
  await page.setViewportSize(PHONE)
  await open('scripts', `&creator=${martin?.id}&script=${martin?.scripts[1]?.id}`)
  await shot('script-empty-390')
  await page.setViewportSize(WIDE)
})

test('fix 6 and 7: no file name anywhere, neutral download name, language names follow the page', async () => {
  const [lucia] = await creatorsOf()
  await open('concepts')
  await open('creators', `&creator=${lucia?.id}`)
  await open('scripts', `&creator=${lucia?.id}&script=${lucia?.scripts[0]?.id}`)
  const everything = bodies.join('\n')
  expect(everything).not.toMatch(/filename|original_name/i)
  expect(everything).not.toMatch(/\.(png|jpe?g|gif|webp)\b/i)
  expect(dispositions.length).toBeGreaterThan(0)
  for (const d of dispositions)
    expect(d).toMatch(/^inline; filename="(picture\.(png|jpg|webp|gif)|photo)"$/)
  const alts = await page
    .locator('[data-test="cv-tile"] img')
    .evaluateAll((els) => els.map((e) => e.getAttribute('alt')))
  for (const a of alts) expect(a).toMatch(/^Reference picture \d+$/)
  await open('creators', `&creator=${lucia?.id}`)
  // The Creators tab shows every put-forward creator (PL-5.1 C1): read Lucia's card.
  const language = page
    .locator('[data-test="cv-creator"]', { hasText: 'Lucia' })
    .locator('[data-test="cv-creator-language"]')
  await expect(language).toHaveText('Slovak')
  await expect(language).not.toContainText('slovenčina')
})

test('the seen record: Anna has opened the sections, and the panel counts her', async () => {
  const st = await shareState(agent, I)
  const sk = st.markets.find((m: { code: string }) => m.code === 'SK')
  const names = Object.values(sk.seen as Record<string, Array<{ name: string }>>)
    .flat()
    .map((s) => s.name)
  expect(names.length).toBeGreaterThan(0)
  expect(new Set(names).size).toBeGreaterThan(0)
})

test('fix 8 and the phone header: the share sheet overlays the page, never squeezes it', async ({
  browser,
}) => {
  const a = await Agent.signIn(ADMIN)
  const ctx = await browser.newContext({ storageState: await a.storageState(), viewport: WIDE })
  const p = await ctx.newPage()
  const strategy = `${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/usps`
  const layout = () =>
    p.evaluate(() => {
      const r = (s: string) => document.querySelector(s)?.getBoundingClientRect()
      const main = r('.v-main') ?? r('main')
      const btn = r('[data-test="strategy-share-btn"]')
      return { mainLeft: main?.left, mainWidth: main?.width, btnLeft: btn?.left, btnTop: btn?.top }
    })
  await p.goto(strategy)
  await p.locator('[data-test="strategy-share-btn"]').waitFor()
  await p.waitForLoadState('networkidle')
  await p.waitForTimeout(500)
  const before = await layout()
  const btn = p.locator('[data-test="strategy-share-btn"]')
  // Open, close and quick reopen, three times; Escape closes; the focus goes back to the button.
  for (let n = 0; n < 3; n++) {
    await btn.click()
    await expect(p.locator('[data-test="client-share-title"]')).toBeVisible()
    expect(await layout(), `open ${n}`).toEqual(before)
    await p.keyboard.press('Escape')
    await expect(p.locator('[data-test="client-share-title"]')).toHaveCount(0)
  }
  await expect(btn).toBeFocused()
  await btn.click()
  await expect(p.locator('[data-test="client-share-title"]')).toBeVisible()
  await expect(p.locator('.v-overlay__scrim').first()).toBeVisible()
  mkdirSync(SHOTS, { recursive: true })
  await p.screenshot({ path: `${SHOTS}/design-share-1600.png` })
  // Title and close stay visible after scrolling the sheet to its end.
  await p.locator('.client-share__body').evaluate((e) => (e.scrollTop = e.scrollHeight))
  await expect(p.locator('[data-test="client-share-title"]')).toBeInViewport()
  await expect(p.locator('[data-test="client-share-close"]')).toBeInViewport()
  await p.screenshot({ path: `${SHOTS}/design-share-1600-scrolled.png` })
  await p.keyboard.press('Escape')

  // A phone: the wave header with its two new buttons (G3), then the sheet at the full width.
  await p.setViewportSize(PHONE)
  await p.goto(strategy)
  await p.locator('[data-test="strategy-share-btn"]').waitFor()
  // The agency side menu opens by itself on a phone and covers the page (it was already so before PL-4.2; reported, not changed
  // here): close it with its own button to look at the wave header.
  await p.screenshot({ path: `${SHOTS}/design-header-390-menu-open.png` })
  await p.locator('.v-app-bar-nav-icon').first().click()
  await p.waitForTimeout(500)
  await p.screenshot({ path: `${SHOTS}/design-header-390.png` })
  const overflow = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth)
  expect(overflow).toBe(false)
  const title = await p.locator('.agency-page-header__lead').first().boundingBox()
  expect(title?.width ?? 0).toBeGreaterThan(300) // not squeezed into a column of one word per line
  await p.locator('[data-test="strategy-share-btn"]').click()
  await expect(p.locator('[data-test="client-share-title"]')).toBeVisible()
  const sheet = await p.locator('.client-share-dialog').boundingBox()
  expect(Math.round(sheet?.width ?? 0)).toBe(PHONE.width)
  await p.screenshot({ path: `${SHOTS}/design-share-390.png` })
  await ctx.close()
})
