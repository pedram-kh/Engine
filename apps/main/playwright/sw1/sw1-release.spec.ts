import { execSync } from 'node:child_process'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test'

import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, STAFF, signInAgency, signInMain } from '../pl71/kit'
import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'

/**
 * Staging walk build, Part 4 (2026-12-21): an editing job waits for the agency. Two people on the real API: the job made when Ada
 * approves the footage is not there for Edna the editor, on any page, until Ada releases it or assigns her. And, at the end, the small
 * "Language" label of the client's phone header. One serial story on the walk world; run ALONE, like `sw1-screens`.
 */
interface Ids {
  agency: string
  bolt: string
  wave1: string
  key: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/sw1/ids.json', 'utf8')) as Ids
const MAIN = 'http://127.0.0.1:5173'
const PORTAL = 'http://portal.localhost:5175'
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const SHOTS = process.env.SW1_SHOTS ?? 'test-results/sw1-shots'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const wavePath = (rest: string): string => `/brands/${ids().bolt}/waves/${ids().wave1}/${rest}`
const WIDE = { width: 1440, height: 900 }
const PHONE = { width: 390, height: 844 }
const ZUZANA = 'zuzana@pl32-walk.local'

test.describe.configure({ mode: 'serial' })
const contexts: BrowserContext[] = []
let ada: Page
let edna: Page
let world: { assignment: string; slot: string }
let job = ''

async function person(browser: Browser, over: object = {}): Promise<Page> {
  const ctx = await browser.newContext({ baseURL: MAIN, viewport: WIDE, ...over })
  contexts.push(ctx)
  return ctx.newPage()
}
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
  if (closes) await menu.click()
  await p.setViewportSize(WIDE)
}
/** A few statements against this run's own throwaway database; what they echo as JSON comes back. */
function db<R>(php: string): R {
  if (!/_(e2e|test)$/.test(process.env.DB_DATABASE ?? ''))
    throw new Error('not a throwaway database')
  writeFileSync(
    '/tmp/sw1/release.php',
    `<?php\nuse Illuminate\\Support\\Facades\\DB;\n$out = null;\n${php}\nfile_put_contents('/tmp/sw1/release.json', json_encode($out));\n`,
  )
  execSync(`php artisan tinker --execute="include '/tmp/sw1/release.php';"`, {
    cwd: fileURLToPath(new URL('../../../api', import.meta.url)),
    env: { ...process.env, APP_ENV: 'local' },
    stdio: 'ignore',
  })
  return JSON.parse(readFileSync('/tmp/sw1/release.json', 'utf8')) as R
}
/** Nora's two jobs, as they would be if nobody had given them out yet. */
const holdNoras = (): string[] =>
  db<
    string[]
  >(`$q = fn () => DB::table('editing_jobs')->whereIn('brief_id', DB::table('handoff_briefs')
    ->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')->where('creators.display_name', 'like', 'Nora%')->pluck('handoff_briefs.id'));
$q()->update(['state' => 'ready', 'held_at' => now(), 'released_at' => null, 'released_by_user_id' => null, 'editor_user_id' => null,
    'assigned_at' => null, 'assignment_source' => null, 'started_at' => null]);
$out = $q()->orderBy('id')->pluck('ulid')->all();`)

test.beforeAll(async ({ browser, request }) => {
  // The wave's editing settings are as a new wave has them: nothing filled in.
  world =
    db(`DB::table('wave_editing_settings')->where('wave_id', DB::table('waves')->where('name', 'Scripts Wave 1')->value('id'))->delete();
$b = DB::table('handoff_briefs')->join('creators', 'creators.id', '=', 'handoff_briefs.creator_id')->join('users', 'users.id', '=', 'creators.user_id')
    ->join('campaign_assignments', 'campaign_assignments.id', '=', 'handoff_briefs.assignment_id')->join('wave_creators', 'wave_creators.id', '=', 'handoff_briefs.wave_creator_id')
    ->where('users.email', '${ZUZANA}')->first(['campaign_assignments.ulid as assignment', 'wave_creators.ulid as slot']);
$out = ['assignment' => $b->assignment, 'slot' => $b->slot];`)
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  ada = await person(browser)
  edna = await person(browser)
  await signInAgency(ada, ADA)
  await signInMain(edna, EDNA)
})
test.afterAll(async ({ request }) => {
  for (const c of contexts) await c.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('the footage is approved: the script and the creator card say "Waiting for release"', async ({
  browser,
}) => {
  const phone = await person(browser, { viewport: PHONE, hasTouch: true, isMobile: true })
  await signInMain(phone, ZUZANA)
  await phone.goto(`/creator/assignments/${world.assignment}/brief`)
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
  await phone.getByTestId('creator-footage-confirm-submit').click()
  await expect(phone.getByTestId('creator-footage-done-count')).toBeVisible({ timeout: 30_000 })

  const base = `/api/v1/agencies/${ids().agency}/brands/${ids().bolt}/waves/${ids().wave1}/strategy/creators/${world.slot}/footage`
  const status = await ada.evaluate(async (base) => {
    const got = (await (await fetch(base, { headers: { Accept: 'application/json' } })).json()) as {
      data: { slots: { video: { clip: { id: string } | null } | null }[] }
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

  await ada.goto(wavePath('strategy/scripts'))
  const rail = ada.locator(T0('rail-creator-'), { hasText: 'Zuzana' }).first()
  await rail.locator(T0('rail-script-')).first().click({ timeout: 30_000 })
  const line = ada.locator(T0('editing-state-')).first()
  await expect(line).toContainText('Waiting for release', { timeout: 20_000 })
  await shots(ada, 'p4-script', T('script-handoff'))
  await ada.goto(wavePath('strategy/creators'))
  await expect(ada.locator(T(`creator-editing-${world.slot}`))).toContainText(
    'Waiting for release',
    { timeout: 30_000 },
  )
  await shots(ada, 'p4-card', T(`creator-editing-${world.slot}`))
})

test('the wave says what waits, and its Editing page has the held job first', async () => {
  await ada.goto(wavePath('progress'))
  const next = ada.locator(T('progress-next'))
  // This wave has much to do: the line stands among the ones behind "+ n more".
  await next.locator(T('progress-next-more')).click({ timeout: 30_000 })
  await expect(next).toContainText('1 editing job is waiting for you.')
  await shots(ada, 'p4-progress', T('progress-next'))
  await ada.goto(wavePath('editing'))
  const row = ada.locator(T0('held-job-')).first()
  await expect(row).toContainText('Zuzana', { timeout: 30_000 })
  job = (await row.getAttribute('data-test'))!.replace('held-job-', '')
  await expect(ada.locator(T(`wave-editing-job-${job}`))).toHaveCount(0)
  await expect(ada.locator(T0('wave-editing-job-editor-')).first()).toBeVisible()
  await shots(ada, 'p4-held', T('held-jobs'))
})

test('the editor finds no trace of it: not in the pool, not at its address, not in the deliverables', async () => {
  await edna.goto('/editor/pool')
  await expect(
    edna.locator(`${T('editing-pool-empty')}, ${T0('editing-pool-row-')}`).first(),
  ).toBeVisible({ timeout: 30_000 })
  await expect(edna.locator(T(`editing-pool-row-${job}`))).toHaveCount(0)
  const answer = edna.waitForResponse((r) => r.url().endsWith(`/editing/jobs/${job}`))
  await edna.goto(`/editor/jobs/${job}`)
  expect((await answer).status()).toBe(404)
  await expect(edna.locator(T('editor-job-start'))).toHaveCount(0)
  await edna.goto('/editor/deliverables')
  await expect(edna.locator(T('editor-deliverables-page'))).toBeVisible({ timeout: 30_000 })
  await edna.waitForLoadState('networkidle')
  await expect(edna.getByText('Zuzana')).toHaveCount(0)
})

test('staff see it, and who may release it', async ({ browser }) => {
  const sam = await person(browser)
  await signInAgency(sam, STAFF)
  await sam.goto(wavePath('editing'))
  await expect(sam.locator(T(`held-job-release-${job}`))).toBeDisabled({ timeout: 30_000 })
  await expect(sam.locator(T('held-jobs-staff'))).toHaveText('An admin or a manager does this.')
  await shots(sam, 'p4-staff', T('held-jobs'))
})

test('empty settings: one warning, with the way to fill them in; released anyway, the editor claims it', async () => {
  await ada.locator(T(`held-job-release-${job}`)).click()
  await expect(ada.locator(T('held-jobs-empty-settings'))).toBeVisible()
  await shots(ada, 'p4-warning')
  await ada.locator(T('held-jobs-open-settings')).click()
  await expect(ada.locator(T('confirm-ok'))).toHaveCount(0)
  await expect(ada.locator(T('wave-editing-ratio-9:16'))).toBeInViewport({ timeout: 10_000 })
  await ada.locator(T(`held-job-release-${job}`)).click()
  await ada.locator(T('confirm-ok')).click()
  await expect(ada.locator(T('wave-editing-notice'))).toHaveText('1 job is now in the pool.')
  await expect(ada.locator(T('held-jobs'))).toHaveCount(0)
  await expect(ada.locator(T(`wave-editing-job-editor-${job}`))).toHaveText('In the open pool')
  await shots(ada, 'p4-released', T('wave-editing-notice'))

  await edna.goto('/editor/pool')
  const claimed = edna.waitForResponse((r) => r.url().endsWith(`/jobs/${job}/claim`))
  await edna.locator(T(`editing-claim-${job}`)).click({ timeout: 30_000 })
  expect((await claimed).status()).toBe(200)
  await edna.goto(`/editor/jobs/${job}`)
  await expect(edna.locator(T0('editing-clip-play-')).first()).toBeVisible({ timeout: 30_000 })
})

test('Assign gives a held job to one editor without the pool', async () => {
  const [first, second] = holdNoras()
  await ada.goto(wavePath('editing'))
  await ada.locator(T(`held-job-open-${first}`)).click({ timeout: 30_000 })
  await expect(ada.locator(T('editing-job-panel-held'))).toBeVisible({ timeout: 20_000 })
  await shots(ada, 'p4-assign')
  // On a phone the window's close button is inside the window, whatever the length of the name.
  await ada.setViewportSize(PHONE)
  await expect(ada.locator(T('editing-job-panel-close'))).toBeInViewport({ ratio: 1 })
  const inside = await ada.evaluate(() => {
    const r = (s: string) => document.querySelector(s)!.getBoundingClientRect()
    return (
      r('[data-test="editing-job-panel"]').right - r('[data-test="editing-job-panel-close"]').right
    )
  })
  expect(inside).toBeGreaterThanOrEqual(0)
  await ada.setViewportSize(WIDE)
  await ada.locator(T('editing-job-panel-editor')).click()
  await ada.locator('.v-overlay .v-list-item', { hasText: 'Edna' }).click()
  await ada.locator(T('editing-job-panel-assign-btn')).click()
  await expect(ada.locator(T('editing-job-panel-done'))).toBeVisible({ timeout: 20_000 })
  await expect(ada.locator(T('editing-job-panel-held'))).toHaveCount(0)
  await ada.locator(T('editing-job-panel-close')).click()
  await expect(ada.locator(T(`wave-editing-job-editor-${first}`))).toContainText('Edna')
  await expect(ada.locator(T(`held-job-${second}`))).toBeVisible()
  await edna.goto(`/editor/jobs/${first}`)
  await expect(edna.locator(T0('editing-clip-play-')).first()).toBeVisible({ timeout: 30_000 })
  await edna.goto('/editor/pool')
  await expect(edna.locator(T('editor-pool-page'))).toBeVisible()
  await edna.waitForLoadState('networkidle')
  await expect(edna.locator(T(`editing-pool-row-${second}`))).toHaveCount(0)
})

test('"Release all" asks once and gives out what is on the screen', async () => {
  const noras = holdNoras()
  expect(noras).toHaveLength(2)
  await ada.goto(wavePath('editing'))
  await ada.locator(T('held-jobs-release-all')).click({ timeout: 30_000 })
  await expect(ada.getByText('Release 2 jobs to the pool?')).toBeVisible()
  await shots(ada, 'p4-release-all')
  await ada.locator(T('confirm-ok')).click()
  await expect(ada.locator(T('wave-editing-notice'))).toHaveText('2 jobs are now in the pool.')
  await edna.goto('/editor/pool')
  for (const id of noras)
    await expect(edna.locator(T(`editing-claim-${id}`))).toBeVisible({ timeout: 30_000 })
})

test('the "Language" label of the client header is whole, on a phone and on a desktop', async ({
  browser,
  request,
}) => {
  const anna = await person(browser, { baseURL: PORTAL })
  await signInThroughPage(anna, request, ids().key, 'anna@client.example.test')
  await expect(anna.locator(T('home-heading'))).toBeVisible({ timeout: 30_000 })
  for (const size of [PHONE, WIDE]) {
    await anna.setViewportSize(size)
    const seen = await anna.evaluate(() => {
      const box = (s: string) => document.querySelector(s)!.getBoundingClientRect()
      const label = box('[data-test="portal-language"] .v-field-label--floating')
      const field = document.querySelector('[data-test="portal-language"] .v-field')!
      const nav = box('.portal-header__nav')
      return {
        height: label.height,
        above: label.top - box('.portal-header').top,
        // Side by side on a desktop; one under the other on a phone.
        free: nav.bottom <= label.top - 1 || nav.right <= label.left,
        fill: getComputedStyle(field).backgroundColor,
      }
    })
    expect(seen.height).toBeGreaterThan(8)
    expect(seen.above).toBeGreaterThan(0)
    expect(seen.free, `${size.width}: the tabs end before the label begins`).toBe(true)
    // One colour behind the whole word: a filled box coloured its lower half.
    expect(seen.fill).toBe('rgba(0, 0, 0, 0)')
  }
  await shots(anna, 'p4-language')
})
