import { mkdirSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { deflateSync, crc32 } from 'node:zlib'

import type { BrowserContext, Locator, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { portalHeaders } from '../../../portal/tooling/portalHeaders'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, noSignedLink, signInAgency, signInMain } from '../pl71/kit'

/**
 * Staging walk build, Part 1 (2026-12-21): the twelve faults B2 to B13 in a real browser, against the real API, object store, mail
 * catcher and portal, at 1440 and 390. One serial story on the walk world. Never in a page, log or picture name: a signed link.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.sw1.config.ts`.
 */
interface Brief {
  creator: string
  assignment: string
  slot: string
  upload: string
  sent: string
}
interface Ids {
  agency: string
  bolt: string
  wave1: string
  review: string
  oskar: Brief
  filipJob: string
  wandaJob: string
  key: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/sw1/ids.json', 'utf8')) as Ids
const MAIN = 'http://127.0.0.1:5173'
const PORTAL = 'http://portal.localhost:5175'
const ANNA = 'anna@client.example.test'
const OSKAR = 'oskar@pl32-walk.local'
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const SHOTS = process.env.SW1_SHOTS ?? 'test-results/sw1-shots'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const wavePath = (wave: string): string => `/brands/${ids().bolt}/waves/${wave}`
const WIDE = { width: 1440, height: 900 }
const PHONE = { width: 390, height: 844 }

test.describe.configure({ mode: process.env.SW1_LOOSE ? 'default' : 'serial' })

const contexts: BrowserContext[] = []
let ada: Page
let anna: Page

async function shot(p: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await p.waitForTimeout(350)
  await p.screenshot({ path: `${SHOTS}/${name}.png` })
}

/** One call of the agency app's own API from Ada's signed-in page. */
async function call(method: 'GET' | 'POST' | 'PATCH', path: string, body?: object) {
  const got = await ada.evaluate(
    async ({ method, path, body }) => {
      if (method !== 'GET') await fetch('/sanctum/csrf-cookie')
      const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
      const r = await fetch(path, {
        method,
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': decodeURIComponent(token?.slice('XSRF-TOKEN='.length) ?? ''),
        },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
      })
      return { status: r.status, text: await r.text() }
    },
    { method, path, body },
  )
  expect(
    got.status,
    `${method} ${path.split('/strategy/')[1] ?? path} ${got.status < 300 ? '' : got.text.slice(0, 200)}`,
  ).toBeLessThan(300)
  return got.text === '' ? {} : JSON.parse(got.text)
}

async function person(browser: import('@playwright/test').Browser, over: object): Promise<Page> {
  const ctx = await browser.newContext({ baseURL: MAIN, viewport: WIDE, ...over })
  contexts.push(ctx)
  return ctx.newPage()
}

/** A plain PNG of the given size: top half red, bottom half blue, so a cut-off picture shows. */
function png(width: number, height: number): Buffer {
  const chunk = (type: string, data: Buffer): Buffer => {
    const body = Buffer.concat([Buffer.from(type), data])
    const len = Buffer.alloc(4)
    len.writeUInt32BE(data.length)
    const crc = Buffer.alloc(4)
    crc.writeUInt32BE(crc32(body))
    return Buffer.concat([len, body, crc])
  }
  const head = Buffer.alloc(13)
  head.writeUInt32BE(width, 0)
  head.writeUInt32BE(height, 4)
  head.set([8, 2, 0, 0, 0], 8)
  const rows = Buffer.alloc(height * (1 + width * 3))
  for (let y = 0; y < height; y++)
    for (let x = 0; x < width; x++)
      rows[y * (1 + width * 3) + 1 + x * 3 + (y < height / 2 ? 0 : 2)] = 220
  return Buffer.concat([
    Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]),
    chunk('IHDR', head),
    chunk('IDAT', deflateSync(rows)),
    chunk('IEND', Buffer.alloc(0)),
  ])
}
const PICTURES = [
  ['portrait', 900, 1600],
  ['landscape', 1600, 900],
  ['tall', 500, 3000],
] as const

/** The whole picture is inside `within` and the window, in its own proportions, and nothing around it scrolls. */
async function wholePicture(p: Page, img: Locator, ratio: number, what: string): Promise<void> {
  await expect(img).toBeVisible({ timeout: 20_000 })
  await expect
    .poll(() => img.evaluate((e) => (e as HTMLImageElement).naturalWidth), { message: what })
    .toBeGreaterThan(0)
  await p.waitForTimeout(400)
  const got = await img.evaluate((e) => {
    const box = e.getBoundingClientRect()
    const { naturalWidth: nw, naturalHeight: nh } = e as HTMLImageElement
    // `object-fit: contain` draws the picture inside its box: what counts is where the picture itself is drawn.
    const fit = getComputedStyle(e).objectFit === 'contain'
    const k = Math.min(box.width / nw, box.height / nh)
    const [w, h] = fit ? [nw * k, nh * k] : [box.width, box.height]
    const left = box.left + (box.width - w) / 2
    const top = box.top + (box.height - h) / 2
    const r = { left, top, right: left + w, bottom: top + h }
    let scrolls = ''
    for (let n = e.parentElement; n !== null && n !== document.body; n = n.parentElement) {
      const how = getComputedStyle(n).overflowY
      if ((how === 'auto' || how === 'scroll') && n.scrollHeight > n.clientHeight + 1)
        scrolls += `${n.className} `
    }
    return {
      left: r.left,
      top: r.top,
      right: r.right,
      bottom: r.bottom,
      w: innerWidth,
      h: innerHeight,
      scrolls,
    }
  })
  expect(got.left, what).toBeGreaterThanOrEqual(-0.5)
  expect(got.top, what).toBeGreaterThanOrEqual(-0.5)
  expect(got.right, what).toBeLessThanOrEqual(got.w + 0.5)
  expect(got.bottom, what).toBeLessThanOrEqual(got.h + 0.5)
  expect((got.right - got.left) / (got.bottom - got.top), what).toBeCloseTo(ratio, 1)
  expect(got.scrolls, what).toBe('')
  // Shown whole, and not as a stamp either: it takes at least 35% of the window one way.
  expect(
    Math.max((got.right - got.left) / got.w, (got.bottom - got.top) / got.h),
    what,
  ).toBeGreaterThan(0.35)
}

/** WCAG contrast of an element's text on its own (or the nearest painted) background. */
async function contrast(el: Locator): Promise<number> {
  return el.evaluate((node) => {
    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!
    const rgba = (c: string): number[] => {
      canvas.clearRect(0, 0, 1, 1)
      canvas.fillStyle = c
      canvas.fillRect(0, 0, 1, 1)
      return [...canvas.getImageData(0, 0, 1, 1).data]
    }
    const light = (c: number[]): number => {
      const [r, g, b] = c.slice(0, 3).map((v) => {
        const s = v / 255
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
      }) as [number, number, number]
      return 0.2126 * r + 0.7152 * g + 0.0722 * b
    }
    let back = [255, 255, 255, 255]
    for (let n: Element | null = node; n !== null; n = n.parentElement) {
      const c = rgba(getComputedStyle(n).backgroundColor)
      if (c[3]! > 250) {
        back = c
        break
      }
    }
    const [a, b] = [light(rgba(getComputedStyle(node).color)), light(back)]
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
  })
}

test.beforeAll(async ({ browser, request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  ada = await person(browser, {})
  anna = await person(browser, { baseURL: PORTAL })
  await signInAgency(ada, ADA)
  await signInThroughPage(anna, request, ids().key, ANNA)
})
test.afterAll(async ({ request }) => {
  for (const c of contexts) await c.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test("B2: beside Persona stands the persona's code; the creator's code stays in the title and the rail", async () => {
  await ada.goto(`${wavePath(ids().wave1)}/strategy/scripts`)
  const lucia = ada.locator(T0('rail-creator-'), { hasText: 'SK-C1' }).first()
  await expect(lucia).toBeVisible({ timeout: 30_000 })
  await ada.locator(T0('rail-script-')).first().click()
  const persona = ada.locator(T('script-brief-persona'))
  await expect(persona).toBeVisible({ timeout: 20_000 })
  await expect(persona).toContainText('SK1')
  await expect(persona).not.toContainText('SK-C1')
  await persona.scrollIntoViewIfNeeded()
  await shot(ada, 'b2-script-brief-1440')
})

test('B3: usual dates that have passed leave the fields empty, with one line; a past day is marked at once', async () => {
  await ada.goto(`${wavePath(ids().review)}/strategy/creators`)
  const panel = ada.locator(T('handoff-panel'))
  await expect(panel).toBeVisible({ timeout: 30_000 })
  await expect(ada.locator(T('handoff-panel-passed'))).toBeVisible()
  await expect(ada.locator(`${T('handoff-panel-film')} input`)).toHaveValue('')
  await expect(ada.locator(`${T('handoff-panel-upload')} input`)).toHaveValue('')
  await expect(panel).not.toContainText('This date is in the past.')
  await panel.scrollIntoViewIfNeeded()
  await shot(ada, 'b3-dates-passed-1440')
  // Control: the wave that goes live later has its dates filled in, and no such line.
  await ada.goto(`${wavePath(ids().wave1)}/strategy/creators`)
  await expect(ada.locator(`${T('handoff-panel-film')} input`)).not.toHaveValue('', {
    timeout: 30_000,
  })
  await expect(ada.locator(T('handoff-panel-passed'))).toHaveCount(0)
})

test('B4: the step bar shows Approved after the client approves a section, on Home and on the wave; Undo takes it away', async () => {
  const usps = anna.locator(T('cv-tab-usps'))
  await anna.goto(`/b/${ids().key}/home`)
  const home = anna.locator(T('home-wave-strip')).first()
  await expect(home.locator(T('cv-tab-usps'))).toHaveAttribute('data-kind', 'done', {
    timeout: 30_000,
  })
  await expect(home.locator(T('cv-tab-usps'))).toContainText('Approved')
  await expect(home.locator(T('cv-tab-matrix'))).not.toHaveAttribute('data-kind', 'done')
  await shot(anna, 'b4-home-1440')
  await anna.locator(T('home-wave-open')).first().click()
  await usps.click()
  await expect(usps).toHaveAttribute('data-kind', 'done')
  await anna.locator(T('cv-answer-undo')).first().click()
  await expect(usps).not.toHaveAttribute('data-kind', 'done', { timeout: 15_000 })
  await anna.locator(T('cv-answer-approve')).first().click()
  await expect(usps).toHaveAttribute('data-kind', 'done', { timeout: 15_000 })
  // The messaging matrix was sent back: no tick until it is approved.
  const matrix = anna.locator(T('cv-tab-matrix'))
  await matrix.click()
  await expect(matrix).not.toHaveAttribute('data-kind', 'done')
  await shot(anna, 'b4-wave-1440')
  await anna.setViewportSize(PHONE)
  await shot(anna, 'b4-wave-390')
  await anna.setViewportSize(WIDE)
})

test('B12: a long list item of a persona grows to several lines and shows all of its text', async () => {
  await ada.goto(`${wavePath(ids().wave1)}/strategy/personas`)
  const card = ada.locator(T('persona-card')).first()
  await expect(card).toBeVisible({ timeout: 30_000 })
  await card.locator(T('persona-menu-btn')).click()
  await ada.locator(T('persona-menu-edit')).click()
  await expect(ada.locator(T('persona-dialog'))).toBeVisible()
  const items = ada.locator(`${T('list-item')} textarea:not(.v-textarea__sizer)`)
  if ((await items.count()) === 0) await ada.locator(T('list-item-add')).first().click()
  const item = items.first()
  const before = (await item.boundingBox())!.height
  await item.fill(
    'She is proud of cooking for everybody, and tired of being the only one in the house who thinks about what there is for lunch on a working day.',
  )
  await expect.poll(async () => (await item.boundingBox())!.height).toBeGreaterThan(before + 12)
  expect(await item.evaluate((e) => e.scrollHeight - e.clientHeight)).toBeLessThanOrEqual(1)
  await item.press('Enter')
  expect(await item.inputValue()).not.toContain('\n')
  await shot(ada, 'b12-persona-1440')
  await ada.setViewportSize(PHONE)
  await item.scrollIntoViewIfNeeded()
  await shot(ada, 'b12-persona-390')
  await ada.setViewportSize(WIDE)
  await ada.locator(T('persona-dialog-cancel')).click()
})

for (const [name, w, h] of PICTURES)
  test(`B7: a ${name} picture is shown whole at 1440 and 390, agency and client`, async () => {
    const body = png(w, h)
    const isPicture = /\/images\/[^/]+\/(file|thumbnail)$/
    const give = (p: Page) =>
      p.route(isPicture, (r) =>
        r.request().method() === 'GET'
          ? r.fulfill({ status: 200, contentType: 'image/png', body })
          : r.fallback(),
      )
    await give(ada)
    await ada.goto(`${wavePath(ids().wave1)}/strategy/concepts`)
    await ada.locator(T('concept-image-open')).first().click({ timeout: 30_000 })
    const mine = ada.locator(`${T('concept-image-viewer')} img`)
    for (const size of [WIDE, PHONE]) {
      await ada.setViewportSize(size)
      await wholePicture(ada, mine, w / h, `agency ${name} ${size.width}`)
      await shot(ada, `b7-agency-${name}-${size.width}`)
    }
    await ada.locator(T('concept-image-viewer-close')).click()
    await ada.setViewportSize(WIDE)
    await ada.unroute(isPicture)

    await give(anna)
    await anna.goto(`/b/${ids().key}/w/${ids().wave1}`)
    await anna.locator(T('cv-tab-concepts')).click()
    await anna.locator(T('cv-tile')).first().click({ timeout: 30_000 })
    const hers = anna.locator(`${T('cv-viewer-stage')} img`)
    for (const size of [WIDE, PHONE]) {
      await anna.setViewportSize(size)
      await wholePicture(anna, hers, w / h, `client ${name} ${size.width}`)
      await shot(anna, `b7-client-${name}-${size.width}`)
    }
    await anna.locator(T('cv-viewer-close')).click()
    await anna.setViewportSize(WIDE)
    await anna.unroute(isPicture)
  })

test('B6: both Send buttons under a client comment can be read, light and dark, on the agency page and in the portal', async () => {
  await anna.goto(`/b/${ids().key}/questionnaire`)
  const mine = anna.locator(T('cv-qt')).first()
  await mine.locator(T('cv-qt-toggle')).click({ timeout: 30_000 })
  await mine
    .locator(T('cv-composer-input'))
    .first()
    .fill('Is this the name on the pack or the legal one?')
  const write = mine.locator(T('cv-composer-send')).first()
  await expect(write).toBeEnabled()
  expect(await contrast(write), 'portal send').toBeGreaterThan(4.5)
  // A real button and a real field: a filled button, a field with a border.
  expect(await write.evaluate((e) => getComputedStyle(e).backgroundColor)).not.toBe(
    'rgba(0, 0, 0, 0)',
  )
  expect(
    await mine
      .locator(T('cv-composer-input'))
      .first()
      .evaluate((e) => getComputedStyle(e).borderTopStyle),
  ).toBe('solid')
  await shot(anna, 'b6-portal-1440')
  await write.click()
  await expect(mine.locator(T('cv-qt-body'))).toContainText('Is this the name on the pack', {
    timeout: 15_000,
  })
  await mine.locator(T('cv-thread-reply')).first().click()
  await mine.locator(T('cv-reply-input')).fill('I mean the one on the pack.')
  expect(await contrast(mine.locator(T('cv-reply-send'))), 'portal reply').toBeGreaterThan(4.5)
  await shot(anna, 'b6-portal-reply-1440')

  await ada.goto(`/brands/${ids().bolt}/questionnaire`)
  const hers = ada.locator(T('cv-qt'), { hasText: '1' }).first()
  await hers.locator(T('cv-qt-toggle')).click({ timeout: 30_000 })
  await expect(hers).toContainText('Is this the name on the pack', { timeout: 15_000 })
  // The reply box under the comment, and the box for a new comment: two Send buttons.
  await hers.locator(T('cv-thread-reply')).first().click()
  const sends = hers.locator(`${T('cv-reply-send')}, ${T('cv-composer-send')}`)
  await expect(sends).toHaveCount(2)
  for (const theme of ['dark', 'light'] as const) {
    await ada.locator(T('user-menu-btn')).click()
    await ada.locator(T(`theme-toggle-${theme}`)).click()
    await ada.keyboard.press('Escape')
    await expect(ada.locator('.v-application').first()).toHaveClass(
      theme === 'light' ? /[lL]ight/ : /[dD]ark/,
    )
    await hers.locator(T('cv-reply-input')).fill('The one on the pack.')
    await hers.locator(T('cv-composer-input')).fill('And a second question.')
    for (const i of [0, 1]) {
      await expect(sends.nth(i)).toBeEnabled()
      expect(await contrast(sends.nth(i)), `${theme} send ${i}`).toBeGreaterThan(4.5)
    }
    await sends.first().scrollIntoViewIfNeeded()
    await shot(ada, `b6-agency-${theme}-1440`)
  }
  await hers.locator(T('cv-reply-send')).click()
  await expect(hers).toContainText('The one on the pack.')
  await expect(sends).toHaveCount(1, { timeout: 15_000 })
})

test('B8: the last day of a brief in the calendar is its upload day, for a creator in Madrid and for the agency', async ({
  browser,
}) => {
  const oskar = await person(browser, { timezoneId: 'Europe/Madrid' })
  await signInMain(oskar, OSKAR)
  const last = ids().oskar.upload.slice(0, 10)
  const after = new Date(`${last}T12:00:00Z`)
  after.setUTCDate(after.getUTCDate() + 1)
  const next = after.toISOString().slice(0, 10)
  const months =
    (Number(last.slice(0, 4)) - new Date().getUTCFullYear()) * 12 +
    Number(last.slice(5, 7)) -
    (new Date().getUTCMonth() + 1)

  await oskar.goto('/creator/availability')
  await expect(oskar.locator(T('availability-calendar-native'))).toBeVisible({ timeout: 30_000 })
  for (let i = 0; i < months; i++) await oskar.locator(T('cmg-next')).click()
  await expect(oskar.locator(T(`availability-native-mark-${last}`))).toBeVisible({
    timeout: 15_000,
  })
  await expect(oskar.locator(T(`availability-native-mark-${next}`))).toHaveCount(0)
  await expect(oskar.locator(T('availability-agenda'))).toContainText(
    ` – ${Number(last.slice(8))} ${new Date(`${last}T12:00:00Z`).toLocaleString('en', { month: 'short', timeZone: 'UTC' })}`,
  )
  await shot(oskar, 'b8-creator-1440')
  await oskar.setViewportSize(PHONE)
  await shot(oskar, 'b8-creator-390')

  await ada.goto(`/roster/${ids().oskar.creator}`)
  const cal = ada.locator(T('agency-availability-calendar'))
  await expect(cal).toBeVisible({ timeout: 30_000 })
  for (let i = 0; i < months; i++) await cal.locator(T('cmg-next')).click()
  await expect(ada.locator(T(`agency-availability-fill-${last}`))).toBeVisible({ timeout: 15_000 })
  await expect(ada.locator(T(`agency-availability-fill-${next}`))).toHaveCount(0)
  await cal.scrollIntoViewIfNeeded()
  await shot(ada, 'b8-agency-1440')
})

test('B11: the creator acknowledges; the agency bell says who, and opens that creator', async ({
  browser,
}) => {
  const oskar = await person(browser, { viewport: PHONE })
  await signInMain(oskar, OSKAR)
  await oskar.goto(`/creator/assignments/${ids().oskar.assignment}/brief`)
  await oskar.getByTestId('creator-brief-acknowledge').click({ timeout: 30_000 })
  await expect(oskar.getByTestId('creator-brief-acknowledged')).toBeVisible({ timeout: 15_000 })

  await ada.goto('/')
  await ada.locator(T('notification-bell-btn')).click({ timeout: 30_000 })
  const row = ada.locator(`${T('notification-dropdown-card')} ${T0('notification-row')}`, {
    hasText: 'Oskar Nagy has read the brief.',
  })
  await expect(row).toHaveCount(1, { timeout: 15_000 })
  await shot(ada, 'b11-bell-1440')
  await row.click()
  await expect(ada).toHaveURL(new RegExp(`/waves/${ids().wave1}/strategy/creators`))
  await expect(ada.locator(T(`creator-card-${ids().oskar.slot}`))).toBeInViewport({
    timeout: 20_000,
  })
  await shot(ada, 'b11-opened-1440')
})

test('B10: the open footage page follows the agency: on the notice, on coming back, and on a pull down', async ({
  browser,
}) => {
  const phone = await person(browser, { viewport: PHONE, hasTouch: true, isMobile: true })
  await signInMain(phone, OSKAR)
  await phone.goto(`/creator/assignments/${ids().oskar.assignment}/brief`)
  const acknowledge = phone.getByTestId('creator-brief-acknowledge')
  await expect(phone.getByTestId('creator-footage')).toBeVisible({ timeout: 30_000 })
  if (await acknowledge.isVisible()) await acknowledge.click()
  // His own upload and submit, on the page.
  const cards = phone.locator('[data-testid^="footage-slot-"][data-state]')
  await expect(cards).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    const [chooser] = await Promise.all([
      phone.waitForEvent('filechooser'),
      cards.nth(i).locator('[data-testid^="footage-lane-choose-"]').first().click(),
    ])
    await chooser.setFiles(`${MEDIA}pl63-clip-a.mp4`)
    await expect(cards.nth(i)).toHaveAttribute('data-state', 'uploaded', { timeout: 60_000 })
  }
  await phone.getByTestId('creator-footage-submit').click()
  // C7: it asks first, and then says so on a screen of its own.
  await expect(phone.getByTestId('creator-footage-confirm-title')).toHaveText('Submit 3 clips?')
  await shot(phone, 'c7-confirm-390')
  await phone.getByTestId('creator-footage-confirm-submit').click()
  await expect(phone.getByTestId('creator-footage-done-count')).toHaveText(
    '3 clips are with the agency.',
    { timeout: 30_000 },
  )
  await shot(phone, 'c7-done-390')
  await phone.getByTestId('creator-footage-done-close').click()
  await expect(phone.getByTestId('creator-footage-submitted')).toBeVisible({ timeout: 30_000 })
  await phone.evaluate(() => ((window as unknown as { kept: boolean }).kept = true))
  const base = `/api/v1/agencies/${ids().agency}/brands/${ids().bolt}/waves/${ids().wave1}/strategy/creators/${ids().oskar.slot}/footage`
  const text = JSON.stringify(await call('GET', base))
  const slots = (JSON.parse(text).data.slots ?? []) as {
    video: { clip: { id: string } | null } | null
  }[]
  const clips = slots.map((s) => s.video?.clip?.id).filter((x): x is string => Boolean(x))
  expect(clips.length).toBeGreaterThan(1)

  // 1. The agency asks for one again. Nobody touches the phone: the bell's own read finds the notice, and the page follows.
  await call('POST', `${base}/clips/${clips[0]}/refilm`, { note: 'Closer to the window, please.' })
  await expect(phone.getByText('Closer to the window, please.')).toBeVisible({ timeout: 75_000 })
  await shot(phone, 'b10-refilm-390')

  // 2. The agency approves another; he pulls the page down.
  const approved = phone.locator('[data-testid^="footage-slot-"][data-state="approved"]')
  const before = await approved.count()
  await call('POST', `${base}/clips/${clips[1]}/approve`)
  await phone.evaluate(() => window.scrollTo(0, 0))
  const cdp = await phone.context().newCDPSession(phone)
  const touch = (type: string, y?: number) =>
    cdp.send('Input.dispatchTouchEvent', {
      type: type as 'touchStart',
      touchPoints: y === undefined ? [] : [{ x: 200, y }],
    })
  await touch('touchStart', 260)
  for (let y = 275; y <= 420; y += 15) await touch('touchMove', y)
  await expect(phone.getByTestId('pull-to-refresh-sign')).toBeVisible()
  await shot(phone, 'b10-pull-390')
  await touch('touchEnd')
  await expect(approved).toHaveCount(before + 1, { timeout: 15_000 })
  await expect(phone.getByTestId('pull-to-refresh-sign')).toHaveCount(0)
  await shot(phone, 'b10-after-pull-390')

  // 3. The last one is approved while the app is behind another; it comes back to the front.
  if (clips[2] !== undefined) {
    await call('POST', `${base}/clips/${clips[2]}/approve`)
    await phone.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
    await expect(approved).toHaveCount(before + 2, { timeout: 15_000 })
  }
  // All of it without a reload.
  expect(await phone.evaluate(() => (window as unknown as { kept?: boolean }).kept)).toBe(true)
})

test('B13: the editor job page puts one pair of quote marks around a text, never two', async ({
  browser,
}) => {
  const edna = await person(browser, {})
  await signInMain(edna, EDNA)
  await edna.goto(`/editor/jobs/${ids().filipJob}`)
  await expect(edna.locator(T('editor-job-script'))).toBeVisible({ timeout: 30_000 })
  const text = await edna.locator(T('editor-job-page')).innerText()
  expect(text).toMatch(/“/)
  expect(text).not.toMatch(/[“„"«][“„"«]|[”“"»][”"»]/)
  await shot(edna, 'b13-editor-job-1440')
  // The same page when the writer typed the marks: the text is given back with them, once.
  await edna.route(/\/editing\/jobs\/[0-9A-Z]{26}(\?.*)?$/, async (r) => {
    const got = await r.fetch()
    const raw = await got.text()
    await r.fulfill({
      response: got,
      body: raw.replace(/"en":"((?:[^"\\]|\\.)+)"/g, '"en":"“$1”"'),
    })
  })
  await edna.reload()
  await expect(edna.locator(T('editor-job-script'))).toBeVisible({ timeout: 30_000 })
  const typed = await edna.locator(T('editor-job-page')).innerText()
  expect(typed).toMatch(/“/)
  expect(typed).not.toMatch(/““|””/)
})

test('B9: "Send to client" is off with its reason until a script has all its ads approved', async () => {
  await ada.goto(`${wavePath(ids().wave1)}/deliverables`)
  const send = ada.locator(T('send-to-client-open'))
  await expect(send).toBeVisible({ timeout: 30_000 })
  await expect(send).toBeDisabled()
  await expect(ada.locator(T('send-to-client-none-ready'))).toBeVisible()
  await shot(ada, 'b9-off-1440')
  await ada.goto(`${wavePath(ids().review)}/deliverables`)
  await expect(send).toBeEnabled({ timeout: 30_000 })
  await expect(ada.locator(T('send-to-client-none-ready'))).toHaveCount(0)
})

test("B5: a clip the page's own security header blocks is a failed load with Try again, never the browser's fault", async () => {
  // Ada sends Wanda's approved ads, so Anna has a clip to play.
  await ada.locator(T('send-to-client-open')).click()
  await ada
    .locator(`${T0('send-to-client-job-')} input`)
    .first()
    .check()
  await ada.locator(`${T('send-to-client-name')} input`).fill('First look')
  await ada.locator(T('send-to-client-send')).click()
  await expect(ada.locator(T('client-batch-status'))).toBeVisible({ timeout: 30_000 })

  await anna.goto(`/b/${ids().key}/ads`)
  // With one sending the portal goes straight to the creator's ads.
  await anna.waitForURL(/\/ads\/[^/]+\/c\//, { timeout: 30_000 })
  await anna.locator(T0('ads-card')).first().click({ timeout: 30_000 })
  const player = anna.locator(T('review-video'))
  await expect(player).toBeVisible({ timeout: 30_000 })
  await expect
    .poll(() => player.evaluate((e) => (e as HTMLVideoElement).readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(2)
  await shot(anna, 'b5-plays-1440')
  const url = anna.url()

  // The header a deployed portal sends, built for the OTHER address style of the bucket: exactly the fault of 20 December.
  const policy = /Content-Security-Policy:\s*(.+)/.exec(
    portalHeaders('https://media-bucket.s3.eu-central-1.example.test'),
  )![1]!
  const said: string[] = []
  anna.on('console', (m) => said.push(m.text()))
  await anna.route(
    (u) => u.origin === PORTAL && !u.pathname.startsWith('/api'),
    async (r) => {
      if (r.request().resourceType() !== 'document') return r.fallback()
      const got = await r.fetch()
      // The dev server's own inline scripts and its socket are let through; what the policy says about media and pictures is untouched.
      const dev = policy
        .replace(/script-src[^;]*/, "script-src 'self' 'unsafe-inline' 'unsafe-eval'")
        .replace(/style-src[^;]*/, "style-src 'self' 'unsafe-inline'")
        .replace(/connect-src /, 'connect-src ws: ')
      return r.fulfill({
        response: got,
        headers: { ...got.headers(), 'content-security-policy': dev },
      })
    },
  )
  await anna.goto(url)
  const why = anna.locator(T('review-player-cannot'))
  await expect(why).toBeVisible({ timeout: 30_000 })
  await expect(why).toContainText('The clip could not be loaded.')
  await expect(why).toContainText('tell your agency')
  await expect(why).not.toContainText("This browser can't play")
  await expect(anna.locator(T('review-player-retry'))).toBeVisible()
  await noSignedLink(anna)
  await shot(anna, 'b5-blocked-1440')
  await anna.setViewportSize(PHONE)
  await shot(anna, 'b5-blocked-390')
  await anna.setViewportSize(WIDE)
  // Our own code writes no address: the only line with one is the browser's own refusal, which no page can keep back.
  expect(
    said.filter((l) => /X-Amz|Signature=/.test(l) && !/violates|Content Security/.test(l)),
  ).toEqual([])

  // The header is put right: Try again plays the clip without leaving the page's address.
  await anna.unrouteAll()
  await anna.reload()
  await expect(player).toBeVisible({ timeout: 30_000 })
  await expect(why).toHaveCount(0)
})
