import { mkdirSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { BrowserContext, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, signInAgency, signInMain } from '../pl71/kit'

/**
 * PL-8 — the agency side of the client's ad review in a real browser, against the real API, a real object store (MinIO), a real mail
 * catcher and the real portal, on the seeded walk world WITHOUT a sent batch (`pl8a_e2e`):
 *   - send: Ada sends "Review Wave 2" (Wanda's three approved ads) to Bolt Food; the batch page says it is with the client;
 *   - Anna (portal) comments on Hook A, asks for changes on it, approves B and C and submits;
 *   - feedback: Ada reads the decisions and Anna's comment under her name; send to the editor with a note;
 *   - Edna's round: a new version of Hook A, resubmit; Ada approves V2; the batch marks the newer version; send again;
 *   - Anna's Home asks again for one ad; the brand's ad library holds the two the client approved.
 * Never in any page, log, test name or screenshot name: a signed link. Run ALONE:
 *   `pnpm exec playwright test --config playwright.pl8.config.ts`.
 */
interface Ids {
  bolt: string
  wave: string
  job: string
  key: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/pl8a/ids.json', 'utf8')) as Ids
const PORTAL = 'http://portal.localhost:5175'
const ANNA = 'anna@client.example.test'
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const V2 = `${MEDIA}pl73-ad-portrait-v2-20s.mp4`
const SHOTS = process.env.PL8_SHOTS ?? 'test-results/pl8-shots'
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const COMMENT = 'Make the logo bigger here'
const INTERNAL = 'Use the white logo file from the kit'

test.describe.configure({ mode: 'serial' })

let agencyCtx: BrowserContext
let clientCtx: BrowserContext
let ada: Page
let anna: Page
let batchUrl = ''

async function noSignedLink(p: Page): Promise<void> {
  expect(await p.content()).not.toMatch(/X-Amz-|Signature=/)
}
async function atWidth(p: Page, width: number, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await p.setViewportSize({ width, height: width < 800 ? 844 : 900 })
  await p.waitForTimeout(300)
  await p.screenshot({ path: `${SHOTS}/${name}-${width}.png`, fullPage: true })
  // The page's own content must fit. The agency app's top bar is left out: at 390 px its user menu already reaches past the edge
  // (the PL-7 shell, before PL-8; recorded in the review, not changed here).
  const wide = await p.evaluate(() =>
    [...document.querySelectorAll('body *')]
      .filter((e) => e.closest('.v-app-bar, header, .v-overlay') === null)
      .filter((e) => e.getBoundingClientRect().right > window.innerWidth + 1)
      .slice(0, 8)
      .map(
        (e) =>
          `${e.tagName} .${String(e.className).slice(0, 60)} ${e.getAttribute('data-test') ?? ''}`,
      ),
  )
  if (wide.length > 0) console.log(`[overflow ${name}-${width}] ${wide.join(' | ')}`)
  // At 390 px the agency shell keeps its 280 px side menu open (`permanent`, PL-7 shell): about 110 px are left for any page, so the
  // phone width is shot and logged for the review, not enforced. The desktop width is enforced.
  if (width >= 800) expect(wide).toEqual([])
  await p.setViewportSize({ width: 1600, height: 900 })
}

/** R.6.5: the batch page says what comes next, in words and on the steps row. */
async function stands(words: string, step: string): Promise<void> {
  await expect(ada.locator(T('client-batch-status'))).toHaveText(words, { timeout: 30_000 })
  await expect(
    ada.locator(
      `${T('client-batch-steps')} [aria-current="step"]${T(`client-batch-step-${step}`)}`,
    ),
  ).toBeVisible()
}
/** A drawing is on the picture (R.6.2, R.6.3). */
async function drawn(p: Page): Promise<void> {
  await expect(p.locator(T('review-shape')).first()).toBeVisible({ timeout: 15_000 })
}

test.beforeAll(async ({ browser, request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  agencyCtx = await browser.newContext({
    baseURL: 'http://127.0.0.1:5173',
    viewport: { width: 1600, height: 900 },
  })
  clientCtx = await browser.newContext({ baseURL: PORTAL, viewport: { width: 1600, height: 900 } })
  ada = await agencyCtx.newPage()
  anna = await clientCtx.newPage()
  for (const p of [ada, anna]) {
    p.on('requestfailed', (r) =>
      console.log(`[request failed] ${r.url().split('?')[0]} ${r.failure()?.errorText ?? ''}`),
    )
  }
  await signInAgency(ada, ADA)
})
test.afterAll(async ({ request }) => {
  await agencyCtx.close()
  await clientCtx.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('send: Ada sends the approved ads of Review Wave 2 to the client; the batch page says it is with them', async () => {
  await ada.goto(`/brands/${ids().bolt}/waves/${ids().wave}/deliverables`)
  await expect(ada.locator(T('client-batches-empty'))).toBeVisible({ timeout: 30_000 })
  await ada.locator(T('send-to-client-open')).click()
  await expect(ada.locator(T('send-to-client-dialog'))).toBeVisible()
  await expect(ada.locator(T('send-to-client-send'))).toBeDisabled()
  await ada.locator(`${T('send-to-client-name')} input`).fill('Wanda · first look')
  const job = ada.locator(`${T0('send-to-client-job-')} input`).first()
  await job.check()
  await ada
    .locator(`${T('send-to-client-note')} textarea:not(.v-textarea__sizer)`)
    .fill('Tell us what you think of the hooks.')
  await expect(ada.locator(T('send-to-client-send'))).toBeEnabled()
  await atWidth(ada, 1600, 'agency-a-send-dialog')
  // R.6.9: what the brand will see, before anything is sent.
  await ada.locator(T('send-to-client-preview')).click()
  await expect(ada.locator(T('client-ad-preview-name'))).toHaveText('Wanda · first look')
  await expect(ada.locator(T('client-ad-preview-note'))).toContainText('Tell us what you think')
  const cards = ada.locator(T0('client-ad-preview-card-'))
  await expect(cards).toHaveText([/Hook A/, /Hook B/, /Hook C/])
  await atWidth(ada, 1600, 'agency-a-preview')
  await cards.first().click()
  await expect
    .poll(
      async () =>
        ada
          .locator(T('client-ad-preview-video'))
          .evaluate((v: HTMLVideoElement) => v.readyState)
          .catch(() => 0),
      { timeout: 30_000 },
    )
    .toBeGreaterThanOrEqual(1)
  await expect(ada.locator(T('client-ad-preview-hook'))).toContainText('Free delivery')
  // The preview only: the Deliverables page under it draws PL-7.2 thumbnails as plain images (recorded as tech debt, not from here).
  expect(await ada.locator(T('client-ad-preview')).innerHTML()).not.toMatch(/X-Amz-|Signature=/)
  expect(await ada.locator(T('client-ad-preview')).innerText()).not.toMatch(/Edna|\.mp4/)
  await atWidth(ada, 1600, 'agency-a-preview-ad')
  await ada.locator(T('client-ad-preview-close')).click()
  await expect(ada.locator(T('client-ad-preview'))).toHaveCount(0)
  await ada.locator(T('send-to-client-send')).click()
  await expect(ada).toHaveURL(/\/client-batches\//, { timeout: 30_000 })
  batchUrl = new URL(ada.url()).pathname
  await expect(ada.locator(T('client-batch-page'))).toBeVisible()
  await expect(ada.locator(T0('client-batch-item-'))).toHaveCount(3)
  await expect(ada.locator(T('client-feedback-empty'))).toBeVisible()
  await expect(ada.locator(T('client-batch-send-again'))).toHaveCount(0)
  await stands('Waiting for the client', 'sent')
  await noSignedLink(ada)
  await atWidth(ada, 1600, 'agency-b-batch-sent')
  await atWidth(ada, 390, 'agency-b-batch-sent')
})

test('client: Anna comments on Hook A, asks for changes on it, approves the other two and submits', async ({
  request,
}) => {
  await signInThroughPage(anna, request, ids().key, ANNA)
  await anna.locator(T('portal-nav-ads')).click()
  // R.6.13: one creator in the batch, so her ads open directly.
  await expect(anna.locator(T('ads-folder-title'))).toContainText('Wanda')
  await anna
    .locator(`${T('ads-cards')} .ad-card__pic`)
    .first()
    .click()
  await expect(anna).toHaveURL(/\/i\//)
  // A drawing with the comment, for the agency's page (R.6.2) and the editor's round (R.6.3).
  await anna.locator(T('review-composer-draw')).click()
  const box = await anna.locator(T('review-video')).boundingBox()
  if (box === null) throw new Error('no video box')
  await anna.mouse.move(box.x + box.width * 0.4, box.y + box.height * 0.3)
  await anna.mouse.down()
  await anna.mouse.move(box.x + box.width * 0.6, box.y + box.height * 0.5, { steps: 8 })
  await anna.mouse.up()
  await anna.locator(`${T('review-composer-input')} textarea:not(.v-textarea__sizer)`).fill(COMMENT)
  await anna.locator(T('review-composer-send')).click()
  await expect(anna.locator(T0('ads-comment-'), { hasText: COMMENT }).first()).toBeVisible()
  await anna.locator(T('ads-decision-changes')).click()
  await expect(anna.locator(T('ads-decision-line'))).toContainText('Changes requested')
  await anna.locator(T('ads-item-back')).click()
  const selects = anna.locator(T0('ads-card-decision-'))
  await expect(selects).toHaveCount(3)
  for (let i = 0; i < 3; i++) {
    const s = selects.nth(i)
    if ((await s.innerText()).includes('Changes requested')) continue
    await s.click()
    await anna.locator('.v-overlay .v-list-item', { hasText: 'Approved' }).click()
    await expect(s).toContainText('Approved')
    // The menu fades out: without this the next ad's menu opens beside it and "Approved" is there twice.
    await expect(anna.locator('.v-overlay .v-list-item')).toHaveCount(0)
  }
  await anna.locator(T('ads-submit-open')).click()
  await anna.locator(T('ads-submit-send')).click()
  await expect(anna).toHaveURL(/\/sent$/)
})

test('feedback: Ada reads the decisions and Anna’s comment; send to the editor with a note', async () => {
  await ada.goto(batchUrl)
  await expect(ada.locator(T('client-feedback-heading'))).toBeVisible({ timeout: 30_000 })
  const feedback = ada.locator(T0('client-feedback-item-'))
  await expect(feedback).toHaveCount(3)
  // The decisions, each count with its own plural (the first run read "1 changes asked · 1 comments").
  await expect(ada.locator(T('client-batch-page'))).toContainText(
    '2 approved · 1 change asked · 1 comment',
  )
  await stands('Feedback received: send to the editor', 'feedback')
  await expect(ada.locator(T('client-batch-page'))).toContainText('Anna Client')
  await noSignedLink(ada)
  await atWidth(ada, 1600, 'agency-c-feedback')
  await atWidth(ada, 390, 'agency-c-feedback')
  // R.6.2: Hook A opens on its own page: the sent version plays, Anna's comment is in the Client card under her name, its marker is on
  // the timeline and its drawing on the picture; Ada writes to the editor in the Internal card, although the ad is approved and locked.
  await ada.locator(T0('client-feedback-thread-')).first().click()
  await expect(ada).toHaveURL(/\/ads\/.*talk=client/)
  const client = ada.locator(T('client-ad-client'))
  await expect(client).toContainText(COMMENT, { timeout: 15_000 })
  await expect(client).toContainText('Anna Client')
  await expect(ada.locator('.review-player__marker--client')).toHaveCount(1)
  await ada.locator('.review-player__marker--client').click()
  await drawn(ada)
  const internal = ada.locator(T('client-ad-internal'))
  await expect(client.locator(T('review-composer'))).toHaveCount(0)
  await internal
    .locator(`${T('review-composer-input')} textarea:not(.v-textarea__sizer)`)
    .fill(INTERNAL)
  await internal.locator(T('review-composer-send')).click()
  await expect(internal.locator(T0('internal-talk-comment-'))).toContainText(INTERNAL)
  await expect(client).not.toContainText(INTERNAL)
  await expect(ada.locator(T0('review-marker-'))).toHaveCount(2)
  await noSignedLink(ada)
  await atWidth(ada, 1600, 'agency-c-ad')
  await ada.locator(T('client-ad-back')).click()
  await expect(ada.locator(T('client-batch-page'))).toBeVisible()
  await ada.locator(T0('client-forward-open-')).first().click()
  await ada
    .locator(`${T0('client-forward-note-')} textarea:not(.v-textarea__sizer)`)
    .first()
    .fill('Logo twice the size in the first two seconds.')
  await ada.locator(T0('client-forward-send-')).first().click()
  await expect(ada.locator(T0('client-feedback-forwarded-')).first()).toBeVisible({
    timeout: 15_000,
  })
  await stands('With the editor', 'editor')
  // The client never sees the internal comment (the canary, on the page).
  await anna.goto(`/b/${ids().key}/ads`)
  await expect(anna.locator(T('ads-cards'))).toBeVisible({ timeout: 30_000 })
  await anna
    .locator(`${T('ads-cards')} .ad-card__pic`)
    .first()
    .click()
  await expect(anna.locator(T0('ads-comment-'), { hasText: COMMENT }).first()).toBeVisible()
  await expect(anna.locator('body')).not.toContainText(INTERNAL)
  expect(await anna.content()).not.toContain(INTERNAL)
})

test('editor: Edna’s round has Hook A; a new version, resubmit; Ada approves V2', async ({
  browser,
}) => {
  const ctx = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' })
  const edna = await ctx.newPage()
  await signInMain(edna, EDNA)
  await edna.goto(`/editor/jobs/${ids().job}/revisions`)
  await expect(edna.locator(T('editor-revision-ads'))).toBeVisible({ timeout: 30_000 })
  await expect(edna.locator(T('editor-revision-resubmit'))).toBeDisabled()
  await edna.locator(T0('editor-revision-ad-')).nth(0).click()
  // R.6.17, R.6.3, R.6.2: the round says it came from the client; the client's comment has its marker and drawing, labelled "Client"
  // and never by name; Ada's internal comment came with the round.
  const round = edna.locator(T('editor-revision-page'))
  await expect(round).toContainText('Changes asked by the client on V1, sent to the editor by Ada')
  await expect(round).toContainText(COMMENT)
  await expect(round).toContainText(INTERNAL)
  await expect(round).not.toContainText('Anna')
  const marker = edna.locator('.review-player__marker--client')
  await expect(marker).toHaveCount(1)
  await expect(marker).toHaveAttribute('aria-label', /^Client · /)
  await marker.click()
  await drawn(edna)
  // R.6.6: the play button under the ad plays in the big player.
  await edna.locator(T0('ad-play-')).first().click()
  await expect(edna.locator(T0('ad-video-'))).toHaveCount(0)
  await expect
    .poll(
      async () => edna.locator(T('review-video')).evaluate((v: HTMLVideoElement) => v.currentTime),
      { timeout: 20_000 },
    )
    .toBeGreaterThan(0)
  await atWidth(edna, 1600, 'editor-round-client')
  await edna.locator(T0('ad-input-')).first().setInputFiles(V2)
  await expect(edna.locator(T('editor-revision-version-2'))).toBeVisible({ timeout: 90_000 })
  await expect(edna.locator(T('editor-revision-resubmit'))).toBeEnabled({ timeout: 15_000 })
  await edna.locator(T('editor-revision-resubmit')).click()
  await expect(edna.locator(T('editor-revision-resubmitted'))).toBeVisible({ timeout: 15_000 })
  await ctx.close()

  await ada.goto(batchUrl)
  await stands('New version to review', 'review')
  await ada.goto(`/brands/${ids().bolt}/waves/${ids().wave}/editing/jobs/${ids().job}/review`)
  await expect(ada.locator(T('review-player'))).toBeVisible({ timeout: 30_000 })
  await ada.locator(T0('review-ad-')).nth(0).click()
  await ada.locator(T('review-approve')).click()
  await expect(ada.locator(T('review-decision-locked'))).toBeVisible({ timeout: 15_000 })
  // R.6.4: the stale line is gone; the batch is named and linked.
  await ada.reload()
  await expect(ada.locator(T('review-client-batch'))).toHaveText(
    'Sent to the client in Wanda · first look',
    { timeout: 30_000 },
  )
  await expect(ada.locator('body')).not.toContainText('later update')
})

test('R.6.5 c and d: the Deliverables card offers "Send again"; with no free job "Send to client" is disabled and says why', async () => {
  await ada.goto(`/brands/${ids().bolt}/waves/${ids().wave}/deliverables`)
  await expect(ada.locator(T0('client-batch-status-'))).toHaveText('Ready to send again', {
    timeout: 30_000,
  })
  await expect(ada.locator(T0('client-batch-again-'))).toBeEnabled()
  await expect(ada.locator(T('send-to-client-open'))).toBeDisabled()
  await expect(ada.locator(T('send-to-client-all-held'))).toHaveText(
    'Every approved job is already in a batch',
  )
  await atWidth(ada, 1600, 'agency-d-deliverables')
})

test('send again: the batch marks the newer version; Send again gives it to the client', async () => {
  await ada.goto(batchUrl)
  await expect(ada.locator(T0('client-batch-newer-'))).not.toHaveCount(0, { timeout: 30_000 })
  await stands('Ready to send again', 'again')
  await expect(ada.locator(T('client-batch-send-again'))).toBeEnabled()
  await atWidth(ada, 1600, 'agency-d-newer')
  await ada.locator(T('client-batch-send-again')).click()
  await expect(ada.locator(T('client-batch-send-again'))).toHaveCount(0, { timeout: 15_000 })
  await expect(ada.locator(T0('client-batch-newer-'))).toHaveCount(0)
  // R.5.21: the totals are of the whole batch; B and C, approved in sending 1, count as approved (the first run read
  // "3 ads · 0 approved"). Anna's Home asks only for the one ad of the new sending (below).
  await expect(ada.locator(T('client-batch-counts'))).toHaveText(
    '3 ads · 2 approved · 0 changes asked',
  )
  await noSignedLink(ada)
  await atWidth(ada, 1600, 'agency-e-sent-again')

  await anna.goto(`/b/${ids().key}/home`)
  await expect(anna.locator(T0('home-need-ads-'))).toContainText(
    'Review 1 ad in Wanda · first look',
  )
  // R.6.10 and R.6.7: the list says "New version to review"; the folder stays Hook A, B, C (it read B, C, A).
  await anna.goto(`/b/${ids().key}/ads?all=1`)
  await expect(anna.locator(T0('ads-batch-status-'))).toHaveText('New version to review')
  await anna.locator(T0('ads-batch-open-')).first().click()
  await expect(anna.locator(T0('ads-card-label-'))).toHaveText([/Hook A/, /Hook B/, /Hook C/])
})

test('library: the brand’s Ad library holds the two ads the client approved', async () => {
  await ada.goto(`/brands/${ids().bolt}`)
  await ada.locator(T('brand-detail-tab-library')).click()
  await expect(ada.locator(T('brand-ad-library'))).toBeVisible({ timeout: 30_000 })
  // R.6.7 and R.6.16: in hook order, the card says the hook and version only; "Download all" for the creator.
  const tiles = ada.locator(T0('brand-ad-library-item-'))
  await expect(tiles).toHaveText([/Hook B · V1/, /Hook C · V1/])
  await expect(tiles.first()).not.toContainText('Wanda')
  await expect(ada.locator(T0('brand-ad-library-all-creator-'))).toContainText('Download all (2)')
  // The library's own player plays (its link is set by script: media.ts, fixed in b29462a5), and the link is not in the markup.
  await ada.locator(T0('brand-ad-library-play-')).first().click()
  const video = ada.locator(T('brand-ad-library-video'))
  await expect(video).toBeVisible()
  await expect
    .poll(async () => video.evaluate((v: HTMLVideoElement) => v.readyState), { timeout: 30_000 })
    .toBeGreaterThanOrEqual(2)
  await noSignedLink(ada)
  await atWidth(ada, 1600, 'agency-f-library')
  await atWidth(ada, 390, 'agency-f-library')
})
