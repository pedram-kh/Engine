import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import type { Page, Route } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { EDNA, ELI, MANAGER, signInAgency, signInMain } from '../pl71/kit'

/**
 * PL-7.2 — final ads in a real browser, against the real API, a real object store (MinIO) and the seeded walk world (`pl72_e2e`):
 *   - Edna uploads a final ad on Hana's job (no file yet); the store refuses the first PUTs, the card offers Resume, Resume finishes;
 *   - the thumbnail the browser made is shown; a second version becomes V2 and current;
 *   - with every ad uploaded Submit is enabled; after submit the page is read only ("In review"), also after a reload;
 *   - the agency (Max, manager) sees the wave's deliverables with Hana's 3/3 and nothing to change; the editor's deliverables say
 *     read only;
 *   - Eli (editor of another job) is refused Hana's upload page, and opens his own job's page (control).
 * Run ALONE: `pnpm exec playwright test --config playwright.pl72.config.ts playwright/pl72/pl72-ads.spec.ts`.
 */

interface Ids {
  hanaJob: string
  danaJob: string
  filipJob: string
  brand: string
  wave: string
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
  const thumb = page.locator(`${T(`ad-card-${ads[0]}`)} img`).first()
  await expect
    .poll(() => thumb.evaluate((i: HTMLImageElement) => i.complete && i.naturalWidth > 0), {
      timeout: 30_000,
    })
    .toBe(true)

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

  const ctx = await browser.newContext()
  const editor = await ctx.newPage()
  await signInMain(editor, EDNA)
  await editor.goto('/editor/deliverables')
  await expect(editor.locator(T('deliverables-counts'))).toBeVisible({ timeout: 30_000 })
  await expect(editor.locator(T('deliverables-read-only'))).toBeVisible()
  await expect(editor.locator(T(`deliverables-job-count-${hanaJob}`))).toContainText('3/3')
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
