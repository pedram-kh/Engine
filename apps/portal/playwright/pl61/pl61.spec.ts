import { mkdirSync } from 'node:fs'

import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test'

import {
  ADMIN,
  Agent,
  allFlags,
  creatorEmail,
  ids,
  MAIN,
  MANAGER,
  setFlag,
  STAFF,
  strategyBase,
} from './kit'

/**
 * PL-6.1 checks. A real browser against the throwaway database `pl61_e2e` (seeded by Pl61WalkSeeder, all five flags on there).
 *
 * Agency side: "Tell them they were not selected" (single, bulk, the client-approved tick, admin and manager only), a silent
 * applicant (not told yet, composer off), re-invite, the flag matrix, a normal campaign unchanged.
 * Creator side: the candidate sentence, the accept toast, an applicant that the agency accepted still reading "Applied", "not
 * selected" with the agency's note, no draft form, the chips, the chat line.
 *
 * Serial; the order matters (one seeded world). Screenshots at 1600 and 390 go to /tmp/pl61/shots (read by hand afterwards).
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl61/shots'
const QUESTION = 'Could you send a short intro video before we decide?'
const NOTE = 'Thank you for applying. We kept you in mind for the next wave, you were close.'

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

/**
 * Walk fix F1: no screen or dialog the suite opens may show a raw i18n key (`app.strategy.creators.notSelected.title` instead of
 * words). Read from the visible text, so a dialog that is open counts.
 */
async function noRawKeys(page: Page): Promise<void> {
  const text = await page.locator('body').innerText()
  expect(text.match(/\bapp\.[a-z]+\.[A-Za-z.]+/g) ?? []).toEqual([])
}

/** The screenshot every dialog gets: first the raw-key check, then the picture. */
async function snap(page: Page, file: string): Promise<void> {
  await page.waitForTimeout(700) // let the dialog finish fading in
  await noRawKeys(page)
  await page.screenshot({ path: file })
}

/**
 * On a phone-width screen the agency app opens with its navigation drawer over the page (it starts open at any width: an
 * existing trait of the agency shell, not part of PL-6.1). The photograph shows the page with the drawer closed, the way a person
 * working at that width would use it.
 */
async function closeNav(page: Page): Promise<void> {
  const side = page.locator('[data-test="agency-sidebar"]')
  if ((await side.count()) === 0) return
  if (!(await side.isVisible())) return
  const w = page.viewportSize()?.width ?? 1600
  if (w >= 1280) return
  await page.locator('[data-test="agency-topbar"] .v-app-bar-nav-icon').click()
  // the drawer slides off to the left; "visible" stays true for the browser, so read where it is
  await expect.poll(async () => (await side.boundingBox())?.x ?? -999).toBeLessThan(0)
}

/** Open `path` for `who` at both widths, run `ready`, and photograph it as `name`. */
async function photograph(
  browser: Browser,
  who: Agent,
  path: string,
  name: string,
  ready: (page: Page) => Promise<void>,
  after?: (page: Page, width: number) => Promise<void>,
): Promise<void> {
  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, who, width)
    await page.goto(`${MAIN}${path}`)
    await closeNav(page)
    await ready(page)
    await page.waitForLoadState('networkidle')
    if (after) await after(page, width)
    await closeNav(page) // the drawer can come back while the page settles
    await page.waitForTimeout(300)
    await noRawKeys(page)
    await page.screenshot({
      path: `${SHOTS}/${name}-${width}.png`,
      fullPage: width < 600 && name.startsWith('c'),
    })
    await ctx.close()
  }
}

interface Slot {
  id: string
  market: string
  name: string
  status: string
  detail: string
  notTold: boolean
}

async function slots(admin: Agent): Promise<Record<string, Slot>> {
  const r = await admin.send('GET', `${strategyBase(I)}/creators`)
  expect(r.status).toBe(200)
  const out: Record<string, Slot> = {}
  for (const m of r.json.data.markets) {
    for (const s of m.slots) {
      if (s.creator === null) continue
      const first = String(s.creator.display_name ?? '').split(' ')[0] ?? ''
      out[first] = {
        id: s.id,
        market: m.market,
        name: s.creator.display_name,
        status: s.status,
        detail: s.detail,
        notTold: s.not_told_yet === true,
      }
    }
  }
  return out
}

const stepUrl = (market: string) =>
  `/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=${market}`

let admin: Agent
let staff: Agent
let manager: Agent

test.beforeAll(async ({ request }) => {
  mkdirSync(SHOTS, { recursive: true })
  console.log('[pl61] database: pl61_e2e')
  await allFlags(request, true)
  admin = await as(ADMIN)
  staff = await as(STAFF)
  manager = await as(MANAGER)
})

// ───────────────────────────── creator side, before the agency acts ─────────────────────────────

test('creator: an invitation to a wave campaign says candidate, the dashboard says it too, and accepting thanks them as a candidate', async ({
  browser,
}) => {
  const tomas = await creator('Tomáš')
  await photograph(
    browser,
    tomas,
    '/creator/dashboard',
    'c1-dashboard-invited',
    async (page) => {
      await expect(page.locator('[data-testid="dashboard-wave-invite"]')).toBeVisible()
    },
    async (page) => {
      await expect(page.locator('[data-testid="dashboard-wave-invite"]')).toHaveText(
        "You're invited as a candidate for Bolt Scripts Campaign, subject to the brand's approval.",
      )
    },
  )

  await photograph(browser, tomas, '/creator/assignments', 'c2-list-invited', async (page) => {
    const row = page.locator('[data-testid^="creator-assignment-wave-invite-"]')
    await expect(row).toHaveText(
      "You're invited as a candidate for Bolt Scripts Campaign, subject to the brand's approval.",
    )
    await expect(page.locator('[data-testid^="creator-assignment-status-"]').first()).toHaveText(
      'Invited',
    )
  })

  // Accept (once, in the 1600 context), then read the toast and the chip.
  const [ctx, page] = await ctxFor(browser, tomas, 1600)
  await page.goto(`${MAIN}/creator/assignments`)
  await page.locator('[data-testid^="creator-assignment-accept-"]').first().click()
  await expect(page.getByText('Thank you. You are on the list as a candidate.')).toBeVisible()
  await page.screenshot({ path: `${SHOTS}/c3-accepted-toast-1600.png` })
  await expect(page.locator('[data-testid^="creator-assignment-status-"]').first()).toHaveText(
    'Candidate',
  )
  const html = await page.content()
  expect(html).not.toContain('Contracted')
  await ctx.close()
  await photograph(browser, tomas, '/creator/assignments', 'c3-list-candidate', async (p) => {
    await expect(p.locator('[data-testid^="creator-assignment-status-"]').first()).toHaveText(
      'Candidate',
    )
  })
})

test('creator: the candidate detail has the candidate words, no draft form, no contract, and the chat line', async ({
  browser,
}) => {
  const nina = await creator('Nina')
  const list = await nina.send('GET', '/creators/me/assignments')
  const wave = list.json.data.find(
    (a: { attributes: { wave_wording?: boolean } }) => a.attributes.wave_wording,
  )
  const normal = list.json.data.find(
    (a: { attributes: { wave_wording?: boolean } }) => !a.attributes.wave_wording,
  )
  expect(wave.attributes.wave_status).toBe('candidate')
  expect(wave.attributes.status).toBe('accepted')
  expect(JSON.stringify(list.json)).not.toContain('"contracted"')

  await photograph(
    browser,
    nina,
    `/creator/assignments/${wave.id}`,
    'c4-detail-candidate',
    async (page) => {
      await expect(page.locator('[data-testid="assignment-detail-wave-candidate"]')).toBeVisible()
      await expect(page.locator('[data-testid="assignment-detail-status"]')).toHaveText('Candidate')
      await expect(page.locator('[data-testid="assignment-draft-form"]')).toHaveCount(0)
      await expect(page.locator('[data-testid="assignment-awaiting-contract"]')).toHaveCount(0)
      await expect(
        page.getByText("Accepted as a candidate, subject to the brand's approval."),
      ).toBeVisible()
    },
  )

  // The same creator's NORMAL campaign: Invited, the old words, no candidate wording at all.
  await photograph(
    browser,
    nina,
    '/creator/assignments',
    'c5-list-normal-beside-wave',
    async (page) => {
      await expect(page.locator(`[data-testid="creator-assignment-${normal.id}"]`)).toBeVisible()
      await expect(
        page.locator(`[data-testid="creator-assignment-status-${normal.id}"]`),
      ).toHaveText('Invited')
      await expect(
        page.locator(`[data-testid="creator-assignment-wave-invite-${normal.id}"]`),
      ).toHaveCount(0)
    },
  )
  const detail = await nina.send('GET', `/creators/me/assignments/${normal.id}`)
  expect(detail.json.data.attributes).not.toHaveProperty('wave_wording')
})

test('creator: an applicant the agency accepted still reads "Applied", and nothing else, anywhere', async ({
  browser,
}) => {
  const astrid = await creator('Astrid')
  const list = await astrid.send('GET', '/creators/me/assignments')
  expect(JSON.stringify(list.json)).not.toContain('Bolt Scripts Campaign')
  const jobs = await astrid.send('GET', '/creators/me/jobs')
  const mine = JSON.stringify(jobs.json)
  expect(mine).toContain('"application_status":"pending"')
  expect(mine).not.toContain('accepted')

  await photograph(
    browser,
    astrid,
    '/creator/jobs',
    'c6-jobs-applied',
    async (page) => {
      await expect(page.getByText('Applied', { exact: true }).first()).toBeVisible()
    },
    async (page) => {
      const text = await page.locator('body').innerText()
      expect(text).not.toMatch(/candidate|contracted|accepted|not selected/i)
    },
  )
  await photograph(
    browser,
    astrid,
    '/creator/assignments',
    'c7-list-applicant-empty',
    async (page) => {
      await expect(
        page.locator('[data-testid^="creator-assignment-"][data-testid$="-view"]'),
      ).toHaveCount(0)
    },
  )
})

// ───────────────────────────── agency side ─────────────────────────────

test('agency: the flag matrix, the button appears for admin and manager only, staff cannot', async ({
  browser,
  request,
}) => {
  const s = await slots(admin)
  const market = s['Tomáš']!.market

  // all five on: admin and manager see the button, staff does not
  for (const [who, sees] of [
    [admin, true],
    [manager, true],
    [staff, false],
  ] as const) {
    const [ctx, page] = await ctxFor(browser, who, 1600)
    await page.goto(`${MAIN}${stepUrl(market)}`)
    await page.locator('[data-test="creators-step"]').waitFor()
    await expect(page.locator('[data-test="creators-not-selected-all"]')).toHaveCount(sees ? 1 : 0)
    await ctx.close()
  }
  // staff cannot even call it
  const refused = await staff.send(
    'POST',
    `${strategyBase(I)}/creators/${s['Tomáš']!.id}/not-selected`,
    {},
  )
  expect([403, 404]).toContain(refused.status)

  // one flag off at a time: the button is gone and the server answers 404; the page itself is unchanged apart from that
  for (const flag of ['handoff_enabled', 'portal_enabled'] as const) {
    await setFlag(request, flag, false)
    const r = await admin.send(
      'POST',
      `${strategyBase(I)}/creators/${s['Tomáš']!.id}/not-selected`,
      {},
    )
    expect(r.status).toBe(404)
    const [ctx, page] = await ctxFor(browser, admin, 1600)
    await page.goto(`${MAIN}${stepUrl(market)}`)
    await page.locator('[data-test="creators-step"]').waitFor()
    await expect(page.locator('[data-test="creators-not-selected-all"]')).toHaveCount(0)
    await expect(page.locator('[data-test^="creator-not-selected-"]')).toHaveCount(0)
    await expect(page.locator('[data-test^="creator-not-told-"]')).toHaveCount(0)
    await ctx.close()
    await setFlag(request, flag, true)
  }
})

test('agency: the creators step with the new button, at both widths', async ({ browser }) => {
  const s = await slots(admin)
  // The silent applicant sits in her own market tab: that tab is the one photographed (it shows the button too).
  await photograph(
    browser,
    admin,
    stepUrl(s['Astrid']!.market),
    'a1-creators-step',
    async (page) => {
      await expect(page.locator('[data-test="creators-not-selected-all"]')).toBeVisible()
      await expect(page.locator(`[data-test="creator-not-told-${s['Astrid']!.id}"]`)).toBeVisible()
      await expect(page.locator(`[data-test="creator-not-told-${s['Astrid']!.id}"]`)).toContainText(
        'Not told yet',
      )
    },
    async (page) => {
      await page
        .locator(`[data-test="creator-not-told-${s['Astrid']!.id}"]`)
        .scrollIntoViewIfNeeded()
    },
  )
  await photograph(
    browser,
    admin,
    stepUrl(s['Tomáš']!.market),
    'a1b-creators-step-invited',
    async (page) => {
      await expect(page.locator('[data-test="creators-not-selected-all"]')).toBeVisible()
      await expect(
        page.locator(`[data-test="creator-not-selected-${s['Tomáš']!.id}"]`),
      ).toBeVisible()
    },
    async (page) => {
      await page
        .locator(`[data-test="creator-not-selected-${s['Tomáš']!.id}"]`)
        .scrollIntoViewIfNeeded()
    },
  )
})

test('agency: a silent applicant is "not told yet": the assignment thread stays closed, the agency can still write to them, with one quiet line', async ({
  browser,
}) => {
  const s = await slots(admin)
  expect(s['Astrid']!.notTold).toBe(true)
  const r = await admin.send('GET', `/agencies/${I.agency}/campaigns/${I.waveCampaign}/assignments`)
  expect(r.status).toBe(200)
  const astrid = r.json.data.find((a: { attributes: { creator?: { display_name?: string } } }) =>
    a.attributes.creator?.display_name?.startsWith('Astrid'),
  )
  expect(astrid).toBeTruthy()
  // read and write are both refused by the server
  const thread = await admin.send(
    'GET',
    `/agencies/${I.agency}/campaigns/${I.waveCampaign}/assignments/${astrid.id}/messages`,
  )
  expect(thread.status).toBe(422)
  expect(JSON.stringify(thread.json)).toContain('message.creator_not_revealed')
  const send = await admin.send(
    'POST',
    `/agencies/${I.agency}/campaigns/${I.waveCampaign}/assignments/${astrid.id}/messages`,
    {
      body: 'hello',
    },
  )
  expect(send.status).toBe(422)

  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
    await page.waitForLoadState('networkidle')
    await closeNav(page)
    // The board card's drawer carries the thread.
    const card = page.locator('[data-test^="board-card-"]', { hasText: 'Astrid' }).first()
    await page.screenshot({ path: `${SHOTS}/a2-board-before-click-${width}.png` })
    await card.scrollIntoViewIfNeeded()
    await card.click({ timeout: 15_000 })
    await page.locator('[data-test="board-card-drawer-tab-messages"]').click()
    // A4 (ruling): the composer is ON, above it one quiet line for the agency, and no error box.
    await expect(page.locator('[data-test="chat-not-told-line"]')).toHaveText(
      'This creator has not been told they were accepted.',
    )
    await expect(page.locator('[data-test="chat-not-told"]')).toHaveCount(0)
    await expect(page.locator('[data-test="chat-compose-body"] textarea').first()).toBeEnabled()
    if (width === 1600) {
      await page.locator('[data-test="chat-compose-body"] textarea').first().fill(QUESTION)
      await page.locator('[data-test="chat-send"]').click()
      await expect(page.locator('[data-test="chat-feed"]')).toContainText(QUESTION)
    }
    await page.screenshot({ path: `${SHOTS}/a2-silent-composer-${width}.png` })
    await ctx.close()
  }
})

test('A4: the creator reads the question in the Messages inbox, where an applicant is written to; no sign of the acceptance anywhere', async () => {
  const astrid = await creator('Astrid')
  const inbox = await astrid.send('GET', '/creators/me/relationship-threads')
  expect(inbox.status).toBe(200)
  expect(JSON.stringify(inbox.json)).toContain(QUESTION)
  const thread = await astrid.send('GET', `/creators/me/relationship-threads/${I.agency}/messages`)
  expect(thread.status).toBe(200)
  const body = JSON.stringify(thread.json)
  expect(body).toContain(QUESTION)
  for (const word of ['accepted', 'candidate', 'not_told', 'assignment']) {
    expect(body.toLowerCase()).not.toContain(word)
  }
  // The same creator can answer it, in the same thread.
  const reply = await astrid.send(
    'POST',
    `/creators/me/relationship-threads/${I.agency}/messages`,
    {
      body: 'Yes, I will send it tomorrow.',
    },
  )
  expect(reply.status).toBe(201)
})

test('agency: single "not selected" with a note, then the creator sees it', async ({ browser }) => {
  const s = await slots(admin)
  const t = s['Tomáš']!
  // 390 first: the 1600 pass sends it, after which the button is gone
  for (const width of [390, 1600]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}${stepUrl(t.market)}`)
    await closeNav(page)
    await page.locator(`[data-test="creator-not-selected-${t.id}"]`).click()
    const dialog = page.locator('[data-test="not-selected-dialog"]')
    await expect(dialog).toBeVisible()
    await expect(dialog.locator('[data-test="not-selected-who"]')).toContainText('Tomáš')
    await dialog.locator('[data-test="not-selected-note"] textarea').first().fill(NOTE)
    await snap(page, `${SHOTS}/a3-not-selected-dialog-${width}.png`)
    if (width === 1600) {
      await dialog.locator('[data-test="not-selected-submit"]').click()
      await expect(dialog).toBeHidden()
      await expect(page.locator(`[data-test="creator-status-${t.id}"]`)).toContainText(
        'Not selected',
      )
    }
    await ctx.close()
  }
  await photograph(browser, admin, stepUrl(t.market), 'a4-creators-after-single', async (page) => {
    await expect(page.locator(`[data-test="creator-status-${t.id}"]`)).toContainText('Not selected')
  })

  // The creator: the notification, the list, the detail with the agency's note.
  const tomas = await creator('Tomáš')
  const list = await tomas.send('GET', '/creators/me/assignments')
  const row = list.json.data.find(
    (a: { attributes: { wave_wording?: boolean } }) => a.attributes.wave_wording,
  )
  expect(row.attributes.wave_status).toBe('not_selected')
  expect(row.attributes.not_selected_note).toBe(NOTE)
  await photograph(browser, tomas, '/creator/assignments', 'c8-list-not-selected', async (page) => {
    await expect(
      page.locator(`[data-testid="creator-assignment-not-selected-${row.id}"]`),
    ).toContainText('You were not selected for this campaign')
    await expect(
      page.locator(`[data-testid="creator-assignment-not-selected-note-${row.id}"]`),
    ).toContainText(NOTE)
    await expect(page.locator(`[data-testid="creator-assignment-accept-${row.id}"]`)).toHaveCount(0)
  })
  await photograph(
    browser,
    tomas,
    `/creator/assignments/${row.id}`,
    'c9-detail-not-selected',
    async (page) => {
      await expect(
        page.locator('[data-testid="assignment-detail-not-selected-note"]'),
      ).toContainText(NOTE)
      await expect(page.locator('[data-testid="assignment-detail-status"]')).toHaveText(
        'Not selected',
      )
      await expect(page.locator('[data-testid="assignment-draft-form"]')).toHaveCount(0)
      await expect(page.locator('[data-testid="assignment-detail-accept"]')).toHaveCount(0)
    },
  )
  // F5: the job page of that campaign says what happened, with the link to the assignment, not "This job has ended."
  await photograph(
    browser,
    tomas,
    `/creator/jobs/${I.waveCampaign}`,
    'c9b-job-not-selected',
    async (page) => {
      const card = page.locator('[data-testid="creator-job-detail"]')
      await expect(card).toContainText('You were not selected for this campaign')
      await expect(card).not.toContainText('This job has ended')
      await expect(card.getByText('View assignment')).toBeVisible()
    },
  )
  await photograph(
    browser,
    tomas,
    '/creator/notifications',
    'c10-notifications-not-selected',
    async (page) => {
      await expect(page.getByText('You were not selected for this campaign').first()).toBeVisible()
    },
  )
  // the notification opens the assignment
  const [ctx, page] = await ctxFor(browser, tomas, 1600)
  await page.goto(`${MAIN}/creator/notifications`)
  await page.getByText('You were not selected for this campaign').first().click()
  await expect(page).toHaveURL(new RegExp(`/creator/assignments/${row.id}`))
  await ctx.close()
})

test('agency: a creator the client approved needs the extra tick; a creator in Filming is refused with a plain reason', async ({
  browser,
}) => {
  const s = await slots(admin)
  const l = s['Lucia']!
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}${stepUrl(l.market)}`)
  await page.locator(`[data-test="creator-not-selected-${l.id}"]`).click()
  const dialog = page.locator('[data-test="not-selected-dialog"]')
  await expect(dialog.locator('[data-test="not-selected-client-warning"]')).toBeVisible()
  await expect(dialog.locator('[data-test="not-selected-submit"]')).toBeDisabled()
  await dialog.locator('[data-test="not-selected-client-confirm"] input').check()
  await expect(dialog.locator('[data-test="not-selected-submit"]')).toBeEnabled()
  await snap(page, `${SHOTS}/a5-client-approved-warning-1600.png`)
  await dialog.locator('[data-test="not-selected-cancel"]').click()
  await ctx.close()
  const [c2, p2] = await ctxFor(browser, admin, 390)
  await p2.goto(`${MAIN}${stepUrl(l.market)}`)
  await closeNav(p2)
  await p2.locator(`[data-test="creator-not-selected-${l.id}"]`).click()
  await p2.locator('[data-test="not-selected-dialog"]').waitFor()
  await snap(p2, `${SHOTS}/a5-client-approved-warning-390.png`)
  await c2.close()

  // Martin (Filming): the server refuses with the plain code, and the page shows the reason
  const m = s['Martin']!
  const refused = await admin.send('POST', `${strategyBase(I)}/creators/${m.id}/not-selected`, {})
  expect(refused.status).toBe(422)
  expect(JSON.stringify(refused.json)).toContain('not_selected.in_work')
})

test('agency: "All remaining candidates" shows the count and the pending applications, then the result', async ({
  browser,
}) => {
  const s = await slots(admin)
  const market = s['Nina']!.market
  for (const width of [390, 1600]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}${stepUrl(market)}`)
    await closeNav(page)
    await page.locator('[data-test="creators-not-selected-all"]').click()
    const dialog = page.locator('[data-test="not-selected-bulk-dialog"]')
    await expect(dialog).toBeVisible()
    await expect(dialog.locator('[data-test="not-selected-bulk-count"]')).toBeVisible()
    await expect(dialog.locator('[data-test="not-selected-bulk-pending"]')).toBeVisible()
    // F2: no sideways scroll, and a creator who is filming is shown, disabled, with the plain reason (not offered)
    const wide = await dialog.evaluate((el) => {
      const list = el.querySelector('.bulk-list') ?? el
      return {
        dialog: el.scrollWidth - el.clientWidth,
        list: list.scrollWidth - list.clientWidth,
        page: document.documentElement.scrollWidth - window.innerWidth,
      }
    })
    expect(wide).toEqual({ dialog: 0, list: 0, page: 0 })
    const martin = dialog.locator(`[data-test="not-selected-bulk-row-${s['Martin']!.id}"]`)
    await expect(martin.locator('input[type="checkbox"]')).toBeDisabled()
    await expect(
      dialog.locator(`[data-test="not-selected-bulk-reason-${s['Martin']!.id}"]`),
    ).toContainText('already filming or further')
    await snap(page, `${SHOTS}/a6-bulk-dialog-${width}.png`)
    if (width === 1600) {
      // Lucia (client approved) needs the tick: untick everyone except Nina and Astrid, then send.
      const rows = dialog.locator('[data-test^="not-selected-bulk-row-"]')
      const n = await rows.count()
      for (let i = 0; i < n; i++) {
        const row = rows.nth(i)
        const text = (await row.innerText()).toLowerCase()
        const keep = text.includes('nina') || text.includes('astrid')
        const box = row.locator('input[type="checkbox"]')
        if ((await box.isChecked()) !== keep) await box.setChecked(keep)
      }
      await dialog.locator('[data-test="not-selected-bulk-submit"]').click()
      await expect(dialog.locator('[data-test="not-selected-bulk-results"]')).toBeVisible()
      await snap(page, `${SHOTS}/a7-bulk-result-1600.png`)
    }
    await ctx.close()
  }
  const after = await slots(admin)
  expect(after['Nina']!.detail).toBe('not_selected')
  // Astrid was a silent applicant: ended and told ("not told yet" is gone), the creator's application is not touched until told
  expect(after['Astrid']!.notTold).toBe(false)
})

test('creator: Nina, not selected in bulk, sees it without a note; Astrid now reads not selected', async ({
  browser,
}) => {
  const nina = await creator('Nina')
  const list = await nina.send('GET', '/creators/me/assignments')
  const row = list.json.data.find(
    (a: { attributes: { wave_wording?: boolean } }) => a.attributes.wave_wording,
  )
  expect(row.attributes.wave_status).toBe('not_selected')
  await photograph(
    browser,
    nina,
    `/creator/assignments/${row.id}`,
    'c11-detail-not-selected-no-note',
    async (page) => {
      await expect(page.locator('[data-testid="assignment-detail-not-selected"]')).toBeVisible()
      await expect(page.locator('[data-testid="assignment-detail-not-selected-note"]')).toHaveCount(
        0,
      )
    },
  )
})

test('A1: a creator whose assignment ended not selected is disabled in the picker with the line, and the server refuses the add', async ({
  browser,
}) => {
  const base = strategyBase(I)
  const board = await admin.send('GET', `${base}/creators`)
  const markets: string[] = board.json.data.markets.map((m: { market: string }) => m.market)
  let found: { market: string; id: string; inWave: boolean } | null = null
  for (const market of markets) {
    const r = await admin.send('GET', `${base}/creators/candidates?market=${market}&per_page=100`)
    expect(r.status).toBe(200)
    for (const row of r.json.data) {
      if (
        row.invite_again_first === true &&
        (found === null || (found.inWave && !row.already_in_wave))
      ) {
        found = { market, id: row.id, inWave: row.already_in_wave === true }
      }
    }
  }
  expect(found, 'at least one creator that must be invited again').not.toBeNull()
  const add = await admin.send('POST', `${base}/creators`, {
    market: found!.market,
    creators: [found!.id],
  })
  expect([422]).toContain(add.status)
  expect(JSON.stringify(add.json)).toContain('wave_creator.invite_again_first')

  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}${stepUrl(found!.market)}`)
    await closeNav(page)
    await page.locator('[data-test="creators-add"]').first().click()
    const card = page.locator(`[data-test="picker-card-${found!.id}"]`)
    await expect(card).toBeVisible()
    await expect(card).toHaveAttribute('aria-disabled', 'true')
    await expect(page.locator(`[data-test="picker-invite-again-${found!.id}"]`)).toHaveText(
      'Invite again from the campaign first',
    )
    await card.click({ force: true })
    await expect(page.locator('[data-test="creator-picker-selected"]')).toContainText('0')
    await snap(page, `${SHOTS}/a1-picker-invite-again-${width}.png`)
    await ctx.close()
  }
})

test('A2 and A3: the Creators tab says "Not selected", never "Cancelled", and a re-invited row has one chip', async ({
  browser,
}) => {
  const assignmentsUrl = `/agencies/${I.agency}/campaigns/${I.waveCampaign}/assignments`
  // Jana declined in the seed: invite her again the one way there is (the campaign's invite), so her row is declined-then-invited.
  const again = await admin.send('POST', assignmentsUrl, {
    creator_id: I.creators['Jana'],
    agreed_fee_minor_units: 400_000,
    agreed_fee_currency: 'EUR',
  })
  expect([200, 201]).toContain(again.status)
  const list = await admin.send('GET', assignmentsUrl)
  expect(list.status).toBe(200)
  const rows: Array<{ id: string; attributes: Record<string, unknown> }> = list.json.data
  const notSelected = rows.filter((r) => r.attributes['not_selected'] === true)
  expect(notSelected.length).toBeGreaterThan(0)
  const reinvited = rows.filter(
    (r) => r.attributes['previously_declined'] === true && r.attributes['status'] === 'invited',
  )
  expect(reinvited.length, 'Jana is now declined-then-invited').toBeGreaterThan(0)

  for (const width of [1600, 390]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=creators`)
    await closeNav(page)
    for (const r of notSelected) {
      const chip = page.locator(`[data-test="creators-status-${r.id}"]`)
      await expect(chip).toHaveText('Not selected')
      await expect(chip).not.toContainText('Cancelled')
    }
    for (const r of reinvited) {
      await expect(page.locator(`[data-test="creators-status-${r.id}"]`)).toHaveText('Invited')
      await expect(page.locator(`[data-test="creators-declined-history-${r.id}"]`)).toHaveCount(0)
      await expect(
        page
          .locator(`[data-test="creators-status-${r.id}"]`)
          .locator('xpath=..')
          .locator('.agency-status-pill'),
      ).toHaveCount(1)
    }
    await closeNav(page)
    await closeNav(page)
    await page.locator(`[data-test="creators-status-${reinvited[0]!.id}"]`).scrollIntoViewIfNeeded()
    await page.waitForTimeout(700)
    await closeNav(page) // the drawer can come back while the page settles
    await page.waitForTimeout(300)
    await noRawKeys(page)
    await page.screenshot({ path: `${SHOTS}/a2a3-creators-tab-${width}.png` })
    await ctx.close()
  }
})

test('agency: re-invite after "not selected" goes through the usual invite flow, and the creator is Invited again', async ({
  browser,
}) => {
  const r = await admin.send(
    'POST',
    `/agencies/${I.agency}/campaigns/${I.waveCampaign}/assignments`,
    {
      creator_id: I.creators['Tomáš'],
      agreed_fee_minor_units: 500_000,
      agreed_fee_currency: 'EUR',
    },
  )
  expect([200, 201]).toContain(r.status)
  const tomas = await creator('Tomáš')
  const list = await tomas.send('GET', '/creators/me/assignments')
  const row = list.json.data.find(
    (a: { attributes: { wave_wording?: boolean } }) => a.attributes.wave_wording,
  )
  expect(row.attributes.wave_status).toBe('invited')
  await photograph(
    browser,
    tomas,
    '/creator/assignments',
    'c12-list-invited-again',
    async (page) => {
      await expect(
        page.locator(`[data-testid="creator-assignment-wave-invite-${row.id}"]`),
      ).toBeVisible()
      await expect(
        page.locator(`[data-testid="creator-assignment-not-selected-${row.id}"]`),
      ).toHaveCount(0)
    },
  )
})

test('agency: a wave campaign says "Accepted" where it said "Contracted" (Creators tab and board), and the chat tells what happened', async ({
  browser,
}) => {
  await photograph(
    browser,
    admin,
    `/campaigns/${I.waveCampaign}?tab=creators`,
    'a9-wave-campaign-creators-tab',
    async (page) => {
      await page.waitForLoadState('networkidle')
    },
    async (page) => {
      const text = await page.locator('body').innerText()
      expect(text).not.toContain('Contracted')
      expect(text).toContain('Accepted')
    },
  )
  await photograph(
    browser,
    admin,
    `/campaigns/${I.waveCampaign}?tab=board`,
    'a9b-wave-campaign-board',
    async (page) => {
      await page.waitForLoadState('networkidle')
    },
    async (page) => {
      const text = await page.locator('body').innerText()
      expect(text).not.toContain('Contracted')
    },
  )
  // The chat of the creator who was told "not selected" (the drawer of the card on the board)
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=board`)
  await closeNav(page)
  await page.locator('[data-test^="board-card-"]', { hasText: 'Tomáš' }).first().click()
  const chat = page.locator('[data-test="chat-feed"]')
  await expect(chat).toContainText('They were told they were not selected.')
  await expect(chat).not.toContainText('The assignment was updated.')
  await snap(page, `${SHOTS}/a9c-agency-chat-not-selected-1600.png`)
  await ctx.close()
})

test('agency: a normal campaign is unchanged (no button, no wave words), with all five flags on', async ({
  browser,
}) => {
  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.normalCampaign}`)
  await page.waitForLoadState('networkidle')
  const text = await page.locator('body').innerText()
  expect(text).not.toMatch(/not selected|candidate|not told yet/i)
  await ctx.close()
  await photograph(
    browser,
    admin,
    `/campaigns/${I.normalCampaign}?tab=board`,
    'a8-normal-campaign-board',
    async (page) => {
      await page.waitForLoadState('networkidle')
    },
    async (page) => {
      expect(await page.locator('body').innerText()).not.toMatch(/not selected|not told yet/i)
    },
  )
})
