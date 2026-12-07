import { copyFileSync, mkdirSync } from 'node:fs'

import {
  expect,
  test,
  type APIRequestContext,
  type Browser,
  type BrowserContext,
  type Page,
} from '@playwright/test'

import { mailsTo, signInThroughPage, testAddress } from '../fixtures/stack'
import { ADMIN, ANNA, Agent, DORA, MAIN, ids, portalKey, setFlag } from './kit'

/**
 * PL-6X.2 checks. A real browser against the throwaway database `pl6x2_e2e` (Pl6x2WalkSeeder) and a REAL object store (MinIO): the portal's
 * top bar with the flag on and off, Home's items, inviting a colleague (and the mail in the catcher), the "Added by client" badge on the agency
 * side, a file sent from the Files page (resume after a broken part, download, remove), a file request answered by an upload, a request
 * withdrawn by the agency, a person of another brand reaching nothing, and no sideways scroll at 390 px. Serial (one seeded world).
 * Screenshots go to /tmp/pl6x2/shots. No file name, address, signed link or answer text is written to a log or to a screenshot name.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl6x2/shots'
const PDF = '/tmp/pl6x2/e2e-price-list.pdf'
const PNG = '/tmp/pl6x2/e2e-logo.png'
const BIG_ZIP = '/tmp/pl6x2/big.zip'

const agents: Record<string, Agent> = {}
async function as(email: string): Promise<Agent> {
  agents[email] ??= await Agent.signIn(email)
  return agents[email]
}

async function agencyContext(browser: Browser, width: number): Promise<[BrowserContext, Page]> {
  const admin = await as(ADMIN)
  const context = await browser.newContext({
    viewport: { width, height: width < 600 ? 844 : 900 },
    storageState: await admin.storageState(),
  })
  return [context, await context.newPage()]
}

const signedIn = new Map<string, Awaited<ReturnType<BrowserContext['storageState']>>>()

/** The sign-in code route allows three codes per address in ten minutes, so each person signs in once and the others reuse that browser. */
async function clientContext(
  browser: Browser,
  request: APIRequestContext,
  key: string,
  email: string,
  width = 1600,
): Promise<[BrowserContext, Page]> {
  const stateKey = `${key}:${email}`
  const options = {
    baseURL: 'http://portal.localhost:5175',
    viewport: { width, height: width < 600 ? 844 : 900 },
  }
  const known = signedIn.get(stateKey)
  const context = await browser.newContext(known ? { ...options, storageState: known } : options)
  const page = await context.newPage()
  if (!known) {
    await signInThroughPage(page, request, key, email)
    signedIn.set(stateKey, await context.storageState())
  }
  return [context, page]
}

async function noRawKeys(page: Page): Promise<void> {
  const text = await page.locator('body').innerText()
  expect(
    text.match(/\b(?:app|files|team|home|shell|cv|q)\.[a-zA-Z]+\.[A-Za-z.]+|\{[a-z]+\}/g) ?? [],
  ).toEqual([])
}

async function snap(page: Page, file: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.waitForTimeout(500)
  await noRawKeys(page)
  await page.screenshot({ path: `${SHOTS}/${file}` })
}

async function noSideways(page: Page): Promise<void> {
  const [scroll, width] = await page.evaluate(() => [
    document.documentElement.scrollWidth,
    document.documentElement.clientWidth,
  ])
  expect(scroll).toBeLessThanOrEqual(width)
}

const t = (page: Page, id: string) => page.locator(`[data-test="${id}"]`)
/** The real input: the data-test sits on the element itself or on the Vuetify field around it. */
const field = (page: Page, id: string) =>
  page.locator(`[data-test="${id}"]:is(input,textarea), [data-test="${id}"] input`).first()
const fileRow = (page: Page, name: string) =>
  page.locator('[data-test^="files-file-"]').filter({ hasText: name })

let boltKey = ''
let snacksKey = ''
const base = `/agencies/${I.agency}/brands/${I.bolt}`

test.beforeAll(async ({ request }) => {
  console.log('[pl6x2 e2e] database: pl6x2_e2e')
  await setFlag(request, 'client_onboarding_enabled', true)
  const admin = await as(ADMIN)
  const shape = { ...I, wave: '', snacksWave: '', otherWave: '' }
  boltKey = await portalKey(admin, shape, I.bolt)
  snacksKey = await portalKey(admin, shape, I.snacks)
  expect(boltKey).not.toBe('')
  expect(snacksKey).not.toBe('')
})

test.afterAll(async ({ request }) => {
  await setFlag(request, 'client_onboarding_enabled', true)
})

test('top bar: Files and Team with the flag on, neither with it off; the agency page gains no panel', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/home`)
  await expect(t(page, 'portal-nav-files')).toBeVisible()
  await expect(t(page, 'portal-nav-team')).toBeVisible()
  await snap(page, 'topbar-on-1600.png')

  await setFlag(request, 'client_onboarding_enabled', false)
  await page.reload()
  await expect(t(page, 'home-heading')).toBeVisible()
  await expect(t(page, 'portal-nav-files')).toHaveCount(0)
  await expect(t(page, 'portal-nav-team')).toHaveCount(0)
  await expect(t(page, 'home-needs')).toHaveCount(0)
  await snap(page, 'topbar-off-1600.png')
  await ctx.close()

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(agencyPage.getByRole('heading', { name: 'Bolt Food' }).first()).toBeVisible()
  await expect(t(agencyPage, 'client-access-panel')).toBeVisible()
  await expect(t(agencyPage, 'brand-requests')).toHaveCount(0)
  await agency.close()

  await setFlag(request, 'client_onboarding_enabled', true)
})

test('Home: the questionnaire, the file asked for, the scripts and the kick-off call are items', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/home`)
  const needs = t(page, 'home-needs')
  await expect(needs).toContainText(/questionnaire/i)
  await expect(needs).toContainText(/asked for/i)
  await expect(t(page, 'home-kickoff')).toBeVisible()
  // A1: the wave is a task: "Approve <n> items in <wave>", no sub-line, a button "Review"
  const wave = page.locator('[data-test^="home-need-wave-"]').first()
  await expect(wave.locator('h3')).toHaveText(/^Approve \d+ items? in Scripts Wave 1$/)
  await expect(wave.locator('p')).toHaveCount(0)
  await expect(wave.locator('[data-test="home-need-open"]')).toHaveText('Review')
  await snap(page, 'home-1600.png')
  // the file item leads to the Files page with that request chosen
  await needs.locator('[data-test="home-need-open"]').nth(1).click()
  await expect(t(page, 'files-page')).toBeVisible()
  await ctx.close()
})

let colleague = ''

test('Team: Anna invites a colleague; the mail arrives in the catcher; the agency sees "Added by client"', async ({
  browser,
  request,
}) => {
  colleague = testAddress('colleague')
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/team`)
  await expect(t(page, 'team-heading')).toBeVisible()
  await field(page, 'team-name').fill('Olga Other')
  await field(page, 'team-email').fill(colleague)
  await t(page, 'team-send').click()
  await expect(t(page, 'team-sent')).toBeVisible()
  await snap(page, 'team-1600.png')

  await expect
    .poll(async () => (await mailsTo(request, colleague)).length, { timeout: 15_000 })
    .toBeGreaterThan(0)
  const mail = (await mailsTo(request, colleague))[0] ?? ''
  expect(mail).toContain('invited to the Bolt Food portal')
  expect(mail).toContain('Your first step')
  expect(mail).not.toContain('Anna')
  await ctx.close()

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(t(agencyPage, 'client-access-added-by-client').first()).toBeVisible()
  await expect(t(agencyPage, 'client-access-badge').first()).toBeVisible()
  await agencyPage.screenshot({ path: `${SHOTS}/agency-badge-1600.png` })
  await agency.close()
})

test('Files: send a file, download it, remove it', async ({ browser, request }) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toBeVisible()
  await t(page, 'files-input').setInputFiles(PDF)
  await expect(fileRow(page, 'e2e-price-list.pdf')).toBeVisible({ timeout: 30_000 })
  await expect(fileRow(page, 'e2e-price-list.pdf')).toContainText('Anna Client')
  await snap(page, 'files-1600.png')

  const [download] = await Promise.all([
    page.waitForEvent('download'),
    fileRow(page, 'e2e-price-list.pdf').locator('[data-test^="files-download-"]').click(),
  ])
  expect(download.suggestedFilename()).toBe('e2e-price-list.pdf')

  await fileRow(page, 'e2e-price-list.pdf')
    .getByRole('button', { name: /^remove$/i })
    .click()
  await page.locator('[data-test^="files-remove-yes-"]').click()
  await expect(fileRow(page, 'e2e-price-list.pdf')).toHaveCount(0)
  await ctx.close()
})

test('Files: a part that breaks stops the upload; Retry resumes it and the file arrives', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toBeVisible()
  let broken = true
  await page.route(/partNumber=2/, (route) => (broken ? route.abort() : route.continue()))
  await t(page, 'files-input').setInputFiles(BIG_ZIP)
  const retry = page.locator('[data-test^="files-retry-"]').first()
  await expect(retry).toBeVisible({ timeout: 60_000 })
  broken = false
  await retry.click()
  await expect(fileRow(page, 'big.zip')).toBeVisible({ timeout: 60_000 })
  await fileRow(page, 'big.zip')
    .getByRole('button', { name: /^remove$/i })
    .click()
  await page.locator('[data-test^="files-remove-yes-"]').click()
  await expect(fileRow(page, 'big.zip')).toHaveCount(0)
  await ctx.close()
})

test('request: the agency asks, Anna answers with an upload for it, the request is fulfilled', async ({
  browser,
  request,
}) => {
  const admin = await as(ADMIN)
  const made = await admin.send('POST', `${base}/file-requests`, { title: 'Logo vector' })
  expect(made.status).toBe(201)
  const id = made.json.data.id as string

  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, `files-request-${id}`)).toBeVisible()
  const chooser = page.waitForEvent('filechooser')
  await t(page, `files-request-upload-${id}`).click()
  await (await chooser).setFiles(PNG)
  await expect(t(page, `files-request-${id}`)).toHaveCount(0, { timeout: 30_000 })
  await snap(page, 'files-fulfilled-1600.png')
  await ctx.close()

  const listed = await admin.send('GET', `${base}/file-requests`)
  const row = (listed.json.data as Array<{ id: string; status: string }>).find((r) => r.id === id)
  expect(row?.status).toBe('fulfilled')

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(t(agencyPage, `brand-request-status-${id}`)).toContainText(/fulfilled/i)
  await agency.close()
})

test('request: the agency withdraws one; the client no longer sees it', async ({
  browser,
  request,
}) => {
  const admin = await as(ADMIN)
  const made = await admin.send('POST', `${base}/file-requests`, { title: 'Old banner' })
  expect(made.status).toBe(201)
  const id = made.json.data.id as string

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await t(agencyPage, `brand-request-withdraw-${id}`).click()
  await expect(t(agencyPage, `brand-request-status-${id}`)).toContainText(/withdrawn/i)
  await agency.close()

  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toBeVisible()
  await expect(t(page, `files-request-${id}`)).toHaveCount(0)
  await ctx.close()
})

const EXTRA = '/tmp/pl6x2/e2e-extra.pdf'
let twoFilesRequest = ''

test('Files: the three boxes and the list carry the rulings A2 titles; no request, no request box', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toBeVisible()
  await expect(t(page, 'files-requests-title')).toHaveText('Requested by your agency')
  await expect(t(page, 'files-requests-line')).toHaveText('Your agency is waiting for these files.')
  await expect(t(page, 'files-uploader-title')).toHaveText('Send other files')
  await expect(t(page, 'files-uploader-line')).toHaveText(
    'Anything else you want your agency to have.',
  )
  await expect(t(page, 'files-list-title')).toHaveText('Sent files')
  await snap(page, 'files-sections-1600.png')
  await ctx.close()

  // Dora's brand has no open request: there is no request box at all
  const [dora, doraPage] = await clientContext(browser, request, snacksKey, DORA)
  await doraPage.goto(`/b/${snacksKey}/files`)
  await expect(t(doraPage, 'files-uploader-title')).toBeVisible()
  await expect(t(doraPage, 'files-requests')).toHaveCount(0)
  await dora.close()
})

test('note: a note typed with a file is stored, shown on the Files list and beside the uploader in the agency panel; 500 characters is the limit', async ({
  browser,
  request,
}) => {
  const note = 'This is the current price list, valid from January.'
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toBeVisible()
  await field(page, 'files-note-other').fill(`  ${note}  `)
  await expect(t(page, 'files-note-other-count')).toContainText('/ 500')
  await t(page, 'files-input').setInputFiles(PDF)
  await expect(fileRow(page, 'e2e-price-list.pdf')).toBeVisible({ timeout: 30_000 })
  await expect(
    fileRow(page, 'e2e-price-list.pdf').locator('[data-test^="files-file-note-"]'),
  ).toHaveText(note)
  await snap(page, 'files-note-1600.png')
  // the box accepts no more than 500 characters
  await field(page, 'files-note-other').fill('')
  await field(page, 'files-note-other').focus()
  await page.keyboard.insertText('x'.repeat(600))
  expect(await field(page, 'files-note-other').inputValue()).toHaveLength(500)
  await ctx.close()

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  const shown = agencyPage.locator('[data-test^="brand-file-note-"]').filter({ hasText: note })
  await expect(shown).toHaveCount(1)
  await agencyPage.locator('[data-test^="brand-file-note-"]').first().scrollIntoViewIfNeeded()
  await agencyPage.screenshot({ path: `${SHOTS}/agency-note-1600.png` })
  await agency.close()

  // another brand's client sees none of it
  const [dora, doraPage] = await clientContext(browser, request, snacksKey, DORA)
  await doraPage.goto(`/b/${snacksKey}/files`)
  await expect(t(doraPage, 'files-uploader-title')).toBeVisible()
  await expect(doraPage.locator('body')).not.toContainText(note)
  await dora.close()
})

test('request: two files for one request are both kept and listed, the request is fulfilled once; the agency row lists both', async ({
  browser,
  request,
}) => {
  const admin = await as(ADMIN)
  const made = await admin.send('POST', `${base}/file-requests`, { title: 'Two files please' })
  expect(made.status).toBe(201)
  twoFilesRequest = made.json.data.id as string

  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, `files-request-${twoFilesRequest}`)).toBeVisible()
  // earlier tests left a copy of each file in the list: count before and after
  const pdfBefore = await fileRow(page, 'e2e-price-list.pdf').count()
  const pngBefore = await fileRow(page, 'e2e-logo.png').count()
  const chooser = page.waitForEvent('filechooser')
  await t(page, `files-request-upload-${twoFilesRequest}`).click()
  await (await chooser).setFiles([PDF, PNG])
  await expect(t(page, `files-request-${twoFilesRequest}`)).toHaveCount(0, { timeout: 30_000 })
  await expect(t(page, `files-fulfilled-${twoFilesRequest}`)).toBeVisible()
  await expect(fileRow(page, 'e2e-price-list.pdf')).toHaveCount(pdfBefore + 1, { timeout: 30_000 })
  await expect(fileRow(page, 'e2e-logo.png')).toHaveCount(pngBefore + 1, { timeout: 30_000 })
  await snap(page, 'files-two-1600.png')
  await ctx.close()

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(t(agencyPage, `brand-request-status-${twoFilesRequest}`)).toContainText(/fulfilled/i)
  await expect(
    agencyPage.locator(`[data-test^="brand-request-file-${twoFilesRequest}-"]`),
  ).toHaveCount(2)
  await agencyPage.screenshot({ path: `${SHOTS}/agency-two-files-1600.png` })
  await agency.close()
})

test('request: a fulfilled request still takes "Add another file"; the agency row then lists three', async ({
  browser,
  request,
}) => {
  copyFileSync(PDF, EXTRA)
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-fulfilled-title')).toHaveText('Fulfilled')
  const chooser = page.waitForEvent('filechooser')
  await t(page, `files-fulfilled-add-${twoFilesRequest}`).click()
  await (await chooser).setFiles(EXTRA)
  await expect(fileRow(page, 'e2e-extra.pdf')).toBeVisible({ timeout: 30_000 })
  // it stays a fulfilled request (it does not come back as open)
  await expect(t(page, `files-request-${twoFilesRequest}`)).toHaveCount(0)
  await expect(t(page, `files-fulfilled-${twoFilesRequest}`)).toBeVisible()
  await snap(page, 'files-add-another-1600.png')
  await ctx.close()

  const [agency, agencyPage] = await agencyContext(browser, 1600)
  await agencyPage.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(
    agencyPage.locator(`[data-test^="brand-request-file-${twoFilesRequest}-"]`),
  ).toHaveCount(3)
  await agency.close()
})

test('another brand: Dora reaches nothing of Bolt Food', async ({ browser, request }) => {
  const [ctx, page] = await clientContext(browser, request, snacksKey, DORA)
  await page.goto(`/b/${snacksKey}/files`)
  await expect(t(page, 'files-empty')).toBeVisible()
  await expect(page.locator('body')).not.toContainText('Product photos')
  await expect(page.locator('body')).not.toContainText('Anna Client')
  await page.goto(`/b/${snacksKey}/team`)
  await expect(t(page, 'team-list')).toBeVisible()
  await expect(page.locator('body')).not.toContainText('Ben Client')
  // Bolt Food's own address with Dora's sign-in: she is not on its list, so nothing opens
  await page.goto(`/b/${boltKey}/files`)
  await expect(t(page, 'files-list')).toHaveCount(0)
  await expect(page.locator('body')).not.toContainText('Product photos')
  await ctx.close()
})

test('390 px: Home, Files and Team do not scroll sideways', async ({ browser, request }) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA, 390)
  for (const [route, ready] of [
    ['home', 'home-needs'],
    ['files', 'files-list'],
    ['team', 'team-list'],
  ] as const) {
    await page.goto(`/b/${boltKey}/${route}`)
    await expect(t(page, ready)).toBeVisible()
    await noSideways(page)
    await snap(page, `${route}-390.png`)
  }
  await ctx.close()
})
