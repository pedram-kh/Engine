import { mkdirSync, readFileSync } from 'node:fs'

import { expect, test, type BrowserContext, type Page } from '@playwright/test'

import { signInThroughPage } from '../fixtures/stack'
import { ANNA } from '../pl51/kit'

/**
 * PL-8 Session B, the portal in a real browser against the real API and object store: Anna (Bolt Food) signs in; Home names the batch;
 * the Ads tab opens it; she watches an ad, comments at the paused moment and draws on it; decides every ad; submits; reads the
 * confirmation; downloads the approved ads; finds them in the Library. At 390 px the pages fit and drawing is not offered. On every page:
 * no editor's name, no file name, no signed link in the markup. Screenshots go to `PL8_SHOTS` (default /tmp/pl8/shots), named by frame
 * and width only.
 */
interface Ids {
  agency: string
  bolt: string
  key: string
  batch: string
  wave: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/pl8/ids.json', 'utf8')) as Ids
const SHOTS = process.env.PL8_SHOTS ?? '/tmp/pl8/shots'
/** Names the client must never see: the walk's editors, and the look of a file name. */
const FORBIDDEN = /\bEdna\b|\bEli\b|\.mp4\b|\.mov\b|X-Amz-|Signature=/

test.describe.configure({ mode: 'serial' })

let ctx: BrowserContext
let page: Page

async function shot(name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true })
}
async function clean(): Promise<void> {
  expect(await page.content()).not.toMatch(/X-Amz-|Signature=/)
  expect(await page.locator('body').innerText()).not.toMatch(FORBIDDEN)
}
async function atWidth(width: number, name: string): Promise<void> {
  await page.setViewportSize({ width, height: width < 800 ? 844 : 900 })
  await page.waitForTimeout(300)
  await shot(`${name}-${width}`)
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth,
  )
  expect(overflow).toBeLessThanOrEqual(1)
  await page.setViewportSize({ width: 1600, height: 900 })
}

test.beforeAll(async ({ browser, request }) => {
  ctx = await browser.newContext({ viewport: { width: 1600, height: 900 }, acceptDownloads: true })
  page = await ctx.newPage()
  // What the browser refused, for the run's log: the address WITHOUT its query (a signed link is never printed).
  page.on('console', (m) => {
    if (m.type() === 'error') console.log(`[browser error] ${m.text().replace(/\?\S*/g, '?…')}`)
  })
  page.on('requestfailed', (r) =>
    console.log(`[request failed] ${r.url().split('?')[0]} ${r.failure()?.errorText ?? ''}`),
  )
  await signInThroughPage(page, request, ids().key, ANNA)
})
test.afterAll(async () => {
  await ctx.close()
})

test('sign in: Home names the batch waiting for review, and Review opens it', async () => {
  const need = page.locator('[data-test^="home-need-ads-"]')
  await expect(need).toContainText('Review 3 ads in Review Wave 2')
  await expect(page.locator('[data-test="portal-nav-ads"]')).toBeVisible()
  await atWidth(1600, 'home')
  await atWidth(390, 'home')
  await need.locator('[data-test="home-need-open"]').click()
  await expect(page).toHaveURL(new RegExp(`/ads/${ids().batch}$`))
  await clean()
})

test('frame 12: the Ads tab opens the one batch directly; the overview names the agency, the creator and the market', async () => {
  await page.goto(`/b/${ids().key}/home`)
  await page.locator('[data-test="portal-nav-ads"]').click()
  await expect(page).toHaveURL(new RegExp(`/ads/${ids().batch}$`))
  await expect(page.locator('[data-test="ads-batch-title"]')).toHaveText(
    'Review Wave 2 · first look',
  )
  await expect(page.locator('[data-test="ads-batch-note"]')).toContainText(
    'Tell us what you think of the hooks',
  )
  const folder = page
    .locator('[data-test^="ads-folder-"]:not([data-test^="ads-folder-state"])')
    .first()
  await expect(folder).toContainText('Wanda')
  await expect(folder).toContainText('SK')
  await expect(page.locator('[data-test="ads-submit-open"]')).toBeDisabled()
  await clean()
  await atWidth(1600, 'frame12-overview')
  await atWidth(390, 'frame12-overview')
})

test('frame 14: the folder shows three ads by label, no Download before a Submit', async () => {
  await page
    .locator('[data-test^="ads-folder-"]:not([data-test^="ads-folder-state"])')
    .first()
    .click()
  await expect(page.locator('[data-test="ads-cards"]')).toBeVisible()
  await expect(page.locator('[data-test^="ads-card-label-"]')).toHaveCount(3)
  await expect(page.locator('[data-test^="ads-card-download-"]')).toHaveCount(0)
  await clean()
  await atWidth(1600, 'frame14-folder')
  await atWidth(390, 'frame14-folder')
})

test('frame 15: the player plays the sent video from the object store; the link is set by script, never in the markup', async () => {
  await page.locator('[data-test="ads-cards"] .ad-card__pic').first().click()
  await expect(page).toHaveURL(/\/i\//)
  const video = page.locator('[data-test="review-video"]')
  await expect(video).toBeVisible()
  await expect
    .poll(async () => video.evaluate((v: HTMLVideoElement) => v.readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(1)
  expect(await video.getAttribute('src')).toBeNull()
  await expect(page.locator('[data-test="ads-item-tab-comments"]')).toBeVisible()
  await expect(page.locator('[data-test="ads-item-tab-script"]')).toBeVisible()
  await expect(page.locator('[data-test="ads-item-tab-details"]')).toBeVisible()
  await clean()
  await atWidth(1600, 'frame15-player')
})

test('comment at the paused moment with a drawing: it shows "Not sent yet" and the marker', async () => {
  await page.locator('[data-test="review-composer-draw"]').click()
  await expect(page.locator('[data-test="review-draw-tools"]')).toBeVisible()
  const box = await page.locator('[data-test="review-video"]').boundingBox()
  if (box === null) throw new Error('no video box')
  await page.mouse.move(box.x + box.width * 0.3, box.y + box.height * 0.3)
  await page.mouse.down()
  await page.mouse.move(box.x + box.width * 0.6, box.y + box.height * 0.5, { steps: 8 })
  await page.mouse.up()
  // Vuetify's auto-grow keeps a second, hidden textarea for sizing: the field is the one that is not the sizer.
  await page
    .locator('[data-test="review-composer-input"] textarea:not(.v-textarea__sizer)')
    .fill('Make the logo bigger here')
  await page.locator('[data-test="review-composer-send"]').click()
  const mine = page
    .locator('[data-test^="ads-comment-"]', { hasText: 'Make the logo bigger here' })
    .first()
  await expect(mine).toBeVisible()
  await expect(mine).toContainText('Anna Client')
  await expect(mine).toContainText('Not sent yet')
  await expect(page.locator('[data-test^="review-marker-"]')).toHaveCount(1)
  await clean()
})

test('frame 15b and 15c: Script and Details are client-safe', async () => {
  await page.locator('[data-test="ads-item-tab-script"]').click()
  await expect(page.locator('[data-test="ads-item-panel-script"]')).toBeVisible()
  // The sent script's spoken hook in all three languages (the walk seed's words; the first run showed none: the hook is nested).
  const script = page.locator('[data-test="ads-item-panel-script"]')
  await expect(script).toContainText('Free delivery on your first order (hook 0)')
  await expect(script).toContainText('Doprava zadarmo pri prvej objednávke (0)')
  await expect(script).toContainText('Ingyenes szállítás (0)')
  // R.5.22: Hook A also carries on-screen words; they show under their own label, in each language.
  const overlay = page.locator('[data-test="ads-item-script-hook-overlay"]')
  await expect(overlay).toBeVisible()
  await expect(overlay).toContainText('First order free')
  await expect(overlay).toContainText('Prvá objednávka zadarmo')
  await expect(overlay).toContainText('Első rendelés ingyen')
  await expect(page.locator('[data-test="ads-item-script-hook-audio"]')).toContainText(
    'Free delivery on your first order (hook 0)',
  )
  await atWidth(1600, 'frame15b-script')
  await atWidth(390, 'frame15b-script')
  await page.locator('[data-test="ads-item-tab-details"]').click()
  const rows = page.locator('[data-test^="ads-item-detail-"]')
  await expect(rows).toHaveCount(7)
  await expect(page.locator('[data-test="ads-item-detail-market"]')).toContainText('Slovakia')
  await clean()
  await atWidth(1600, 'frame15c-details')
  await page.locator('[data-test="ads-item-tab-comments"]').click()
})

test('390 px: the player fits and drawing is not offered; the phone line says why', async () => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.reload()
  await expect(page.locator('[data-test="review-video"]')).toBeVisible()
  await expect(page.locator('[data-test="ads-item-draw-phone"]')).toBeVisible()
  await expect(page.locator('[data-test="review-draw-tools"]')).toHaveCount(0)
  await shot('frame15-player-390')
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth,
  )
  expect(overflow).toBeLessThanOrEqual(1)
  await page.setViewportSize({ width: 1600, height: 900 })
  await page.reload()
})

test('decide: request changes on this ad (the comment says what), approve the other two; Submit opens', async () => {
  await page.locator('[data-test="ads-decision-changes"]').click()
  await expect(page.locator('[data-test="ads-decision-line"]')).toContainText('Changes requested')
  await page.locator('[data-test="ads-item-back"]').click()
  const selects = page.locator('[data-test^="ads-card-decision-"]')
  await expect(selects).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    const s = selects.nth(i)
    if ((await s.innerText()).includes('Changes requested')) continue
    await s.click()
    await page.locator('.v-overlay .v-list-item', { hasText: 'Approved' }).click()
    await expect(s).toContainText('Approved')
  }
  await expect(page.locator('[data-test="ads-submit-open"]')).toBeEnabled()
  await atWidth(1600, 'frame14-folder-decided')
})

test('frame 16 and 17: Submit, then the confirmation thanks Anna with the counts', async () => {
  await page.locator('[data-test="ads-submit-open"]').click()
  await expect(page.locator('[data-test="ads-submit-dialog"]')).toBeVisible()
  // "Visible" comes before the dialog's opening transition ends: the first shot showed the folder without it.
  await expect(page.locator('.v-overlay--active .v-overlay__content')).toHaveCSS('opacity', '1')
  await atWidth(1600, 'frame16-submit')
  await atWidth(390, 'frame16-submit')
  await page.locator('[data-test="ads-submit-send"]').click()
  await expect(page).toHaveURL(/\/sent$/)
  await expect(page.locator('[data-test="ads-sent-title"]')).toHaveText(
    'Thanks Anna — feedback sent',
  )
  await expect(page.locator('[data-test="ads-sent-counts"]')).toContainText('2 approved')
  await expect(page.locator('[data-test="ads-sent-counts"]')).toContainText('1 change requested')
  await expect(page.locator('[data-test="ads-sent-counts"]')).toContainText('1 comment')
  await clean()
  await atWidth(1600, 'frame17-sent')
  await atWidth(390, 'frame17-sent')
})

test('download: the two approved ads, one after another, with a progress line and neutral file names', async () => {
  const button = page.locator('[data-test="ads-sent-download"]')
  await expect(button).toContainText('Download 2 approved ads')
  const names: string[] = []
  page.on('download', (d) => names.push(d.suggestedFilename()))
  await button.click()
  await expect(page.locator('[data-test="ads-sent-progress"]')).toContainText('2 ads downloaded.', {
    timeout: 30_000,
  })
  await expect.poll(() => names.length, { timeout: 15_000 }).toBe(2)
  // The ruled neutral name (plan §8, RQ13): <creator display name>_<market>_<hook letter>_V<n>.<ext>; never an editor or a file's own name.
  for (const n of names) {
    expect(n).toMatch(/^Wanda-Approved_SK_[A-Z]_V\d+\.mp4$/)
    expect(n).not.toMatch(/Edna|Eli|footage|final/i)
  }
  await clean()
})

test('P10: the Library holds the two approved ads; Home no longer asks for a review', async () => {
  await page.goto(`/b/${ids().key}/ads?all=1`)
  await expect(page.locator('[data-test="ads-library"]')).toBeVisible()
  await expect(page.locator('[data-test^="ads-library-item-"]')).toHaveCount(2)
  await expect(page.locator('[data-test^="ads-library-download-"]')).toHaveCount(2)
  // The Library's own player plays (link set by script, media.ts).
  await page.locator('[data-test^="ads-library-item-"] .adlib__pic').first().click()
  const libVideo = page.locator('[data-test="ads-library-player"] video')
  await expect(libVideo).toBeVisible()
  await expect
    .poll(async () => libVideo.evaluate((v: HTMLVideoElement) => v.readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(2)
  await clean()
  await atWidth(1600, 'p10-library')
  await atWidth(390, 'p10-library')
  await page.goto(`/b/${ids().key}/home`)
  await expect(page.locator('[data-test="home-heading"]')).toBeVisible()
  await expect(page.locator('[data-test^="home-need-ads-"]')).toHaveCount(0)
})
