import { randomUUID } from 'node:crypto'
import { mkdirSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { BrowserContext, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, noSignedLink, signInAgency, signInMain, STAFF } from '../pl71/kit'

/**
 * PL-8X — the Progress view of a wave in a real browser, against the real API, object store, mail catcher and portal. One wave
 * ("Progress Wave", one creator, three ads) goes from no rounds, through one agency round, to a client round open, to two client
 * rounds closed; at each point the steps, the curves, the pop-up and the Next bar are read, and the Next bar is compared with the page
 * it opens. The editor's uploads go through the editor's own page; the decisions of Ada and Anna are the pages' own calls, sent from
 * their signed-in pages. Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.pl8x.config.ts`.
 */
interface Ids {
  agency: string
  bolt: string
  wave: string
  job: string
  key: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/pl8x/ids.json', 'utf8')) as Ids
const PORTAL = 'http://portal.localhost:5175'
const ANNA = 'anna@client.example.test'
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const V2 = `${MEDIA}pl73-ad-portrait-v2-20s.mp4`
const SHOTS = process.env.PL8X_SHOTS ?? 'test-results/pl8x-shots'
const BATCH = 'Spring ads'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const STEPS = [
  'strategy',
  'scripts',
  'filming',
  'footage',
  'editing',
  'agency_review',
  'client_review',
  'approved',
] as const
type Step = (typeof STEPS)[number]

test.describe.configure({ mode: 'serial' })

let agencyCtx: BrowserContext
let editorCtx: BrowserContext
let clientCtx: BrowserContext
let ada: Page
let edna: Page
let anna: Page
let batch = ''

const editing = (): string => `/api/v1/agencies/${ids().agency}/editing`
const progressPath = (): string => `/brands/${ids().bolt}/waves/${ids().wave}/progress`

/** One call of the app's own API from a signed-in page, with that app's own anti-forgery token. */
async function call<R>(
  page: Page,
  method: 'GET' | 'POST',
  path: string,
  body?: object,
): Promise<R> {
  const portal = path.includes('/api/v1/portal/')
  const got = await page.evaluate(
    async ({ method, path, body, portal }) => {
      if (method === 'POST')
        await fetch(portal ? '/api/v1/portal/csrf-cookie' : '/sanctum/csrf-cookie')
      const name = portal ? 'PORTAL-XSRF-TOKEN=' : 'XSRF-TOKEN='
      const token = document.cookie.split('; ').find((c) => c.startsWith(name))
      const r = await fetch(path, {
        method,
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': decodeURIComponent(token?.slice(name.length) ?? ''),
        },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
      })
      return { status: r.status, text: await r.text() }
    },
    { method, path, body, portal },
  )
  expect(got.status, `${method} ${path}`).toBeLessThan(300)
  return (got.text === '' ? {} : JSON.parse(got.text)) as R
}

interface Ad {
  id: string
  state: string
  current_version: string | { id: string } | null
}
async function ads(): Promise<{ id: string; state: string; version: string }[]> {
  const r = await call<{ data: { ads: Ad[] } }>(ada, 'GET', `${editing()}/jobs/${ids().job}/ads`)
  return r.data.ads.map((a) => ({
    id: a.id,
    state: a.state,
    version:
      typeof a.current_version === 'string' ? a.current_version : (a.current_version?.id ?? ''),
  }))
}
/** Ada's decision on the ads at these places (Hook A is 0). */
async function decide(what: 'approve' | 'changes', which: number[]): Promise<void> {
  const list = await ads()
  for (const i of which) {
    const ad = list[i]
    if (ad === undefined) throw new Error(`no ad ${i}`)
    await call(ada, 'POST', `${editing()}/ads/${ad.id}/${what}`, {
      version: ad.version,
      ...(what === 'changes' ? { note: 'Make the opening faster.' } : {}),
    })
  }
}
/** Edna uploads a new version of every ad of her round, on her own page, and resubmits. */
async function ednaFixes(): Promise<void> {
  await edna.goto(`/editor/jobs/${ids().job}/revisions`)
  const rows = edna.locator(T0('editor-revision-ad-'))
  await expect(rows.first()).toBeVisible({ timeout: 30_000 })
  // An approved ad is listed too, locked: only the ads that were sent back take a new version (the state leaves as one is uploaded).
  const sentBack = edna.locator(`${T0('editor-revision-ad-')}[data-state="changes_requested"]`)
  const n = await sentBack.count()
  expect(n).toBeGreaterThan(0)
  for (let left = n; left > 0; left--) {
    await expect(sentBack).toHaveCount(left, { timeout: 15_000 })
    await sentBack.first().click()
    const versions = edna.locator(T0('editor-revision-version-'))
    await expect(versions.first()).toBeVisible()
    const before = await versions.count()
    await edna.locator(T0('ad-input-')).first().setInputFiles(V2)
    await expect(versions).toHaveCount(before + 1, { timeout: 90_000 })
  }
  await expect(edna.locator(T('editor-revision-resubmit'))).toBeEnabled({ timeout: 15_000 })
  await edna.locator(T('editor-revision-resubmit')).click()
  await expect(edna.locator(T('editor-revision-resubmitted'))).toBeVisible({ timeout: 15_000 })
}
/** Anna answers the current sending: changes on the first ad of it, the others approved; or everything approved. */
async function annaAnswers(sending: number, changes: boolean): Promise<void> {
  const at = `/api/v1/portal/ads/batches/${batch}`
  const over = await call<{ data: { creators: { id: string }[] } }>(anna, 'GET', at)
  const folder = await call<{ data: { items: { id: string; in_sending: boolean }[] } }>(
    anna,
    'GET',
    `${at}/creators/${over.data.creators[0]?.id ?? ''}`,
  )
  const items = folder.data.items.filter((i) => i.in_sending)
  expect(items.length).toBeGreaterThan(0)
  for (const [i, item] of items.entries())
    await call(anna, 'POST', `/api/v1/portal/ads/items/${item.id}/decision`, {
      decision: changes && i === 0 ? 'changes_requested' : 'approved',
      note: changes && i === 0 ? 'Show the price sooner.' : null,
      revision: 0,
    })
  await call(anna, 'POST', `${at}/submit`, { send_number: sending, request_id: randomUUID() })
}
async function toTheEditor(): Promise<void> {
  const f = await call<{ data: { submissions: { id: string }[] } }>(
    ada,
    'GET',
    `${editing()}/client-batches/${batch}/feedback`,
  )
  const last = f.data.submissions
    .map((s) => s.id)
    .sort()
    .at(-1)
  await call(ada, 'POST', `${editing()}/client-submissions/${last ?? ''}/send-to-editor`, {})
}

/** The whole picture in one look: each step's state (D done, P in progress, - not reached), the amber one in brackets. */
async function picture(): Promise<string> {
  await ada.goto(progressPath())
  await expect(ada.locator(T('progress-rail'))).toBeVisible({ timeout: 30_000 })
  await noSignedLink(ada)
  let out = ''
  for (const key of STEPS) {
    const row = ada.locator(T(`progress-step-${key}`))
    const s = { done: 'D', in_progress: 'P', not_started: '-' }[
      (await row.getAttribute('data-state')) ?? ''
    ]
    out += (await row.getAttribute('aria-current')) === 'step' ? `[${s}]` : `${s}`
  }
  return out
}
const step = (key: Step) => ada.locator(T(`progress-step-${key}`))
async function next(code: string, words: RegExp): Promise<void> {
  await expect(ada.locator(T('progress-next'))).toHaveAttribute('data-code', code)
  await expect(ada.locator(T('progress-next-text'))).toHaveText(words)
}
const curves = () => ada.locator('[data-curve]')
/** The Next bar's button opens the page where the action is taken; that page says the same in its own words. */
async function opensTheBatch(status: string): Promise<void> {
  await ada.locator(T('progress-next-btn')).click()
  await expect(ada).toHaveURL(new RegExp(`/client-batches/${batch}`))
  await expect(ada.locator(T('client-batch-status'))).toHaveText(status, { timeout: 30_000 })
}
async function shot(name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  for (const width of [1600, 1280]) {
    await ada.setViewportSize({ width, height: width === 1600 ? 1000 : 800 })
    await ada.waitForTimeout(250)
    await ada.screenshot({ path: `${SHOTS}/${name}-${width}.png`, fullPage: true })
    const out = await ada.evaluate(
      () =>
        [...document.querySelectorAll('main *')].filter(
          (e) => e.getBoundingClientRect().right > window.innerWidth + 1,
        ).length,
    )
    expect(out, `nothing reaches past the edge at ${width}`).toBe(0)
  }
  await ada.setViewportSize({ width: 1600, height: 1000 })
}

test.beforeAll(async ({ browser, request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  const main = { baseURL: 'http://127.0.0.1:5173', viewport: { width: 1600, height: 1000 } }
  agencyCtx = await browser.newContext(main)
  editorCtx = await browser.newContext(main)
  clientCtx = await browser.newContext({ baseURL: PORTAL })
  ada = await agencyCtx.newPage()
  edna = await editorCtx.newPage()
  anna = await clientCtx.newPage()
  ada.on('pageerror', (e) => {
    throw new Error(`page error: ${e.message}`)
  })
  await signInAgency(ada, ADA)
  await signInMain(edna, EDNA)
  await signInThroughPage(anna, request, ids().key, ANNA)
})
test.afterAll(async ({ request }) => {
  await agencyCtx.close()
  await editorCtx.close()
  await clientCtx.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('no rounds: the wave page has the button; Agency review is amber, no curve, and Next opens the review', async () => {
  await ada.goto(`/brands/${ids().bolt}/waves/${ids().wave}`)
  await expect(ada.locator(T('wave-deliverables-btn'))).toBeVisible({ timeout: 30_000 })
  await shot('0-wave-page')
  // Five buttons never squeeze the wave's name: beside it on a wide screen, under it on a laptop.
  for (const width of [1600, 1280]) {
    await ada.setViewportSize({ width, height: 900 })
    const lead = await ada.locator('.agency-page-header__lead').first().boundingBox()
    expect(lead?.width ?? 0, `the name's room at ${width}`).toBeGreaterThanOrEqual(480)
  }
  await ada.setViewportSize({ width: 1600, height: 1000 })
  await ada.locator(T('wave-progress-btn')).click()
  await expect(ada).toHaveURL(new RegExp(`${progressPath()}$`))

  expect(await picture()).toBe('DDDDD[P]--')
  await expect(step('strategy')).toContainText('5 of 5 parts complete')
  // R.X.15: one line, counted over the wave's creators. Every creator (the one there is) stands here, so nobody is named.
  await expect(ada.locator(T('progress-count-agency_review'))).toHaveText(
    '0 of 1 creator has every ad approved by the agency',
  )
  await expect(curves()).toHaveCount(0)
  await expect(ada.locator(T('wave-progress-hint'))).toHaveCount(0)
  await next('review_ads', /Next:\s*3 ads are waiting for the agency's review\.\s*Xena Start$/)
  await shot('1-no-rounds')
  await ada.locator(T('progress-next-btn')).click()
  await expect(ada).toHaveURL(new RegExp(`/editing/jobs/${ids().job}/review`))
  await expect(ada.locator(T('review-player'))).toBeVisible({ timeout: 30_000 })
})

test('one agency round: open with the editor, then waiting for the agency, then closed', async () => {
  await decide('changes', [0, 1])
  await decide('approve', [2])
  expect(await picture()).toBe('DDDDD[P]--')
  await expect(curves()).toHaveCount(1)
  await expect(ada.locator('[data-curve="agency-1"]')).toHaveCount(1)
  await expect(step('editing')).toContainText('2 ads are back here')
  await expect(step('agency_review')).toContainText('1 round')
  await expect(step('agency_review')).toContainText('Round 1 open · the editor is working on it')
  await next('editor_fixes', /the editor is fixing 2 ads\./)
  await ada.locator(T('progress-info-agency-1')).click()
  const pop = ada.locator(T('progress-pop-agency-1'))
  await expect(pop).toContainText('Agency round 1')
  await expect(pop).toContainText('Open')
  await expect(pop).toContainText('Xena Start')
  await expect(pop).toContainText('Agency sent back 2 ads')
  await shot('2-agency-round-open')

  await ednaFixes()
  expect(await picture()).toBe('DDDDD[P]--')
  await expect(step('editing')).not.toContainText('back here')
  await expect(step('agency_review')).toContainText(
    "Round 1 open · the new version waits for the agency's review",
  )
  await next('review_ads', /2 ads are waiting for the agency's review\./)

  await decide('approve', [0, 1])
  expect(await picture()).toBe('DDDDDD[-]-')
  await expect(curves()).toHaveCount(1)
  await expect(ada.locator(T('progress-count-agency_review'))).toHaveText(
    '1 of 1 creator has every ad approved by the agency',
  )
  await expect(step('agency_review').locator(T('progress-round-open'))).toHaveCount(0)
  await next('send_to_client', /3 approved ads can go to the client\./)
  await ada.locator(T('progress-info-agency-1')).click()
  await expect(pop).toContainText('Closed')
  await expect(pop).toContainText('Agency approved 2 ads')
  await shot('3-agency-round-closed')
  await ada.locator(T('progress-next-btn')).click()
  await expect(ada.locator(T('wave-deliverables-page'))).toBeVisible({ timeout: 30_000 })
  await expect(ada.locator(T('send-to-client-open'))).toBeEnabled()
})

test('a client round open: each turn has its words, and the batch page says the same', async () => {
  const sent = await call<{ data: { id: string } }>(
    ada,
    'POST',
    `${editing()}/waves/${ids().wave}/client-batches`,
    { name: BATCH, jobs: [ids().job], downloads_enabled: true, note: null },
  )
  batch = sent.data.id
  expect(await picture()).toBe('DDDDDD[P]-')
  await expect(step('client_review')).toContainText('3 ads are with the client')
  await next('client_reviews', /the client is reviewing 3 ads\.\s*Spring ads$/)
  await opensTheBatch('Waiting for the client')

  await annaAnswers(1, true)
  expect(await picture()).toBe('DDDDDD[P]P')
  await expect(curves()).toHaveCount(2)
  await expect(ada.locator(T('progress-count-client_review'))).toHaveText(
    '0 of 1 creator has every ad approved by the client',
  )
  // R.X.14: work has reached "Approved" although the wave has not: a green outline, not the grey of a step not reached.
  const dot = (key: Step) =>
    step(key)
      .locator('.step__dot')
      .evaluate((e) => getComputedStyle(e).borderTopColor)
  const key = await ada.locator('.key--going').evaluate((e) => getComputedStyle(e).borderTopColor)
  expect(await dot('approved')).toBe(key)
  expect(await dot('client_review')).not.toBe(key)
  await expect(ada.locator(T('wave-progress-legend-going'))).toHaveText('in progress')
  await expect(step('client_review')).toContainText(
    "Round 1 open · the client's changes wait to go to the editor",
  )
  await expect(step('approved')).toContainText('0 of 1 creator has every ad in the library')
  await next('send_to_editor', /the client asked for changes on 1 ad\. Send it to the editor\./)
  await opensTheBatch('Feedback received: send to the editor')

  await toTheEditor()
  expect(await picture()).toBe('DDDDDD[P]P')
  await expect(step('editing')).toContainText('1 ad is back here')
  await expect(step('client_review')).toContainText('Round 1 open · the editor is working on it')
  await next('editor_fixes_client', /the editor is fixing 1 ad for the client\./)
  await ada.locator(T('progress-info-client-1')).click()
  const pop = ada.locator(T('progress-pop-client-1'))
  await expect(pop).toContainText('Client round 1')
  await expect(pop).toContainText('Spring ads')
  await expect(pop).toContainText('Sending 1 reviewed')
  await expect(pop).toContainText('Sent to the editor')
  await expect(pop).toContainText('Send again to the client')
  await shot('4-client-round-open')
  await opensTheBatch('With the editor')

  await ednaFixes()
  await picture()
  await next(
    'review_client_fixes',
    /1 ad the client wanted changed has a new version\. Review it\./,
  )
  // The decision is taken on the review page, so that is where it goes; the batch page says the same.
  await ada.locator(T('progress-next-btn')).click()
  await expect(ada).toHaveURL(new RegExp(`/editing/jobs/${ids().job}/review`))
  await ada.goto(`/brands/${ids().bolt}/waves/${ids().wave}/client-batches/${batch}`)
  await expect(ada.locator(T('client-batch-status'))).toHaveText('New version to review', {
    timeout: 30_000,
  })

  await decide('approve', [0])
  await picture()
  await expect(step('client_review')).toContainText('Round 1 open · ready to send to the client')
  await next('send_again', /the fixes are approved\. Send the batch to the client again\./)
  await opensTheBatch('Ready to send again')
})

/**
 * R.X.13: what the open pop-up and its line lie over. The steps' own words and dots, and every other "i", must come back empty; the same
 * reading of a point inside a step (`control`) must not, so that an empty answer means something.
 */
async function covered(id: string): Promise<{ by: string[]; control: string[]; points: number }> {
  return ada.evaluate((id) => {
    const at = (s: string) => document.querySelector(`[data-test="${s}"]`)
    const texts = [
      ...document.querySelectorAll(
        '[data-step] .step__dot, [data-step] .step__name, [data-step] .step__count, [data-step] [data-line], [data-test="progress-round-open"], [data-test^="progress-rounds-"], [data-test^="progress-info-"]',
      ),
    ]
      .filter((e) => e.getAttribute('data-test') !== `progress-info-${id}`)
      .map((e) => {
        // The words themselves: an element can be a block as wide as its row.
        const r = document.createRange()
        r.selectNodeContents(e)
        const t = r.getBoundingClientRect()
        const b = t.width > 0 && t.height > 0 ? t : e.getBoundingClientRect()
        return { name: e.textContent?.trim().slice(0, 40) || e.className, b }
      })
    const hits = (x: number, y: number) =>
      texts
        .filter(({ b }) => x > b.left && x < b.right && y > b.top && y < b.bottom)
        .map((t) => t.name)
    const card = at(`progress-pop-${id}`)!.getBoundingClientRect()
    const over = texts
      .filter(
        ({ b }) =>
          b.left < card.right && b.right > card.left && b.top < card.bottom && b.bottom > card.top,
      )
      .map((t) => `card: ${t.name}`)
    const path = at('progress-join')!.querySelector('path')!
    const m = path.getScreenCTM()!
    const long = path.getTotalLength()
    const along: string[] = []
    let points = 0
    for (let l = 0; l <= long; l += 2, points++) {
      const p = path.getPointAtLength(l)
      for (const h of hits(p.x * m.a + m.e, p.y * m.d + m.f)) along.push(`line: ${h}`)
    }
    const name = document.querySelector('[data-step] .step__name')!.getBoundingClientRect()
    return {
      by: [...new Set([...over, ...along])],
      control: hits(name.left + 4, name.top + name.height / 2),
      points,
    }
  }, id)
}

test('the pop-up: pointing, the keyboard, Escape; it and its line cover no step (R.X.13)', async () => {
  for (const width of [1600, 1280]) {
    await ada.setViewportSize({ width, height: width === 1600 ? 1000 : 800 })
    await picture()
    for (const id of ['client-1', 'agency-1'] as const) {
      const info = ada.locator(T(`progress-info-${id}`))
      const pop = ada.locator(T(`progress-pop-${id}`))
      await expect(pop).toHaveCount(0)
      await info.hover()
      await expect(pop).toBeVisible()
      // The whole "i" stays clickable, its upper edge too.
      await info.hover({ position: { x: 12, y: 2 }, timeout: 5_000 })
      const card = await pop.boundingBox()
      if (card === null) throw new Error('no box')
      const seen = await covered(id)
      expect(seen.by, `${id} at ${width}`).toEqual([])
      expect(seen.control).toEqual(['Strategy'])
      expect(seen.points).toBeGreaterThan(50)
      for (const key of STEPS) {
        const row = await step(key).boundingBox()
        expect(card.x, `${id} at ${width}: right of ${key}`).toBeGreaterThanOrEqual(
          (row?.x ?? 9999) + (row?.width ?? 0),
        )
      }
      expect(card.x + card.width).toBeLessThanOrEqual(width)
      // The pointer may travel to the pop-up, at a hand's speed and along the line; leaving both closes it.
      const i = await info.boundingBox()
      if (i === null) throw new Error('no box')
      for (let n = 1; n <= 20; n++) {
        await ada.mouse.move(
          i.x + i.width / 2 + ((card.x + 20 - i.x - i.width / 2) * n) / 20,
          i.y + i.height / 2 + ((card.y + card.height / 2 - i.y - i.height / 2) * n) / 20,
        )
        await ada.waitForTimeout(15)
      }
      await ada.waitForTimeout(900)
      await expect(pop).toBeVisible()
      await ada.locator(T('wave-progress-legend')).hover()
      await expect(pop).toHaveCount(0)

      // Tech-debt 224, a slow trip: the pointer RESTS on the way, longer than the old 600 ms, and the pop-up is still there.
      await info.hover()
      await expect(pop).toBeVisible()
      // Measured again: pointing at the legend may have scrolled the page.
      const from = await info.boundingBox()
      const to = await pop.boundingBox()
      if (from === null || to === null) throw new Error('no box')
      const half = {
        x: (from.x + from.width / 2 + to.x) / 2,
        y: (from.y + from.height / 2 + to.y + to.height / 2) / 2,
      }
      await ada.mouse.move(half.x, half.y, { steps: 5 })
      await ada.waitForTimeout(1_500)
      expect(await pop.count(), `${id} at ${width}: resting on the way`).toBe(1)
      // Nothing of the pop-up lies there: what the pointer rests on is the page's own.
      const under = await ada.evaluate(
        ({ x, y }) =>
          document.elementFromPoint(x, y)?.closest('.pop, .join, .info') === null ? 'page' : 'ours',
        half,
      )
      expect(under, `${id} at ${width}: nothing covers the way`).toBe('page')
      // The thin line, where it turns, is part of the way too.
      const turn = await ada.evaluate(() => {
        const path = document.querySelector<SVGPathElement>('[data-test="progress-join"] path')!
        const m = path.getScreenCTM()!
        const p = path.getPointAtLength(path.getTotalLength() * 0.6)
        return { x: p.x * m.a + m.e, y: p.y * m.d + m.f }
      })
      await ada.mouse.move(turn.x, turn.y, { steps: 5 })
      await ada.waitForTimeout(1_500)
      expect(await pop.count(), `${id} at ${width}: resting on the line`).toBe(1)
      await ada.mouse.move(to.x + 20, to.y + to.height / 2, { steps: 5 })
      await ada.waitForTimeout(900)
      expect(await pop.count(), `${id} at ${width}: arrived`).toBe(1)
      // A click elsewhere closes it although the pointer stands on the way.
      await ada.mouse.move(half.x, half.y, { steps: 5 })
      await ada.mouse.click(half.x, half.y)
      await expect(pop).toHaveCount(0)
    }
  }
  await ada.setViewportSize({ width: 1600, height: 1000 })

  // The keyboard alone, from the Next bar's button on.
  await ada.locator(T('progress-next-btn')).focus()
  const focused = () => ada.evaluate(() => document.activeElement?.getAttribute('data-test') ?? '')
  const seen: string[] = []
  for (let i = 0; i < 4 && seen.length < 2; i++) {
    await ada.keyboard.press('Tab')
    const at = await focused()
    if (at.startsWith('progress-info-')) seen.push(at)
  }
  expect([...seen].sort()).toEqual(['progress-info-agency-1', 'progress-info-client-1'])
  const last = (seen[1] ?? '').replace('progress-info-', 'progress-pop-')
  await expect(ada.locator(T(last))).toBeVisible()
  await expect(ada.locator('[data-test^="progress-pop-"]')).toHaveCount(1)
  await ada.keyboard.press('Escape')
  await expect(ada.locator('[data-test^="progress-pop-"]')).toHaveCount(0)
  expect(await focused()).toBe(seen[1])
  await ada.keyboard.press('Enter')
  await expect(ada.locator(T(last))).toBeVisible()
  await ada.keyboard.press('Escape')
})

test('two client rounds closed, then everything approved: the picture is green and nothing is next', async () => {
  const again = async (): Promise<void> => {
    await call(ada, 'POST', `${editing()}/client-batches/${batch}/send-again`, {})
  }
  await again()
  await picture()
  await expect(step('client_review')).toContainText('1 ad is with the client')
  await expect(step('client_review').locator(T('progress-round-open'))).toHaveCount(0)

  await annaAnswers(2, true)
  await picture()
  await expect(curves()).toHaveCount(3)
  await expect(step('client_review')).toContainText('2 rounds')
  await toTheEditor()
  await ednaFixes()
  await decide('approve', [0])
  await again()
  expect(await picture()).toBe('DDDDDD[P]P')
  await expect(curves()).toHaveCount(3)
  await expect(ada.locator(T('progress-round-open'))).toHaveCount(0)
  await expect(step('client_review')).toContainText('all closed')
  await next('client_reviews', /the client is reviewing 1 ad\./)
  await ada.locator(T('progress-info-client-2')).click()
  const pop = ada.locator(T('progress-pop-client-2'))
  await expect(pop).toContainText('Client round 2')
  await expect(pop).toContainText('Closed')
  await expect(pop).toContainText('Sent again to the client')
  await shot('5-two-client-rounds-closed')

  await annaAnswers(3, false)
  expect(await picture()).toBe('DDDDDDDD')
  await expect(curves()).toHaveCount(3)
  await next('all_approved', /Every ad of this wave is approved by the client\./)
  await expect(ada.locator(T('progress-next-btn'))).toHaveCount(0)
  await shot('6-all-approved')
})

test('staff read the same picture; the editor has no such page and no such answer', async ({
  browser,
}) => {
  const ctx = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' })
  const staff = await ctx.newPage()
  await signInAgency(staff, STAFF)
  await staff.goto(progressPath())
  await expect(staff.locator(T('progress-rail'))).toBeVisible({ timeout: 30_000 })
  await ctx.close()

  await edna.goto(progressPath())
  await expect(edna.locator(T('editor-layout'))).toBeVisible({ timeout: 30_000 })
  await expect(edna.locator(T('wave-progress-page'))).toHaveCount(0)
  const api = `/api/v1/agencies/${ids().agency}/brands/${ids().bolt}/waves/${ids().wave}/progress`
  const status = (p: Page) => p.evaluate(async (u) => (await fetch(u)).status, api)
  expect(await status(edna)).toBe(404)
  expect(await status(ada)).toBe(200)
})
