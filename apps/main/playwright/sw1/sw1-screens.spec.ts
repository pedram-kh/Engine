import { execSync } from 'node:child_process'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Browser, BrowserContext, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, noSignedLink, signInAgency, signInMain } from '../pl71/kit'

/**
 * Staging walk build, Part 3 (2026-12-21): the clearer screens C1 to C15 against the real API, object store and portal, at 1440 and 390
 * (the creator at phone size). One serial story on the walk world. Never in a page, log or picture name: a signed link.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.sw1.config.ts sw1-screens`.
 */
interface Ids {
  agency: string
  bolt: string
  wave1: string
  review: string
  key: string
}
interface More {
  campaign: string
  nora: { assignment: string; slot: string; email: string }
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/sw1/ids.json', 'utf8')) as Ids
const more = (): More => JSON.parse(readFileSync('/tmp/sw1/more.json', 'utf8')) as More
const MAIN = 'http://127.0.0.1:5173'
const PORTAL = 'http://portal.localhost:5175'
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const SHOTS = process.env.SW1_SHOTS ?? 'test-results/sw1-shots'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const wavePath = (wave: string, rest = ''): string =>
  `/brands/${ids().bolt}/waves/${wave}${rest === '' ? '' : `/${rest}`}`
const WIDE = { width: 1440, height: 900 }
const PHONE = { width: 390, height: 844 }
const CONCEPT = 'One Order, No Drama'

test.describe.configure({ mode: process.env.SW1_LOOSE ? 'default' : 'serial' })
const contexts: BrowserContext[] = []
let ada: Page
let anna: Page

async function person(browser: Browser, over: object): Promise<Page> {
  const ctx = await browser.newContext({ baseURL: MAIN, viewport: WIDE, ...over })
  contexts.push(ctx)
  return ctx.newPage()
}
/** At both sizes; `what` stays in sight. The agency's menu is open at 1440 and stays so when the window shrinks: a phone starts closed. */
async function shots(p: Page, name: string, what?: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  const show = async () => {
    if (what) await p.locator(what).first().scrollIntoViewIfNeeded()
    await p.waitForTimeout(350)
  }
  await show()
  await p.screenshot({ path: `${SHOTS}/${name}-1440.png` })
  await p.setViewportSize(PHONE)
  const menu = p.locator('.v-app-bar .v-app-bar-nav-icon')
  const closes = (await menu.count()) > 0 && (await p.locator('.v-overlay--active').count()) === 0
  if (closes) await menu.click()
  await show()
  await p.screenshot({ path: `${SHOTS}/${name}-390.png` })
  const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
  if (closes) await menu.click()
  await p.setViewportSize(WIDE)
  // Nothing on the client's phone runs out of the side of the page.
  if (p === anna) expect(over, `${name}: no sideways scroll at 390`).toBeLessThanOrEqual(0)
}
async function shot(p: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await p.waitForTimeout(350)
  await p.screenshot({ path: `${SHOTS}/${name}.png` })
}
/** A few statements against this run's own throwaway database. */
function db(php: string): void {
  if (!/_(e2e|test)$/.test(process.env.DB_DATABASE ?? ''))
    throw new Error('not a throwaway database')
  writeFileSync('/tmp/sw1/change.php', `<?php\nuse Illuminate\\Support\\Facades\\DB;\n${php}\n`)
  execSync(`php artisan tinker --execute="include '/tmp/sw1/change.php';"`, {
    cwd: fileURLToPath(new URL('../../../api', import.meta.url)),
    env: { ...process.env, APP_ENV: 'local' },
    stdio: 'ignore',
  })
}

test.beforeAll(async ({ browser, request }) => {
  // The AI flag is on in this database only: Settings shows the month's figure to an admin.
  db(`\\Laravel\\Pennant\\Feature::activate('ai_enabled');
$n = DB::table('handoff_briefs')->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')
    ->join('users', 'users.id', '=', 'creators.user_id')
    ->join('campaign_assignments', 'campaign_assignments.id', '=', 'handoff_briefs.assignment_id')
    ->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
    ->where('creators.display_name', 'like', 'Nora%')
    ->first(['campaign_assignments.ulid as assignment', 'campaign_assignments.campaign_id as campaign', 'wave_creators.ulid as slot', 'users.email as email']);
file_put_contents('/tmp/sw1/more.json', json_encode(['campaign' => DB::table('campaigns')->where('id', $n->campaign)->value('ulid'),
    'nora' => ['assignment' => $n->assignment, 'slot' => $n->slot, 'email' => $n->email]]));`)
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  ada = await person(browser, {})
  anna = await person(browser, { baseURL: PORTAL })
  await signInAgency(ada, ADA)
  // After a failure (SW1_LOOSE only) a new worker is another person of the client: an address gets one code in a short while.
  const who = ['anna', 'ben'][Math.min(test.info().workerIndex, 1)]
  await signInThroughPage(anna, request, ids().key, `${who}@client.example.test`)
})
test.afterAll(async ({ request }) => {
  for (const c of contexts) await c.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test("C3: the month's AI figure stands in Settings", async () => {
  await ada.goto('/settings')
  await expect(ada.locator(T('settings-ai-used'))).toContainText('Used this month: $', {
    timeout: 30_000,
  })
  await shots(ada, 'c3-settings', T('settings-ai'))
})

test('C4: a script ready to send says so, and its button opens the same dialog', async () => {
  await ada.goto(wavePath(ids().wave1, 'strategy/scripts'))
  const ivana = ada.locator(T0('rail-creator-'), { hasText: 'Ivana' }).first()
  await expect(ivana).toBeVisible({ timeout: 30_000 })
  await ivana.locator(T0('rail-script-')).first().click()
  await expect(ada.locator(T('script-handoff-chip'))).toHaveText('Ready to send to the creator')
  await expect(ada.locator(T('script-handoff-send'))).toContainText('Send brief to Ivana')
  await shots(ada, 'c4-ready', T('script-handoff'))
  await ada.locator(T('script-handoff-send')).click()
  await expect(ada.locator(`${T('handoff-who')}, ${T('handoff-untold')}`)).toHaveCount(1)
  await shots(ada, 'c4-dialog')
  await ada.locator(T('handoff-cancel')).click()
})

test('C4: after the brief is sent the script says where it stands', async () => {
  const oskar = ada.locator(T0('rail-creator-'), { hasText: 'Oskar' }).first()
  await oskar.locator(T0('rail-script-')).first().click()
  await expect(ada.locator(T('script-handoff'))).toHaveAttribute('data-handoff', /sent|viewed/, {
    timeout: 20_000,
  })
  await expect(ada.locator(T('script-handoff-send'))).toHaveCount(0)
  await shots(ada, 'c4-sent', T('script-handoff'))
})

test('C7 and C9: Nora films one clip again, on her phone; the agency sees the note and the earlier clip', async ({
  browser,
}) => {
  const phone = await person(browser, { viewport: PHONE, hasTouch: true, isMobile: true })
  await signInMain(phone, more().nora.email)
  await phone.goto(`/creator/assignments/${more().nora.assignment}/brief`)
  const again = phone.locator('[data-testid^="footage-slot-"][data-state="refilm_asked"]').first()
  await expect(again).toBeVisible({ timeout: 30_000 })
  const id = (await again.getAttribute('data-testid'))!
  const [chooser] = await Promise.all([
    phone.waitForEvent('filechooser'),
    again.locator('[data-testid^="footage-lane-choose-"]').first().click(),
  ])
  await chooser.setFiles(`${MEDIA}pl63-clip-a.mp4`)
  await expect(phone.getByTestId(id)).toHaveAttribute('data-state', 'uploaded', { timeout: 60_000 })
  await phone.getByTestId('creator-footage-submit').click()
  await expect(phone.getByTestId('creator-footage-confirm-title')).toHaveText('Send 1 new clip?')
  await shot(phone, 'c7-one-clip-390')
  await phone.getByTestId('creator-footage-confirm-submit').click()
  await expect(phone.getByTestId('creator-footage-done-count')).toBeVisible({ timeout: 30_000 })
  await shot(phone, 'c7-one-done-390')
  await phone.getByTestId('creator-footage-done-close').click()

  await ada.goto(wavePath(ids().wave1, 'strategy/scripts'))
  const nora = ada.locator(T0('rail-creator-'), { hasText: 'Nora' }).first()
  await nora.locator(T0('rail-script-')).first().click({ timeout: 30_000 })
  await expect(ada.locator(T('script-footage-review'))).toBeVisible({ timeout: 20_000 })
  // C10: her jobs were waiting for this clip.
  await expect(ada.locator(T0('editing-state-')).first()).toContainText('Waiting for a new clip')
  await shots(ada, 'c8-review-footage', T('script-handoff'))
  await ada.locator(T('script-footage-review')).click()
  const refilmed = ada.locator(T0('footage-refilmed-note-')).first()
  await expect(refilmed).toContainText('One more take of the first hook', { timeout: 20_000 })
  await expect(ada.locator(T0('footage-file-refilmed-')).first()).toHaveText(/Re-filmed/)
  await shots(ada, 'c9-refilmed', T0('footage-refilmed-note-'))
  await ada.locator(T0('footage-earlier-play-')).first().click()
  await expect(ada.locator(T0('footage-earlier-video-')).first()).toBeVisible({ timeout: 20_000 })
  await expect
    .poll(
      () =>
        ada
          .locator(T0('footage-earlier-video-'))
          .first()
          .evaluate((v) => (v as HTMLVideoElement).videoWidth),
      { timeout: 20_000 },
    )
    .toBeGreaterThan(0)
  await shots(ada, 'c9-earlier-plays', T0('footage-earlier-video-'))
})

test('C10: approved, the script and the creator card say where the editing is', async () => {
  const base = `/api/v1/agencies/${ids().agency}/brands/${ids().bolt}/waves/${ids().wave1}/strategy/creators/${more().nora.slot}/footage`
  const status = await ada.evaluate(async (base) => {
    const got = (await (await fetch(base, { headers: { Accept: 'application/json' } })).json()) as {
      data: { slots: { video: { clip: { id: string } | null; state?: string } | null }[] }
    }
    const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
    const out: number[] = []
    for (const s of got.data.slots) {
      if (!s.video?.clip) continue
      const r = await fetch(`${base}/clips/${s.video.clip.id}/approve`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-XSRF-TOKEN': decodeURIComponent(token?.slice('XSRF-TOKEN='.length) ?? ''),
        },
      })
      out.push(r.status)
    }
    return out
  }, base)
  expect(status).toContain(200)
  await ada.goto(wavePath(ids().wave1, 'strategy/scripts'))
  const nora = ada.locator(T0('rail-creator-'), { hasText: 'Nora' }).first()
  await nora.locator(T0('rail-script-')).first().click({ timeout: 30_000 })
  await expect(ada.locator(T0('editing-state-')).first()).toContainText('In the open pool', {
    timeout: 20_000,
  })
  await shots(ada, 'c10-script', T('script-handoff'))
  await ada.goto(wavePath(ids().wave1, 'strategy/creators'))
  const card = ada.locator(T(`creator-card-${more().nora.slot}`))
  await expect(card.locator(T0('creator-editing-')).first()).toContainText('In the open pool', {
    timeout: 30_000,
  })
  await shots(ada, 'c10-card', T(`creator-editing-${more().nora.slot}`))
  await card.locator(T('editing-state-open')).first().click()
  await expect(ada).toHaveURL(/\/editing$/)
  await expect(ada.locator('label[for="wave-editing-due-days"]')).toBeVisible({ timeout: 20_000 })
  await shots(ada, 'due-days-label', 'label[for="wave-editing-due-days"]')
})

test('C11: the editor claims with one word, in the list and on the job', async ({ browser }) => {
  const edna = await person(browser, {})
  await signInMain(edna, EDNA)
  await edna.goto('/editor/pool')
  const claim = edna.locator(T0('editing-claim-')).first()
  await expect(claim).toHaveText('Claim job', { timeout: 30_000 })
  await shot(edna, 'c11-pool-1440')
  const job = (await claim.getAttribute('data-test'))!.replace('editing-claim-', '')
  await edna.goto(`/editor/jobs/${job}`)
  await expect(edna.locator(T('editor-job-start'))).toHaveText('Claim job', { timeout: 30_000 })
  const tiles = edna.locator(T0('editing-clip-hidden-'))
  await expect(tiles.first()).toHaveText('Claim the job to see the clips')
  await shot(edna, 'c11-job-1440')
  await edna.setViewportSize(PHONE)
  await shot(edna, 'c11-job-390')
  await edna.setViewportSize(WIDE)
  await edna.locator(T('editor-job-start')).click()
  await expect(tiles).toHaveCount(0, { timeout: 20_000 })
  await expect(edna.locator(T0('editing-clip-play-')).first()).toBeVisible()
})

test('C6 and C12: the board card has the brief chip and says whose word it is; its detail has four parts', async () => {
  await ada.goto(`/campaigns/${more().campaign}?tab=board`)
  const chips = ada.locator(T0('board-card-brief-'))
  await expect(chips.first()).toBeVisible({ timeout: 30_000 })
  const said = (await chips.allInnerTexts()).join(' | ')
  expect(said).toMatch(/Brief sent|Acknowledged/)
  await shots(ada, 'c6-board', T0('board-card-brief-'))
  await ada.locator(T0('board-card-'), { hasText: 'Hana' }).first().click()
  await ada.locator(T('board-card-drawer-tab-detail')).click()
  const detail = ada.locator(T('board-card-drawer-wave'))
  await expect(detail).toBeVisible({ timeout: 20_000 })
  await expect(detail.locator('h3')).toContainText(['Brief', 'Footage', 'Ads from the editor'])
  await expect(detail.locator(`${T('board-card-drawer-wave-dates')} dt`)).toHaveCount(3)
  await shots(ada, 'c12-detail', T('board-card-drawer-wave'))
})

test('C13 and C14: two titled parts; the client comments and approves; a reply is marked until it is read', async () => {
  await ada.goto(wavePath(ids().review, 'deliverables'))
  await expect(ada.locator(T('deliverables-part-editor'))).toHaveText('1. From the editor', {
    timeout: 30_000,
  })
  await expect(ada.locator(T('deliverables-part-client'))).toHaveText('2. To the client')
  await expect(ada.locator(T('ads-client-approved'))).toHaveCount(0)
  await shots(ada, 'c13-parts', T('deliverables-part-editor'))
  await ada.locator(T('send-to-client-open')).click()
  await ada
    .locator(`${T0('send-to-client-job-')} input`)
    .first()
    .check()
  await ada.locator(`${T('send-to-client-name')} input`).fill('Wanda · first look')
  await ada.locator(T('send-to-client-send')).click()
  await expect(ada).toHaveURL(/\/client-batches\//, { timeout: 30_000 })
  await expect(ada.locator(T('client-batch-page'))).toContainText('Client review')
  await shots(ada, 'c13-client-review')
  const batch = new URL(ada.url()).pathname

  await anna.goto(`/b/${ids().key}/ads`)
  await expect(anna.locator(T('ads-folder-title'))).toContainText('Wanda', { timeout: 30_000 })
  await anna
    .locator(`${T('ads-cards')} .ad-card__pic`)
    .first()
    .click()
  await anna
    .locator(`${T('review-composer-input')} textarea:not(.v-textarea__sizer)`)
    .fill('Lovely. Is the price still right?')
  await anna.locator(T('review-composer-send')).click()
  await expect(anna.locator(T0('ads-comment-')).first()).toBeVisible()
  await anna.locator(T('ads-item-back')).click()
  const selects = anna.locator(T0('ads-card-decision-'))
  await expect(selects).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    await selects.nth(i).click()
    await anna.locator('.v-overlay .v-list-item', { hasText: 'Approved' }).click()
    await expect(selects.nth(i)).toContainText('Approved')
    await expect(anna.locator('.v-overlay .v-list-item')).toHaveCount(0)
  }
  await anna.locator(T('ads-submit-open')).click()
  await anna.locator(T('ads-submit-send')).click()
  await expect(anna).toHaveURL(/\/sent$/)

  // The agency answers her comment on the ad's own page.
  await ada.goto(batch)
  await ada.locator(T0('client-feedback-thread-')).first().click({ timeout: 30_000 })
  const client = ada.locator(T('client-ad-client'))
  await expect(client).toContainText('Is the price still right?', { timeout: 15_000 })
  await client.locator(T0('review-reply-open-')).first().click()
  await client
    .locator(`${T0('review-reply-input-')} textarea:not(.v-textarea__sizer)`)
    .fill('Yes, until March.')
  const replied = ada.waitForResponse(
    (r) => r.request().method() === 'POST' && /client-comments\/[^/]+\/replies$/.test(r.url()),
  )
  await client.locator(T0('review-reply-send-')).click()
  expect((await replied).status()).toBeLessThan(300)

  await anna.goto(`/b/${ids().key}`)
  const card = anna.locator(T('home-need-ad-reply'))
  await expect(card).toBeVisible({ timeout: 30_000 })
  await shots(anna, 'c14-home')
  await anna.goto(`/b/${ids().key}/ads`)
  await expect(anna.locator(T('ads-folder-title'))).toBeVisible({ timeout: 30_000 })
  await expect(anna.locator(T0('ads-card-replied-'))).toHaveCount(1)
  await expect(anna.locator(T0('ads-card-replied-'))).toHaveText(/1 comment · .+ replied/)
  await expect(anna.locator(T0('ads-card-unread-'))).toHaveCount(1)
  await shots(anna, 'c14-cards', T0('ads-card-replied-'))
  await anna.goto(`/b/${ids().key}`)
  await card.locator(T('home-need-open')).click()
  await expect(anna.getByText('Yes, until March.')).toBeVisible({ timeout: 20_000 })
  await noSignedLink(anna)
  await shots(anna, 'c14-item')
  // Read: the card has gone from Home, and the dot from the ad; "replied" stays.
  await anna.goto(`/b/${ids().key}`)
  await expect(anna.locator(T('home-heading'))).toBeVisible({ timeout: 30_000 })
  await expect(anna.locator('[data-test="home-loading"]')).toHaveCount(0)
  await anna.waitForLoadState('networkidle')
  await expect(card).toHaveCount(0)
  await anna.goto(`/b/${ids().key}/ads`)
  await expect(anna.locator(T0('ads-card-replied-'))).toHaveCount(1, { timeout: 30_000 })
  await expect(anna.locator(T0('ads-card-unread-'))).toHaveCount(0)
})

test('C15: every ad approved by the client: one green line on Deliverables, on the wave and on their Home', async () => {
  const line = /^All 3 ads approved by the client on /
  await ada.goto(wavePath(ids().review, 'deliverables'))
  await expect(ada.locator(T('ads-client-approved'))).toHaveText(line, { timeout: 30_000 })
  await shots(ada, 'c15-deliverables', T('ads-client-approved'))
  await ada.goto(wavePath(ids().review))
  await expect(ada.locator(T('ads-client-approved'))).toHaveText(line, { timeout: 30_000 })
  await shots(ada, 'c15-wave', T('ads-client-approved'))
  await anna.goto(`/b/${ids().key}`)
  const box = anna.locator(T(`home-approved-${ids().review}`))
  await expect(box.locator(T('home-approved-line'))).toBeVisible({ timeout: 30_000 })
  await shots(anna, 'c15-home', T(`home-approved-${ids().review}`))
  const file = anna.waitForEvent('download')
  await box.locator('button').first().click()
  expect((await file).suggestedFilename()).toMatch(/\.mp4$/)
})

test('C1: the agency answers a questionnaire comment; Home opens that very question, and the mark goes', async () => {
  await anna.goto(`/b/${ids().key}/questionnaire`)
  const mine = anna.locator(T('cv-qt')).nth(1)
  await mine.locator(T('cv-qt-toggle')).click({ timeout: 30_000 })
  await mine.locator(T('cv-composer-input')).first().fill('Do you mean this year or last year?')
  await mine.locator(T('cv-composer-send')).first().click()
  await expect(mine.locator(T('cv-qt-body'))).toContainText('Do you mean this year')
  await ada.goto(`/brands/${ids().bolt}/questionnaire`)
  const hers = ada.locator(T('cv-qt'), { hasText: '1' }).first()
  await hers.locator(T('cv-qt-toggle')).click({ timeout: 30_000 })
  await expect(hers).toContainText('Do you mean this year', { timeout: 15_000 })
  await hers.locator(T('cv-thread-reply')).first().click()
  await hers.locator(T('cv-reply-input')).fill('This year, please.')
  await hers.locator(T('cv-reply-send')).click()
  await expect(hers).toContainText('This year, please.')

  await anna.goto(`/b/${ids().key}`)
  const card = anna.locator(T('home-need-question-reply'))
  await expect(card).toBeVisible({ timeout: 30_000 })
  await expect(anna.locator(T('home-questionnaire-mark')).first()).toBeVisible()
  await shots(anna, 'c1-home')
  await card.locator(T('home-need-open')).click()
  await expect(anna).toHaveURL(/questionnaire\/[a-z-]+\?question=/)
  await expect(anna.getByText('This year, please.')).toBeInViewport({ timeout: 20_000 })
  await shots(anna, 'c1-question')
  await anna.goto(`/b/${ids().key}`)
  await expect(anna.locator(T('home-needs'))).toBeVisible({ timeout: 30_000 })
  await anna.waitForLoadState('networkidle')
  await expect(card).toHaveCount(0)
  await expect(anna.locator(T('home-questionnaire-mark'))).toHaveCount(0)
})

test('C2: a concept sent again says who updated it and when, and marks the field that changed', async () => {
  await ada.goto(wavePath(ids().wave1, 'strategy/concepts'))
  const card = ada.locator(T0('concept-card-'), { hasText: CONCEPT }).first()
  await card.locator(T('concept-menu')).click({ timeout: 30_000 })
  await ada.locator(T('concept-menu-edit')).click()
  await ada
    .locator(`${T('concept-field-hook')} textarea:not(.v-textarea__sizer)`)
    .fill('Dinner is late. The bag is not.')
  await ada.locator(T('concept-dialog-save')).click()
  await expect(ada.locator(T('concept-dialog'))).toHaveCount(0, { timeout: 20_000 })
  await card.locator(T('concept-send')).click()
  const confirm = ada.locator('.v-dialog .v-btn--variant-flat').last()
  if (await confirm.isVisible().catch(() => false)) await confirm.click()
  await expect(card.locator(T('concept-send'))).toHaveCount(0, { timeout: 20_000 })

  await anna.goto(`/b/${ids().key}/w/${ids().wave1}`)
  await anna.locator(T('cv-tab-concepts')).click({ timeout: 30_000 })
  const theirs = anna.locator(T('cv-concept'), { hasText: CONCEPT })
  await expect(theirs.locator(T('cv-concept-updated'))).toHaveText(/^Updated by .+ on .+/, {
    timeout: 20_000,
  })
  await expect(theirs.locator(T('cv-changed-hook'))).toBeVisible()
  // Only what changed is marked, and no other concept says so.
  await expect(theirs.locator(T0('cv-changed-'))).toHaveCount(1)
  await expect(anna.locator(T('cv-concept-updated'))).toHaveCount(1)
  await shots(anna, 'c2-concept', T('cv-concept-updated'))
})
