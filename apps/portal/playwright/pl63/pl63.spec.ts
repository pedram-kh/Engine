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

interface FootageSlot {
  id: string
  state: string
  clip: { id: string; name: string } | null
}
const footage = (who: Agent, assignment: string) =>
  who.send('GET', `/creators/me/assignments/${assignment}/footage`)
const slotsOf = async (who: Agent, a: string): Promise<FootageSlot[]> =>
  (await footage(who, a)).json.data.slots

const briefUrl = (a: string) => `${MAIN}/creator/assignments/${a}/brief`
const card = (page: Page, id: string): Locator => page.getByTestId(`footage-slot-${id}`)

async function choose(page: Page, id: string, file: string): Promise<void> {
  const [chooser] = await Promise.all([
    page.waitForEvent('filechooser'),
    card(page, id).getByTestId('footage-slot-choose').first().click(),
  ])
  await chooser.setFiles(file)
}
const stateOf = (page: Page, id: string) => card(page, id).getByTestId('footage-slot-state')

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
  expect(slots.every((s) => s.state === 'empty')).toBe(true)
  const [ctx, page] = await ctxFor(browser, oskar, 1600)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  await snap(page, 'upload-empty-1600.png')
  await choose(page, slots[0]!.id, CLIP_A)
  await expect(stateOf(page, slots[0]!.id)).toHaveText(/uploaded/i, { timeout: 60_000 })
  await snap(page, 'upload-uploaded-1600.png')
  await choose(page, slots[1]!.id, TEXT)
  await expect(card(page, slots[1]!.id)).toContainText(/video/i)
  await expect(stateOf(page, slots[1]!.id)).not.toHaveText(/failed/i)
  await snap(page, 'upload-refused-1600.png')
  expect((await slotsOf(oskar, oskarAssignment))[1]!.state).toBe('empty')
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
  await expect(card(page, target).getByTestId('footage-slot-resume')).toBeVisible()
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
  const before = slots[0]!.clip?.id
  const [ctx, page] = await ctxFor(browser, oskar, 1600)
  await page.goto(briefUrl(oskarAssignment))
  await page.getByTestId('creator-footage').waitFor()
  await choose(page, target, CLIP_C)
  await expect(card(page, target)).toContainText('pl63-clip-c.mov', { timeout: 60_000 })
  const after = (await slotsOf(oskar, oskarAssignment))[0]!
  expect(after.clip?.id).not.toBe(before)
  expect(after.state).toBe('uploaded')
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

  expect((await slotsOf(oskar, oskarAssignment))[1]!.state).toBe('refilm_asked')
  const [cctx, cpage] = await ctxFor(browser, oskar, 1600)
  await cpage.goto(briefUrl(oskarAssignment))
  await cpage.getByTestId('creator-footage').waitFor()
  await expect(card(cpage, mine[1]!.id).getByTestId('footage-slot-refilm-note')).toContainText(
    'brighter light',
  )
  await choose(cpage, mine[1]!.id, CLIP_C) // re-upload
  await expect(stateOf(cpage, mine[1]!.id)).toHaveText(/uploaded/i, { timeout: 60_000 })
  await cpage.getByTestId('creator-footage-submit').click()
  await expect(cpage.getByTestId('creator-footage-submitted')).toBeVisible({ timeout: 20_000 })
  await cctx.close()

  // approve all that is left: the overall state becomes approved
  for (const s of await slotsOf(oskar, oskarAssignment)) {
    if (s.state === 'uploaded') {
      const r = await admin.send(
        'POST',
        `${strategyBase(I)}/creators/${slot}/footage/clips/${s.clip!.id}/approve`,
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
    `${strategyBase(I)}/creators/${slotOfFilip}/footage/clips/${filipSlots[0]!.clip!.id}/play`,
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

test('the second agency sees the "working on another campaign" label whole, not cut', async ({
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
  await ctx.close()
})
