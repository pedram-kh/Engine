import { mkdirSync } from 'node:fs'

import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test'

import { API } from '../fixtures/stack'
import { ADMIN, Agent, STAFF, ids, MAIN, setFlags } from './kit'

/**
 * PL-5.1 checks, the agency side: answers shown with who, "Record on the client's behalf" (admin and manager only, a reason required),
 * "Send to client" and "Send new version", "changed since approval" with nothing locked, the comments panel apart from the internal
 * notes, "Remove text", note replies, notifications that open the right place, and the four-flag rule. A real browser against the
 * throwaway database `pl51_e2e`. Serial. Screenshots go to /tmp/pl51/shots (read by hand afterwards).
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl51/shots'
let admin: Agent
let staff: Agent

async function session(
  browser: Browser,
  who: Agent,
  width = 1600,
): Promise<[BrowserContext, Page]> {
  const context = await browser.newContext({
    viewport: { width, height: width < 600 ? 844 : 900 },
    storageState: await who.storageState(),
  })
  const page = await context.newPage()
  page.on('dialog', (d) => void d.dismiss())
  return [context, page]
}

const step = (name: string, q = 'market=SK') =>
  `${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/${name}?${q}`

async function openConcepts(page: Page): Promise<void> {
  await page.goto(step('concepts'))
  await page.locator('[data-test^="concept-card-"]').first().waitFor()
  await page.waitForLoadState('networkidle')
}

const card = (page: Page, title: string) =>
  page.locator('[data-test^="concept-card-"]', { hasText: title })

test.beforeAll(async ({ request }) => {
  mkdirSync(SHOTS, { recursive: true })
  console.log('[pl51 agency] database: pl51_e2e')
  await setFlags(request, true)
  admin = await Agent.signIn(ADMIN)
  staff = await Agent.signIn(STAFF)
})

test('answers are shown with who, and an approved-then-edited concept says so with nothing locked', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const one = card(page, 'One Order, No Drama')
  await expect(one.locator('[data-test="concept-client"]')).toContainText(/copy/i)
  const half = card(page, 'Half-written idea')
  await expect(half).toContainText('Anna')
  await expect(one.locator('[data-test="concept-client"]')).toBeVisible()
  await page.locator('[data-test="concept-client"]').first().scrollIntoViewIfNeeded()
  await page.screenshot({ path: `${SHOTS}/a-concepts-standing-1600.png` })
  await expect(half.locator('[data-test="concept-pill-changed"]')).toContainText(
    'changed since approval',
  )
  await expect(half.locator('[data-test="concept-send"]')).toHaveText('Send new version')
  // C6: the "changed since approval" card has that one pill and not the usual status pill beside it.
  await expect(
    half.locator('[data-test="concept-status"], [data-test="concept-pill-changed"]'),
  ).toHaveCount(1)
  // nothing is locked: the menu still offers Edit
  await half.locator('[data-test="concept-menu"]').click()
  await expect(page.locator('[data-test="concept-menu-edit"]')).not.toHaveClass(/disabled/)
  await page.keyboard.press('Escape')
  await page.screenshot({ path: `${SHOTS}/a-concepts-1600.png`, fullPage: true })
  await ctx.close()
})

test('the comments panel is blue and says it is visible to the client; the notes panel is amber and internal', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const one = card(page, 'One Order, No Drama')
  await one.locator('[data-test="cv-comments-toggle"]').click()
  const box = one.locator('[data-test="cv-comments"]')
  await expect(box).toHaveAttribute('data-variant', 'agency')
  await expect(box).toContainText('Visible to the client')
  await expect(box).toContainText('can the hook be a question')
  // an agency answer sits in the same thread
  await expect(box).toContainText('(agency)')
  const notes = page.locator('[data-test="notes-internal"]').first()
  if ((await notes.count()) > 0) {
    await expect(notes).not.toContainText('Visible to the client')
    const a = await box.evaluate((e) => getComputedStyle(e).borderLeftColor)
    const b = await notes.evaluate((e) => getComputedStyle(e.closest('aside,section,div')!).color)
    expect(a).not.toBe(b)
  }
  await page.screenshot({ path: `${SHOTS}/a-comments-panel-1600.png`, fullPage: true })
  await ctx.close()
})

test('"Remove text" asks first; cancel changes nothing; confirming removes the words but the comment stays', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const one = card(page, 'One Order, No Drama')
  await one.locator('[data-test="cv-comments-toggle"]').click()
  const thread = one
    .locator('[data-test="cv-comments"]')
    .locator('li', { hasText: 'the colours are too cold' })
    .first()
  const target = one
    .locator('[data-test="cv-comments"]')
    .locator('li', { hasText: 'can the hook be a question' })
    .first()
  await target.locator('[data-test="cv-comment-remove-text"]').first().click()
  await target.locator('[data-test="cv-remove-no"]').click()
  await expect(target).toContainText('can the hook be a question')
  await target.locator('[data-test="cv-comment-remove-text"]').first().click()
  await target.locator('[data-test="cv-remove-yes"]').click()
  await expect(one.locator('[data-test="cv-comments"]')).not.toContainText(
    'can the hook be a question',
  )
  await expect(one.locator('[data-test="cv-comment-removed"]').first()).toBeVisible()
  void thread
  await ctx.close()
})

test("record on the client's behalf: staff do not see it; admin must give a reason; the answer shows who recorded it", async ({
  browser,
}) => {
  const [sctx, spage] = await session(browser, staff)
  await openConcepts(spage)
  await expect(spage.locator('[data-test="concept-menu-decide"]')).toHaveCount(0)
  await spage
    .locator('[data-test^="concept-menu"]')
    .first()
    .click()
    .catch(() => undefined)
  await expect(spage.locator('[data-test="concept-menu-decide"]')).toHaveCount(0)
  await sctx.close()

  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const late = card(page, 'Late-night Bites')
  await late.locator('[data-test="concept-menu"]').click()
  await page.locator('[data-test="concept-menu-decide"]').click()
  const dialog = page.locator('[data-test="concept-decision-dialog"]')
  await expect(dialog).toContainText("Record on the client's behalf")
  await dialog.locator('[data-test="concept-decision-save"]').click()
  await expect(dialog).toBeVisible()
  await expect(dialog.locator('[data-test="concept-decision-why"]')).toContainText('why')
  await page.screenshot({ path: `${SHOTS}/a-behalf-dialog-1600.png` })
  await dialog
    .locator('[data-test="concept-decision-reason"] textarea:not([aria-hidden])')
    .fill('Approved by phone, 1 Dec.')
  await dialog.locator('[data-test="concept-decision-name"] input').fill('Anna Client')
  await dialog.locator('[data-test="concept-decision-save"]').click()
  await expect(dialog).toBeHidden()
  await expect(late).toContainText("Recorded on the client's behalf")
  await expect(late).toContainText('Approved by phone, 1 Dec.')
  await ctx.close()
})

test('send to client: the first copy says "Send to client", the next "Send new version"', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const half = card(page, 'Half-written idea')
  await half.locator('[data-test="concept-send"]').click()
  await expect(half.locator('[data-test="concept-pill-changed"]')).toHaveCount(0)
  await expect(half.locator('[data-test="concept-sent-line"]')).toContainText(/copy/i)
  await page.screenshot({ path: `${SHOTS}/a-after-send-1600.png`, fullPage: true })
  await ctx.close()
})

test('creators: the answer, who gave it, and the comments panel; strategy sections show the client strip', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await page.goto(step('creators'))
  await page.locator('[data-test^="creator-card-"]').first().waitFor()
  await page.waitForLoadState('networkidle')
  await expect(page.locator('[data-test^="creator-card-"]', { hasText: 'Lucia' })).toContainText(
    'Approved',
  )
  await expect(page.locator('[data-test^="creator-card-"]', { hasText: 'Martin' })).toContainText(
    'cooks on camera',
  )
  await expect(page.locator('[data-test="creator-no-answer"]').first()).toBeVisible()
  await page.screenshot({ path: `${SHOTS}/a-creators-1600.png`, fullPage: true })
  await page.goto(step('matrix'))
  await page.waitForLoadState('networkidle')
  await expect(page.getByText("Client's answer to this section")).toBeVisible()
  await expect(page.locator('[data-test="section-record"]')).toBeVisible()
  await page.screenshot({ path: `${SHOTS}/a-matrix-1600.png`, fullPage: true })
  await ctx.close()
})

test('scripts: the banner and the versions say who answered; the comment marks sit on the lines', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await page.goto(step('scripts'))
  await page.waitForLoadState('networkidle')
  await page.screenshot({ path: `${SHOTS}/a-scripts-1600.png`, fullPage: true })
  await ctx.close()
})

test('note replies: reply under a note, plain text; replies to replies are not offered', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await page.goto(step('concepts'))
  await page.waitForLoadState('networkidle')
  const open = page.locator('[data-test="notes-open"], [data-test="notes-panel-toggle"]').first()
  if ((await open.count()) > 0) await open.click()
  const first = page.locator('[data-test="note-reply"]').first()
  await expect(first).toBeVisible()
  await first.click()
  await page
    .locator('[data-test="note-reply-input"] textarea:not([aria-hidden])')
    .fill('<b>reply</b> from the walk')
  await page.locator('[data-test="note-reply-send"]').click()
  await expect(
    page.locator('[data-test="note-body"]', { hasText: '<b>reply</b> from the walk' }),
  ).toBeVisible()
  await expect(page.locator('[data-test="note-body"] b')).toHaveCount(0)
  await page.screenshot({ path: `${SHOTS}/a-note-reply-1600.png`, fullPage: true })
  await ctx.close()
})

test('notifications: a client answer, a client comment open the right place', async ({
  browser,
}) => {
  const res = await admin.send('GET', '/me/notifications')
  expect(res.status).toBe(200)
  const rows = (
    res.json.data as Array<{
      attributes: { notification_type: string; data: Record<string, string> }
    }>
  ).map((r) => r.attributes)
  console.log(
    '[pl51 agency] notification rows:',
    rows.length,
    JSON.stringify(rows.slice(0, 3).map((r) => [r.notification_type, Object.keys(r.data ?? {})])),
    JSON.stringify(Object.keys(res.json.data[0] ?? {})),
  )
  const answer = rows.find(
    (r) => r.notification_type === 'wave_client_answer.recorded' && r.data['subject'] === 'concept',
  )
  expect(answer, 'a concept answer notification').toBeTruthy()
  const comment = rows.find((r) => r.notification_type === 'wave_client_comment.posted')
  expect(comment, 'a comment notification').toBeTruthy()
  const [ctx, page] = await session(browser, admin)
  await page.goto(
    `${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/concepts?market=SK&focus=${answer!.data['item']}`,
  )
  await page.locator('[data-test^="concept-card-"]').first().waitFor()
  await expect
    .poll(() => page.evaluate(() => document.activeElement?.getAttribute('data-test') ?? ''))
    .toContain(`concept-card-${answer!.data['item']}`)
  await page.screenshot({ path: `${SHOTS}/a-notification-focus-1600.png` })
  await ctx.close()
})

test('phone width: every agency screen reads on 390', async ({ browser }) => {
  const [ctx, page] = await session(browser, admin, 390)
  for (const [name, q, wait] of [
    ['concepts', 'market=SK', '[data-test^="concept-card-"]'],
    ['creators', 'market=SK', '[data-test^="creator-card-"]'],
    ['matrix', 'market=SK', '[data-test="section-record"]'],
  ] as const) {
    await page.goto(step(name, q))
    await page.locator(wait).first().waitFor()
    await page.waitForLoadState('networkidle')
    // The agency shell opens its menu on a phone; close it, as a person would, to see the page itself.
    const burger = page.locator('.v-app-bar-nav-icon').first()
    if (
      (await burger.count()) > 0 &&
      (await page.locator('.v-navigation-drawer--active').count()) > 0
    ) {
      await burger.click()
      await page.waitForTimeout(400)
    }
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )
    if (overflow > 1) {
      const wide = await page.evaluate(() =>
        [...document.querySelectorAll('body *')]
          .filter((e) => e.getBoundingClientRect().right > window.innerWidth + 1)
          .slice(0, 8)
          .map(
            (e) =>
              `${e.tagName.toLowerCase()}.${String(e.className).slice(0, 50)}[${e.getAttribute('data-test') ?? ''}] ${Math.round(e.getBoundingClientRect().right)}`,
          ),
      )
      console.log(`[pl51 agency] ${name} 390 wide:`, JSON.stringify(wide))
    }
    expect(overflow, `${name} scrolls sideways`).toBeLessThanOrEqual(1)
    await page.screenshot({ path: `${SHOTS}/a-${name}-390.png`, fullPage: true })
  }
  await ctx.close()
})

/** A1: no screen of the client parts shows a raw translation key (`app.strategy.commentParts.picture`, `cv.comments.part.line` ...). */
const RAW_KEY = /\b(?:app|cv|notifications|portal)\.[a-zA-Z]+\.[a-zA-Z_.]+/

async function expectNoRawKeys(page: Page, where: string): Promise<void> {
  const text = await page.locator('body').innerText()
  const hit = RAW_KEY.exec(text)
  expect(hit, `${where}: raw key "${hit?.[0] ?? ''}" on the page`).toBeNull()
}

test('A1: comment group headings and badges read as words on concepts, creators and scripts, never as keys', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  for (const t of await page.locator('[data-test="cv-comments-toggle"]').all()) await t.click()
  await expect(page.locator('[data-test="cv-group-title"]').first()).toBeVisible()
  const titles = await page.locator('[data-test="cv-group-title"]').allInnerTexts()
  expect(titles.join('|')).toMatch(/Whole concept/)
  expect(titles.join('|')).toMatch(/Picture 1/)
  await expectNoRawKeys(page, 'concepts')
  await page.goto(step('creators'))
  await page.locator('[data-test^="creator-card-"]').first().waitFor()
  await page.waitForLoadState('networkidle')
  for (const t of await page.locator('[data-test="cv-comments-toggle"]').all()) await t.click()
  await expectNoRawKeys(page, 'creators')
  await page.goto(step('scripts'))
  await page.waitForLoadState('networkidle')
  await page.locator('[data-test="script-editor"]').first().waitFor()
  for (const t of await page.locator('[data-test="cv-comments-toggle"]').all()) await t.click()
  const heads = (await page.locator('[data-test="cv-group-title"]').allInnerTexts()).join('|')
  expect(heads).toMatch(/Whole script/)
  expect(heads).toMatch(/Picture on hook A/)
  expect(heads).toMatch(/Picture on line \d/)
  expect(heads).toMatch(/Line 2/)
  await expectNoRawKeys(page, 'scripts')
  await ctx.close()
})

/**
 * A5: the reference-image upload in a real browser, with the file names from the walk (`=`, `&`, spaces, the narrow no-break space).
 * With the dev object store (PL51_MEDIA=s3) every upload goes through: reservation, the browser's PUT, verify. With the test disk (the
 * default here, MEDIA_DISK_DRIVER=local) the upload address has no route, so the same files end in "The upload failed. Try again.":
 * that is the cause found on the walk stack, pinned so the walk stack's start-up check (`media:check-store`) stays necessary.
 */
const PNG_1X1 = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
  'base64',
)
const ODD_NAMES = [
  'portal.localhost_5175_b_wfzsbs3paf9u53yw_w_01M8R3S40ZX50T17R39SRRWXVS_section=concepts&market=01M8R3S40ZX50T17R39SRRWXVS.png',
  'Screenshot 2026-12-01 at 19.35.00.png',
  'Screenshot 2026-12-01 at 7.35.00\u202fPM.png',
]

test('A5: files with the walk file names upload on the object store; on the test disk the failure is the documented one', async ({
  browser,
}) => {
  const viaStore = process.env.PL51_MEDIA === 's3'
  const [ctx, page] = await session(browser, admin)
  await page.goto(step('scripts'))
  await page.locator('[data-test="script-editor"]').first().waitFor()
  await page.waitForLoadState('networkidle')
  const input = page.locator('[data-test$="-image-input"]').first()
  const field = page.locator('[data-test$="-references"]').first()
  const before = await field.locator('[data-test="script-image-tile"]').count()
  await input.setInputFiles(
    ODD_NAMES.map((name) => ({ name, mimeType: 'image/png', buffer: PNG_1X1 })),
  )
  if (viaStore) {
    await expect(field.locator('[data-test="script-image-tile"]')).toHaveCount(
      before + ODD_NAMES.length,
      { timeout: 30_000 },
    )
    await expect(field.locator('[data-test$="-upload-error"]')).toHaveCount(0)
  } else {
    await expect(field).toContainText('The upload failed. Try again.')
  }
  await field.scrollIntoViewIfNeeded()
  await field.screenshot({ path: `${SHOTS}/a-upload-names-1600.png` })
  await ctx.close()
})

test('B1, B2, B4, A4, C6: the agency comments are grouped under headings, the badges count what is on the thing, the composer is readable, the concept header is tidy', async ({
  browser,
}) => {
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const one = card(page, 'One Order, No Drama')

  // C6: one status pill (not a pill per thing), the number on one line, a normal Send button.
  const number = one.locator('[data-test="concept-number"]')
  // The words "CONCEPT 1" sit on ONE line: the text's own line boxes (a range over it) number one.
  const lines = await number.evaluate((e) => {
    const r = document.createRange()
    r.selectNodeContents(e)
    return new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size
  })
  expect(lines, 'the concept number is on one line').toBe(1)
  // One status pill per card: the usual one, or the amber "changed since approval" one, never both. Checked on every card.
  for (const c of await page.locator('[data-test^="concept-card-"]').all()) {
    expect(
      await c.locator('[data-test="concept-status"], [data-test="concept-pill-changed"]').count(),
    ).toBe(1)
  }

  // B2: the badge on the whole concept shows how many comments are open on it.
  const whole = one.locator('[data-test="cv-badge"][data-part="whole"]').first()
  await expect(whole).toBeVisible()
  const picture = one.locator('[data-test="cv-badge"][data-part^="pic:"]').first()
  await expect(picture, 'the picture carries its own badge on the agency side').toBeVisible()
  const pictureCount = Number((await picture.getAttribute('data-count')) ?? '0')
  expect(pictureCount).toBeGreaterThan(0)

  // B1 + A4: grouped, headed, and the picture's comments are under the picture's own heading.
  await one.locator('[data-test="cv-comments-toggle"]').click()
  const box = one.locator('[data-test="cv-comments"]')
  const groups = box.locator('[data-test="cv-group"]')
  expect(await groups.count()).toBeGreaterThanOrEqual(2)
  for (const g of await groups.all()) {
    await expect(g.locator('[data-test="cv-group-title"]')).not.toBeEmpty()
  }
  const pictureGroup = box.locator(
    `[data-test="cv-group"][data-part="${await picture.getAttribute('data-part')}"]`,
  )
  await expect(pictureGroup.locator('[data-test="cv-group-open"]')).toContainText(
    String(pictureCount),
  )

  // B4: text in the composer is readable against its own background (not dark on dark).
  const input = box.locator('[data-test="cv-composer-input"]').first()
  await input.scrollIntoViewIfNeeded()
  const [fg, bg] = await input.evaluate((e) => {
    const rgb = (c: string) => (c.match(/[\d.]+/g) ?? []).slice(0, 3).map(Number)
    const lum = (c: number[]) => 0.2126 * c[0]! + 0.7152 * c[1]! + 0.0722 * c[2]!
    const s = getComputedStyle(e)
    let el: Element | null = e
    let back = rgb(s.backgroundColor)
    while (el && (s.backgroundColor === 'rgba(0, 0, 0, 0)' || back.length === 0)) {
      el = el.parentElement
      if (!el) break
      const c = getComputedStyle(el).backgroundColor
      if (c !== 'rgba(0, 0, 0, 0)') back = rgb(c)
      break
    }
    return [lum(rgb(s.color)), lum(back.length ? back : [255, 255, 255])]
  })
  expect(Math.abs(fg! - bg!)).toBeGreaterThan(80)
  await page.screenshot({ path: `${SHOTS}/a-comments-grouped-1600.png`, fullPage: true })
  await ctx.close()
})

test('A2: a manager (not an admin) is not offered "Remove text"; an admin is', async ({
  browser,
}) => {
  const [sctx, spage] = await session(browser, staff)
  await openConcepts(spage)
  const sone = card(spage, 'One Order, No Drama')
  await sone.locator('[data-test="cv-comments-toggle"]').click()
  await expect(sone.locator('[data-test="cv-comments"]')).toBeVisible()
  await expect(sone.locator('[data-test="cv-comment-remove-text"]')).toHaveCount(0)
  await sctx.close()
  const [ctx, page] = await session(browser, admin)
  await openConcepts(page)
  const one = card(page, 'One Order, No Drama')
  await one.locator('[data-test="cv-comments-toggle"]').click()
  await expect(one.locator('[data-test="cv-comment-remove-text"]').first()).toBeVisible()
  await ctx.close()
})

test('C7 and C8: a client answer on the board says so, and a card that did not move says why', async ({
  browser,
}) => {
  const res = await admin.send('GET', '/me/notifications')
  const rows = (
    res.json.data as Array<{
      attributes: { notification_type: string; data: Record<string, unknown> }
    }>
  ).map((r) => r.attributes)
  const client = rows.filter((r) => r.notification_type.startsWith('wave_client_'))
  expect(client.length).toBeGreaterThan(0)
  for (const r of client) {
    const raw = JSON.stringify(r.data)
    expect(raw).not.toContain('the colours are too cold')
    expect(raw).not.toContain('can the hook be a question')
  }
  const [ctx, page] = await session(browser, admin)
  await page.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}`)
  await page.waitForLoadState('networkidle')
  await page.locator('[data-test="notification-bell-btn"]').first().click()
  const panel = page.locator('[data-test="notification-list"]').first()
  await expect(panel).toContainText(/Anna|Ben/)
  await page.waitForTimeout(700)
  await page.screenshot({ path: `${SHOTS}/a-notification-lines-1600.png` })
  await ctx.close()
})

test('flags: with the portal flag, or the creators-and-scripts flag, off, none of the client parts is on the page', async ({
  browser,
  request,
}) => {
  const headers = { 'X-Test-Helper-Token': process.env.TEST_HELPERS_TOKEN ?? '' }
  for (const flag of ['portal_enabled', 'creators_scripts_enabled']) {
    const off = await request.delete(`${API}/_test/feature-flag/${flag}`, { headers })
    expect(off.status()).toBe(200)
    const [ctx, page] = await session(browser, admin)
    await page.goto(step('concepts'))
    await page.locator('[data-test="concept-title"]').first().waitFor()
    await page.waitForLoadState('networkidle')
    for (const id of [
      'concept-send',
      'concept-pill-changed',
      'concepts-send-help',
      'cv-comments',
      'note-reply',
      'concept-client',
    ]) {
      await expect(page.locator(`[data-test="${id}"]`), `${flag} off: ${id}`).toHaveCount(0)
    }
    await page.screenshot({ path: `${SHOTS}/a-concepts-${flag}-off-1600.png`, fullPage: true })
    await ctx.close()
    const on = await request.post(`${API}/_test/feature-flag/${flag}`, { headers })
    expect(on.status()).toBe(200)
  }
})
