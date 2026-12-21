import { mkdirSync } from 'node:fs'

import {
  expect,
  test,
  type Browser,
  type BrowserContext,
  type Locator,
  type Page,
} from '@playwright/test'

import { signInThroughPage } from '../fixtures/stack'
import { portalKey } from '../pl51/kit'
import {
  ADMIN,
  Agent,
  FLAGS5,
  MAIN,
  STAFF,
  allFlags,
  creatorEmail,
  ids,
  setFlag,
  strategyBase,
  tinker,
} from './kit'

/**
 * PL-6.3 checks. A real browser against the throwaway database `pl63_e2e` (Pl63WalkSeeder, all flags on there) and a REAL object store
 * (MinIO): upload, an interrupted upload that resumes, replace, submit, the refusals, the agency review, re-film, re-upload, approve all,
 * the board mark, who may and may not look, a normal campaign unchanged, the flag matrix, no raw key. Serial (one seeded world).
 * Screenshots go to /tmp/pl63/shots. No signed link is ever written to a log, a name or an assertion message.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl63/shots'
const MEDIA = new URL('../../../api/database/seeders/walk-media/', import.meta.url).pathname
const CLIP_A = `${MEDIA}pl63-clip-a.mp4`
const CLIP_C = `${MEDIA}pl63-clip-c.mov`
const BIG = '/tmp/pl63/big.mp4'
const TEXT = '/tmp/pl63/not-a-video.txt'

const agents: Record<string, Agent> = {}
async function as(email: string): Promise<Agent> {
  agents[email] ??= await Agent.signIn(email)
  return agents[email]
}
const creator = (first: string) => as(creatorEmail(first))

async function ctxFor(
  browser: Browser,
  who: Agent,
  width: number,
): Promise<[BrowserContext, Page]> {
  const context = await browser.newContext({
    viewport: { width, height: width < 600 ? 844 : 900 },
    storageState: await who.storageState(),
  })
  const page = await context.newPage()
  page.on('dialog', (d) => void d.dismiss())
  return [context, page]
}

async function noRawKeys(page: Page): Promise<void> {
  const text = await page.locator('body').innerText()
  expect(
    text.match(/\b(?:app|creator|strategy|footage|availability)\.[a-zA-Z]+\.[A-Za-z.]+/g) ?? [],
  ).toEqual([])
}

async function snap(page: Page, file: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.waitForTimeout(600)
  await noRawKeys(page)
  await page.screenshot({ path: `${SHOTS}/${file}` })
}

async function assignmentOf(who: Agent): Promise<string> {
  const r = await who.send('GET', '/creators/me/assignments')
  expect(r.status).toBe(200)
  const row = (
    r.json.data as Array<{ id: string; attributes: { campaign?: { name?: string } } }>
  ).find((a) => a.attributes.campaign?.name === 'Bolt Scripts Campaign')
  if (row === undefined) throw new Error('no assignment for the wave campaign')
  return row.id
}

interface FootageFileRow {
  id: string
  state: string
  clip: { id: string; name: string } | null
}
/** One BLOCK (A1): a hook, line or B-roll shot, with its video file and, on a hook or line, its voice file (each null until it has a row). */
interface FootageSlot {
  id: string
  video: FootageFileRow | null
  voice: FootageFileRow | null
}
const vstate = (s: FootageSlot): string => s.video?.state ?? 'empty'
const footage = (who: Agent, assignment: string) =>
  who.send('GET', `/creators/me/assignments/${assignment}/footage`)
const slotsOf = async (who: Agent, a: string): Promise<FootageSlot[]> =>
  (await footage(who, a)).json.data.slots

const briefUrl = (a: string) => `${MAIN}/creator/assignments/${a}/brief`
const card = (page: Page, id: string): Locator => page.getByTestId(`footage-slot-${id}`)

async function choose(page: Page, id: string, file: string): Promise<void> {
  const [chooser] = await Promise.all([
    page.waitForEvent('filechooser'),
    card(page, id).getByTestId('footage-lane-choose-video').click(),
  ])
  await chooser.setFiles(file)
}
const stateOf = (page: Page, id: string) => card(page, id).getByTestId('footage-lane-state-video')

/** The agency slot (wave creator row) of a creator, by first name. */
async function agencySlot(first: string): Promise<string> {
  const admin = await as(ADMIN)
  const r = await admin.send('GET', `${strategyBase(I)}/creators`)
  expect(r.status).toBe(200)
  for (const m of r.json.data.markets)
    for (const s of m.slots)
      if (s.creator !== null && String(s.creator.display_name).startsWith(first))
        return s.id as string
  throw new Error(`no slot for ${first}`)
}

/** The clip ids (in slot order) the agency sees for a creator's slot row. */
async function agencySlotsOf(slot: string): Promise<string[]> {
  const admin = await as(ADMIN)
  const r = await admin.send('GET', `${strategyBase(I)}/creators/${slot}/footage`)
  expect(r.status).toBe(200)
  return (r.json.data.slots as Array<{ id: string }>).map((x) => x.id)
}

let oskar: Agent
let oskarAssignment: string

test.beforeAll(async ({ request }) => {
  console.log('[pl63 e2e] database: pl63_e2e')
  await allFlags(request, true)
  oskar = await creator('Oskar')
  oskarAssignment = await assignmentOf(oskar)
})

test('upload: a small MP4 goes to the store and the slot says Uploaded; a file that is not a video is refused with its reason', async ({
  browser,
}) => {
  const slots = await slotsOf(oskar, oskarAssignment)
  expect(slots.every((s) => vstate(s) === 'empty')).toBe(true)
  const [ctx, page] = await ctxFor(browser, oskar, 1600)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  // A2: Oskar has not read his brief. "I have read it" sits above the script groups; every slot is closed; the server refuses a start.
  const ack = page.getByTestId('creator-brief-acknowledge')
  await expect(ack).toBeVisible()
  await expect(page.getByTestId('creator-footage-closed')).toBeVisible()
  expect(await page.getByTestId('footage-lane-choose-video').count()).toBe(0)
  expect(await page.getByTestId('footage-lane-record-video').count()).toBe(0)
  const above = await ack.evaluate(
    (el) =>
      !!(
        el.compareDocumentPosition(document.querySelector('[data-test="brief-script-toggle-1"]')!) &
        Node.DOCUMENT_POSITION_FOLLOWING
      ),
  )
  expect(above).toBe(true)
  const refused = await oskar.send(
    'POST',
    `/creators/me/assignments/${oskarAssignment}/footage/slots/${slots[0]!.id}/uploads`,
    { size: 5000, filename: 'a.mp4', mime: 'video/mp4' },
  )
  expect(refused.status).toBe(409)
  expect(JSON.stringify(refused.json)).toContain('footage.not_acknowledged')
  await snap(page, 'a2-closed-1600.png')
  await ack.click()
  await expect(page.getByTestId('creator-brief-acknowledged')).toBeVisible()
  await expect(page.getByTestId('footage-lane-choose-video').first()).toBeVisible()
  await expect(page.getByTestId('creator-footage-keep-open')).toHaveText(
    /Keep this page open while uploading/,
  )
  await snap(page, 'upload-empty-1600.png')
  await choose(page, slots[0]!.id, CLIP_A)
  await expect(stateOf(page, slots[0]!.id)).toHaveText(/uploaded/i, { timeout: 60_000 })
  await snap(page, 'upload-uploaded-1600.png')
  await choose(page, slots[1]!.id, TEXT)
  await expect(card(page, slots[1]!.id)).toContainText(/video/i)
  await expect(stateOf(page, slots[1]!.id)).not.toHaveText(/failed/i)
  await snap(page, 'upload-refused-1600.png')
  expect(vstate((await slotsOf(oskar, oskarAssignment))[1]!)).toBe('empty')
  await ctx.close()
})

test('an interrupted upload resumes: cut after the first part, page reloaded, same file picked, only the missing parts go', async ({
  browser,
}) => {
  const slots = await slotsOf(oskar, oskarAssignment)
  const target = slots[1]!.id
  const [ctx, page] = await ctxFor(browser, oskar, 1600)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  const sent: number[] = []
  let cut = true
  await page.route(/partNumber=\d+/, async (route) => {
    const req = route.request()
    if (req.method() !== 'PUT') return route.continue()
    const n = Number(new URL(req.url()).searchParams.get('partNumber'))
    sent.push(n)
    if (cut && n > 1) return route.abort('connectionreset')
    return route.continue()
  })
  await choose(page, target, BIG)
  await expect(stateOf(page, target)).toHaveText(/failed|not finished|interrupted/i, {
    timeout: 90_000,
  })
  await snap(page, 'resume-failed-1600.png')
  expect(Math.max(...sent)).toBeGreaterThan(1)
  // a closed and reopened page: the open upload is offered again
  cut = false
  sent.length = 0
  await page.reload()
  await page.getByTestId('creator-footage').waitFor()
  await expect(card(page, target).getByTestId('footage-lane-resume-video')).toBeVisible()
  await snap(page, 'resume-offered-1600.png')
  await choose(page, target, BIG)
  await expect(stateOf(page, target)).toHaveText(/uploaded/i, { timeout: 120_000 })
  expect(sent).not.toContain(1) // part 1 had arrived: it is not sent again
  expect(sent.length).toBeGreaterThan(0)
  await ctx.close()
})

test('replace: a new file in a filled slot takes its place', async ({ browser }) => {
  const slots = await slotsOf(oskar, oskarAssignment)
  const target = slots[0]!.id
  const before = slots[0]!.video?.clip?.id
  const [ctx, page] = await ctxFor(browser, oskar, 1600)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  await choose(page, target, CLIP_C)
  await expect(card(page, target)).toContainText('pl63-clip-c.mov', { timeout: 60_000 })
  const after = (await slotsOf(oskar, oskarAssignment))[0]!
  expect(after.video?.clip?.id).not.toBe(before)
  expect(vstate(after)).toBe('uploaded')
  await ctx.close()
})

test('submit: with the last slot filled she submits; the page locks (390 wide)', async ({
  browser,
}) => {
  const slots = await slotsOf(oskar, oskarAssignment)
  const [ctx, page] = await ctxFor(browser, oskar, 390)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  await choose(page, slots[2]!.id, CLIP_A)
  await expect(stateOf(page, slots[2]!.id)).toHaveText(/uploaded/i, { timeout: 60_000 })
  await page.getByTestId('creator-footage-submit').click()
  // Staging walk C7: it asks first, then says so on a screen of its own.
  await page.getByTestId('creator-footage-confirm-submit').click()
  await page.getByTestId('creator-footage-done-close').click({ timeout: 20_000 })
  await expect(page.getByTestId('creator-footage-submitted')).toBeVisible({ timeout: 20_000 })
  await snap(page, 'submitted-390.png')
  expect((await footage(oskar, oskarAssignment)).json.data.state).toBe('submitted')
  await ctx.close()
})

test('review: the agency approves one clip and asks for one again with a note; the creator sees the note and re-films; approve all', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const slot = await agencySlot('Oskar')
  const mine = await slotsOf(oskar, oskarAssignment)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=SK`)
  await page.locator(`[data-test="creator-footage-review-${slot}"]`).waitFor({ timeout: 30_000 })
  await page.locator(`[data-test="creator-footage-review-${slot}"]`).click()
  await page.locator('[data-test="footage-review-dialog"]').waitFor()
  await snap(page, 'review-dialog-1600.png')
  await page.locator(`[data-test="footage-approve-${mine[0]!.id}"]`).click()
  await expect(page.locator(`[data-test="footage-slot-state-${mine[0]!.id}"]`)).toContainText(
    /approved/i,
  )
  await page.locator(`[data-test="footage-refilm-${mine[1]!.id}"]`).click()
  await page
    .locator('[data-test="footage-refilm-note"] textarea:not([readonly])')
    .fill('Please film this one again, brighter light.')
  await page.locator('[data-test="footage-refilm-send"]').click()
  await expect(page.locator(`[data-test="footage-slot-state-${mine[1]!.id}"]`)).toContainText(
    /re-film/i,
  )
  await ctx.close()

  expect(vstate((await slotsOf(oskar, oskarAssignment))[1]!)).toBe('refilm_asked')
  const [cctx, cpage] = await ctxFor(browser, oskar, 1600)
  await cpage.goto(briefUrl(oskarAssignment))
  await cpage.getByTestId('creator-footage').waitFor()
  await expect(
    card(cpage, mine[1]!.id).getByTestId('footage-lane-refilm-note-video'),
  ).toContainText('brighter light')
  await choose(cpage, mine[1]!.id, CLIP_C) // re-upload
  await expect(stateOf(cpage, mine[1]!.id)).toHaveText(/uploaded/i, { timeout: 60_000 })
  await cpage.getByTestId('creator-footage-submit').click()
  // Staging walk C7: it asks first, then says so on a screen of its own.
  await cpage.getByTestId('creator-footage-confirm-submit').click()
  await cpage.getByTestId('creator-footage-done-close').click({ timeout: 20_000 })
  await expect(cpage.getByTestId('creator-footage-submitted')).toBeVisible({ timeout: 20_000 })
  await cctx.close()

  // approve all that is left: the overall state becomes approved
  for (const s of await slotsOf(oskar, oskarAssignment)) {
    if (vstate(s) === 'uploaded') {
      const r = await admin.send(
        'POST',
        `${strategyBase(I)}/creators/${slot}/footage/clips/${s.video!.clip!.id}/approve`,
      )
      expect(r.status).toBe(200)
    }
  }
  expect((await footage(oskar, oskarAssignment)).json.data.state).toBe('approved')
})

test('the board shows the footage mark on the card (approved, submitted, re-film asked)', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
  await page.locator('[data-test^="board-card-"]').first().waitFor({ timeout: 30_000 })
  const cardOf = (who: string) =>
    page
      .locator(
        '[data-test^="board-card-"]:not([data-test^="board-card-footage"]):not([data-test^="board-card-drawer"])',
        { hasText: who },
      )
      .first()
  await expect(cardOf('Oskar')).toContainText(/footage approved/i)
  await expect(cardOf('Hana')).toContainText(/footage approved/i)
  await expect(cardOf('Filip')).toContainText(/submitted/i)
  await expect(cardOf('Zuzana')).toContainText(/re-film asked/i)
  await snap(page, 'board-1600.png')
  await ctx.close()
})

// ── Walk fixes (A1 to A9) ───────────────────────────────────────────────────────────────────────────────────────────────────────

async function openCard(page: Page, who: string): Promise<void> {
  const target = page
    .locator(
      '[data-test^="board-card-"]:not([data-test^="board-card-footage"]):not([data-test^="board-card-drawer"]):not([data-test^="board-card-name"]):not([data-test^="board-card-status"]):not([data-test^="board-card-avatar"]):not([data-test^="board-card-fee"]):not([data-test^="board-card-in-wave"]):not([data-test^="board-card-due"])',
      { hasText: who },
    )
    .first()
  await target.click()
  await page.locator('[data-test="board-card-drawer"]').waitFor({ timeout: 30_000 })
}

test('A1 + A4: two scripts are two collapsible groups (the first open), each slot inside its own card, progress and Submit at the bottom; Submit with B-roll empty warns', async ({
  browser,
}) => {
  const nora = await creator('Nora')
  const a = await assignmentOf(nora)
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, nora, width)
    await page.goto(briefUrl(a))
    await page.getByTestId('creator-footage').waitFor()
    const t1 = page.locator('[data-test="brief-script-toggle-1"]')
    const t2 = page.locator('[data-test="brief-script-toggle-2"]')
    await expect(t1).toHaveAttribute('aria-expanded', 'true')
    await expect(t2).toHaveAttribute('aria-expanded', 'false')
    await expect(page.locator('[data-test="brief-script-summary-1"]')).toContainText('3 hooks')
    await expect(page.locator('[data-test="brief-script-summary-2"]')).toContainText(
      '3 hooks, 2 script lines, 2 B-roll shots',
    )
    await expect(page.locator('[data-test="brief-script-summary-2"]')).toContainText(
      /\d+ of 7 uploaded/,
    )
    await snap(page, `a1-nora-${width}-closed.png`)
    // keyboard: Enter and Space on the focused header button
    await t2.focus()
    await page.keyboard.press('Enter')
    await expect(t2).toHaveAttribute('aria-expanded', 'true')
    await page.keyboard.press('Space')
    await expect(t2).toHaveAttribute('aria-expanded', 'false')
    await page.keyboard.press('Enter')
    await expect(t2).toHaveAttribute('aria-expanded', 'true')
    // every slot sits inside the card of its own hook, line or B-roll shot; no second list repeats the texts
    expect(await page.locator('[data-test^="brief-hook-"] .cfs').count()).toBe(6)
    expect(await page.locator('[data-test^="brief-line-"] > .cbs__slot .cfs').count()).toBe(2)
    expect(await page.locator('[data-test^="brief-broll-"] .cfs').count()).toBe(2)
    expect(await page.getByTestId('footage-slot-script').count()).toBe(0)
    await t1.click()
    await expect(t1).toHaveAttribute('aria-expanded', 'false')
    await snap(page, `a1-nora-${width}-two-open.png`)
    // overall progress, the keep-open line and Submit come after the last group
    const after = await page.evaluate(() => {
      const last = document.querySelector('[data-test="brief-script-body-2"]')!
      return [
        'creator-footage-overall',
        'creator-footage-keep-open',
        'creator-footage-submit',
      ].every(
        (id) =>
          !!(
            last.compareDocumentPosition(document.querySelector(`[data-testid="${id}"]`)!) &
            Node.DOCUMENT_POSITION_FOLLOWING
          ),
      )
    })
    expect(after).toBe(true)
    await expect(page.getByTestId('creator-footage-keep-open')).toHaveText(
      /Keep this page open while uploading/,
    )
    // Submit with B-roll empty: the warning (nothing is sent)
    await page.getByTestId('creator-footage-submit').scrollIntoViewIfNeeded()
    await page.getByTestId('creator-footage-submit').click()
    await expect(page.getByTestId('creator-footage-broll-warning')).toBeVisible()
    await snap(page, `a1-nora-${width}-broll-warning.png`)
    await page.getByTestId('creator-footage-confirm-back').click()
    await ctx.close()
  }
  expect((await footage(nora, a)).json.data.state).toBe('in_progress')
})

test('A3: "What I actually said" shows Saving and Saved, survives a reload, and is saved when the page is left at once', async ({
  browser,
}) => {
  const nora = await creator('Nora')
  const a = await assignmentOf(nora)
  const slots = await slotsOf(nora, a)
  const [ctx, page] = await ctxFor(browser, nora, 1600)
  await page.goto(briefUrl(a))
  await page.getByTestId('creator-footage').waitFor()
  const box = (id: string) => card(page, id).locator('textarea:not([readonly])')
  const status = (id: string) => card(page, id).getByTestId('footage-slot-said-status')
  // "Add a note" (it was "I said it differently"): the box is opened by its link while it is empty
  const open = async (id: string): Promise<void> => {
    const link = card(page, id).getByTestId('footage-slot-said-open')
    const field = card(page, id).locator('textarea')
    await link.or(field).first().waitFor()
    if (await link.isVisible()) await link.click()
  }
  await open(slots[0]!.id)
  await box(slots[0]!.id).fill('I said: lunch for the whole floor, in ten minutes')
  await box(slots[0]!.id).blur()
  await expect(status(slots[0]!.id)).toHaveText('Saved', { timeout: 10_000 })
  await snap(page, 'a3-saved-1600.png')
  // typed and then left at once (no blur, no wait): the page leaves, the words are still saved
  await open(slots[1]!.id)
  await box(slots[1]!.id).fill('Typed then I left the page')
  await page.getByTestId('creator-brief-back').click()
  await expect
    .poll(
      async () =>
        (await slotsOf(nora, a)).find((x) => x.id === slots[1]!.id) as unknown as {
          said_text: string | null
        },
      { timeout: 10_000 },
    )
    .toMatchObject({ said_text: 'Typed then I left the page' })
  await page.goto(briefUrl(a))
  await page.getByTestId('creator-footage').waitFor()
  await expect(box(slots[0]!.id)).toHaveValue('I said: lunch for the whole floor, in ten minutes')
  await expect(box(slots[1]!.id)).toHaveValue('Typed then I left the page')
  // a failed save is plain and keeps the words
  await page.route(/\/footage\/slots\/[^/]+\/said/, (route) => route.abort('connectionreset'))
  await open(slots[2]!.id)
  await box(slots[2]!.id).fill('This one cannot be saved')
  await box(slots[2]!.id).blur()
  await expect(status(slots[2]!.id)).toContainText('Not saved', { timeout: 10_000 })
  await expect(box(slots[2]!.id)).toHaveValue('This one cannot be saved')
  await snap(page, 'a3-error-1600.png')
  await ctx.close()
})

test('A2 + A5: after "Send update" Dana is not asked to acknowledge again; her changed, locked slots say the agency will ask for a re-film', async ({
  browser,
}) => {
  const dana = await creator('Dana')
  const a = await assignmentOf(dana)
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, dana, width)
    await page.goto(briefUrl(a))
    await page.getByTestId('creator-footage').waitFor()
    // The "updated" marks go when she has opened the page once, so only the first visit (1600) shows them.
    if (width === 1600) {
      await expect(page.getByTestId('creator-brief-updated')).toBeVisible()
      await expect(page.locator('[data-test="brief-script-updated-1"]')).toBeVisible()
    }
    expect(await page.getByTestId('creator-brief-acknowledge').count()).toBe(0)
    await expect(page.getByTestId('creator-brief-acknowledged')).toBeVisible()
    const changed = page.getByTestId('footage-slot-changed').first()
    await expect(changed).toContainText('the agency will ask you')
    await expect(changed).not.toContainText('Check that it still fits')
    await snap(page, `a5-dana-${width}.png`)
    await ctx.close()
  }
})

test('A6: on a wave campaign the Drafts tab is gone (page and drawer), the drawer offers "Review footage" and draws no empty bar; a normal campaign keeps its Drafts tab', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
  await page.locator('[data-test="campaign-tabs"]').waitFor({ timeout: 30_000 })
  await page.locator('[data-test^="board-card-"]').first().waitFor({ timeout: 30_000 })
  expect(await page.locator('[data-test="tab-drafts"]').count()).toBe(0)
  await expect(page.locator('[data-test="tab-board"]')).toBeVisible()
  await snap(page, 'a6-campaign-no-drafts-1600.png')
  await openCard(page, 'Hana')
  await page.locator('[data-test="board-card-drawer-tab-detail"]').click()
  await page.locator('[data-test="board-card-drawer-wave"]').waitFor()
  expect(await page.locator('[data-test="board-card-drawer-tab-drafts"]').count()).toBe(0)
  // the empty list bar under the offer is not drawn
  expect(
    await page.locator('[data-test="board-card-drawer"] .v-window-item--active .v-list').count(),
  ).toBe(0)
  await snap(page, 'a6-drawer-1600.png')
  // A9 (the sender's own card): "Working on another campaign"
  await expect(
    page.locator('[data-test="board-card-drawer-wave-other-work"]').first(),
  ).toContainText('Working on another campaign')
  await page.locator('[data-test="board-card-drawer-wave-review"]').click()
  await page.locator('[data-test="footage-review-dialog"]').waitFor()
  await snap(page, 'a6-review-from-drawer-1600.png')
  await ctx.close()

  const [nctx, npage] = await ctxFor(browser, admin, 1600)
  await npage.goto(`${MAIN}/campaigns/${I.normalCampaign}`)
  await expect(npage.locator('[data-test="tab-drafts"]')).toBeVisible({ timeout: 30_000 })
  await nctx.close()
})

test('A7: the review dialog keeps one size under every filter, frames each clip, starts no video by itself, stops a clip that leaves the list, and shows one approved banner at the top', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const slotFilip = await agencySlot('Filip')
  const slotHana = await agencySlot('Hana')
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=SK`)
  const open = async (slot: string) => {
    await page.locator(`[data-test="creator-footage-review-${slot}"]`).waitFor({ timeout: 30_000 })
    await page.locator(`[data-test="creator-footage-review-${slot}"]`).click()
    await page.locator('[data-test="footage-review-dialog"] .fr').waitFor()
    await page.locator('[data-test="footage-filter-all"]').waitFor()
    await page.waitForTimeout(500) // the dialog's opening animation (it scales in) has finished
  }
  const size = async () =>
    page.locator('[data-test="footage-review-dialog"] .fr').evaluate((el) => {
      const r = el.getBoundingClientRect()
      return { w: Math.round(r.width), h: Math.round(r.height) }
    })
  await open(slotFilip)
  const base = await size()
  expect(base.h).toBeGreaterThan(800 * 0.85)
  expect(await page.locator('video').count()).toBe(0)
  await snap(page, 'a7-filip-all-1600.png')
  // play one clip, then change filters: it stops (the section leaves) and does not restart when it comes back
  const firstPlay = page.locator('[data-test^="footage-play-"]').first()
  await firstPlay.click()
  await expect(page.locator('video')).toHaveCount(1)
  for (const f of ['amended', 'refilm', 'unreviewed', 'all']) {
    await page.locator(`[data-test="footage-filter-${f}"]`).click()
    await page.waitForTimeout(300)
    expect(await size(), `filter ${f}`).toEqual(base)
    if (f !== 'unreviewed') expect(await page.locator('video').count(), `video under ${f}`).toBe(0)
    await snap(page, `a7-filip-${f}-1600.png`)
  }
  // each clip section is framed and separated
  const frame = await page
    .locator('[data-test^="footage-slot-"][data-state]')
    .first()
    .evaluate((el) => {
      const c = getComputedStyle(el)
      return { border: parseFloat(c.borderTopWidth), radius: parseFloat(c.borderTopLeftRadius) }
    })
  expect(frame.border).toBeGreaterThanOrEqual(2)
  expect(frame.radius).toBeGreaterThan(8)
  await page.locator('[data-test="footage-review-close"]').click()

  // Hana: every clip approved: ONE banner, with its words inside it, above the filters and the first clip
  await open(slotHana)
  expect(await size()).toEqual(base)
  const banner = page.locator('[data-test="footage-review-approved"]')
  await expect(banner).toHaveCount(1)
  await expect(banner).toContainText('All clips are approved.')
  const box = await banner.boundingBox()
  expect(box!.height).toBeGreaterThan(30)
  const firstFilter = await page.locator('[data-test="footage-filter-all"]').boundingBox()
  expect(box!.y).toBeLessThan(firstFilter!.y)
  expect(await page.getByText('All clips are approved.').count()).toBe(1)
  await snap(page, 'a7-hana-approved-1600.png')
  expect(await page.locator('video').count()).toBe(0)
  await ctx.close()
})

test('A8: an approved clip can be changed to "Ask to re-film" (note required, Approve stays off) and the footage leaves approved; once editing starts the server refuses', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const slotOskar = await agencySlot('Oskar')
  expect((await footage(oskar, oskarAssignment)).json.data.state).toBe('approved')
  const mine = await slotsOf(oskar, oskarAssignment)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=SK`)
  await page.locator(`[data-test="creator-footage-review-${slotOskar}"]`).click()
  await page.locator('[data-test="footage-review-dialog"] .fr').waitFor()
  await expect(page.locator('[data-test="footage-review-approved"]')).toBeVisible()
  const target = mine[0]!.id
  await expect(page.locator(`[data-test="footage-approve-${target}"]`)).toBeDisabled()
  await expect(page.locator(`[data-test="footage-refilm-${target}"]`)).toBeEnabled()
  await page.locator(`[data-test="footage-refilm-${target}"]`).click()
  await expect(page.locator('[data-test="footage-refilm-approved-note"]')).toBeVisible()
  await snap(page, 'a8-refilm-on-approved-1600.png')
  // a note is required: nothing is sent without one
  await page.locator('[data-test="footage-refilm-send"]').click()
  expect((await footage(oskar, oskarAssignment)).json.data.state).toBe('approved')
  await page
    .locator('[data-test="footage-refilm-note"] textarea:not([readonly])')
    .fill('One more take with the daylight, please.')
  await page.locator('[data-test="footage-refilm-send"]').click()
  await expect(page.locator(`[data-test="footage-slot-state-${target}"]`)).toContainText(/re-film/i)
  await expect(page.locator('[data-test="footage-review-approved"]')).toHaveCount(0)
  expect((await footage(oskar, oskarAssignment)).json.data.state).toBe('refilm_asked')
  await snap(page, 'a8-after-refilm-1600.png')
  await ctx.close()

  // Once editing has started (Hana's card moves to "In edits") the server refuses, and the dialog says so.
  const hanaSlot = await agencySlot('Hana')
  const hanaCard = `
$u = \\App\\Modules\\Identity\\Models\\User::query()->where('email', 'hana@pl32-walk.local')->firstOrFail();
$c = \\App\\Modules\\Creators\\Models\\Creator::query()->withoutGlobalScopes()->where('user_id', $u->id)->firstOrFail();
$k = \\App\\Modules\\Campaigns\\Models\\Campaign::query()->withoutGlobalScopes()->where('name', 'Bolt Scripts Campaign')->value('id');
$a = \\App\\Modules\\Campaigns\\Models\\CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $c->id)->where('campaign_id', $k)->firstOrFail();
$card = \\App\\Modules\\Boards\\Models\\BoardCard::query()->where('assignment_id', $a->id)->firstOrFail();
`
  const back = tinker(`${hanaCard} echo 'OUT='.$card->column_id.PHP_EOL;`)
  tinker(
    `${hanaCard} $card->update(['column_id' => \\App\\Modules\\Boards\\Models\\BoardColumn::query()->where('board_id', $card->board_id)->where('stage_key', 'in_edits')->firstOrFail()->id]); echo 'OUT=ok'.PHP_EOL;`,
  )
  const [ctx2, page2] = await ctxFor(browser, admin, 1600)
  await page2.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=SK`)
  await page2.locator(`[data-test="creator-footage-review-${hanaSlot}"]`).click()
  await page2.locator('[data-test="footage-review-dialog"] .fr').waitFor()
  const hanaSlots = await agencySlotsOf(hanaSlot)
  await page2.locator(`[data-test="footage-refilm-${hanaSlots[0]!}"]`).click()
  await page2
    .locator('[data-test="footage-refilm-note"] textarea:not([readonly])')
    .fill('Too late?')
  await page2.locator('[data-test="footage-refilm-send"]').click()
  await expect(page2.locator('[data-test="footage-refilm-error"]')).toContainText(
    'Editing has started',
  )
  await snap(page2, 'a8-editing-started-1600.png')
  await ctx2.close()
  tinker(`${hanaCard} $card->update(['column_id' => ${back}]); echo 'OUT=ok'.PHP_EOL;`)
  const hana = await creator('Hana')
  expect((await footage(hana, await assignmentOf(hana))).json.data.state).toBe('approved')
})

test('who may look: staff can review; another creator and a client person cannot', async ({
  request,
  browser,
}) => {
  const slotOfFilip = await agencySlot('Filip')
  const filip = await creator('Filip')
  const filipAssignment = await assignmentOf(filip)
  const filipSlots = await slotsOf(filip, filipAssignment)
  const staff = await as(STAFF)
  expect(
    (await staff.send('GET', `${strategyBase(I)}/creators/${slotOfFilip}/footage`)).status,
  ).toBe(200)
  const play = await staff.send(
    'POST',
    `${strategyBase(I)}/creators/${slotOfFilip}/footage/clips/${filipSlots[0]!.video!.clip!.id}/play`,
  )
  expect(play.status).toBe(200)

  // another creator (Emil) asks for Filip's footage: not found, nothing leaks
  const emil = await creator('Emil')
  expect((await footage(emil, filipAssignment)).status).toBe(404)
  expect(
    (await emil.send('POST', `/creators/me/assignments/${filipAssignment}/footage/submit`, {}))
      .status,
  ).toBe(404)

  // a client person (the brand's portal) on the agency and the creator routes
  const admin = await as(ADMIN)
  const key = await portalKey(admin, I as never, I.bolt)
  const context = await browser.newContext({ viewport: { width: 1600, height: 900 } })
  const page = await context.newPage()
  await signInThroughPage(page, request, key, 'ben@client.example.test')
  const origin = 'http://portal.localhost:5175'
  for (const path of [
    `/api/v1${strategyBase(I)}/creators/${slotOfFilip}/footage`,
    `/api/v1/creators/me/assignments/${filipAssignment}/footage`,
  ]) {
    const res = await page.request.get(path, {
      headers: { Origin: origin, Referer: `${origin}/`, Accept: 'application/json' },
    })
    expect([401, 403, 404]).toContain(res.status())
  }
  await context.close()
})

test('a normal campaign is unchanged: no footage words, no footage node', async ({ browser }) => {
  const admin = await as(ADMIN)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.normalCampaign}`)
  await page.waitForLoadState('networkidle')
  expect(await page.locator('[data-test^="creator-footage-"]').count()).toBe(0)
  expect(await page.locator('body').innerText()).not.toMatch(/footage/i)
  await noRawKeys(page)
  await ctx.close()
})

test('the flag matrix: with any one of the five flags off the footage answers 404 and the brief page has no footage node', async ({
  request,
  browser,
}) => {
  const filip = await creator('Filip')
  const a = await assignmentOf(filip)
  for (const flag of FLAGS5) {
    await setFlag(request, flag, false)
    expect((await footage(filip, a)).status, `flag ${flag} off`).toBe(404)
    if (flag === 'handoff_enabled') {
      const [ctx, page] = await ctxFor(browser, filip, 1600)
      await page.goto(briefUrl(a))
      await page.waitForLoadState('networkidle')
      expect(await page.getByTestId('creator-footage').count()).toBe(0)
      await ctx.close()
    }
    await setFlag(request, flag, true)
  }
  expect((await footage(filip, a)).status).toBe(200)
})

test('the creator footage screens carry no raw i18n key and no signed link in their markup, at 1600 and 390', async ({
  browser,
}) => {
  const filip = await creator('Filip')
  const a = await assignmentOf(filip)
  for (const w of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, filip, w)
    await page.goto(briefUrl(a))
    await page.getByTestId('creator-footage').waitFor()
    await noRawKeys(page)
    expect(await page.content()).not.toMatch(/X-Amz-Signature|X-Amz-Credential/i)
    await ctx.close()
  }
})

test('A9: the second agency sees "Working on a campaign", whole and not cut; the sender keeps "another"', async ({
  browser,
}) => {
  const b = await as('admin@pl32-walk-b.local')
  const [ctx, page] = await ctxFor(browser, b, 1600)
  const oskarId = I.creators['Oskar']
  if (oskarId === undefined) throw new Error('no id for Oskar')
  await page.goto(`${MAIN}/roster/${oskarId}`)
  const label = page
    .locator(
      '[data-test="creator-detail-availability"] .availability-allday .availability-bar__label',
    )
    .first()
  await label.waitFor({ timeout: 30_000 })
  const clipped = await label.evaluate(
    (el) => el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1,
  )
  expect(clipped).toBe(false)
  await expect(label).toHaveText('Working on a campaign')
  // The label sits far down the page: the availability card itself is photographed.
  await noRawKeys(page)
  await page
    .locator('[data-test="creator-detail-availability"]')
    .screenshot({ path: `${SHOTS}/a9-other-agency-availability-1600.png` })
  await ctx.close()
})

test('B2: the agency screens at 390 (campaign page, drawer, review dialog under each filter)', async ({
  browser,
}) => {
  const admin = await as(ADMIN)
  const [ctx, page] = await ctxFor(browser, admin, 390)
  await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
  await page.locator('[data-test^="board-card-"]').first().waitFor({ timeout: 30_000 })
  await snap(page, 'b2-campaign-390.png')
  // the side menu is open beside the page at this width: the menu button closes it, then the board is reachable
  await page.locator('.v-app-bar-nav-icon, [data-test="nav-toggle"], header button').first().click()
  await page.waitForTimeout(600)
  await snap(page, 'b2-campaign-menu-closed-390.png')
  await openCard(page, 'Hana')
  await page.locator('[data-test="board-card-drawer-tab-detail"]').click()
  await page.locator('[data-test="board-card-drawer-wave"]').waitFor()
  expect(await page.locator('[data-test="board-card-drawer-tab-drafts"]').count()).toBe(0)
  await snap(page, 'b2-drawer-390.png')
  await page.locator('[data-test="board-card-drawer-wave-review"]').click()
  await page.locator('[data-test="footage-review-dialog"] .fr').waitFor()
  await page.waitForTimeout(500)
  await snap(page, 'b2-review-hana-390.png')
  expect(await page.locator('video').count()).toBe(0)
  await page.locator('[data-test="footage-filter-refilm"]').click()
  await snap(page, 'b2-review-hana-refilm-390.png')
  await page.locator('[data-test="footage-filter-all"]').click()
  expect(await page.locator('video').count()).toBe(0)
  await ctx.close()
})

test('the clock: "film-by date passed" and "upload-by date passed" are said ONCE each, only for footage not submitted; a second run says nothing', async () => {
  const kinds = `['film_passed','upload_passed','agency_upload_passed']`
  const count = (): { reminders: Record<string, number>; notices: number } =>
    JSON.parse(
      tinker(`
$k = \\Illuminate\\Support\\Facades\\DB::table('handoff_brief_reminders')->selectRaw('kind, count(*) as c')->whereIn('kind', ${kinds.replace(/'/g, "'")})->groupBy('kind')->pluck('c', 'kind')->all();
$n = \\Illuminate\\Support\\Facades\\DB::table('notifications')->where('type', 'handoff.footage_creator')->count();
echo 'OUT='.json_encode(['reminders' => (object) $k, 'notices' => $n]).PHP_EOL;`),
    )
  const sweep = (now: string): string =>
    tinker(`
\\Laravel\\Pennant\\Feature::activate(\\App\\Modules\\Strategy\\Features\\HandoffEnabled::NAME);
\\Illuminate\\Support\\Facades\\Artisan::call('handoff:sweep', ['--now' => '${now}']);
echo 'OUT='.trim(\\Illuminate\\Support\\Facades\\Artisan::output()).PHP_EOL;`)
  // Briefs whose footage was NOT submitted (and not declined): the ones that may be told.
  const unsubmitted = Number(
    tinker(`
$sent = ['submitted','refilm_asked','approved'];
$n = \\Illuminate\\Support\\Facades\\DB::table('handoff_briefs as b')->whereNull('b.declined_at')
  ->whereNotExists(fn ($q) => $q->from('footage_submissions as s')->whereColumn('s.brief_id', 'b.id')->whereIn('s.state', $sent))->count();
echo 'OUT='.$n.PHP_EOL;`),
  )
  expect(unsubmitted).toBeGreaterThanOrEqual(2) // at least Nora and Emil
  const start = count()
  expect(start.reminders).toEqual({})

  // The due dates are set when the brief is sent (some days after the seed ran), so the clock is read from them, not written as a
  // calendar date: this test once failed the day after its seed day (the dates had moved one day).
  const due = JSON.parse(
    tinker(`
$d = ['film' => \\Illuminate\\Support\\Facades\\DB::table('handoff_briefs')->max('film_due_on'), 'upload' => \\Illuminate\\Support\\Facades\\DB::table('handoff_briefs')->max('upload_due_on')];
echo 'OUT='.json_encode($d).PHP_EOL;`),
  ) as { film: string; upload: string }
  const dayAfter = (day: string): string => {
    const d = new Date(`${day.slice(0, 10)}T12:00:00Z`)
    d.setUTCDate(d.getUTCDate() + 1)
    return d.toISOString().replace('.000Z', 'Z')
  }
  const afterFilmDate = dayAfter(due.film)
  const afterUploadDate = dayAfter(due.upload)
  expect(due.film < due.upload).toBe(true)

  // After the film-by date, before the upload-by date: only "film date passed".
  console.log(`[pl63 e2e clock] ${sweep(afterFilmDate)}`)
  const afterFilm = count()
  expect(afterFilm.reminders['film_passed']).toBe(unsubmitted)
  expect(afterFilm.reminders['upload_passed'] ?? 0).toBe(0)
  expect(afterFilm.notices - start.notices).toBe(unsubmitted)
  // The same run again: nothing.
  console.log(`[pl63 e2e clock] ${sweep(afterFilmDate)}`)
  expect(count()).toEqual(afterFilm)

  // After the upload-by date: "upload date passed" (and the agency is told); "film date passed" is not said again.
  console.log(`[pl63 e2e clock] ${sweep(afterUploadDate)}`)
  const afterUpload = count()
  expect(afterUpload.reminders['film_passed']).toBe(unsubmitted)
  expect(afterUpload.reminders['upload_passed']).toBe(unsubmitted)
  expect(afterUpload.reminders['agency_upload_passed']).toBe(unsubmitted)
  expect(afterUpload.notices - afterFilm.notices).toBe(unsubmitted)
  console.log(`[pl63 e2e clock] ${sweep(afterUploadDate)}`)
  expect(count()).toEqual(afterUpload)
})
