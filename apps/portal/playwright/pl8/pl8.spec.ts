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
  // R.6.13: the batch has one creator, so her ads open directly.
  await expect(page).toHaveURL(new RegExp(`/ads/${ids().batch}/c/`))
  await clean()
})

test('R.6.10: the Ads list says where the batch stands; the Library is its own tab', async () => {
  await page.goto(`/b/${ids().key}/ads?all=1`)
  await expect(page.locator(`[data-test="ads-batch-status-${ids().batch}"]`)).toHaveText(
    'To review',
  )
  await expect(page.locator('[data-test="ads-library"]')).toHaveCount(0)
  await atWidth(1600, 'ads-list')
  await atWidth(390, 'ads-list')
  await page.locator('[data-test="ads-tab-library"]').click()
  await expect(page.locator('[data-test="ads-library-empty"]')).toBeVisible()
  await expect(page.locator('[data-test="ads-batches"]')).toHaveCount(0)
})

/**
 * PL-8X: the walk world has one batch. These checks give the real answer more rows on its way to the page (the same batch under other
 * ids and standings); every other call reaches the real API.
 */
const STANDINGS = [
  'to_review',
  'to_review',
  'new_version',
  'to_review',
  'to_review',
  'feedback_sent',
  'feedback_sent',
  'approved',
  'approved',
  'approved',
]
async function manyBatches(): Promise<void> {
  await page.route('**/api/v1/portal/ads/batches', async (route) => {
    const res = await route.fetch()
    const body = (await res.json()) as { data: { batches: Array<Record<string, unknown>> } }
    const real = body.data.batches[0]!
    body.data.batches = STANDINGS.map((status, i) => ({
      ...real,
      id: `copy${i + 1}`,
      name: `Batch ${i + 1}`,
      status,
    }))
    await route.fulfill({ response: res, json: body })
  })
  await page.route('**/api/v1/portal/ads/batches/copy*', async (route) => {
    const n = Number(/copy(\d+)/.exec(route.request().url())![1])
    const res = await route.fetch({
      url: route
        .request()
        .url()
        .replace(/copy\d+/, ids().batch),
    })
    const body = (await res.json()) as {
      data: { batch: Record<string, unknown>; submitted: boolean }
    }
    body.data.batch = { ...body.data.batch, id: `copy${n}`, name: `Batch ${n}` }
    body.data.submitted = n > 5
    await route.fulfill({ response: res, json: body })
  })
}

test('PL-8X R.X.11: Home shows three "Review" cards and "Show all 5"; pressed, all five', async () => {
  await manyBatches()
  await page.goto(`/b/${ids().key}/home`)
  const cards = page.locator('[data-test^="home-need-ads-"]')
  await expect(cards).toHaveCount(3)
  const all = page.locator('[data-test="home-needs-all"]')
  await expect(all).toHaveText('Show all 5')
  await atWidth(1600, 'home-three')
  await atWidth(390, 'home-three')
  await all.click()
  await expect(cards).toHaveCount(5)
  await expect(all).toHaveCount(0)
  await clean()
})

test('PL-8X R.X.12: the Ads list in three groups with counts; the last two folded', async () => {
  await page.goto(`/b/${ids().key}/ads?all=1`)
  const count = (g: string) => page.locator(`[data-test="ads-group-count-${g}"]`)
  await expect(count('review')).toHaveText('5')
  await expect(count('agency')).toHaveText('2')
  await expect(count('approved')).toHaveText('3')
  const rows = page.locator('[data-test^="ads-batch-status-"]')
  await expect(rows).toHaveCount(5)
  await atWidth(1600, 'ads-groups')
  await atWidth(390, 'ads-groups')
  await page.locator('[data-test="ads-group-fold-approved"]').click()
  await expect(rows).toHaveCount(8)
  await page.unrouteAll()
  await clean()
})

test('R.6.13: the Ads tab opens the one creator’s ads, with the agency’s note and no folder page in between', async () => {
  await page.goto(`/b/${ids().key}/home`)
  await page.locator('[data-test="portal-nav-ads"]').click()
  await expect(page).toHaveURL(new RegExp(`/ads/${ids().batch}/c/`))
  await expect(page.locator('[data-test="ads-folder-title"]')).toContainText('Wanda')
  await expect(page.locator('[data-test="ads-folder-note"]')).toContainText(
    'Tell us what you think of the hooks',
  )
  await expect(page.locator('[data-test="ads-submit-open"]')).toBeDisabled()
  await expect(page.locator('[data-test="ads-approved-download"]')).toHaveCount(0)
  await clean()
})

test('frame 14: the folder shows Hook A, B, C in order, each date whole, no Download before a Submit', async () => {
  await expect(page.locator('[data-test="ads-cards"]')).toBeVisible()
  const labels = page.locator('[data-test^="ads-card-label-"]')
  await expect(labels).toHaveText([/Hook A/, /Hook B/, /Hook C/])
  await expect(page.locator('[data-test^="ads-card-download-"]')).toHaveCount(0)
  // R.6.12: nothing of the date is cut off, at both widths.
  for (const width of [1600, 390]) {
    await page.setViewportSize({ width, height: 900 })
    const dates = page.locator('[data-test^="ads-card-date-"]')
    await expect(dates).toHaveCount(3)
    for (const d of await dates.all()) {
      await expect(d).toHaveText(/\d/)
      expect(
        await d.evaluate((e) => e.scrollWidth <= e.clientWidth + 1 || e.clientWidth === 0),
      ).toBe(true)
      const inside = await d.evaluate((e) => {
        const card = e.closest('article')?.getBoundingClientRect()
        return card !== undefined && e.getBoundingClientRect().right <= card.right + 1
      })
      expect(inside).toBe(true)
    }
  }
  await page.setViewportSize({ width: 1600, height: 900 })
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
  // At 1600 x 900 the player's buttons are in sight above the Submit bar, with the row of ads on top (R.6.11).
  await page.evaluate(() => window.scrollTo(0, 0))
  const buttons = await page.locator('[data-test="review-play"]').boundingBox()
  const bar = await page.locator('[data-test="ads-footer"]').boundingBox()
  expect((buttons?.y ?? 9999) + (buttons?.height ?? 0)).toBeLessThanOrEqual(bar?.y ?? 0)
})

test('R.6.11: the creator’s ads across the top; Hook B opens and plays, then back to Hook A', async () => {
  const strip = page.locator('[data-test^="ads-item-strip-"]')
  await expect(strip).toHaveText([/Hook A/, /Hook B/, /Hook C/])
  await expect(strip.nth(0)).toHaveAttribute('aria-current', 'true')
  const first = page.url()
  await strip.nth(1).click()
  await expect(page).not.toHaveURL(first)
  await expect(page.locator('[data-test="ads-item-title"]')).toContainText('Hook B')
  await expect(strip.nth(1)).toHaveAttribute('aria-current', 'true')
  await expect
    .poll(
      async () =>
        page
          .locator('[data-test="review-video"]')
          .evaluate((v: HTMLVideoElement) => v.readyState)
          .catch(() => 0),
      { timeout: 30_000 },
    )
    .toBeGreaterThanOrEqual(1)
  await clean()
  await strip.nth(0).click()
  await expect(page).toHaveURL(first)
  await expect(page.locator('[data-test="ads-item-title"]')).toContainText('Hook A')
  await expect(page.locator('[data-test="review-video"]')).toBeVisible()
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
  await expect(page.locator('[data-test="ads-item-script-hook-overlay"]')).toBeVisible() // its own label
  const hook = page.locator('[data-test="ads-item-script-hook"]')
  await expect(hook).toContainText('First order free')
  await expect(hook).toContainText('Prvá objednávka zadarmo')
  await expect(hook).toContainText('Első rendelés ingyen')
  await atWidth(1600, 'frame15b-script')
  await atWidth(390, 'frame15b-script')
  await page.locator('[data-test="ads-item-tab-details"]').click()
  const rows = page.locator('[data-test^="ads-item-detail-"]')
  await expect(rows).toHaveCount(7)
  await expect(page.locator('[data-test="ads-item-detail-market"]')).toContainText('Slovakia')
  await clean()
  await atWidth(1600, 'frame15c-details')
  await atWidth(390, 'frame15c-details')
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
  // R.6.14: who set the shared draft, and their note.
  await expect(page.locator('[data-test="ads-draft-by"]')).toContainText('Set by Anna Client · ')
  await page
    .locator('[data-test="ads-decision-note"] textarea:not(.v-textarea__sizer)')
    .fill('The opening is too slow')
  await page.locator('[data-test="ads-decision-note-save"]').click()
  await expect(page.locator('[data-test="ads-draft-note"]')).toContainText(
    'The opening is too slow',
  )
  await atWidth(1600, 'frame15-decided')
  await atWidth(390, 'frame15-decided')
  await page.locator('[data-test="ads-item-back"]').click()
  const selects = page.locator('[data-test^="ads-card-decision-"]')
  await expect(selects).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    const s = selects.nth(i)
    if ((await s.innerText()).includes('Changes requested')) continue
    await s.click()
    await page.locator('.v-overlay .v-list-item', { hasText: 'Approved' }).click()
    await expect(s).toContainText('Approved')
    // The menu fades out: without this the next ad's menu opens beside it and "Approved" is there twice.
    await expect(page.locator('.v-overlay .v-list-item')).toHaveCount(0)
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

test('R.6.15: the batch page itself offers the approved ads after the Submit; the list says "Feedback sent"', async () => {
  await page.goto(`/b/${ids().key}/ads/${ids().batch}`)
  const button = page.locator('[data-test="ads-approved-download"]')
  await expect(button).toContainText('Download 2 approved ads')
  let n = 0
  page.on('download', () => n++)
  await button.click()
  await expect(page.locator('[data-test="ads-approved-progress"]')).toContainText(
    '2 ads downloaded.',
    { timeout: 30_000 },
  )
  await expect.poll(() => n, { timeout: 15_000 }).toBe(2)
  await clean()
  await atWidth(1600, 'folder-submitted')
  await atWidth(390, 'folder-submitted')
  await page.goto(`/b/${ids().key}/ads?all=1`)
  // PL-8X R.X.12: it has moved under "With your agency", which starts folded; nothing is left to review.
  await expect(page.locator('[data-test="ads-group-none"]')).toHaveText(
    'Nothing to review right now.',
  )
  await expect(page.locator(`[data-test="ads-batch-${ids().batch}"]`)).toHaveCount(0)
  await page.locator('[data-test="ads-group-fold-agency"]').click()
  await expect(page.locator(`[data-test="ads-batch-status-${ids().batch}"]`)).toHaveText(
    'Feedback sent',
  )
})

test('P10, R.6.16: the Library by wave and creator, B then C, "Hook B · V1" only, "Download all"; Home no longer asks', async () => {
  await page.goto(`/b/${ids().key}/ads?tab=library`)
  await expect(page.locator('[data-test="ads-library"]')).toBeVisible()
  const tiles = page.locator('[data-test^="ads-library-item-"]')
  await expect(tiles).toHaveText([/Hook B · V1/, /Hook C · V1/])
  await expect(tiles.first()).not.toContainText('Wanda')
  await expect(page.locator('[data-test^="ads-library-download-"]')).toHaveCount(2)
  await expect(page.locator('[data-test^="ads-library-off-"]')).toHaveCount(0)
  // Small tiles: a creator's ads stand in one row at 1600.
  const tops = await tiles.evaluateAll((e) => e.map((x) => Math.round(x.getBoundingClientRect().y)))
  expect(new Set(tops).size).toBe(1)
  let got = 0
  page.on('download', () => got++)
  // PL-8X R.X.8: one creator in the wave, so one "Download all", the wave's.
  await expect(page.locator('[data-test^="ads-library-all-creator-"]')).toHaveCount(0)
  const all = page.locator('[data-test^="ads-library-all-wave-"]')
  await expect(all).toContainText('Download all (2)')
  await all.click()
  await expect.poll(() => got, { timeout: 30_000 }).toBe(2)
  await clean()
  await atWidth(1600, 'p10-library')
  await atWidth(390, 'p10-library')
  // Then the Library's own player plays (link set by script, media.ts).
  await page.locator('[data-test^="ads-library-item-"] .adlib__pic').first().click()
  const libVideo = page.locator('[data-test="ads-library-player"] video')
  await expect(libVideo).toBeVisible()
  await expect
    .poll(async () => libVideo.evaluate((v: HTMLVideoElement) => v.readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(2)
  await clean()
  await page.goto(`/b/${ids().key}/home`)
  await expect(page.locator('[data-test="home-heading"]')).toBeVisible()
  await expect(page.locator('[data-test^="home-need-ads-"]')).toHaveCount(0)
})

test('PL-8X R.X.8: the Library of two waves: the newest open, the other folded with its count; creators side by side at 1600, under each other at 390', async () => {
  await page.route('**/api/v1/portal/ads/library', async (route) => {
    const res = await route.fetch()
    const body = (await res.json()) as {
      data: { items: Array<{ id: string; wave: object; creator: object }> }
    }
    const as = (n: number, wave: string, creator: string) =>
      body.data.items.map((i) => ({
        ...i,
        id: `${i.id}-${n}`,
        wave: { id: wave, name: `Wave ${wave}` },
        creator: { id: `${wave}-${creator}`, name: creator },
      }))
    body.data.items = [...as(1, '9', 'Ana'), ...as(2, '9', 'Lola'), ...as(3, '8', 'Mia')]
    await route.fulfill({ response: res, json: body })
  })
  await page.goto(`/b/${ids().key}/ads?tab=library`)
  const fold = (w: string) => page.locator(`[data-test="ads-library-fold-${w}"]`)
  await expect(fold('9')).toHaveAttribute('aria-expanded', 'true')
  await expect(fold('8')).toHaveAttribute('aria-expanded', 'false')
  await expect(fold('8')).toContainText('2')
  const at = () =>
    page
      .locator('.adlib__creator')
      .evaluateAll((e) => e.map((x) => [x.getBoundingClientRect().x, x.getBoundingClientRect().y]))
  const [a, b] = await at()
  expect(b![1]).toBe(a![1])
  expect(b![0]).toBeGreaterThan(a![0]!)
  await page.setViewportSize({ width: 390, height: 844 })
  const [c, d] = await at()
  expect(d![0]).toBe(c![0])
  expect(d![1]).toBeGreaterThan(c![1]!)
  await page.setViewportSize({ width: 1600, height: 900 })
  await atWidth(1600, 'library-waves')
  await atWidth(390, 'library-waves')
  await fold('8').click()
  await expect(page.locator('[data-test^="ads-library-item-"]')).toHaveCount(6)
  await page.unrouteAll()
  await clean()
})
