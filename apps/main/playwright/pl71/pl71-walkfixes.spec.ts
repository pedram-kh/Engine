import type { Locator, Page } from '@playwright/test'

import { expect, test } from '../fixtures/test'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'

import { EDNA, MANAGER, STAFF, ids, signInAgency, signInMain } from './kit'

/**
 * PL-7.1 walk fixes A4, A5 and A7 in a real browser, against the real API and the seeded walk world (database `pl71_e2e`):
 *   - A4: Edna asks a question on her job in the questions panel (the Notes panel since PL-7.2 walk fix B1); the manager and staff read it in the wave's Editing job
 *     panel and can answer (ruling f: the team answers); a pool preview has no questions panel;
 *   - A5: the job page has one "Download everything", top right, with the queue's hint; none in the files card; a hook or line has
 *     "Download clips: n" only when it has 2 or more clips;
 *   - A7: Edna claims Filip's job and his card moves to In edits on the board; she gives it back and the card is back in
 *     "Submitted / in review".
 * Run ALONE: `pnpm exec playwright test --config playwright.pl71.config.ts playwright/pl71/pl71-walkfixes.spec.ts`.
 */

test.describe.configure({ mode: 'serial' })

test.beforeEach(async ({ request }) => {
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
})
test.afterEach(async ({ request }) => {
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

const QUESTION = 'Is the end card the same for every ad? (E2E)'

// PL-7.2 walk fix B1: the questions are the strategy steps' Notes panel, always open (no toggle); "open" waits for its thread.
async function openQuestions(scope: Locator): Promise<Locator> {
  const panel = scope.locator('[data-test="questions-panel"]')
  await expect(panel.locator('[data-test="editing-questions-thread"]')).toBeVisible({
    timeout: 30_000,
  })
  await expect(panel.locator('[data-test="questions-loading"]')).toHaveCount(0)
  return panel
}

async function openWaveJob(page: Page, job: string): Promise<Locator> {
  const { brand, wave } = ids()
  await page.goto(`/brands/${brand}/waves/${wave}/editing`)
  await page.locator(`[data-test="wave-editing-open-${job}"]`).click()
  const panel = page.locator('[data-test="editing-job-panel"]')
  await expect(panel).toBeVisible()
  return panel
}

test('A4: a question on the job reaches the wave Editing panel for the manager and staff', async ({
  page,
  browser,
}) => {
  const { hanaJob } = ids()
  await signInMain(page, EDNA)
  await page.goto(`/editor/jobs/${hanaJob}`)
  const mine = page.locator('[data-test="editor-job-questions"]')
  const asked = await openQuestions(mine)
  await asked.locator('[data-test="editing-thread-input"] textarea').first().fill(QUESTION)
  await asked.locator('[data-test="editing-thread-send"]').click()
  await expect(asked.locator('[data-test="message-body"]')).toContainText(QUESTION)

  const manager = await (await browser.newContext()).newPage()
  await signInAgency(manager, MANAGER)
  const panel = await openWaveJob(manager, hanaJob)
  const managerQs = await openQuestions(panel)
  await expect(managerQs.locator('[data-test="message-body"]')).toContainText(QUESTION)
  await expect(managerQs.locator('[data-test="editing-thread-input"]')).toBeVisible()
  await manager.context().close()

  const staff = await (await browser.newContext()).newPage()
  await signInAgency(staff, STAFF)
  const read = await openWaveJob(staff, hanaJob)
  const staffQs = await openQuestions(read)
  await expect(staffQs.locator('[data-test="message-body"]')).toContainText(QUESTION)
  // PL-7.1 ruling f: "the editor asks and the team answers"; staff are team, and the server's `can.message` says so.
  await expect(staffQs.locator('[data-test="editing-thread-input"]')).toBeVisible()
  await staff.context().close()

  // The control the other way: on a pool job (a preview, not hers) the card says "claim first" and has no questions panel.
  const { filipJob } = ids()
  await page.goto(`/editor/jobs/${filipJob}`)
  await expect(page.locator('[data-test="editor-job-preview"]')).toBeVisible()
  const preview = page.locator('[data-test="editor-job-questions"]')
  await expect(preview).toBeVisible()
  await expect(preview.locator('[data-test="editing-questions"]')).toHaveCount(0)
})

test('A5: one "Download everything" with its hint; a block button only for 2 or more clips', async ({
  page,
}) => {
  const { hanaJob } = ids()
  await signInMain(page, EDNA)
  await page.goto(`/editor/jobs/${hanaJob}`)
  await expect(page.locator('[data-test="editor-job-title"]')).toBeVisible()

  await expect(page.locator('[data-test="editor-job-download-all"]')).toHaveCount(1)
  // PL-8 walk R.6.1: the hint is the button's own now: not there until the button is hovered.
  await expect(page.locator('[data-test="editor-job-download-hint"]:visible')).toHaveCount(0)
  await page.locator('[data-test="editor-job-download-all"]').hover()
  await expect(page.locator('[data-test="editor-job-download-hint"]')).toBeVisible()
  await page.mouse.move(0, 0)
  const files = page.locator('[data-test="editor-job-files"]')
  await expect(files).toBeVisible()
  await expect(files.locator('[data-test="editor-job-download-all"]')).toHaveCount(0)

  const blocks = page.locator('.job__block')
  const n = await blocks.count()
  expect(n).toBeGreaterThan(0)
  const seen: string[] = []
  for (let i = 0; i < n; i++) {
    const block = blocks.nth(i)
    const clips = await block.locator('[data-test^="editing-clip-download-"]').count()
    const button = block.locator('[data-test^="editor-block-download-"]')
    await expect(button, `block ${i} with ${clips} clips`).toHaveCount(clips >= 2 ? 1 : 0)
    if (clips >= 2) await expect(button).toContainText(String(clips))
    seen.push(`${(await block.getAttribute('data-test')) ?? '?'}=${clips}`)
  }
  console.log(`[pl71 A5] blocks and their clips: ${seen.join(', ')}`)
})

/** The board's column with this name (exact), on the campaign page's Board tab. */
function column(page: Page, name: string): Locator {
  return page.locator('.board-column').filter({
    has: page.locator('[data-test^="board-column-name-"]', {
      hasText: new RegExp(`^\\s*${name.replace(/[/]/g, '\\/')}\\s*$`),
    }),
  })
}

async function openBoard(page: Page): Promise<void> {
  const { campaign } = ids()
  await page.goto(`/campaigns/${campaign}`)
  await page.locator('[data-test="tab-board"]').click()
  await expect(page.locator('[data-test="board-view"]')).toBeVisible()
  await expect(page.locator('.board-column').first()).toBeVisible()
}

test('A7: a claim moves the card to In edits; the give-back moves it back to Submitted', async ({
  page,
  browser,
}) => {
  const { filipJob } = ids()
  const manager = await (await browser.newContext()).newPage()
  await signInAgency(manager, MANAGER)
  await openBoard(manager)
  const filipIn = (name: string): Locator =>
    column(manager, name).locator('[data-test^="board-card-name-"]', { hasText: 'Filip Urban' })
  await expect(filipIn('Submitted / in review')).toHaveCount(1)
  await expect(filipIn('In edits')).toHaveCount(0)

  await signInMain(page, EDNA)
  await page.goto('/editor/pool')
  await page.locator(`[data-test="editing-claim-${filipJob}"]`).click()
  await expect(page).toHaveURL(new RegExp(`/editor/jobs/${filipJob}$`))

  await openBoard(manager)
  await expect(filipIn('In edits')).toHaveCount(1)
  await expect(filipIn('Submitted / in review')).toHaveCount(0)

  await page.locator('[data-test="editor-job-release"]').click()
  await expect(page).toHaveURL(/\/editor\/jobs$/)

  await openBoard(manager)
  await expect(filipIn('Submitted / in review')).toHaveCount(1)
  await expect(filipIn('In edits')).toHaveCount(0)
  await manager.context().close()
})
