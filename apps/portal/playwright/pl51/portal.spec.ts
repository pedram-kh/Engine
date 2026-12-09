import { mkdirSync } from 'node:fs'

import {
  expect,
  test,
  type Browser,
  type BrowserContext,
  type Locator,
  type Page,
  type Response,
} from '@playwright/test'

import {
  ADMIN,
  ANNA,
  BEN,
  CANARY,
  HOSTILE,
  Agent,
  type Json,
  ids,
  portalKey,
  setFlags,
  shareState,
  signInThroughPage,
  waveBase,
} from './kit'

/**
 * PL-5.1 checks, what the brand's people can answer and say, in a real browser against the throwaway database `pl51_e2e`.
 * Serial: later specs use the state the earlier ones left. Screenshots go to /tmp/pl51/shots (read by hand afterwards).
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl51/shots'
let agent: Agent
let key = ''
let sk = ''
let ctxA: BrowserContext
let ctxB: BrowserContext
let anna: Page
let ben: Page
const bodies: string[] = []
let dialogs = 0

async function start(browser: Browser): Promise<[BrowserContext, Page]> {
  const context = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  const page = await context.newPage()
  page.on('dialog', (d) => {
    dialogs++
    void d.dismiss()
  })
  page.on('response', (res: Response) => {
    const url = res.url()
    if (!url.includes('/api/v1/portal/') || /\/images\/|\/photo$/.test(url)) return
    void res
      .text()
      .then((t) => bodies.push(`${res.status()} ${url}\n${t}`))
      .catch(() => undefined)
  })
  return [context, page]
}

async function open(page: Page, section: string, extra = ''): Promise<void> {
  await page.goto(`/b/${key}/w/${I.wave}?section=${section}&market=${sk}${extra}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  await page.waitForLoadState('networkidle')
}

/** C1: the Creators tab is the cards; Lucia's answer bar is on her card. */
const luciaBar = (page: Page): Locator =>
  page.locator('[data-test="cv-creator"]', { hasText: 'Lucia' }).locator('[data-test="cv-answer"]')

const concept = (page: Page, title: string): Locator =>
  page.locator('[data-test="cv-concept"]', { hasText: title })

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true })
}

async function both(page: Page, name: string): Promise<void> {
  await page.setViewportSize({ width: 1600, height: 900 })
  await shot(page, `${name}-1600`)
  await page.setViewportSize({ width: 390, height: 844 })
  await shot(page, `${name}-390`)
  await page.setViewportSize({ width: 1600, height: 900 })
}

async function apiGet(page: Page, path: string): Promise<{ status: number; json: Json }> {
  const origin = 'http://portal.localhost:5175'
  const res = await page.request.get(`/api/v1/portal/${path}`, {
    headers: { Origin: origin, Referer: `${origin}/`, Accept: 'application/json' },
  })
  return { status: res.status(), json: await res.json().catch(() => ({})) }
}

test.beforeAll(async ({ browser, request }) => {
  console.log('[pl51 e2e] database: pl51_e2e')
  await setFlags(request, true)
  agent = await Agent.signIn(ADMIN)
  key = await portalKey(agent, I, I.bolt)
  const st = await shareState(agent, I)
  sk = st.markets.find((m: { code: string }) => m.code === 'SK').id
  ;[ctxA, anna] = await start(browser)
  ;[ctxB, ben] = await start(browser)
  await signInThroughPage(anna, request, key, ANNA)
  await signInThroughPage(ben, request, key, BEN)
})

test.afterAll(async () => {
  await ctxA.close()
  await ctxB.close()
})

test('a concept: approve, undo, request changes with a required reason that becomes the first comment', async () => {
  await open(anna, 'concepts')
  const card = concept(anna, 'Late-night Bites')
  await expect(card.locator('[data-test="cv-answer"]')).toHaveAttribute('data-standing', 'awaiting')
  await card.locator('[data-test="cv-answer-approve"]').click()
  await expect(card.locator('[data-test="cv-answer-text"]')).toContainText('Approved by you')
  await card.locator('[data-test="cv-answer-undo"]').click()
  await expect(card.locator('[data-test="cv-answer"]')).toHaveAttribute('data-standing', 'awaiting')

  await card.locator('[data-test="cv-answer-negative"]').click()
  await expect(card.locator('[data-test="cv-answer-send"]')).toBeDisabled()
  await card.locator('[data-test="cv-answer-reason"]').fill(HOSTILE)
  await both(anna, 'concept-reason-form')
  await card.locator('[data-test="cv-answer-send"]').click()
  await expect(card.locator('[data-test="cv-answer-text"]')).toContainText('You requested changes')
  await expect(card.locator('[data-test="cv-answer-revising"]')).toBeVisible()

  // The reason is the first comment of the thread, plain text.
  await card.locator('[data-test="cv-comments-toggle"]').click()
  await expect(card.locator('[data-test="cv-comment-body"]').first()).toHaveText(HOSTILE)
  expect(await anna.locator('img[src="x"]').count()).toBe(0)
  expect(dialogs).toBe(0)
  await both(anna, 'concept-changes-requested')
})

test('the second client person overrides the first; both stay in the history', async () => {
  await open(ben, 'concepts')
  const card = concept(ben, 'Late-night Bites')
  await expect(card.locator('[data-test="cv-answer-text"]')).toContainText('Anna')
  await card.locator('[data-test="cv-answer-approve"]').click()
  await expect(card.locator('[data-test="cv-answer-text"]')).toContainText('Approved by you')
  await open(anna, 'concepts')
  await expect(
    concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-text"]'),
  ).toContainText('Approved by')
  const list = await apiGet(anna, `waves/${I.wave}/markets/${sk}/concepts`)
  const row = list.json.data.find((c: { title: string }) => c.title === 'Late-night Bites')
  expect(row.history.length).toBeGreaterThanOrEqual(2)
  expect(new Set(row.history.map((h: { by: { name: string } }) => h.by.name)).size).toBe(2)
})

test('a double click writes one answer', async () => {
  await open(anna, 'creators')
  const bar = luciaBar(anna)
  await expect(bar).toHaveAttribute('data-standing', 'approved')
  await bar.locator('[data-test="cv-answer-undo"]').dblclick()
  await expect(bar).toHaveAttribute('data-standing', 'awaiting')
  await bar.locator('[data-test="cv-answer-approve"]').dblclick()
  await expect(bar).toHaveAttribute('data-standing', 'approved')
  const list = await apiGet(anna, `waves/${I.wave}/markets/${sk}/creators`)
  const lucia = list.json.data.find((c: { name: string }) => c.name.startsWith('Lucia'))
  // approved (seed), withdrawn, approved: the second click of each pair added nothing.
  expect(lucia.history.length).toBe(3)
  await both(anna, 'creator-approved')
})

test('suggest another asks for a reason; another person sees it', async () => {
  await open(anna, 'creators')
  const bar = luciaBar(anna)
  await bar.locator('[data-test="cv-answer-negative"]').click()
  await expect(bar.locator('[data-test="cv-answer-send"]')).toBeDisabled()
  await bar.locator('[data-test="cv-answer-reason"]').fill('A creator from Košice, please.')
  await bar.locator('[data-test="cv-answer-send"]').click()
  await expect(bar).toHaveAttribute('data-standing', 'negative')
  await open(ben, 'creators')
  await expect(luciaBar(ben).locator('[data-test="cv-answer-text"]')).toContainText(
    'asked for another creator',
  )
  await both(ben, 'creator-suggest-another')
  // Put it back: Anna approves again.
  await open(anna, 'creators')
  await luciaBar(anna).locator('[data-test="cv-answer-approve"]').click()
  await expect(luciaBar(anna)).toHaveAttribute('data-standing', 'approved')
})

test('C1: Creators and Scripts are two tabs; each opens its own view, with its own cards', async () => {
  await open(anna, 'concepts')
  const creators = anna.locator('[data-test="cv-tab-creators"]')
  const scripts = anna.locator('[data-test="cv-tab-scripts"]')
  await expect(creators).toBeVisible()
  await expect(scripts).toBeVisible()
  await expect(creators).not.toHaveText(await scripts.innerText())
  await creators.click()
  await expect(anna.locator('[data-test="cv-creator"]').first()).toBeVisible()
  // A visited tab stays mounted but hidden (PL-6.1 A5), so "not shown" is what a person sees: `:visible`.
  await expect(anna.locator('[data-test="cv-script"]:visible')).toHaveCount(0)
  await scripts.click()
  await expect(anna.locator('[data-test="cv-script-pick"]').first()).toBeVisible()
  await expect(anna.locator('[data-test="cv-creator"]:visible')).toHaveCount(0)
})

test('a script: request changes needs a reason; a section can be approved or sent back', async () => {
  await open(anna, 'scripts')
  await anna.locator('[data-test="cv-script-pick"]').first().click()
  await expect(anna.locator('[data-test="cv-script"]')).toBeVisible()
  const bar = anna.locator('[data-test="cv-script"] [data-test="cv-answer"]').first()
  await expect(bar).toBeVisible()
  await both(anna, 'script')

  await open(anna, 'usps')
  const sec = anna.locator('[data-test="cv-section-answer"]')
  await expect(sec.locator('[data-test="cv-answer"]')).toHaveAttribute('data-standing', 'approved')
  await sec.locator('[data-test="cv-answer-undo"]').click()
  await sec.locator('[data-test="cv-answer-negative"]').click()
  await sec.locator('[data-test="cv-answer-reason"]').fill('USP two is unclear.')
  await sec.locator('[data-test="cv-answer-send"]').click()
  await expect(sec.locator('[data-test="cv-answer"]')).toHaveAttribute('data-standing', 'negative')
  await sec.locator('[data-test="cv-answer-undo"]').click()
  await sec.locator('[data-test="cv-answer-approve"]').click()
  await expect(sec.locator('[data-test="cv-answer"]')).toHaveAttribute('data-standing', 'approved')
  await both(anna, 'usps-section')
})

test('comments: write, reply, edit, delete, resolve on a concept; plain text; limits', async () => {
  await open(anna, 'concepts')
  const card = concept(anna, 'One Order, No Drama')
  await card.locator('[data-test="cv-comments-toggle"]').click()
  await expect(card.locator('[data-test="cv-thread"]').first()).toBeVisible()
  await expect(card.locator('[data-test="cv-comments-open"]')).toBeVisible()
  const whole = card.locator('[data-test="cv-group"][data-part="whole"]')
  await whole.locator('[data-test="cv-composer-input"]').fill(`E2E ${HOSTILE}`)
  await whole.locator('[data-test="cv-composer-send"]').click()
  const mine = card.locator('[data-test="cv-comment"]', { hasText: 'E2E' })
  await expect(mine.locator('[data-test="cv-comment-body"]')).toHaveText(`E2E ${HOSTILE}`)
  await mine.locator('[data-test="cv-comment-edit"]').click()
  await card.locator('[data-test="cv-edit-input"]').fill('E2E edited')
  await card.locator('[data-test="cv-edit-save"]').click()
  await expect(mine.locator('[data-test="cv-comment-body"]')).toHaveText('E2E edited')
  const thread = card.locator('[data-test="cv-thread"]', { hasText: 'E2E edited' })
  await thread.locator('[data-test="cv-thread-reply"]').click()
  await card.locator('[data-test="cv-reply-input"]').fill('A reply')
  await card.locator('[data-test="cv-reply-send"]').click()
  await expect(thread.locator('[data-test="cv-comment-body"]').last()).toHaveText('A reply')
  await both(anna, 'concept-comments')
  // B3: Resolve is on the thread; a resolved thread collapses under "Resolved n" and can be opened and reopened.
  const openBefore = Number(
    ((await whole.locator('[data-test="cv-group-open"]').textContent()) ?? '').replace(/\D/g, ''),
  )
  await thread.locator('[data-test="cv-thread-resolve"]').click()
  await expect(whole.locator('[data-test="cv-thread"]', { hasText: 'E2E edited' })).toHaveCount(0)
  await expect(whole.locator('[data-test="cv-group-open"]')).toContainText(String(openBefore - 1))
  await whole.locator('[data-test="cv-group-resolved"]').click()
  const back = whole.locator('[data-test="cv-thread"]', { hasText: 'E2E edited' })
  await expect(back.locator('[data-test="cv-thread-resolved"]')).toBeVisible()
  await back.locator('[data-test="cv-thread-reopen"]').click()
  await expect(whole.locator('[data-test="cv-group-open"]')).toContainText(String(openBefore))
  await mine.locator('[data-test="cv-comment-delete"]').click()
  await card.locator('[data-test="cv-delete-yes"]').click()
  await expect(card.locator('[data-test="cv-comment-deleted"]').first()).toBeVisible()
  expect(dialogs).toBe(0)
})

/** B3/B4: write a new comment in the group of one part, from its badge; the badge then counts it. */
async function writeInGroup(
  box: Locator,
  badge: Locator,
  part: string,
  text: string,
): Promise<void> {
  const before = Number((await badge.getAttribute('data-count')) ?? '0')
  await badge.click()
  const group = box.locator(`[data-test="cv-group"][data-part="${part}"]`)
  await expect(group).toBeVisible()
  await group.locator('[data-test="cv-composer-input"]').fill(text)
  await group.locator('[data-test="cv-composer-send"]').click()
  await expect(group.locator('[data-test="cv-comment-body"]', { hasText: text })).toBeVisible()
  await expect(badge).toHaveAttribute('data-count', String(before + 1))
}

test('comments on a creator, a script, a script line and a picture: per part, from the badge on the thing itself', async () => {
  await open(anna, 'creators')
  const card = anna.locator('[data-test="cv-creator"]', { hasText: 'Lucia' })
  await writeInGroup(
    card.locator('[data-test="cv-comments"]'),
    card.locator('[data-test="cv-badge"][data-part="whole"]').first(),
    'whole',
    'E2E on a creator',
  )

  await open(anna, 'scripts')
  await anna.locator('[data-test="cv-script-pick"]').first().click()
  const box = anna.locator('[data-test="cv-script"] > [data-test="cv-comments"]')
  const hook = anna.locator('[data-test="cv-hook"]').first()
  const hookPart =
    (await hook.locator('[data-test="cv-badge"]').first().getAttribute('data-part')) ?? ''
  expect(hookPart).toMatch(/^hook:/)
  await writeInGroup(box, hook.locator('[data-test="cv-badge"]').first(), hookPart, 'E2E on a hook')
  const line = anna.locator('[data-test="cv-line"]').first()
  const linePart =
    (await line.locator('[data-test="cv-badge"]').first().getAttribute('data-part')) ?? ''
  expect(linePart).toMatch(/^line:/)
  await writeInGroup(box, line.locator('[data-test="cv-badge"]').first(), linePart, 'E2E on a line')
  // The group headings name the part, and the whole script has its own group.
  await expect(
    box.locator('[data-test="cv-group-title"]', { hasText: /^\s*Hook A\s*$/ }),
  ).toBeVisible()
  await expect(
    box.locator('[data-test="cv-group-title"]', { hasText: /^\s*Line \d+\s*$/ }),
  ).toBeVisible()
  await writeInGroup(
    box,
    anna.locator('[data-test="cv-script"] [data-test="cv-badge"][data-part="whole"]').first(),
    'whole',
    'E2E on the script',
  )
  await both(anna, 'script-comments')

  // A picture: from its tile badge, in the viewer; the viewer's panel sits beside it, not over it.
  await open(anna, 'concepts')
  const concept1 = concept(anna, 'One Order, No Drama')
  // The badge on the picture opens that picture's group in the concept's comments.
  await concept1.locator('[data-test="cv-tiles"] [data-test="cv-badge"]').first().click()
  await expect(
    concept1.locator('[data-test="cv-group-title"]', { hasText: 'Picture 1' }),
  ).toBeVisible()
  await concept1.locator('[data-test="cv-tile"]').first().click()
  const viewer = anna.locator('[data-test="cv-viewer"]')
  await expect(viewer).toBeVisible()
  const pic = await viewer.locator('[data-test="cv-viewer-stage"]').boundingBox()
  const panel = await viewer.locator('[data-test="cv-viewer-comments"]').boundingBox()
  expect(pic && panel && pic.x + pic.width <= panel.x + 1).toBe(true)
  await viewer.locator('[data-test="cv-composer-input"]').fill('E2E on a picture')
  await viewer.locator('[data-test="cv-composer-send"]').click()
  await expect(viewer.locator('[data-test="cv-comment-body"]').last()).toHaveText(
    'E2E on a picture',
  )
  await both(anna, 'picture-viewer')
  await anna.keyboard.press('Escape')
  await expect(viewer).toHaveCount(0)
  // Open, close, quick reopen.
  const tile = concept1.locator('[data-test="cv-tile"]').first()
  await tile.click()
  await anna.keyboard.press('Escape')
  await tile.click()
  await expect(viewer).toBeVisible()
  await anna.keyboard.press('Escape')
})

test('the "Your approval" panel lists each concept with its open comments and jumps to the card', async () => {
  await open(anna, 'concepts')
  const row = anna.locator('[data-test="cv-overview"] li', { hasText: 'One Order, No Drama' })
  await expect(row.locator('[data-test="cv-overview-open"]')).toBeVisible()
  await row.locator('[data-test="cv-overview-jump"]').click()
  await expect(concept(anna, 'One Order, No Drama')).toBeInViewport()
  await both(anna, 'concepts-overview')
})

test('another brand, an unshared item and a foreign comment id all answer the same 404', async () => {
  const fixed = '{"errors":[{"status":"404","code":"not_found","title":"Not found."}]}'
  const origin = 'http://portal.localhost:5175'
  const post = async (path: string, data: object): Promise<[number, string]> => {
    const jar = await ctxA.storageState()
    // PL-8 Part P: the portal's own anti-forgery cookie name.
    const xsrf = jar.cookies.find((c) => c.name === 'PORTAL-XSRF-TOKEN')?.value ?? ''
    const res = await anna.request.post(`/api/v1/portal/${path}`, {
      data,
      headers: {
        Origin: origin,
        Referer: `${origin}/`,
        Accept: 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(xsrf),
      },
    })
    return [res.status(), await res.text()]
  }
  const rid = '3f0c1c52-2f5e-4c5a-9b3f-0a4f0f6a7a11'
  expect(
    await post(`waves/${I.otherWave}/usps/answer`, { status: 'approved', request_id: rid }),
  ).toEqual([404, fixed])
  expect(
    await post(`waves/${I.snacksWave}/usps/answer`, { status: 'approved', request_id: rid }),
  ).toEqual([404, fixed])
  expect(
    await post(`waves/${I.wave}/comments/01ARZ3NDEKTSV4RRFFQ69G5FAV/replies`, {
      body: 'x',
      request_id: rid,
    }),
  ).toEqual([404, fixed])
})

/** Where a section is opened in a given market (the shared `open` uses Slovakia). */
async function openIn(page: Page, section: string, market: string): Promise<void> {
  await page.goto(`/b/${key}/w/${I.wave}?section=${section}&market=${market}`)
  await page.locator('[data-test="cv-wave"]').waitFor()
  await page.waitForLoadState('networkidle')
}

test('A1: "Request changes" with a reason and "Undo" work on Personas and Matrix in every market, and one person may undo another\'s answer', async () => {
  const st = await shareState(agent, I)
  const nor = st.markets.find((m: { code: string }) => m.code === 'NOR' || m.code === 'NO')?.id
  expect(nor).toBeTruthy()
  for (const section of ['personas', 'matrix']) {
    for (const market of [nor as string, sk]) {
      await openIn(anna, section, market)
      const sec = anna.locator('[data-test="cv-section-answer"]')
      await expect(sec).toBeVisible()
      const bar = sec.locator('[data-test="cv-answer"]')
      if ((await bar.getAttribute('data-standing')) !== 'awaiting') {
        await sec.locator('[data-test="cv-answer-undo"]').click()
        await expect(bar).toHaveAttribute('data-standing', 'awaiting')
      }
      await sec.locator('[data-test="cv-answer-negative"]').click()
      await sec.locator('[data-test="cv-answer-reason"]').fill(`A1 ${section} ${market}`)
      await sec.locator('[data-test="cv-answer-send"]').click()
      await expect(bar, `${section} ${market} request changes`).toHaveAttribute(
        'data-standing',
        'negative',
      )
      await sec.locator('[data-test="cv-answer-undo"]').click()
      await expect(bar, `${section} ${market} undo`).toHaveAttribute('data-standing', 'awaiting')
    }
  }
  // Ben answers the Slovakia matrix; Anna undoes it (any client person answers for the brand) and the history keeps both.
  await openIn(ben, 'matrix', sk)
  await ben.locator('[data-test="cv-section-answer"] [data-test="cv-answer-approve"]').click()
  await expect(
    ben.locator('[data-test="cv-section-answer"] [data-test="cv-answer"]'),
  ).toHaveAttribute('data-standing', 'approved')
  await openIn(anna, 'matrix', sk)
  const bar = anna.locator('[data-test="cv-section-answer"] [data-test="cv-answer"]')
  await expect(bar).toHaveAttribute('data-standing', 'approved')
  await anna.locator('[data-test="cv-section-answer"] [data-test="cv-answer-undo"]').click()
  await expect(bar).toHaveAttribute('data-standing', 'awaiting')
  await both(anna, 'a1-matrix-undo')
})

test('A5 and C5: the answer-bar buttons use the design colours in every state; Undo is a secondary button; the creator row is one tidy row', async () => {
  await open(anna, 'concepts')
  const approve = concept(anna, 'The Fair Price Feast').locator('[data-test="cv-answer-approve"]')
  await expect(approve).toBeVisible()
  const colours = await approve.evaluate((el) => {
    const cs = getComputedStyle(el)
    const label = getComputedStyle(el.querySelector('span:not(.mdi)') ?? el)
    return { color: cs.color, bg: cs.backgroundColor, label: label.color }
  })
  // The label is the button's own colour (dark on the green), never an orange or red inherited from the state.
  expect(colours.label).toBe(colours.color)
  const [r, g, b] = (colours.color.match(/\d+/g) ?? []).map(Number)
  expect(r! + g! + b!).toBeLessThan(200)

  await open(anna, 'creators')
  const lucia = luciaBar(anna)
  await expect(lucia).toBeVisible()
  const boxes = await lucia
    .locator(
      '[data-test="cv-answer-text"], [data-test="cv-answer-undo"], [data-test="cv-answer-negative"]',
    )
    .evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().top)))
  expect(boxes.length).toBeGreaterThanOrEqual(3)
  expect(Math.max(...boxes) - Math.min(...boxes)).toBeLessThan(24)
  const undo = lucia.locator('[data-test="cv-answer-undo"]')
  expect(await undo.evaluate((el) => getComputedStyle(el).borderTopWidth)).not.toBe('0px')
})

test('C2 and C3: "Your approval" rows are one line each; the cards are two independent columns wide and one column narrow', async () => {
  await open(anna, 'concepts')
  const rows = anna.locator('[data-test="cv-overview"] li')
  const heights = await rows.evaluateAll((els) =>
    els.map((e) => Math.round(e.getBoundingClientRect().height)),
  )
  expect(heights.length).toBeGreaterThan(1)
  expect(Math.max(...heights) - Math.min(...heights)).toBeLessThan(6)
  expect(await anna.locator('.cv-concepts__col').count()).toBe(2)
  const tops = await anna
    .locator('.cv-concepts__col')
    .evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().top)))
  expect(Math.abs(tops[0]! - tops[1]!)).toBeLessThan(4)
  await anna.setViewportSize({ width: 390, height: 844 })
  await expect(anna.locator('.cv-concepts__col')).toHaveCount(1)
  await expect(
    anna.locator('[data-test="cv-overview-summary"], [data-test="cv-overview"]').first(),
  ).toBeVisible()
  await anna.setViewportSize({ width: 1600, height: 900 })
})

test('A3 and A4: a picture shows its own comment count, and the viewer opens with that picture only', async () => {
  await open(anna, 'concepts')
  const card = concept(anna, 'One Order, No Drama')
  const badge = card.locator('[data-test="cv-tiles"] [data-test="cv-badge"]').first()
  const own = Number((await badge.getAttribute('data-count')) ?? '0')
  expect(own, 'the first picture of this concept has comments of its own').toBeGreaterThan(0)
  await card.locator('[data-test="cv-tile"]').first().click()
  const viewer = anna.locator('[data-test="cv-viewer"]')
  await expect(viewer.locator('[data-test="cv-group-open"]')).toContainText(String(own))
  await expect(viewer.locator('[data-test="cv-thread"]')).toHaveCount(own)
  await anna.keyboard.press('Escape')
})

test('D1: sharing switched off while writing: the typed text is not thrown away, and it is there when sharing is back', async () => {
  const text = 'D1 a reason typed while the section was shared'
  await open(anna, 'concepts')
  const card = concept(anna, 'Late-night Bites')
  const bar = card.locator('[data-test="cv-answer"]')
  if ((await bar.getAttribute('data-standing')) !== 'awaiting') {
    await card.locator('[data-test="cv-answer-undo"]').click()
    await expect(bar).toHaveAttribute('data-standing', 'awaiting')
  }
  await card.locator('[data-test="cv-answer-negative"]').click()
  await card.locator('[data-test="cv-answer-reason"]').fill(text)
  const off = await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
    section: 'concepts',
    market: sk,
    shared: false,
  })
  expect(off.status).toBe(200)
  await card.locator('[data-test="cv-answer-send"]').click()
  await expect(anna.locator('[data-test="cv-gone"]')).toContainText('What you typed is kept')
  await both(anna, 'd1-gone-while-writing')
  const on = await agent.send('PUT', `${waveBase(I)}/client-sharing/sections`, {
    section: 'concepts',
    market: sk,
    shared: true,
  })
  expect(on.status).toBe(200)
  // In-app change (not a reload): the page keeps what was typed while it stays open.
  await anna.locator('[data-test="cv-market"]').nth(1).click()
  await anna.locator('[data-test="cv-market"]').nth(0).click()
  await anna.locator('[data-test="cv-tab-concepts"]').click()
  await expect(
    concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-reason"]'),
  ).toHaveValue(text)
  await concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-cancel"]').click()
})

test('D1: a newer copy sent while the person was writing: nothing is written, the notice says so, the typed text is kept; the notice reads on a phone', async () => {
  const text = 'D1 typed before a newer copy was sent'
  for (const [w, h] of [
    [1600, 900],
    [390, 844],
  ] as const) {
    await anna.setViewportSize({ width: w, height: h })
    await open(anna, 'concepts')
    const card = concept(anna, 'Late-night Bites')
    const bar = card.locator('[data-test="cv-answer"]')
    if ((await bar.getAttribute('data-standing')) !== 'awaiting') {
      await card.locator('[data-test="cv-answer-undo"]').click()
      await expect(bar).toHaveAttribute('data-standing', 'awaiting')
    }
    await card.locator('[data-test="cv-answer-negative"]').click()
    await card.locator('[data-test="cv-answer-reason"]').fill(text)
    const list = await agent.send('GET', `${waveBase(I)}/strategy/concepts?market=${sk}`)
    const rows = (list.json['data'] ?? []) as Array<{ id: string; attributes: { title: string } }>
    const ulid = rows.find((r) => r.attributes.title === 'Late-night Bites')?.id ?? ''
    expect(ulid, JSON.stringify(list).slice(0, 300)).not.toBe('')
    // A copy is only new when the live text changed since the last one.
    const edit = await agent.send('PATCH', `${waveBase(I)}/strategy/concepts/${ulid}`, {
      hook: `Hungry at midnight? One tap. (${w})`,
    })
    expect(edit.status).toBe(200)
    const sent = await agent.send('POST', `${waveBase(I)}/strategy/concepts/${ulid}/send`)
    expect(sent.status).toBe(200)
    await card.locator('[data-test="cv-answer-send"]').click()
    const notice = concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-notice"]')
    await expect(notice).toContainText('A newer version was sent while you were reading')
    await expect(
      concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-reason"]'),
    ).toHaveValue(text)
    // "It is shown now": the card carries the newer text.
    await expect(concept(anna, 'Late-night Bites')).toContainText(`One tap. (${w})`)
    // Nothing was written: the standing is still "awaiting".
    await expect(
      concept(anna, 'Late-night Bites').locator('[data-test="cv-answer"]'),
    ).toHaveAttribute('data-standing', 'awaiting')
    // On a phone the notice and the buttons stay inside the screen and do not overlap.
    const fits = await anna.evaluate(() => {
      const n = document.querySelector('[data-test="cv-answer-notice"]') as HTMLElement
      const r = n.getBoundingClientRect()
      return r.left >= 0 && r.right <= window.innerWidth && n.scrollWidth <= n.clientWidth + 1
    })
    expect(fits, `the notice fits at ${w}`).toBe(true)
    await both(anna, `d1-newer-version-${w}`)
    await concept(anna, 'Late-night Bites').locator('[data-test="cv-answer-cancel"]').click()
  }
  await anna.setViewportSize({ width: 1600, height: 900 })
})

test("A3: the picture viewer's close button is on top and clickable at 1600 and 390, with and without comments; Escape returns the focus", async () => {
  for (const [w, h] of [
    [1600, 900],
    [390, 844],
  ] as const) {
    await anna.setViewportSize({ width: w, height: h })
    await open(anna, 'concepts')
    // With comments: the first picture of "One Order, No Drama".
    const tile = concept(anna, 'One Order, No Drama').locator('[data-test="cv-tile"]').first()
    await tile.click()
    const viewer = anna.locator('[data-test="cv-viewer"]')
    await expect(viewer.locator('[data-test="cv-viewer-comments"]')).toBeVisible()
    const close = viewer.locator('[data-test="cv-viewer-close"]')
    await expect(close).toBeVisible()
    const onTop = await close.evaluate((el) => {
      const r = el.getBoundingClientRect()
      const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2)
      return hit === el || el.contains(hit)
    })
    expect(onTop, `close button is the top element at ${w}`).toBe(true)
    // It also sits in a band of its own: it overlaps neither the picture nor the comments panel.
    const closeBox = (await close.boundingBox())!
    const clear = async (sel: string): Promise<void> => {
      const b = (await viewer.locator(sel).boundingBox())!
      const overlap =
        closeBox.x < b.x + b.width &&
        closeBox.x + closeBox.width > b.x &&
        closeBox.y < b.y + b.height &&
        closeBox.y + closeBox.height > b.y
      expect(overlap, `close button overlaps ${sel} at ${w}`).toBe(false)
    }
    await clear('[data-test="cv-viewer-stage"]')
    await clear('[data-test="cv-viewer-comments"]')
    await expect
      .poll(() =>
        viewer
          .locator('img')
          .first()
          .evaluate((i: HTMLImageElement) => i.complete && i.naturalWidth > 0),
      )
      .toBe(true)
    mkdirSync(SHOTS, { recursive: true })
    await anna.screenshot({ path: `${SHOTS}/a3-viewer-comments-${w}.png` })
    await close.click()
    await expect(viewer).toHaveCount(0)

    // Without comments: a creator photo has none.
    await open(anna, 'creators')
    const photo = anna
      .locator('[data-test="cv-creator"]')
      .first()
      .locator('[data-test="cv-tile"], [data-test="cv-photo"] button, button[data-test*="photo"]')
      .first()
    if ((await photo.count()) > 0) {
      await photo.click()
      const v2 = anna.locator('[data-test="cv-viewer"]')
      await expect(v2.locator('[data-test="cv-viewer-close"]')).toBeVisible()
      await anna.keyboard.press('Escape')
      await expect(v2).toHaveCount(0)
    }
    // Escape with comments: the focus goes back to the opener.
    await open(anna, 'concepts')
    const opener = concept(anna, 'One Order, No Drama').locator('[data-test="cv-tile"]').first()
    await opener.click()
    await anna.locator('[data-test="cv-viewer"]').waitFor()
    await anna.keyboard.press('Escape')
    await expect(anna.locator('[data-test="cv-viewer"]')).toHaveCount(0)
    await expect
      .poll(() =>
        anna.evaluate(() => document.activeElement?.closest('[data-test="cv-tile"]') !== null),
      )
      .toBe(true)
  }
  await anna.setViewportSize({ width: 1600, height: 900 })
})

test('A2: every comment group is its own framed block with a strip, a tinted heading bar, space between groups and its composer inside', async () => {
  for (const [w, h] of [
    [1600, 900],
    [390, 844],
  ] as const) {
    await anna.setViewportSize({ width: w, height: h })
    await open(anna, 'concepts')
    const card = concept(anna, 'One Order, No Drama')
    await card.locator('[data-test="cv-comments-toggle"]').click()
    const groups = card.locator('[data-test="cv-group"]')
    expect(await groups.count()).toBeGreaterThanOrEqual(2)
    const facts = await groups.evaluateAll((els) =>
      els.map((e) => {
        const cs = getComputedStyle(e)
        const head = e.querySelector('.cv-cgroup__head') as HTMLElement
        const form = e.querySelector('[data-test="cv-composer"]')
        return {
          strip: parseFloat(cs.borderLeftWidth),
          radius: parseFloat(cs.borderTopLeftRadius),
          head: getComputedStyle(head).backgroundColor,
          top: e.getBoundingClientRect().top,
          bottom: e.getBoundingClientRect().bottom,
          composerInside: form !== null && e.contains(form),
        }
      }),
    )
    for (const f of facts) {
      expect(f.strip).toBeGreaterThanOrEqual(3)
      expect(f.radius).toBeGreaterThan(4)
      expect(f.head).not.toBe('rgba(0, 0, 0, 0)')
      expect(f.composerInside).toBe(true)
    }
    for (let i = 1; i < facts.length; i++)
      expect(facts[i]!.top - facts[i - 1]!.bottom).toBeGreaterThanOrEqual(12)
    await card.locator('[data-test="cv-comments"]').scrollIntoViewIfNeeded()
    await shot(anna, `a2-groups-${w}`)
  }
  await anna.setViewportSize({ width: 1600, height: 900 })
})

test('internal notes and their replies never reach the page or any response', async () => {
  const everything = bodies.join('\n')
  expect(bodies.length).toBeGreaterThan(20)
  for (const marker of CANARY) {
    expect(everything, marker).not.toContain(marker)
    await expect(anna.locator('body'), marker).not.toContainText(marker)
  }
})
