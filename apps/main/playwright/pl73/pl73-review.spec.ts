import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, EDNA, ELI, noSignedLink, playsUnlinked, signInAgency, signInMain } from '../pl71/kit'

/**
 * PL-7.3 — the review player and the revision round in a real browser, against the real API, a real object store (MinIO) and the
 * seeded walk world (`pl73_e2e`):
 *   - agency (Ada): Emil's comments in time order with markers; clicking a drawn comment's text jumps there and draws its shapes;
 *   - Filip (no comment yet): a rectangle drawn and sent with a comment comes back after a reload, one shape;
 *   - "Ask for changes" with no comment on the version refuses an empty note and takes one with a note; Approve locks the ad;
 *   - Hana: the approved ad is locked; Dana: ad 3 is back in review because its hook changed; the wave lists show the review line;
 *     Review Wave 2's deliverables say "Ready for the client: Yes" with the "comes later" line, wave 1 says No (control);
 *   - editor (Edna): the Revisions menu count; Hana's round: the approved ad has no uploader; tick and reply; a new version on each ad
 *     sent back closes the replies and enables Resubmit; after Resubmit the job is in review and leaves the open list;
 *   - Eli (editor of other jobs) sees Dana under "waiting" and is refused Hana's round (control: his own round list opens).
 * Run ALONE: `pnpm exec playwright test --config playwright.pl73.config.ts playwright/pl73/pl73-review.spec.ts`.
 */

interface Ids {
  hanaJob: string
  danaJob: string
  filipJob: string
  emilJob: string
  brand: string
  wave1: string
  wave2: string
  campaign: string
}
const ids = (): Ids => JSON.parse(readFileSync('/tmp/pl73/ids.json', 'utf8')) as Ids
const MEDIA = fileURLToPath(new URL('../../../api/database/seeders/walk-media/', import.meta.url))
const V2 = `${MEDIA}pl73-ad-portrait-v2-20s.mp4`
const T = (id: string): string => `[data-test="${id}"]`
const T0 = (prefix: string): string => `[data-test^="${prefix}"]`
const review = (job: string): string =>
  `/brands/${ids().brand}/waves/${ids().wave1}/editing/jobs/${job}/review`

test.describe.configure({ mode: 'serial' })

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

async function openReview(page: Page, job: string): Promise<void> {
  await page.goto(review(job))
  await expect(page.locator(T('review-player'))).toBeVisible({ timeout: 30_000 })
  await expect
    .poll(
      () => page.locator(T('review-video')).evaluate((v) => (v as HTMLVideoElement).readyState),
      {
        timeout: 30_000,
      },
    )
    .toBeGreaterThanOrEqual(1)
  await noSignedLink(page)
}

test('agency: comments, a click on a drawn comment, and a drawing that comes back after a reload', async ({
  page,
}) => {
  await signInAgency(page, ADA)
  await openReview(page, ids().emilJob)
  await playsUnlinked(page, T('review-video')) // PL-8X, tech-debt 189
  await expect(page.locator(T0('review-comment-time-'))).toHaveCount(3)
  await expect(page.locator(T0('review-marker-'))).toHaveCount(3)
  await expect(page.locator(T0('review-ad-')).first()).toContainText('Ad 1 · Hook A')
  // Nothing drawn until a drawn comment is chosen; its text (not only the time chip) jumps there.
  await expect(page.locator(`${T('review-drawing-layer')} ${T('review-shape')}`)).toHaveCount(0)
  await page.locator(T0('review-comment-body-')).first().click()
  await expect(page.locator(T('review-time'))).toContainText('0:02.0')
  await expect(
    page.locator(`${T('review-drawing-layer')} ${T('review-shape')}`).first(),
  ).toBeVisible()

  await openReview(page, ids().filipJob)
  await expect(page.locator(T('review-comments-empty'))).toBeVisible()
  await page.locator(T('review-composer-draw')).click()
  await page.locator(T('review-draw-tool-rect')).click()
  const box = await page.locator(T('review-drawing-layer')).boundingBox()
  if (box === null) throw new Error('no drawing layer')
  await page.mouse.move(box.x + box.width * 0.3, box.y + box.height * 0.3)
  await page.mouse.down()
  await page.mouse.move(box.x + box.width * 0.6, box.y + box.height * 0.5, { steps: 8 })
  await page.mouse.up()
  await page
    .locator(`${T('review-composer-input')} textarea:not([readonly])`)
    .fill('Keep the logo inside this box.')
  await page.locator(T('review-composer-send')).click()
  await expect(page.locator(T0('review-comment-drawing-'))).toHaveCount(1, { timeout: 15_000 })
  await page.reload()
  await expect(page.locator(T0('review-comment-body-')).first()).toBeVisible({ timeout: 30_000 })
  await page.locator(T0('review-comment-body-')).first().click()
  await expect(page.locator(`${T('review-drawing-layer')} ${T('review-shape')}`)).toHaveCount(1)
})

test('walk C1, C2, C3: replies past three fold; Dana opens on V2; a V1 comment shows its drawing as a ghost', async ({
  page,
}) => {
  await signInAgency(page, ADA)
  // C1: Emil's first comment carries four replies from both sides; three show, the fourth behind "more".
  await openReview(page, ids().emilJob)
  await expect(page.locator(T0('review-reply-body-'))).toHaveCount(3)
  await expect(page.locator(T0('review-replies-more-'))).toHaveCount(1)
  await page.locator(T0('review-replies-more-')).first().click()
  await expect(page.locator(T0('review-reply-body-'))).toHaveCount(4)
  await expect(page.locator(T0('review-replies-more-'))).toHaveCount(0)
  // C3: the review opens on the current version, with no ?version in the address.
  await openReview(page, ids().danaJob)
  expect(new URL(page.url()).searchParams.has('version')).toBe(false)
  // C2: the V1 comments are folded under the current version; a click shows the V1 drawing, labelled, on V2.
  await expect(page.locator(T('earlier-comments-toggle'))).toContainText('V1')
  await expect(page.locator(T('review-ghost-label'))).toHaveCount(0)
  await page.locator(T('earlier-comments-toggle')).click()
  await page
    .locator(`${T0('earlier-comment-')}:not(${T0('earlier-comments')})`)
    .first()
    .click()
  await expect(page.locator(T('review-ghost-label'))).toContainText('V1')
  expect(new URL(page.url()).searchParams.has('version')).toBe(false)
})

test('walk C5: the wave board shows each in-review job as an "Ads" chip', async ({ page }) => {
  await signInAgency(page, ADA)
  await page.goto(`/campaigns/${ids().campaign}?tab=board`)
  const chips = page.locator(T0('board-card-ads-'))
  await expect(chips).toHaveCount(4, { timeout: 30_000 })
  const states = (
    await chips.evaluateAll((els) => els.map((e) => e.getAttribute('data-ads')))
  ).sort()
  expect(states).toEqual(['changes_requested', 'in_review', 'in_review', 'partly'])
  await expect(page.locator('[data-ads="partly"]')).toHaveText('Ads: 1 of 3 approved by agency')
  await expect(page.locator('[data-ads="changes_requested"]')).toHaveText('Ads: changes requested')
})

test('walk C10: the team bell opens the job review; the editor bell opens the round', async ({
  page,
  browser,
}) => {
  await signInAgency(page, ADA)
  await page.goto('/notifications')
  const team = page.locator(T0('notification-row'), { hasText: 'An editor sent a job for review.' })
  await expect(team.first()).toBeVisible({ timeout: 30_000 })
  await team.first().click()
  await expect(page).toHaveURL(
    /\/brands\/[0-9A-Z]{26}\/waves\/[0-9A-Z]{26}\/editing\/jobs\/[0-9A-Z]{26}\/review/,
    {
      timeout: 30_000,
    },
  )
  await expect(page.locator(T('review-player'))).toBeVisible({ timeout: 30_000 })

  const edna = await (await browser.newContext()).newPage()
  await signInMain(edna, EDNA)
  await edna.goto('/editor/notifications')
  const editor = edna.locator(T0('notification-row'), { hasText: 'Changes were asked for' })
  await expect(editor.first()).toBeVisible({ timeout: 30_000 })
  await editor.first().click()
  await expect(edna).toHaveURL(new RegExp(`/editor/jobs/${ids().hanaJob}/revisions`), {
    timeout: 30_000,
  })
  await expect(edna.locator(T('editor-revision-ads'))).toBeVisible({ timeout: 30_000 })
})

test('agency: an empty note is refused only when the version has no comment; Approve locks the ad', async ({
  page,
}) => {
  await signInAgency(page, ADA)
  await openReview(page, ids().filipJob)
  // Ad 2 has no comment: the note is required.
  await page.locator(T0('review-ad-')).nth(1).click()
  await page.locator(T('review-ask-changes')).click()
  await expect(page.locator(T('review-changes-send'))).toBeDisabled()
  await page
    .locator(`${T('review-changes-note')} textarea:not([readonly])`)
    .fill('Shorter intro, please.')
  await expect(page.locator(T('review-changes-send'))).toBeEnabled()
  await page.locator(T('review-changes-cancel')).click()
  await expect(page.locator(T('review-changes-dialog'))).toHaveCount(0)
  // Ad 1 has the comment above (control): an empty note may be sent. Not sent here; Approve ad 3 instead.
  await page.locator(T0('review-ad-')).nth(0).click()
  await page.locator(T('review-ask-changes')).click()
  await expect(page.locator(T('review-changes-send'))).toBeEnabled()
  await page.locator(T('review-changes-cancel')).click()
  await expect(page.locator(T('review-changes-dialog'))).toHaveCount(0)
  await page.locator(T0('review-ad-')).nth(2).click()
  await page.locator(T('review-approve')).click()
  await expect(page.locator(T('review-decision-locked'))).toBeVisible({ timeout: 15_000 })
  await expect(page.locator(T('review-approve'))).toHaveCount(0)
})

test('agency: the locked ad, the hook change, the review lines and ready for the client', async ({
  page,
}) => {
  await signInAgency(page, ADA)
  await openReview(page, ids().hanaJob)
  await expect(page.locator(T('review-decision-locked'))).toBeVisible()
  await openReview(page, ids().danaJob)
  await page.locator(T0('review-ad-')).nth(2).click()
  await expect(page.locator(T('review-decision-hook-changed'))).toBeVisible()
  await page.goto(`/brands/${ids().brand}/waves/${ids().wave1}/editing`)
  await expect(page.locator(T(`wave-editing-job-review-${ids().hanaJob}`))).toContainText(
    'Round 1',
    {
      timeout: 30_000,
    },
  )
  await page.goto(`/brands/${ids().brand}/waves/${ids().wave1}/deliverables`)
  await expect(page.locator(T('deliverables-ready'))).toHaveAttribute('data-ready', 'no', {
    timeout: 30_000,
  })
  await expect(page.locator(T('deliverables-ready-later'))).toHaveCount(0)
  await page.goto(`/brands/${ids().brand}/waves/${ids().wave2}/deliverables`)
  await expect(page.locator(T('deliverables-ready'))).toHaveAttribute('data-ready', 'yes', {
    timeout: 30_000,
  })
  await expect(page.locator(T('deliverables-ready-later'))).toBeVisible()
})

test('editor: the round — tick, reply, new versions, resubmit; Eli waits on Dana and is refused Hana', async ({
  page,
  browser,
}) => {
  await signInMain(page, EDNA)
  await page.goto('/editor/jobs')
  await expect(page.locator(T('editor-nav-revisions-count'))).toHaveText('1', { timeout: 30_000 })
  await page.goto(`/editor/jobs/${ids().hanaJob}/revisions`)
  await expect(page.locator(T('editor-revision-ads'))).toBeVisible({ timeout: 30_000 })
  await expect(page.locator(T('editor-revision-resubmit'))).toBeDisabled()
  // Ad 1 approved: locked, no uploader.
  await page.locator(T0('editor-revision-ad-')).nth(0).click()
  await expect(page.locator(T('editor-revision-approved-locked'))).toBeVisible()
  await expect(page.locator(T0('ad-card-'))).toHaveCount(0)
  // Ad 3: tick Max's comment, reply, then the new version closes the replies.
  await page.locator(T0('editor-revision-ad-')).nth(2).click()
  await page
    .locator(`${T0('review-tick-')} input`)
    .first()
    .check()
  await expect(page.locator('[data-done="yes"]')).toHaveCount(1, { timeout: 15_000 })
  // Walk C1: the editor answers under the comment (the round has no new-comment box).
  await expect(page.locator(T('review-composer'))).toHaveCount(0)
  await page.locator(T0('review-reply-open-')).first().click()
  await page
    .locator(`${T0('review-reply-input-')} textarea:not([readonly])`)
    .fill('Cut, straight to the price.')
  await page.locator(T0('review-reply-send-')).first().click()
  await expect(page.locator(T0('review-reply-body-'))).toHaveCount(1, { timeout: 15_000 })
  await expect(page.locator(T0('review-reply-open-'))).toHaveCount(1)
  await page.locator(T0('ad-input-')).first().setInputFiles(V2)
  await expect(page.locator(T('editor-revision-version-2'))).toBeVisible({ timeout: 90_000 })
  await expect(page.locator(T0('review-reply-open-'))).toHaveCount(0)
  await expect(page.locator(T('editor-revision-resubmit'))).toBeDisabled()
  // Ad 2: a new version too; then Resubmit is enabled and sends the job back to review.
  await page.locator(T0('editor-revision-ad-')).nth(1).click()
  await page.locator(T0('ad-input-')).first().setInputFiles(V2)
  await expect(page.locator(T('editor-revision-version-2'))).toBeVisible({ timeout: 90_000 })
  await expect(page.locator(T('editor-revision-resubmit'))).toBeEnabled({ timeout: 15_000 })
  await page.locator(T('editor-revision-resubmit')).click()
  await expect(page.locator(T('editor-revision-resubmitted'))).toBeVisible({ timeout: 15_000 })
  await page.goto('/editor/revisions')
  await expect(
    page.locator(`${T('editor-revisions-waiting')} ${T(`editor-revisions-row-${ids().hanaJob}`)}`),
  ).toBeVisible({
    timeout: 30_000,
  })

  const eli = await (await browser.newContext()).newPage()
  await signInMain(eli, ELI)
  await eli.goto('/editor/revisions')
  await expect(
    eli.locator(`${T('editor-revisions-waiting')} ${T(`editor-revisions-row-${ids().danaJob}`)}`),
  ).toBeVisible({
    timeout: 30_000,
  })
  await expect(eli.locator(T(`editor-revisions-row-${ids().hanaJob}`))).toHaveCount(0)
  await eli.goto(`/editor/jobs/${ids().hanaJob}/revisions`)
  await expect(eli.locator(T('editor-revision-missing'))).toBeVisible({ timeout: 30_000 })
  await expect(eli.locator(T('editor-revision-ads'))).toHaveCount(0)
})
