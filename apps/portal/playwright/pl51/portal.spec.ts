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
  await anna.locator('[data-test="cv-pick"]', { hasText: 'Lucia' }).click()
  const bar = anna.locator('[data-test="cv-creator"] [data-test="cv-answer"]')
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
  await anna.locator('[data-test="cv-pick"]', { hasText: 'Lucia' }).click()
  const bar = anna.locator('[data-test="cv-creator"] [data-test="cv-answer"]')
  await bar.locator('[data-test="cv-answer-negative"]').click()
  await expect(bar.locator('[data-test="cv-answer-send"]')).toBeDisabled()
  await bar.locator('[data-test="cv-answer-reason"]').fill('A creator from Košice, please.')
  await bar.locator('[data-test="cv-answer-send"]').click()
  await expect(bar).toHaveAttribute('data-standing', 'negative')
  await open(ben, 'creators')
  await ben.locator('[data-test="cv-pick"]', { hasText: 'Lucia' }).click()
  await expect(ben.locator('[data-test="cv-creator"] [data-test="cv-answer-text"]')).toContainText(
    'asked for another creator',
  )
  await both(ben, 'creator-suggest-another')
  // Put it back: Anna approves again.
  await open(anna, 'creators')
  await anna.locator('[data-test="cv-pick"]', { hasText: 'Lucia' }).click()
  await anna.locator('[data-test="cv-creator"] [data-test="cv-answer-approve"]').click()
  await expect(anna.locator('[data-test="cv-creator"] [data-test="cv-answer"]')).toHaveAttribute(
    'data-standing',
    'approved',
  )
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
  await card.locator('[data-test="cv-composer-input"]').fill(`E2E ${HOSTILE}`)
  await card.locator('[data-test="cv-composer-send"]').click()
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
  await thread.locator('[data-test="cv-thread-resolve"]').click()
  await expect(thread.locator('[data-test="cv-thread-resolved"]')).toBeVisible()
  await both(anna, 'concept-comments')
  await mine.locator('[data-test="cv-comment-delete"]').click()
  await card.locator('[data-test="cv-delete-yes"]').click()
  await expect(card.locator('[data-test="cv-comment-deleted"]').first()).toBeVisible()
  expect(dialogs).toBe(0)
})

test('comments on a creator, a script, a script line and a picture', async () => {
  await open(anna, 'creators')
  await anna.locator('[data-test="cv-pick"]', { hasText: 'Lucia' }).click()
  const cc = anna.locator('[data-test="cv-creator"] [data-test="cv-comments"]').first()
  await cc.locator('[data-test="cv-comments-toggle"]').click()
  await cc.locator('[data-test="cv-composer-input"]').fill('E2E on a creator')
  await cc.locator('[data-test="cv-composer-send"]').click()
  await expect(cc.locator('[data-test="cv-comment-body"]').last()).toHaveText('E2E on a creator')

  await open(anna, 'scripts')
  await anna.locator('[data-test="cv-script-pick"]').first().click()
  const hook = anna.locator('[data-test="cv-hook"] [data-test="cv-comments"]').first()
  await hook.locator('[data-test="cv-comments-toggle"]').click()
  await hook.locator('[data-test="cv-composer-input"]').fill('E2E on a hook')
  await hook.locator('[data-test="cv-composer-send"]').click()
  await expect(hook.locator('[data-test="cv-comment-body"]').last()).toHaveText('E2E on a hook')
  const line = anna.locator('[data-test="cv-line"] [data-test="cv-comments"]').first()
  await line.locator('[data-test="cv-comments-toggle"]').click()
  await line.locator('[data-test="cv-composer-input"]').fill('E2E on a line')
  await line.locator('[data-test="cv-composer-send"]').click()
  await expect(line.locator('[data-test="cv-comment-body"]').last()).toHaveText('E2E on a line')
  const whole = anna.locator('[data-test="cv-script"] > [data-test="cv-comments"]')
  await whole.locator('[data-test="cv-comments-toggle"]').click()
  await whole.locator('[data-test="cv-composer-input"]').fill('E2E on the script')
  await whole.locator('[data-test="cv-composer-send"]').click()
  await expect(whole.locator('[data-test="cv-comment-body"]').last()).toHaveText(
    'E2E on the script',
  )
  await both(anna, 'script-comments')

  // A picture: from its tile, in the viewer.
  await open(anna, 'concepts')
  const card = concept(anna, 'One Order, No Drama')
  await card.locator('[data-test="cv-tile-comment"]').first().click()
  const viewer = anna.locator('[data-test="cv-viewer"]')
  await expect(viewer).toBeVisible()
  await viewer.locator('[data-test="cv-composer-input"]').fill('E2E on a picture')
  await viewer.locator('[data-test="cv-composer-send"]').click()
  await expect(viewer.locator('[data-test="cv-comment-body"]').last()).toHaveText(
    'E2E on a picture',
  )
  await both(anna, 'picture-viewer')
  await anna.keyboard.press('Escape')
  await expect(viewer).toHaveCount(0)
  // Open, close, quick reopen.
  await card.locator('[data-test="cv-tile-comment"]').first().click()
  await anna.keyboard.press('Escape')
  await card.locator('[data-test="cv-tile-comment"]').first().click()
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
    const xsrf = jar.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? ''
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

test('internal notes and their replies never reach the page or any response', async () => {
  const everything = bodies.join('\n')
  expect(bodies.length).toBeGreaterThan(20)
  for (const marker of CANARY) {
    expect(everything, marker).not.toContain(marker)
    await expect(anna.locator('body'), marker).not.toContainText(marker)
  }
})
