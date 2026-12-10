import { mkdirSync } from 'node:fs'

import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test'

import {
  ADMIN,
  Agent,
  FLAGS5,
  allFlags,
  creatorEmail,
  ids,
  MAIN,
  MANAGER,
  placeHold,
  releaseHold,
  setFlag,
  STAFF,
  strategyBase,
} from './kit'
import { signInThroughPage } from '../fixtures/stack'

/**
 * PL-6.2 checks. A real browser against the throwaway database `pl62_e2e` (seeded by Pl62WalkSeeder, all five flags on there).
 *
 * Agency: the Send dialog (language note, exclusivity block, "send anyway"), the states on the cards, Send update, Change dates,
 * staff cannot send. Creator: the brief page (viewed, acknowledge, decline with a reason and a confirmation, the "updated" mark).
 * Flags: every state with at least one of the five flags off gains no node and answers 404. A normal campaign is unchanged. No raw
 * i18n key on any screen the suite opens.
 *
 * Serial (one seeded world). Screenshots at 1600 and 390 go to /tmp/pl62/shots.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl62/shots'
const REASON = 'I am travelling that week and cannot film.'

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

/** No screen or dialog may show a raw i18n key. Read from the visible text, so an open dialog counts. */
async function noRawKeys(page: Page): Promise<void> {
  const text = await page.locator('body').innerText()
  expect(text.match(/\b(?:app|creator|availability)\.[a-zA-Z]+\.[A-Za-z.]+/g) ?? []).toEqual([])
}

async function snap(page: Page, file: string): Promise<void> {
  await page.waitForTimeout(700)
  await noRawKeys(page)
  await page.screenshot({ path: `${SHOTS}/${file}` })
}

async function closeNav(page: Page): Promise<void> {
  const side = page.locator('[data-test="agency-sidebar"]')
  if ((await side.count()) === 0 || !(await side.isVisible())) return
  if ((page.viewportSize()?.width ?? 1600) >= 1280) return
  await page.locator('[data-test="agency-topbar"] .v-app-bar-nav-icon').click()
  await expect.poll(async () => (await side.boundingBox())?.x ?? -999).toBeLessThan(0)
}

interface Slot {
  id: string
  market: string
  handoff:
    | { state: string; ready: boolean; update_pending?: boolean; decline_reason?: string }
    | undefined
}

async function slots(who: Agent): Promise<Record<string, Slot>> {
  const r = await who.send('GET', `${strategyBase(I)}/creators`)
  expect(r.status).toBe(200)
  const out: Record<string, Slot> = {}
  for (const m of r.json.data.markets) {
    for (const s of m.slots) {
      if (s.creator === null) continue
      out[String(s.creator.display_name ?? '').split(' ')[0] ?? ''] = {
        id: s.id,
        market: m.market,
        handoff: s.handoff,
      }
    }
  }
  return out
}

const stepUrl = (market: string) =>
  `/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=${market}`

async function openStep(page: Page, market: string): Promise<void> {
  await page.goto(`${MAIN}${stepUrl(market)}`)
  await page.locator('[data-test="creators-step"]').waitFor()
  await closeNav(page)
}

/** The creator's assignment ULID for the wave campaign. */
async function assignmentOf(who: Agent): Promise<string> {
  const r = await who.send('GET', '/creators/me/assignments')
  expect(r.status).toBe(200)
  const row = (
    r.json.data as Array<{ id: string; attributes: { campaign?: { name?: string } } }>
  ).find((a) => a.attributes.campaign?.name === 'Bolt Scripts Campaign')
  if (row === undefined) throw new Error('no assignment for the wave campaign')
  return row.id
}

let admin: Agent
let manager: Agent
let staff: Agent

test.beforeAll(async ({ request }) => {
  mkdirSync(SHOTS, { recursive: true })
  console.log('[pl62] database: pl62_e2e')
  await allFlags(request, true)
  admin = await as(ADMIN)
  manager = await as(MANAGER)
  staff = await as(STAFF)
})

test('staff cannot send; admin and manager see the buttons the state allows', async ({
  browser,
}) => {
  const s = await slots(admin)
  const hana = s['Hana']!
  expect(hana.handoff?.state).toBe('not_sent')
  expect(hana.handoff?.ready).toBe(true)

  const refused = await staff.send('POST', `${strategyBase(I)}/creators/${hana.id}/brief`, {})
  expect([403, 404]).toContain(refused.status)
  // Staff may read (the preview is a read, as the status is); the writes are refused and nothing is written.
  const resent = await staff.send('POST', `${strategyBase(I)}/creators/${hana.id}/brief/resend`, {})
  expect([403, 404]).toContain(resent.status)

  for (const [who, sees] of [
    [admin, true],
    [manager, true],
    [staff, false],
  ] as const) {
    const [ctx, page] = await ctxFor(browser, who, 1600)
    await openStep(page, hana.market)
    await expect(page.locator(`[data-test="creator-handoff-send-${hana.id}"]`)).toHaveCount(
      sees ? 1 : 0,
    )
    // staff still read the state
    await expect(page.locator(`[data-test="creator-handoff-chip-${hana.id}"]`)).toHaveText(
      'Ready to send',
    )
    await noRawKeys(page)
    await ctx.close()
  }
})

test('the cards: every state has its own word, at both widths', async ({ browser }) => {
  const s = await slots(admin)
  const expected: Record<string, string> = {
    Hana: 'Ready to send',
    Ivana: 'Ready to send',
    Oskar: 'Brief sent',
    Emil: 'Viewed',
    Filip: 'Acknowledged',
    Zuzana: 'Overdue',
    Peter: 'Declined',
    Dana: 'Viewed',
  }
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await openStep(page, s['Hana']!.market)
    for (const [first, word] of Object.entries(expected)) {
      const chip = page.locator(`[data-test="creator-handoff-chip-${s[first]!.id}"]`)
      await expect(chip).toHaveText(word)
    }
    // Peter's reason is visible to an admin
    await expect(
      page.locator(`[data-test="creator-handoff-declined-${s['Peter']!.id}"]`),
    ).toContainText('I am not available for those days after all.')
    // Dana: a newer approved version exists
    await expect(
      page.locator(`[data-test="creator-handoff-update-pending-${s['Dana']!.id}"]`),
    ).toBeVisible()
    await page.waitForTimeout(400)
    await noRawKeys(page)
    await page
      .locator(`[data-test="creator-handoff-chip-${s['Zuzana']!.id}"]`)
      .scrollIntoViewIfNeeded()
    await page.screenshot({ path: `${SHOTS}/a1-cards-${width}.png`, fullPage: false })
    await ctx.close()
  }
  // A manager sees the reason, staff does not.
  const staffView = await slots(staff)
  expect(staffView['Peter']!.handoff?.decline_reason).toBeUndefined()
  const managerView = await slots(manager)
  expect(managerView['Peter']!.handoff?.decline_reason).toContain('not available')
})

test('F2: "working on another campaign" is information (blue); the block and the two warns stay red and amber', async ({
  browser,
}) => {
  const s = await slots(admin)
  const open = async (page: Page, first: string) => {
    await openStep(page, s[first]!.market)
    await page.locator(`[data-test="creator-handoff-send-${s[first]!.id}"]`).click()
    await page.locator('[data-test="handoff-dialog"]').waitFor()
  }
  for (const width of [1600, 390]) {
    // Hana: an entry from another agency only. A blue information line with a calendar icon; no warning, no block.
    {
      const [ctx, page] = await ctxFor(browser, admin, width)
      await expect(async () => {
        await open(page, 'Hana')
        await expect(page.locator('[data-test="handoff-other-work"]')).toBeVisible()
      }).toPass({ timeout: 15_000 })
      const info = page.locator('[data-test="handoff-other-work"]')
      await expect(info).toContainText('Working on another campaign')
      await expect(info).toHaveClass(/text-info/)
      await expect(info.locator('.mdi-calendar-blank')).toHaveCount(1)
      await expect(page.locator('[data-test="handoff-blocked"]')).toHaveCount(0)
      await expect(page.locator('[data-test="handoff-warnings"]')).toHaveCount(0)
      await expect(page.locator('[data-test="handoff-submit"]')).not.toContainText('Send anyway')
      expect(await info.innerText()).not.toMatch(/Bright|Walk campaign|Bolt Scripts/)
      await snap(page, `f2-info-${width}.png`)
      // The card carries the same line.
      await page.keyboard.press('Escape')
      await expect(
        page.locator(`[data-test="creator-handoff-other-work-${s['Hana']!.id}"]`),
      ).toHaveClass(/text-info/)
      await ctx.close()
    }
    // Bruno: held exclusively by another brand, open-ended -> red refusal, no send button.
    {
      const [ctx, page] = await ctxFor(browser, admin, width)
      await open(page, 'Bruno')
      await expect(page.locator('[data-test="handoff-blocked"]')).toHaveClass(/text-error/)
      await expect(page.locator('[data-test="handoff-warnings"]')).toHaveCount(0)
      await snap(page, `f2-bruno-block-${width}.png`)
      await ctx.close()
    }
    // Clara: held exclusively until before film-by -> amber, "Send anyway". Dario: his own hard block -> amber too.
    for (const first of ['Clara', 'Dario']) {
      const [ctx, page] = await ctxFor(browser, admin, width)
      await open(page, first)
      await expect(page.locator('[data-test="handoff-warnings"]')).toHaveClass(/text-warning/)
      await expect(page.locator('[data-test="handoff-blocked"]')).toHaveCount(0)
      await expect(page.locator('[data-test="handoff-submit"]')).toContainText('Send anyway')
      await snap(page, `f2-${first.toLowerCase()}-warn-${width}.png`)
      await ctx.close()
    }
  }
})

test('block: a creator held exclusively by another brand cannot be sent to, and nothing is written', async ({
  browser,
}) => {
  const s = await slots(admin)
  const hana = s['Hana']!
  const hold = placeHold('Hana', null)
  try {
    const refused = await admin.send('POST', `${strategyBase(I)}/creators/${hana.id}/brief`, {
      acknowledge_warnings: true,
    })
    expect(refused.status).toBe(422)
    expect(refused.json.errors[0].code).toBe('handoff.exclusive_elsewhere')
    expect(JSON.stringify(refused.json)).not.toMatch(/Bright|Walk campaign/)

    for (const width of [1600, 390]) {
      const [ctx, page] = await ctxFor(browser, admin, width)
      await openStep(page, hana.market)
      await page.locator(`[data-test="creator-handoff-send-${hana.id}"]`).click()
      await expect(page.locator('[data-test="handoff-blocked"]')).toBeVisible()
      const submit = page.locator('[data-test="handoff-submit"]')
      expect((await submit.count()) === 0 || (await submit.isDisabled())).toBe(true)
      await snap(page, `a2-send-blocked-${width}.png`)
      await ctx.close()
    }
    expect((await slots(admin))['Hana']!.handoff?.state).toBe('not_sent')
  } finally {
    releaseHold(hold)
  }
})

test('warn: a hold that ends before filming needs "Send anyway", then the brief goes and the card reads "Brief sent"', async ({
  browser,
}) => {
  const s = await slots(admin)
  const hana = s['Hana']!
  const end = new Date(Date.now() + 5 * 86_400_000).toISOString().slice(0, 10)
  const hold = placeHold('Hana', end)
  try {
    const [ctx, page] = await ctxFor(browser, admin, 1600)
    await openStep(page, hana.market)
    await page.locator(`[data-test="creator-handoff-send-${hana.id}"]`).click()
    await expect(page.locator('[data-test="handoff-warnings"]')).toBeVisible()
    await expect(page.locator('[data-test="handoff-submit"]')).toContainText('Send anyway')
    await snap(page, 'a3-send-warning-1600.png')
    await page.locator('[data-test="handoff-submit"]').click()
    await expect(page.locator(`[data-test="creator-handoff-chip-${hana.id}"]`)).toHaveText(
      'Brief sent',
    )
    await page.screenshot({ path: `${SHOTS}/a3-sent-1600.png` })
    await ctx.close()
  } finally {
    releaseHold(hold)
  }
  expect((await slots(admin))['Hana']!.handoff?.state).toBe('sent')
})

test('language note: a script without Slovak text says so, and the send goes out', async ({
  browser,
}) => {
  const s = await slots(admin)
  const ivana = s['Ivana']!
  // 390 first (look only); the send itself happens at 1600, after which the card has no Send button.
  for (const width of [390, 1600]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await openStep(page, ivana.market)
    await page.locator(`[data-test="creator-handoff-send-${ivana.id}"]`).click()
    const note = page.locator('[data-test^="handoff-language-note-"]').first()
    await expect(note).toContainText('The creator receives English only')
    await expect(note).toContainText('Slovak')
    // Nothing about a contract, signing or payment on a Send dialog.
    expect(
      (await page.locator('[data-test="handoff-dialog"]').innerText()).toLowerCase(),
    ).not.toMatch(/contract|sign|payment/)
    await snap(page, `a4-send-language-note-${width}.png`)
    if (width === 1600) {
      await page.locator('[data-test="handoff-submit"]').click()
      await expect(page.locator(`[data-test="creator-handoff-chip-${ivana.id}"]`)).toHaveText(
        'Brief sent',
      )
    }
    await ctx.close()
  }
})

test('creator: opening the brief marks it viewed; acknowledge is one tap', async ({ browser }) => {
  const hana = await creator('Hana')
  const ulid = await assignmentOf(hana)
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, hana, width)
    await page.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
    await expect(page.locator('[data-testid="creator-brief-title"]')).toBeVisible()
    await expect(page.locator('[data-testid="creator-brief-dates"]')).toBeVisible()
    await page.waitForTimeout(600)
    await noRawKeys(page)
    await page.screenshot({ path: `${SHOTS}/c1-brief-${width}.png`, fullPage: true })
    if (width === 1600) {
      expect((await slots(admin))['Hana']!.handoff?.state).toBe('viewed')
      await page.locator('[data-testid="creator-brief-acknowledge"]').click()
      await expect(page.locator('[data-testid="creator-brief-acknowledged"]')).toBeVisible()
    }
    await ctx.close()
  }
  expect((await slots(admin))['Hana']!.handoff?.state).toBe('acknowledged')
})

test('creator: decline needs a reason and a confirmation; the admin sees the reason, staff do not', async ({
  browser,
}) => {
  const ivana = await creator('Ivana')
  const ulid = await assignmentOf(ivana)
  const [ctx, page] = await ctxFor(browser, ivana, 390)
  await page.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
  await page.locator('[data-testid="creator-brief-decline"]').click()
  await expect(page.locator('[data-testid="creator-brief-decline-dialog"]')).toBeVisible()
  // Continue without a reason: nothing happens on the server.
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.getByText('Please give a reason.')).toBeVisible()
  await snap(page, 'c2-decline-reason-required-390.png')
  await page.locator('[data-testid="creator-brief-decline-reason"] textarea').first().fill(REASON)
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.locator('[data-testid="creator-brief-decline-confirm-text"]')).toBeVisible()
  await snap(page, 'c3-decline-confirm-390.png')
  expect((await slots(admin))['Ivana']!.handoff?.state).not.toBe('declined')
  await page.getByRole('button', { name: 'Yes, decline' }).click()
  await expect(page.locator('[data-testid="creator-brief-declined"]')).toBeVisible()
  await ctx.close()

  const seen = await slots(admin)
  expect(seen['Ivana']!.handoff?.state).toBe('declined')
  expect(seen['Ivana']!.handoff?.decline_reason).toBe(REASON)
  expect((await slots(staff))['Ivana']!.handoff?.decline_reason).toBeUndefined()

  const [actx, apage] = await ctxFor(browser, admin, 1600)
  await openStep(apage, seen['Ivana']!.market)
  await expect(
    apage.locator(`[data-test="creator-handoff-declined-${seen['Ivana']!.id}"]`),
  ).toContainText(REASON)
  await snap(apage, 'a5-declined-reason-1600.png')
  await actx.close()
})

test('Send update: only when a newer approved version exists; the creator sees the "updated" mark', async ({
  browser,
}) => {
  const s = await slots(admin)
  const dana = s['Dana']!
  expect(dana.handoff?.update_pending).toBe(true)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await openStep(page, dana.market)
  await page.locator(`[data-test="creator-handoff-update-${dana.id}"]`).click()
  await expect(page.locator(`[data-test="creator-handoff-update-pending-${dana.id}"]`)).toHaveCount(
    0,
  )
  await ctx.close()
  // A second press has nothing to send.
  const again = await admin.send('POST', `${strategyBase(I)}/creators/${dana.id}/brief/update`)
  expect(again.status).toBeGreaterThanOrEqual(400)

  const danaUser = await creator('Dana')
  const ulid = await assignmentOf(danaUser)
  // The mark says "a version she has not opened yet": the first look shows it (at 390, the phone), the second does not.
  for (const width of [390, 1600]) {
    const [cctx, cpage] = await ctxFor(browser, danaUser, width)
    await cpage.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
    await expect(cpage.locator('[data-testid="creator-brief-updated"]')).toHaveCount(
      width === 390 ? 1 : 0,
    )
    await cpage.waitForTimeout(500)
    await noRawKeys(cpage)
    await cpage.screenshot({ path: `${SHOTS}/c4-brief-updated-${width}.png`, fullPage: true })
    await cctx.close()
  }
})

test('Change dates: only the dates that changed are sent, and the creator sees "the agency changed the dates"', async ({
  browser,
}) => {
  const s = await slots(admin)
  const oskar = s['Oskar']!
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await openStep(page, oskar.market)
  await page.locator(`[data-test="creator-handoff-change-dates-${oskar.id}"]`).click()
  // The date fields are read-only text with a calendar in a menu (PL-6.3, row 112). The seeded dates move with the day the run starts,
  // so the new "Upload by" is taken from the seeded "Film by": ONE day after it (the order rule allows film <= upload, and the seeded
  // upload is a week after film, so the new day is a real change and stays before the go-live date). Never a day number of the month
  // shown: until 2026-12-10 this test picked "the 5th", which fell before "Film by" once the seeded film date passed the 5th.
  const film = page.locator('[data-test="handoff-date-film"] input')
  const upload = page.locator('[data-test="handoff-date-upload"] input')
  await expect(film).not.toHaveValue('')
  await expect(upload).not.toHaveValue('')
  const before = await upload.inputValue()
  const filmDay = new Date(await film.inputValue()) // "Jan 6, 2027": local midnight
  const uploadDay = new Date(before)
  expect(Number.isNaN(filmDay.getTime()) || Number.isNaN(uploadDay.getTime())).toBe(false)
  const target = new Date(filmDay.getFullYear(), filmDay.getMonth(), filmDay.getDate() + 1)
  expect(target.getTime()).toBeLessThan(uploadDay.getTime()) // a real change, still before the seeded upload day
  await upload.click()
  // The calendar opens on the month of the current "Upload by"; step to the target's month with the calendar's own buttons.
  const steps =
    target.getFullYear() * 12 +
    target.getMonth() -
    (uploadDay.getFullYear() * 12 + uploadDay.getMonth())
  const monthButtons = page.locator('.v-date-picker-controls__month button')
  for (let i = 0; i < Math.abs(steps); i++)
    await (steps < 0 ? monthButtons.first() : monthButtons.last()).click()
  await page
    .locator('.v-date-picker-month__day:not(.v-date-picker-month__day--adjacent) button')
    .filter({ hasText: new RegExp(`^${target.getDate()}$`) })
    .click()
  await expect(upload).not.toHaveValue(before)
  const after = new Date(await upload.inputValue())
  expect(after.getTime()).toBe(target.getTime())
  await snap(page, 'a6-change-dates-1600.png')
  await page.locator('[data-test="handoff-submit"]').click()
  await expect(page.locator('[data-test="handoff-dialog"] .v-overlay__content')).toBeHidden()
  await ctx.close()

  const oskarUser = await creator('Oskar')
  const ulid = await assignmentOf(oskarUser)
  const [cctx, cpage] = await ctxFor(browser, oskarUser, 390)
  await cpage.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
  await expect(cpage.locator('[data-testid="creator-brief-dates-changed"]')).toBeVisible()
  await cpage.waitForTimeout(400)
  await noRawKeys(cpage)
  await cctx.close()
})

test('the wave: "Dates for creators" and "Notes for creators" save, the settings rule shows, and staff read only', async ({
  browser,
}) => {
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await openStep(page, (await slots(admin))['Hana']!.market)
    const panel = page.locator('[data-test="handoff-panel"]')
    await expect(panel).toContainText('Dates for creators')
    await expect(panel).toContainText('Notes for creators')
    if (width === 1600) {
      await page
        .locator('[data-test="handoff-panel-notes"] textarea')
        .first()
        .fill('Please film in daylight.')
      await page.locator('[data-test="handoff-panel-save"]').click()
      await expect(page.locator('[data-test="handoff-panel-saved"]')).toBeVisible()
    }
    await page.waitForTimeout(400)
    await noRawKeys(page)
    await page.screenshot({ path: `${SHOTS}/a7-wave-panel-${width}.png`, fullPage: false })
    await ctx.close()
  }
  const [sctx, spage] = await ctxFor(browser, staff, 1600)
  await openStep(spage, (await slots(admin))['Hana']!.market)
  await expect(spage.locator('[data-test="handoff-panel-save"]')).toHaveCount(0)
  await sctx.close()

  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/settings`)
  await expect(page.locator('[data-test="settings-handoff-rule"]')).toBeVisible()
  await snap(page, 'a8-settings-rule-1600.png')
  await ctx.close()
})

test('flags: with any of the five off, the Creators step has no brief node and every brief route answers 404', async ({
  browser,
  request,
}) => {
  const s = await slots(admin)
  const hana = s['Hana']!
  const hanaUser = await creator('Hana')
  const ulid = await assignmentOf(hanaUser)

  // All 31 states with at least one flag off, through the API (rows carry no `handoff` key; both sides answer 404).
  for (let mask = 0; mask < 31; mask++) {
    const on = FLAGS5.map((_, i) => (mask & (1 << i)) !== 0)
    for (let i = 0; i < FLAGS5.length; i++) await setFlag(request, FLAGS5[i]!, on[i]!)
    const list = await admin.send('GET', `${strategyBase(I)}/creators`)
    if (list.status === 200) {
      const rows = (
        list.json.data.markets as Array<{ slots: Array<Record<string, unknown>> }>
      ).flatMap((m) => m.slots)
      expect(rows.some((r) => 'handoff' in r)).toBe(false)
    }
    const preview = await admin.send('GET', `${strategyBase(I)}/creators/${hana.id}/brief/preview`)
    expect(preview.status).toBe(404)
    const brief = await hanaUser.send('GET', `/creators/me/assignments/${ulid}/brief`)
    expect(brief.status).toBe(404)
  }

  // A browser on 16 of them (every state with exactly one flag off, plus the all-but-two combinations): no node.
  const sample: number[] = []
  for (let i = 0; i < 5; i++) sample.push(31 & ~(1 << i))
  for (let i = 0; i < 5; i++)
    for (let j = i + 1; j < 5; j++) sample.push(31 & ~(1 << i) & ~(1 << j))
  sample.push(0)
  expect(sample.length).toBe(16)
  for (const mask of sample) {
    for (let i = 0; i < FLAGS5.length; i++)
      await setFlag(request, FLAGS5[i]!, (mask & (1 << i)) !== 0)
    const [ctx, page] = await ctxFor(browser, admin, 1600)
    await page.goto(`${MAIN}${stepUrl(hana.market)}`)
    await page.waitForLoadState('networkidle')
    await expect(
      page.locator('[data-test^="creator-handoff"], [data-test="handoff-panel"]'),
    ).toHaveCount(0)
    await ctx.close()
  }

  // The creator page, flag off: it sends her back to the assignment (no brief text on screen).
  await setFlag(request, 'handoff_enabled', false)
  for (const f of FLAGS5) if (f !== 'handoff_enabled') await setFlag(request, f, true)
  const [cctx, cpage] = await ctxFor(browser, hanaUser, 390)
  await cpage.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
  await cpage.waitForLoadState('networkidle')
  await expect(cpage.locator('[data-testid="creator-brief-title"]')).toHaveCount(0)
  await expect(cpage).toHaveURL(new RegExp(`/creator/assignments/${ulid}$`))
  await cctx.close()

  await allFlags(request, true)
})

test('a normal campaign is unchanged: no brief words, with all five flags on', async ({
  browser,
}) => {
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.normalCampaign}`)
  await page.waitForLoadState('networkidle')
  const text = await page.locator('body').innerText()
  expect(text).not.toMatch(/ready to send|brief sent|send brief|dates for creators/i)
  await noRawKeys(page)
  await ctx.close()
})

test('F1: the creator calendar shows ONE entry for the campaign, named, and it opens the brief; another agency sees no name', async ({
  browser,
}) => {
  const oskar = await creator('Oskar')
  const ulid = await assignmentOf(oskar)
  const month = new Date().toISOString().slice(0, 7)
  const from = `${month}-01T00:00:00Z`
  const to = new Date(Date.now() + 120 * 86_400_000).toISOString().slice(0, 10) + 'T00:00:00Z'
  const api = await oskar.send('GET', `/creators/me/availability?from=${from}&to=${to}`)
  const work = (api.json.data as Array<{ attributes: { kind: string } }>).filter(
    (b) => b.attributes.kind === 'campaign_work',
  )
  expect(work).toHaveLength(1) // one entry for the one brief, whatever the number of weeks it spans
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, oskar, width)
    await page.goto(`${MAIN}/creator/availability`)
    await page.locator('[data-test="availability-grid"]').waitFor()
    // The legend shows once the month's entries have loaded (it is only drawn when there is campaign work).
    await page.locator('[data-test="availability-legend-work"]').waitFor()
    // The month is drawn as a wash plus an agenda list (the creator app's look); a grid with labelled bars is the older drawing.
    // Either way the brief is ONE entry, named.
    const bars = page.locator(
      '[data-test^="availability-agenda-item-"], [data-test^="availability-bar-"]',
      { hasText: 'Bolt Scripts Campaign' },
    )
    for (let i = 0; i < 4 && (await bars.count()) === 0; i++) {
      await page.locator('[data-test="cmg-next"]').click()
      await page.waitForTimeout(500)
    }
    // One entry per brief: the bar is a single element with the campaign name and the brand (it may be drawn as one bar per week row).
    await expect(bars).toHaveCount(1)
    await expect(bars.first()).toContainText('Bolt Food')
    await expect(page.locator('[data-test="availability-legend-work"]')).toBeVisible()
    await expect(page.locator('[data-test="availability-legend-work"]')).toContainText(
      'Campaign work',
    )
    await snap(page, `f1-calendar-${width}.png`)
    if (width === 1600) {
      await bars.first().click()
      await expect(page).toHaveURL(new RegExp(`/creator/assignments/${ulid}/brief$`))
      await expect(page.locator('[data-testid="creator-brief-title"]')).toBeVisible()
    }
    await ctx.close()
  }

  // Agency B (Oskar is on its roster too): "Working on a campaign" (PL-6.3 ruling A9: not "another", the viewer is a different agency), dates,
  // no name of the campaign or the brand.
  const b = await as('admin@pl32-walk-b.local')
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, b, width)
    await page.goto(`${MAIN}/roster/${I.creators['Oskar']}`)
    const card = page.locator('[data-test="creator-detail-availability"]')
    await card.waitFor()
    await closeNav(page)
    await card.scrollIntoViewIfNeeded()
    await expect(card).toContainText('Working on a campaign')
    expect(await card.innerText()).not.toContain('another campaign')
    expect(await card.innerText()).not.toMatch(/Bolt|Scripts/)
    await snap(page, `f1-agency-b-roster-${width}.png`)
    await ctx.close()
  }
})

test('F3-F6: the wave campaign says Confirmed, Declined, Not selected; no Payments tab; the drawer Detail tab and the history are plain', async ({
  browser,
}) => {
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=creators`)
    await page.locator('[data-test="campaign-tabs"]').waitFor()
    await closeNav(page)
    await expect(page.locator('[data-test="tab-payments"]')).toHaveCount(0)
    // PL-6.3 (A6): a wave creator has no drafts, so the campaign has no Drafts tab either.
    await expect(page.locator('[data-test="tab-drafts"]')).toHaveCount(0)
    const words = (await page.locator('[data-test^="creators-status-"]').allInnerTexts()).map((t) =>
      t.trim(),
    )
    expect(words).toEqual(expect.arrayContaining(['Confirmed', 'Declined', 'Not selected']))
    await snap(page, `f4-creators-tab-${width}.png`)

    await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
    await page.locator('[data-test^="board-card-"]').first().waitFor()
    await closeNav(page)
    const card = page.locator('[data-test^="board-card-"]', { hasText: 'Filip' }).first()
    await card.scrollIntoViewIfNeeded()
    await card.click({ timeout: 15_000 })
    const drawer = page.locator('[data-test="board-card-drawer"]')
    await drawer.waitFor()
    await page.locator('[data-test="board-card-drawer-tab-detail"]').click()
    const detail = (await drawer.innerText()).toLowerCase()
    for (const gone of [
      'draft submitted',
      'posting due',
      'live verified',
      'contracted',
      'posted',
    ]) {
      expect(detail).not.toContain(gone)
    }
    await expect(page.locator('[data-test="board-card-drawer-wave"]')).toBeVisible()
    await snap(page, `f3-drawer-detail-${width}.png`)

    await page.locator('[data-test="board-card-drawer-tab-history"]').click()
    await page.waitForTimeout(500)
    const history = await drawer.innerText()
    expect(history).not.toMatch(/wave_creator\.|handoff\.|assignment\.[a-z_]+|\b[a-z]+_[a-z_]+\b/)
    await snap(page, `f6-drawer-history-${width}.png`)
    await ctx.close()
  }
})

test('F7: Astrid (accepted, not told) is in the campaign Messages tab and in the main Messages list, and her thread says she was not told', async ({
  browser,
}) => {
  // The agency writes to her once, as the Messages page lets it (a direct conversation).
  const posted = await admin.send(
    'POST',
    `/agencies/${I.agency}/creators/${I.creators['Astrid']}/relationship-messages`,
    { body: 'Hello Astrid, a quick question about your filming dates.' },
  )
  expect(posted.status).toBe(201)

  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=messages`)
    await page.locator('[data-test="campaign-messages-panel"]').waitFor()
    await closeNav(page)
    const row = page.locator('[data-test^="thread-row-"]', { hasText: 'Astrid' })
    await expect(row).toHaveCount(1)
    await row.scrollIntoViewIfNeeded()
    await snap(page, `f7-campaign-messages-${width}.png`)

    for (const query of [`campaign=${I.waveCampaign}`, 'direct=1', '']) {
      await page.goto(`${MAIN}/messages${query === '' ? '' : `?${query}`}`)
      await page.locator('[data-test="unified-inbox"]').waitFor()
      await closeNav(page)
      const inbox = page.locator('[data-test^="inbox-row-"]', { hasText: 'Astrid' })
      await expect(inbox).toHaveCount(1)
      await snap(
        page,
        `f7-main-messages-${query === '' ? 'all' : query.split('=')[0]}-${width}.png`,
      )
    }
    await page.locator('[data-test^="inbox-row-"]', { hasText: 'Astrid' }).first().click()
    await expect(page.locator('[data-test="relationship-not-told-line"]')).toHaveText(
      'This creator has not been told they were accepted.',
    )
    await snap(page, `f7-thread-not-told-${width}.png`)
    await ctx.close()
  }
})

test('F8: the creator brief shows the setting and no time-zone line; the title is clear of the top bar', async ({
  browser,
}) => {
  const filip = await creator('Filip')
  const ulid = await assignmentOf(filip)
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, filip, width)
    await page.goto(`${MAIN}/creator/assignments/${ulid}/brief`)
    const title = page.locator('[data-testid="creator-brief-title"]')
    await title.waitFor()
    await expect(page.locator('[data-testid="creator-brief-zone"]')).toHaveCount(0)
    const text = await page.locator('body').innerText()
    expect(text).not.toMatch(/time ?zone/i)
    await expect(page.locator('[data-test="brief-script-setting"]').first()).toBeVisible()
    const bar = await page.locator('[data-test="creator-topbar"]').boundingBox()
    const top = (await title.boundingBox())!.y
    expect(top).toBeGreaterThanOrEqual((bar?.y ?? 0) + (bar?.height ?? 0))
    await snap(page, `f8-brief-${width}.png`)
    await ctx.close()
  }
})

test('F10: the portal shows two waves for Anna, and no raw key', async ({ browser, request }) => {
  const access = await admin.send('GET', `/agencies/${I.agency}/brands/${I.bolt}/client-access`)
  const key = String(access.json.meta.portal_url).split('/b/')[1] ?? ''
  const context = await browser.newContext({
    baseURL: process.env.PORTAL_ORIGIN ?? 'http://portal.localhost:5175',
    viewport: { width: 1600, height: 900 },
  })
  const page = await context.newPage()
  await signInThroughPage(page, request, key, 'anna@client.example.test')
  const names = page.locator('[data-test="home-wave-name"]')
  await expect(names).toHaveCount(2)
  expect((await names.allInnerTexts()).sort()).toEqual(['Scripts Wave 1', 'Scripts Wave 2'])
  await snap(page, 'f10-portal-waves-1600.png')
  await page.setViewportSize({ width: 390, height: 844 })
  await snap(page, 'f10-portal-waves-390.png')
  await context.close()
})
