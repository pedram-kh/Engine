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
  STAFF,
  strategyBase,
  tinker,
} from './kit'

/**
 * Fix of 2026-12-17 (pl): the brief for an applicant the agency accepted and has not told yet. A real browser against the throwaway
 * database `pl62_e2e` (seeded by Pl62WalkSeeder, all five flags on there). Run it alone: `--project=applicant`.
 *
 * Katarína applied and her application is pending (walk data). The agency accepts it in the browser (silent on a campaign for a
 * wave). Her script is approved and the client says yes through the product's own services (set-up, not the point). Then: the card
 * shows "Not told yet" AND the Brief block with "Send brief" for admin and manager, none for staff; before the send she still reads
 * "Applied" and has no campaign, brief or "Confirmed", and the agency page asked for no brief; the Send dialog says she has not been
 * told; after the send the card reads "Brief sent" and "Confirmed" with no "Not told yet", and she sees "Confirmed" and the brief.
 *
 * Serial (one seeded world). Screenshots at 1600 and 390 go to /tmp/pl62/shots.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl62/shots'
const UNTOLD =
  'Katarína Nagy applied and has not been told yet. Sending the brief tells them they are confirmed and sends the scripts below as the brand approved them.'

const ACCEPT_WORDS =
  'Accepting makes Katarína Nagy a candidate for this campaign. They are not told now. They are told "Confirmed" when you send the brief, or "Not selected" if you decide against them.'

const agents: Record<string, Agent> = {}
async function as(email: string): Promise<Agent> {
  agents[email] ??= await Agent.signIn(email)
  return agents[email]
}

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
  notTold: boolean
  handoff: { state: string; ready: boolean; reasons?: string[] } | undefined
}

async function katarina(who: Agent): Promise<Slot> {
  const r = await who.send('GET', `${strategyBase(I)}/creators`)
  expect(r.status).toBe(200)
  for (const m of r.json.data.markets) {
    for (const s of m.slots) {
      if (String(s.creator?.display_name ?? '').startsWith('Katarína')) {
        return { id: s.id, market: m.market, notTold: s.not_told_yet === true, handoff: s.handoff }
      }
    }
  }
  throw new Error('Katarína is not in the wave')
}

async function openStep(page: Page, market: string): Promise<void> {
  await page.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=${market}`)
  await page.locator('[data-test="creators-step"]').waitFor()
  await closeNav(page)
}

/** What Katarína's own account says about the wave campaign (her assignments, her application). */
async function herSide(kat: Agent): Promise<{ assignments: string; jobs: string }> {
  const list = await kat.send('GET', '/creators/me/assignments')
  expect(list.status).toBe(200)
  const jobs = await kat.send('GET', '/creators/me/jobs')
  expect(jobs.status).toBe(200)
  return { assignments: JSON.stringify(list.json), jobs: JSON.stringify(jobs.json) }
}

let admin: Agent
let manager: Agent
let staff: Agent
let kat: Agent

test.beforeAll(async ({ request }) => {
  mkdirSync(SHOTS, { recursive: true })
  console.log('[pl62 applicant] database: pl62_e2e')
  await allFlags(request, true)
  admin = await as(ADMIN)
  manager = await as(MANAGER)
  staff = await as(STAFF)
  kat = await as(creatorEmail('Katarína'))
})

test('the agency accepts Katarína’s application in the browser; she is not told', async ({
  browser,
}) => {
  expect((await herSide(kat)).jobs).toContain('"application_status":"pending"')

  const [ctx, page] = await ctxFor(browser, admin, 1600)
  await page.goto(`${MAIN}/campaigns/${I.waveCampaign}?tab=applications`)
  await page.locator('[data-test="applications-list"]').waitFor()
  const row = page.locator('[data-test^="applications-row-"]', { hasText: 'Katarína' })
  await expect(row).toHaveCount(1)
  await row.locator('[data-test^="applications-accept-"]').click()
  // Tech-debt 223 and 227: on a campaign for a wave the box asks for no fee and says what happens.
  await expect(page.locator('[data-test="accept-application-body"]')).toHaveText(ACCEPT_WORDS)
  await expect(page.locator('[data-test="accept-application-form"]')).toHaveCount(0)
  await expect(page.locator('[data-test="accept-application-submit"]')).toHaveText('Accept')
  await snap(page, 'u0-accept-box-wave-1600.png')
  const sent = page.waitForRequest((r) => r.method() === 'POST' && r.url().endsWith('/accept'))
  await page.locator('[data-test="accept-application-submit"]').click()
  expect((await sent).postDataJSON()).toEqual({ acknowledged: false })
  await expect(page.locator('[data-test="applications-snackbar"]')).toContainText(
    'Katarína Nagy is now a candidate.',
  )
  await expect(
    page.locator('[data-test="accept-application-dialog"] .v-overlay__content'),
  ).toBeHidden()
  await ctx.close()

  const slot = await katarina(admin)
  expect(slot.notTold).toBe(true)
  const her = await herSide(kat)
  expect(her.jobs).toContain('"application_status":"pending"')
  expect(her.assignments).not.toContain('Bolt Scripts Campaign')
})

test('set-up: her script is approved and the client says yes (the product’s own services)', async () => {
  const out = tinker(`
use App\\Modules\\Agencies\\Models\\Agency;
use App\\Modules\\Brands\\Models\\Brand;
use App\\Modules\\Creators\\Models\\Creator;
use App\\Modules\\Identity\\Models\\User;
use App\\Modules\\Strategy\\Models\\WaveCreator;
use App\\Modules\\Strategy\\Models\\WaveScriptHook;
use App\\Modules\\Strategy\\Services\\ClientActor;
use App\\Modules\\Strategy\\Services\\ClientAnswerService;
use App\\Modules\\Strategy\\Services\\ScriptHookService;
use App\\Modules\\Strategy\\Services\\ScriptService;
use App\\Modules\\Strategy\\Services\\ScriptVersionService;
use App\\Modules\\Waves\\Models\\Wave;
$agency = Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$brand = Brand::query()->where('agency_id', $agency->id)->where('name', 'Bolt Food')->firstOrFail();
$wave = Wave::query()->where('agency_id', $agency->id)->where('name', 'Scripts Wave 1')->firstOrFail();
$admin = User::query()->where('email', \\Database\\Seeders\\Pl32WalkSeeder::ADMIN_EMAIL)->firstOrFail();
$creator = Creator::query()->withoutGlobalScopes()->where('display_name', 'Katarína Nagy')->firstOrFail();
$slot = WaveCreator::query()->withoutGlobalScopes()->where('wave_id', $wave->id)->where('creator_id', $creator->id)->firstOrFail();
$script = app(ScriptService::class)->create($brand, $wave, $admin, $slot->ulid, \\Database\\Seeders\\Support\\SeedConcept::for($slot)->ulid);
$texts = ['en' => 'Lunch for the whole floor', 'sk' => 'Obed pre celé poschodie', 'hu' => 'Ebéd az egész emeletnek'];
foreach (WaveScriptHook::withoutGlobalScopes()->where('script_id', $script->id)->orderBy('position')->get() as $hook) {
    app(ScriptHookService::class)->update($brand, $wave, $admin, $script->ulid, $hook->ulid, ['texts' => ['audio' => $texts]], (int) $hook->revision);
}
app(ScriptService::class)->updateBrief($brand, $wave, $admin, $script->ulid, ['setting' => 'A kitchen at lunchtime'], $script->refresh()->brief_revision);
$version = app(ScriptVersionService::class)->send($brand, $wave, $admin, $script->ulid);
app(ClientAnswerService::class)->script($brand, $wave, $script->ulid, $version->number, 'approved', ClientActor::agency($admin, 'The client said yes by phone (test).'));
app(ClientAnswerService::class)->creator($brand, $wave, $slot->ulid, 'approved', ClientActor::agency($admin, 'The client said yes by phone (test).'));
echo 'OUT=ok'.PHP_EOL;`)
  expect(out).toBe('ok')

  const slot = await katarina(admin)
  expect(slot.notTold).toBe(true)
  expect(slot.handoff?.state).toBe('not_sent')
  expect(slot.handoff?.ready).toBe(true)
})

test('the card: "Not told yet" and the Brief block with "Send brief" for admin and manager, at both widths; no brief asked for', async ({
  browser,
}) => {
  const slot = await katarina(admin)
  for (const [who, width] of [
    [admin, 1600],
    [admin, 390],
    [manager, 1600],
  ] as const) {
    const [ctx, page] = await ctxFor(browser, who, width)
    const briefCalls: string[] = []
    page.on('request', (r) => {
      if (r.url().includes('/brief')) briefCalls.push(`${r.method()} ${r.url()}`)
    })
    await openStep(page, slot.market)
    const card = page.locator(`[data-test="creator-handoff-${slot.id}"]`)
    await card.scrollIntoViewIfNeeded()
    await expect(page.locator(`[data-test="creator-not-told-${slot.id}"]`)).toBeVisible()
    await expect(page.locator(`[data-test="creator-handoff-chip-${slot.id}"]`)).toHaveText(
      'Ready to send',
    )
    await expect(page.locator(`[data-test="creator-handoff-send-${slot.id}"]`)).toBeVisible()
    await snap(page, `u1-card-untold-${who === admin ? 'admin' : 'manager'}-${width}.png`)
    expect(briefCalls).toEqual([])
    await ctx.close()
  }
})

test('the card for staff: the state, no "Send brief"', async ({ browser }) => {
  const slot = await katarina(admin)
  const [ctx, page] = await ctxFor(browser, staff, 1600)
  await openStep(page, slot.market)
  await page.locator(`[data-test="creator-handoff-${slot.id}"]`).scrollIntoViewIfNeeded()
  await expect(page.locator(`[data-test="creator-handoff-chip-${slot.id}"]`)).toHaveText(
    'Ready to send',
  )
  // The positive control of the negative below: the card itself is drawn.
  await expect(page.locator(`[data-test="creator-not-told-${slot.id}"]`)).toBeVisible()
  await expect(page.locator(`[data-test="creator-handoff-send-${slot.id}"]`)).toHaveCount(0)
  await snap(page, 'u2-card-untold-staff-1600.png')
  await ctx.close()
})

test('before the send: Katarína still reads "Applied", with no campaign, brief or "Confirmed", on her own screens', async ({
  browser,
}) => {
  const her = await herSide(kat)
  expect(her.assignments).not.toContain('Bolt Scripts Campaign')
  expect(her.jobs).toContain('"application_status":"pending"')

  const [ctx, page] = await ctxFor(browser, kat, 390)
  await page.goto(`${MAIN}/creator/jobs`)
  await expect(page.getByText('Applied', { exact: true }).first()).toBeVisible()
  expect(await page.locator('body').innerText()).not.toMatch(/candidate|confirmed|brief/i)
  await snap(page, 'u3-creator-jobs-before-390.png')
  await page.goto(`${MAIN}/creator/assignments`)
  await page.locator('[data-testid="creator-assignments"]').waitFor()
  await page.waitForTimeout(500)
  expect(await page.locator('body').innerText()).not.toMatch(/Bolt Scripts Campaign|Confirmed/)
  await snap(page, 'u3-creator-assignments-before-390.png')
  await ctx.close()
})

test('the Send dialog says she has not been told; closing it sends nothing; Send tells her', async ({
  browser,
}) => {
  const slot = await katarina(admin)
  // 390 first, look and close only; the send itself happens at 1600.
  for (const width of [390, 1600]) {
    const [ctx, page] = await ctxFor(browser, admin, width)
    await openStep(page, slot.market)
    await page.locator(`[data-test="creator-handoff-send-${slot.id}"]`).click()
    await expect(page.locator('[data-test="handoff-untold"]')).toHaveText(UNTOLD)
    await expect(page.locator('[data-test="handoff-submit"]')).toBeEnabled()
    await snap(page, `u4-send-dialog-untold-${width}.png`)
    if (width === 390) {
      await page.locator('[data-test="handoff-cancel"]').click()
      await expect(page.locator('[data-test="handoff-untold"]')).toBeHidden()
      await ctx.close()
      expect((await herSide(kat)).assignments).not.toContain('Bolt Scripts Campaign')
      continue
    }
    await page.locator('[data-test="handoff-submit"]').click()
    await expect(page.locator(`[data-test="creator-handoff-chip-${slot.id}"]`)).toHaveText(
      'Brief sent',
    )
    await expect(page.locator(`[data-test="creator-status-${slot.id}"]`)).toHaveText('Confirmed')
    await expect(page.locator(`[data-test="creator-not-told-${slot.id}"]`)).toHaveCount(0)
    await snap(page, 'u5-card-after-send-1600.png')
    await ctx.close()
  }
  const after = await katarina(admin)
  expect(after.notTold).toBe(false)
  expect(after.handoff?.state).toBe('sent')
})

test('after the send: Katarína sees "Confirmed" and opens the brief', async ({ browser }) => {
  const list = await kat.send('GET', '/creators/me/assignments')
  const row = (
    list.json.data as Array<{ id: string; attributes: { campaign?: { name?: string } } }>
  ).find((a) => a.attributes.campaign?.name === 'Bolt Scripts Campaign')
  expect(row).toBeDefined()

  for (const width of [390, 1600]) {
    const [ctx, page] = await ctxFor(browser, kat, width)
    await page.goto(`${MAIN}/creator/assignments/${row!.id}`)
    await expect(page.locator('[data-testid="assignment-detail-wave-confirmed"]')).toBeVisible()
    // She applied, so no fee was offered: no "Fee" line on her page or in her list (tech-debt 227).
    await expect(page.locator('body')).toContainText('Bolt Food')
    expect(await page.locator('body').innerText()).not.toMatch(/\bFee\b/)
    await snap(page, `u6-creator-confirmed-${width}.png`)
    await page.goto(`${MAIN}/creator/assignments`)
    const mine = page.locator(`[data-testid="creator-assignment-${row!.id}"]`)
    await expect(mine).toContainText('Bolt Food')
    expect(await mine.innerText()).not.toMatch(/\bFee\b/)
    await snap(page, `u6-creator-list-${width}.png`)
    await page.goto(`${MAIN}/creator/assignments/${row!.id}/brief`)
    await expect(page.locator('[data-testid="creator-brief-title"]')).toBeVisible()
    await snap(page, `u6-creator-brief-${width}.png`)
    await ctx.close()
  }
})
