import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Locator, Page, Route } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import {
  ADA,
  EDNA,
  ELI,
  MANAGER,
  playsUnlinked,
  signInAgency,
  signInMain,
  thumbnailsDrawn,
} from '../pl71/kit'

/**
 * PL-7.2 — final ads in a real browser, against the real API, a real object store (MinIO) and the seeded walk world (`pl72_e2e`):
 *   - Edna uploads a final ad on Hana's job (no file yet); the store refuses the first PUTs, the card offers Resume, Resume finishes;
 *   - the thumbnail the browser made is shown; a second version becomes V2 and current;
 *   - with every ad uploaded Submit is enabled; after submit the page is read only ("In review"), also after a reload;
 *   - the agency (Max, manager) sees the wave's deliverables with Hana's 3/3 and nothing to change; the editor's deliverables say
 *     read only;
 *   - Eli (editor of another job) is refused Hana's upload page, and opens his own job's page (control).
 * Walk fixes:
 *   - B2: two sessions. Ada's board stays open (no reload) while Edna gives back Hana's job: the card leaves In edits by the
 *     board's own refresh; Edna claims it again and the card comes back to In edits, again without a reload;
 *   - B1: the questions panel opens its tall side panel and closes it, on the editor's job page and in the agency's Manage
 *     dialog, and both sides show the same thread;
 *   - B3: the editor's deliverables answer holds only the editor's own jobs, with the wave's totals; the agency's holds all (control).
 * Run ALONE: `pnpm exec playwright test --config playwright.pl72.config.ts playwright/pl72/pl72-ads.spec.ts`.
 */

interface Ids {
  hanaJob: string
  danaJob: string
  filipJob: string
  brand: string
  wave: string
  campaign: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/pl72/ids.json', 'utf8')) as Ids
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const PORTRAIT = `${MEDIA}pl72-ad-portrait-18s.mp4`
const LANDSCAPE = `${MEDIA}pl72-ad-landscape-8s.mp4`
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`

test.describe.configure({ mode: 'serial' })

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

async function cardIds(page: Page): Promise<string[]> {
  await expect(page.locator(T('editor-upload-cards'))).toBeVisible({ timeout: 30_000 })
  return page
    .locator(T0('ad-card-'))
    .evaluateAll((els) =>
      els.map((e) => (e.getAttribute('data-test') ?? '').slice('ad-card-'.length)),
    )
}

async function uploaded(page: Page, adId: string, versions: number): Promise<void> {
  const card = page.locator(T(`ad-card-${adId}`))
  await expect(card.locator(T0('ad-version-play-'))).toHaveCount(versions, { timeout: 90_000 })
  await expect(page.locator(T(`ad-progress-${adId}`))).toHaveCount(0, { timeout: 90_000 })
}

/** The board's column with this name (exact), on the campaign page's Board tab. */
function column(page: Page, name: string): Locator {
  return page.locator('.board-column').filter({
    has: page.locator('[data-test^="board-column-name-"]', {
      hasText: new RegExp(`^\\s*${name.replace(/[/]/g, '\\/')}\\s*$`),
    }),
  })
}

test('walk fix B2: with the board open, a give-back and a claim move Hana’s card without a reload', async ({
  page,
  browser,
}) => {
  test.setTimeout(180_000)
  const { hanaJob, campaign } = ids()
  const board = await (await browser.newContext()).newPage()
  await signInAgency(board, ADA)
  await board.goto(`/campaigns/${campaign}`)
  await board.locator(T('tab-board')).click()
  await expect(board.locator(T('board-view'))).toBeVisible()
  const hanaIn = (name: string): Locator =>
    column(board, name).locator(T0('board-card-name-'), { hasText: 'Hana Horváthová' })
  await expect(hanaIn('In edits')).toHaveCount(1, { timeout: 30_000 })
  // the board is never reloaded from here on: a navigation would make this check meaningless
  let navigations = 0
  board.on('framenavigated', (f) => {
    if (f === board.mainFrame()) navigations++
  })

  await signInMain(page, EDNA)
  await page.goto(`/editor/jobs/${hanaJob}`)
  await page.locator(T('editor-job-release')).click()
  await expect(page).toHaveURL(/\/editor\/jobs$/)
  // the board's own refresh (every 30 s) brings the move
  await expect(hanaIn('Submitted / in review')).toHaveCount(1, { timeout: 45_000 })
  await expect(hanaIn('In edits')).toHaveCount(0)

  await page.goto('/editor/pool')
  await page.locator(T(`editing-claim-${hanaJob}`)).click()
  await expect(page).toHaveURL(new RegExp(`/editor/jobs/${hanaJob}$`))
  await expect(hanaIn('In edits')).toHaveCount(1, { timeout: 45_000 })
  await expect(hanaIn('Submitted / in review')).toHaveCount(0)
  expect(navigations).toBe(0)
  await board.context().close()
})

test('an editor uploads with a dropped connection and Resume, gets a thumbnail, a second version, and submits; then it is locked', async ({
  page,
}) => {
  const { hanaJob } = ids()
  await signInMain(page, EDNA)
  await page.goto(`/editor/jobs/${hanaJob}/upload`)
  const ads = await cardIds(page)
  expect(ads).toHaveLength(3)
  await expect(page.locator(T('editor-upload-submit'))).toBeDisabled()
  await expect(page.locator(T('editor-upload-submit-why'))).toBeVisible()

  // the store refuses every PUT until it is let through again
  let refused = 0
  const refuse = (route: Route): Promise<void> => {
    if (route.request().method() === 'PUT') {
      refused++
      return route.abort('connectionreset')
    }
    return route.continue()
  }
  const store = (url: URL): boolean => url.port === '9000' || url.port === '9212'
  await page.route(store, refuse)
  await page.locator(T(`ad-input-${ads[0]}`)).setInputFiles(PORTRAIT)
  await expect(page.locator(T(`ad-resume-${ads[0]}`))).toBeVisible({ timeout: 90_000 })
  expect(refused).toBeGreaterThan(0)
  await expect(page.locator(T0('ad-version-play-'))).toHaveCount(0)
  await page.unroute(store, refuse)
  await page.locator(T(`ad-resume-${ads[0]}`)).click()
  await uploaded(page, ads[0], 1)

  // the thumbnail the browser made is shown (a loaded picture, not the placeholder)
  await thumbnailsDrawn(page, T(`ad-card-${ads[0]}`))
  // PL-8X (tech-debt 189): the card's own player plays, and its link is not in the page.
  await page.locator(T(`ad-play-${ads[0]}`)).click()
  await playsUnlinked(page, T(`ad-video-${ads[0]}`))

  // a second version becomes V2 and current
  await page.locator(T(`ad-input-${ads[0]}`)).setInputFiles(LANDSCAPE)
  await uploaded(page, ads[0], 2)
  await expect(page.locator(`${T(`ad-card-${ads[0]}`)} ${T('ad-version-current')}`)).toHaveCount(1)
  await expect(page.locator(T(`ad-spec-${ads[0]}`))).toContainText('outside')

  for (const id of ads.slice(1)) {
    await page.locator(T(`ad-input-${id}`)).setInputFiles(PORTRAIT)
    await uploaded(page, id, 1)
  }
  // before submit the page takes files (control for the lock below)
  await expect(page.locator(T0('ad-input-'))).toHaveCount(3)
  await expect(page.locator(T('editor-upload-submit'))).toBeEnabled()
  await page.locator(T('editor-upload-submit')).click()
  await page.locator(T('editor-upload-confirm-send')).click()
  await expect(page.locator(T('editor-upload-in-review'))).toBeVisible({ timeout: 30_000 })
  await expect(page.locator(T0('ad-input-'))).toHaveCount(0)
  await expect(page.locator(T('editor-upload-submit'))).toHaveCount(0)

  await page.reload()
  await cardIds(page)
  await expect(page.locator(T0('ad-input-'))).toHaveCount(0)
  await expect(page.locator(T0('ad-new-version-'))).toHaveCount(0)
})

test('the agency sees the deliverables with nothing to change; the editor sees them read only', async ({
  page,
  browser,
}) => {
  const { brand, wave, hanaJob } = ids()
  await signInAgency(page, MANAGER)
  await page.goto(`/brands/${brand}/waves/${wave}/deliverables`)
  await expect(page.locator(T('deliverables-counts'))).toBeVisible({ timeout: 30_000 })
  await expect(page.locator(T(`deliverables-job-count-${hanaJob}`))).toContainText('3/3')
  await expect(page.locator(T('deliverables-ready'))).toContainText('Not yet')
  await expect(page.locator(T0('deliverables-play-')).first()).toBeVisible()
  await expect(page.locator('input[type="file"]')).toHaveCount(0)
  // PL-8X (tech-debt 189): the thumbnails are drawn and the player plays; no signed link in the page at any moment.
  await thumbnailsDrawn(page, T('wave-deliverables-page'))
  await page.locator(T0('deliverables-play-')).first().click()
  await playsUnlinked(page, `${T('deliverables-player')} video`)
  await page.goto(`/brands/${brand}/waves/${wave}/editing`)
  await thumbnailsDrawn(page, T('wave-editing-page'))

  const ctx = await browser.newContext()
  const editor = await ctx.newPage()
  await signInMain(editor, EDNA)
  await editor.goto('/editor/deliverables')
  await expect(editor.locator(T('deliverables-counts'))).toBeVisible({ timeout: 30_000 })
  await expect(editor.locator(T('deliverables-read-only'))).toBeVisible()
  await expect(editor.locator(T(`deliverables-job-count-${hanaJob}`))).toContainText('3/3')
  await thumbnailsDrawn(editor, 'body')
  // The editor's list, and a clip on the job page.
  await editor.goto('/editor/jobs')
  await thumbnailsDrawn(editor, 'body')
  await editor.goto(`/editor/jobs/${hanaJob}`)
  const clip = editor.locator(T0('editing-clip-play-')).first()
  await expect(clip).toBeVisible({ timeout: 30_000 })
  const clipId = ((await clip.getAttribute('data-test')) ?? '').slice('editing-clip-play-'.length)
  await clip.click()
  await playsUnlinked(editor, T(`editing-clip-video-${clipId}`))
  await ctx.close()
})

test('an editor of another job is refused the upload page; his own job opens (control)', async ({
  page,
}) => {
  const { hanaJob, danaJob } = ids()
  await signInMain(page, ELI)
  await page.goto(`/editor/jobs/${danaJob}/upload`)
  expect(await cardIds(page)).toHaveLength(3)
  await expect(page.locator(T0('ad-changed-'))).toHaveCount(1)

  await page.goto(`/editor/jobs/${hanaJob}/upload`)
  await expect(page.locator(T('editor-upload-missing'))).toBeVisible({ timeout: 30_000 })
  await expect(page.locator(T0('ad-card-'))).toHaveCount(0)
})

test('walk fix B1: the questions panel opens and closes its side panel on both sides, with the same thread', async ({
  page,
  browser,
}) => {
  const { filipJob, brand, wave } = ids()
  const text = `B1 e2e ${Date.now()}`
  await signInMain(page, EDNA)
  await page.goto(`/editor/jobs/${filipJob}`)
  const panel = page.locator(T('questions-panel'))
  await expect(panel.locator(T('notes-chip'))).toHaveText('Shared with the agency', {
    timeout: 30_000,
  })
  await panel.locator('textarea').first().fill(text)
  await panel.locator(T('editing-thread-send')).click()
  await expect(panel.getByText(text)).toBeVisible()
  await panel.locator(T('notes-expand')).click()
  const sheet = page.locator(T('questions-sheet'))
  await expect(sheet.getByText(text)).toBeVisible()
  await sheet.locator(T('notes-sheet-toggle')).click()
  await expect(sheet).toHaveCount(0)
  await expect(panel.getByText(text)).toBeVisible()

  const agency = await (await browser.newContext()).newPage()
  await signInAgency(agency, ADA)
  await agency.goto(`/brands/${brand}/waves/${wave}/editing`)
  await agency.locator(T(`wave-editing-open-${filipJob}`)).click()
  const dialogPanel = agency.locator(`${T('editing-job-panel')} ${T('questions-panel')}`)
  await expect(dialogPanel.locator(T('notes-chip'))).toHaveText('Shared with the editor', {
    timeout: 30_000,
  })
  await expect(dialogPanel.getByText(text)).toBeVisible()
  await dialogPanel.locator(T('notes-expand')).click()
  const agencySheet = agency.locator(T('questions-sheet'))
  await expect(agencySheet.getByText(text)).toBeVisible()
  // the side panel is the window's height, not held inside the dialog
  const box = await agencySheet.boundingBox()
  const winH = await agency.evaluate(() => window.innerHeight)
  expect(box?.height ?? 0).toBeGreaterThanOrEqual(winH - 70)
  await agency.keyboard.press('Escape')
  await expect(agencySheet).toHaveCount(0)
  await expect(agency.locator(T('editing-job-panel'))).toBeVisible()
  await agency.context().close()
})

test('walk fix B3: an editor’s deliverables answer holds only their own jobs; the agency’s holds every job (control)', async ({
  page,
  browser,
}) => {
  const { brand, wave } = ids()
  type Answer = {
    data: {
      creators: { creator: { name: string }; jobs: { editor: { name: string } | null }[] }[]
      counts: { jobs: number; creators: number }
    }
  }
  const editorsIn = (a: Answer): string[] => [
    ...new Set(a.data.creators.flatMap((g) => g.jobs.map((j) => j.editor?.name ?? 'none'))),
  ]
  const deliverables = (p: Page): Promise<Answer> =>
    p
      .waitForResponse((r) =>
        /\/editing\/waves\/[^/]+\/deliverables$/.test(new URL(r.url()).pathname),
      )
      .then((r) => r.json() as Promise<Answer>)

  await signInMain(page, EDNA)
  const mine = deliverables(page)
  await page.goto('/editor/deliverables')
  const edna = await mine
  expect(editorsIn(edna)).toEqual(['Edna Editor'])
  const ednaJobs = edna.data.creators.reduce((n, g) => n + g.jobs.length, 0)
  // the wave's totals stay whole (numbers only)
  expect(edna.data.counts.jobs).toBeGreaterThan(ednaJobs)
  expect(edna.data.counts.creators).toBeGreaterThan(edna.data.creators.length)

  const agency = await (await browser.newContext()).newPage()
  await signInAgency(agency, ADA)
  const all = deliverables(agency)
  await agency.goto(`/brands/${brand}/waves/${wave}/deliverables`)
  const every = await all
  expect(editorsIn(every)).toEqual(expect.arrayContaining(['Edna Editor', 'Eli Editor']))
  expect(every.data.creators.reduce((n, g) => n + g.jobs.length, 0)).toBe(every.data.counts.jobs)
  await agency.context().close()
})
