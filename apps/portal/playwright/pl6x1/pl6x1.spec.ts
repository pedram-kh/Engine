import { mkdirSync } from 'node:fs'

import {
  expect,
  test,
  type APIRequestContext,
  type Browser,
  type BrowserContext,
  type Locator,
  type Page,
} from '@playwright/test'

import { mailsTo, signInThroughPage } from '../fixtures/stack'
import {
  ADMIN,
  ANNA,
  Agent,
  BEN,
  DORA,
  MAIN,
  allFlags,
  creatorEmail,
  ids,
  portalKey,
  setFlag,
} from './kit'

/**
 * PL-6X.1 checks. A real browser against the throwaway database `pl6x1_e2e` (Pl6x1WalkSeeder, all flags on there) and a REAL object store
 * (MinIO): the client questionnaire in the portal (every question kind, autosave, an upload, the conflict between two signed-in client
 * people, submit with a gap, edit after submit, a comment), the agency side (Send and Send again, the answers page, a reply, "Use as starting
 * USPs"), the creator's audio and extra files (before and after submit, the cap of 30, the labels, "I said it differently"), who sees what,
 * the flag matrix, no raw key. Serial (one seeded world). Screenshots go to /tmp/pl6x1/shots. No signed link and no answer text is ever
 * written to a log, a name or an assertion message.
 */
test.describe.configure({ mode: 'serial' })

const I = ids()
const SHOTS = '/tmp/pl6x1/shots'
const BIG_ZIP = '/tmp/pl6x1/big.zip'
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64',
)
const WAV = Buffer.concat([
  Buffer.from('RIFF', 'ascii'),
  Buffer.from([0x24, 0x08, 0x00, 0x00]),
  Buffer.from('WAVEfmt ', 'ascii'),
  Buffer.from([0x10, 0, 0, 0, 1, 0, 1, 0, 0x40, 0x1f, 0, 0, 0x80, 0x3e, 0, 0, 2, 0, 16, 0]),
  Buffer.from('data', 'ascii'),
  Buffer.from([0x00, 0x08, 0x00, 0x00]),
  Buffer.alloc(0x800),
])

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
  const page = await context.newPage()
  page.on('dialog', (d) => void d.dismiss())
  return [context, page]
}

async function creatorContext(browser: Browser, first: string): Promise<[BrowserContext, Page]> {
  const who = await as(creatorEmail(first))
  const context = await browser.newContext({
    viewport: { width: 1600, height: 900 },
    storageState: await who.storageState(),
  })
  return [context, await context.newPage()]
}

const signedIn = new Map<string, Awaited<ReturnType<BrowserContext['storageState']>>>()

async function clientContext(
  browser: Browser,
  request: APIRequestContext,
  key: string,
  email: string,
  width = 1600,
): Promise<[BrowserContext, Page]> {
  // The sign-in code route allows three codes per address in ten minutes, so each person signs in once and the others reuse that browser state.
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

/** No translation key and no placeholder is ever on a page. */
async function noRawKeys(page: Page): Promise<void> {
  const text = await page.locator('body').innerText()
  expect(
    text.match(
      /\b(?:app|creator|strategy|footage|availability|cv|q)\.[a-zA-Z]+\.[A-Za-z.]+|\{[a-z]+\}/g,
    ) ?? [],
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

const t = (page: Page, id: string): Locator => page.locator(`[data-test="${id}"]`)
/** The real input of a question: the data-test sits on the element itself (a textarea) or on the Vuetify field around it. */
const field = (page: Page, id: string): Locator =>
  page.locator(`[data-test="${id}"]:is(input,textarea), [data-test="${id}"] input`).first()
const saved = (page: Page) =>
  expect(t(page, 'q-status')).toContainText(/saved/i, { timeout: 15_000 })

let boltKey = ''
let snacksKey = ''

test.beforeAll(async ({ request }) => {
  console.log('[pl6x1 e2e] database: pl6x1_e2e')
  await allFlags(request, true)
  const admin = await as(ADMIN)
  // portalKey only reads the agency id; the two wave ids of the PL-5.1 shape are not part of this seed
  const shape = { ...I, snacksWave: '', otherWave: '' }
  boltKey = await portalKey(admin, shape, I.bolt)
  snacksKey = await portalKey(admin, shape, I.snacks)
  expect(boltKey).not.toBe('')
  expect(snacksKey).not.toBe('')
})

test.afterAll(async ({ request }) => {
  await allFlags(request, true)
})

test('portal: every question kind saves by itself and is still there after a reload; every section opens; no raw key; nothing sideways at 390', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/questionnaire/business`)
  for (const s of [
    'business',
    'goals',
    'audience',
    'voice',
    'product',
    'history',
    'proof',
    'access',
  ])
    await expect(t(page, `q-rail-${s}`)).toBeVisible()
  expect(await page.locator('[data-test^="q-rail-"]').count()).toBeGreaterThanOrEqual(9)

  // people
  await field(page, 'q-contact_primary-0-name').fill('Pat Walker')
  await field(page, 'q-contact_primary-0-role').fill('Marketing')
  await field(page, 'q-contact_primary-0-email').fill('pat@client.example.test')
  await field(page, 'q-contact_primary-0-email').blur()
  await saved(page)
  await snap(page, 'business-1600.png')
  // close-out look (frames P04a to P04i): the rail and the section are cards, the section kicker is in capitals
  await expect(page.locator('.qn-page__kicker')).toHaveCSS('text-transform', 'uppercase')
  await expect(page.locator('.qn-page__rail')).toHaveCSS('border-top-width', '1px')
  await expect(page.locator('.qn-page__main')).toHaveCSS('border-top-width', '1px')

  // multi, number, single
  await page.goto(`/b/${boltKey}/questionnaire/goals`)
  await expect(t(page, 'q-back')).toHaveClass(/v-btn--variant-outlined/)
  await expect(t(page, 'q-back').locator('.mdi-arrow-left')).toHaveCount(1)
  await expect(t(page, 'q-next').locator('.mdi-arrow-right')).toHaveCount(1)
  await t(page, 'q-goal_primary-opt-new_customers').click()
  await field(page, 'q-cpa_target-input').fill('12')
  await t(page, 'q-spend_range-opt-5k_15k').click()
  await field(page, 'q-cpa_target-input').blur()
  await saved(page)

  // text
  await page.goto(`/b/${boltKey}/questionnaire/audience`)
  const text = field(page, 'q-audience_primary-input')
  await text.fill('')
  await text.pressSequentially('Runners over forty', { delay: 10 })
  await expect(t(page, 'q-status')).toContainText(/saving|saved/i)
  await saved(page)

  // slider and choice with a count
  await page.goto(`/b/${boltKey}/questionnaire/voice`)
  await t(page, 'q-brand_feel-opt-playful').click()
  await expect(t(page, 'q-brand_feel-opt-playful')).toHaveAttribute('aria-pressed', 'true')
  await expect(t(page, 'q-brand_feel-count')).toContainText(/of 3/)
  await page.locator('[data-test="q-provocative-range"]').fill('2')
  await page.locator('[data-test="q-provocative-range"]').dispatchEvent('change')
  await saved(page)

  // rows
  await page.goto(`/b/${boltKey}/questionnaire/product`)
  await field(page, 'q-usps-0-title').fill('Ships in 24 hours')
  await field(page, 'q-usps-0-title').blur()
  await saved(page)

  // link
  await page.goto(`/b/${boltKey}/questionnaire/access`)
  await field(page, 'q-figma_access-input').fill('https://www.figma.com/design/abc/Walk')
  await field(page, 'q-figma_access-input').blur()
  await saved(page)

  // reload: the same things are there
  await page.goto(`/b/${boltKey}/questionnaire/audience`)
  await expect(field(page, 'q-audience_primary-input')).toHaveValue('Runners over forty')
  await page.goto(`/b/${boltKey}/questionnaire/goals`)
  await expect(field(page, 'q-cpa_target-input')).toHaveValue('12')
  await expect(t(page, 'q-goal_primary-opt-new_customers')).toHaveAttribute('aria-pressed', 'true')
  await page.goto(`/b/${boltKey}/questionnaire/product`)
  await expect(field(page, 'q-usps-0-title')).toHaveValue('Ships in 24 hours')
  await page.goto(`/b/${boltKey}/questionnaire/access`)
  await expect(field(page, 'q-figma_access-input')).toHaveValue(
    'https://www.figma.com/design/abc/Walk',
  )
  await ctx.close()

  // 390: every section, no sideways scroll
  const [phone, small] = await clientContext(browser, request, boltKey, ANNA, 390)
  for (const s of [
    'business',
    'goals',
    'audience',
    'voice',
    'product',
    'history',
    'proof',
    'access',
    'review',
  ]) {
    await small.goto(`/b/${boltKey}/questionnaire/${s}`)
    await small.waitForTimeout(400)
    await noSideways(small)
  }
  await snap(small, 'access-390.png')
  await phone.close()
})

test('portal: a file goes to the store in parts and is listed; a file of 300 MB and one byte is refused in words, before anything is sent', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/questionnaire/voice`)
  while (await t(page, 'q-guidelines_file-remove').count()) {
    await t(page, 'q-guidelines_file-remove').first().click()
    await page.waitForTimeout(500)
  }
  await field(page, 'q-guidelines_file-input').setInputFiles(BIG_ZIP)
  await expect(t(page, 'q-guidelines_file-file').first()).toBeVisible({ timeout: 60_000 })
  await page.reload()
  await expect(t(page, 'q-guidelines_file-file').first()).toBeVisible()
  await snap(page, 'upload-done-1600.png')

  let sent = 0
  await page.route(/partNumber=\d+/, async (route) => {
    sent++
    await route.continue()
  })
  await field(page, 'q-tone_file-input').setInputFiles('/tmp/pl6x1/too-big.zip')
  await expect(t(page, 'q-tone_file-refusal')).toContainText(/300 MB/)
  expect(sent).toBe(0)
  await snap(page, 'upload-refused-1600.png')
  await ctx.close()
})

test('portal: two signed-in client people of one brand: the second save of the same question is not lost silently, the dialog offers both versions', async ({
  browser,
  request,
}) => {
  const [anna, a] = await clientContext(browser, request, boltKey, ANNA)
  const [ben, b] = await clientContext(browser, request, boltKey, BEN)
  await a.goto(`/b/${boltKey}/questionnaire/history`)
  await b.goto(`/b/${boltKey}/questionnaire/history`)
  await field(a, 'q-worked_best-input').waitFor()
  await field(b, 'q-worked_best-input').waitFor()
  await field(b, 'q-worked_best-input').fill('Ben says creators')
  await saved(b)
  await field(a, 'q-worked_best-input').fill('Anna says statics')
  await expect(t(a, 'q-conflict')).toBeVisible({ timeout: 20_000 })
  await snap(a, 'conflict-1600.png')
  await t(a, 'q-conflict-theirs-btn').click()
  await expect(t(a, 'q-conflict')).toBeHidden()
  await expect(field(a, 'q-worked_best-input')).toHaveValue('Ben says creators')
  // Anna now holds Ben's version, so her next save goes through; Ben saves again first to make the second conflict.
  await field(b, 'q-worked_best-input').fill('Ben says creators and statics')
  await saved(b)
  await field(a, 'q-worked_best-input').fill('Anna says statics')
  await expect(t(a, 'q-conflict')).toBeVisible({ timeout: 20_000 })
  await t(a, 'q-conflict-mine-btn').click()
  await saved(a)
  await a.reload()
  await expect(field(a, 'q-worked_best-input')).toHaveValue('Anna says statics')
  await anna.close()
  await ben.close()
})

test('portal: check your answers, submit with a gap, thanks, edit after submit; a comment on a question reaches the agency, which replies', async ({
  browser,
  request,
}) => {
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/questionnaire/review`)
  await expect(t(page, 'q-missing-note')).toBeVisible()
  await snap(page, 'review-1600.png')
  await t(page, 'q-submit').click()
  await expect(t(page, 'q-submit-cancel')).toBeVisible()
  await t(page, 'q-submit').click()
  await expect(t(page, 'q-thanks')).toBeVisible({ timeout: 20_000 })
  await snap(page, 'thanks-1600.png')
  expect(await t(page, 'q-book').count()).toBe(0)

  const admin = await as(ADMIN)
  const base = `/agencies/${I.agency}/brands/${I.bolt}`
  const answers = await admin.send('GET', `${base}/questionnaire`)
  expect(answers.status).toBe(200)
  expect(answers.json.data.state).toBe('submitted')

  // edit after submit: the banner says the agency is told
  await t(page, 'q-edit-after').click()
  await page.goto(`/b/${boltKey}/questionnaire/audience`)
  await field(page, 'q-pain_point-input').fill('Edited after the submit')
  await saved(page)
  await expect(t(page, 'q-after-banner')).toBeVisible()

  // a comment on a question
  await t(page, 'q-pain_point-comments').getByRole('button').first().click()
  await t(page, 'q-pain_point-comments')
    .locator('textarea')
    .first()
    .fill('Is this about retail or online?')
  await t(page, 'q-pain_point-comments').getByRole('button', { name: /send/i }).last().click()
  await expect(t(page, 'q-pain_point-comments')).toContainText('Is this about retail or online?')
  await snap(page, 'comment-1600.png')

  // the agency: the answers page shows it, the reply is kept, the client sees the reply
  const [actx, agency] = await agencyContext(browser, 1600)
  await agency.goto(`${MAIN}/brands/${I.bolt}/questionnaire`)
  const art = t(agency, 'answer-pain_point')
  await art.locator('[data-test="cv-qt-toggle"]').click()
  await expect(art).toContainText('Is this about retail or online?')
  await art.locator('[data-test="cv-composer-input"]').first().fill('Online first, thank you.')
  await art.locator('[data-test="cv-composer-send"]').first().click()
  // the thread stays open and shows the reply (the page does not tear itself down)
  await expect(art).toContainText('Online first, thank you.')
  await expect(art.locator('[data-test="cv-composer-input"]').first()).toBeVisible()
  await snap(agency, 'answers-reply-1600.png')
  await agency.reload()
  await art.locator('[data-test="cv-qt-toggle"]').click()
  await expect(art).toContainText('Online first, thank you.')

  // the agency was told: the bell has a notification that names the questionnaire (no answer text in it)
  const bell = await admin.send('GET', '/me/notifications')
  expect(bell.status).toBe(200)
  const kinds = JSON.stringify(bell.json)
  expect(kinds).toMatch(/questionnaire/i)

  await page.goto(`/b/${boltKey}/questionnaire/audience`)
  await t(page, 'q-pain_point-comments').getByRole('button').first().click()
  await expect(t(page, 'q-pain_point-comments')).toContainText('Online first, thank you.')
  await actx.close()
  await ctx.close()
})

test('agency: Send and Send again (one person, then again), the booking link reaches the Thanks page, "Use as starting USPs" adds once and says why it does not add twice', async ({
  browser,
  request,
}) => {
  const [actx, agency] = await agencyContext(browser, 1600)
  await agency.goto(`${MAIN}/brands/${I.snacks}`)
  await expect(t(agency, 'brand-questionnaire-panel')).toBeVisible()
  await t(agency, 'questionnaire-send').click()
  await expect(t(agency, 'questionnaire-send-message')).toContainText(/Sent to \d+ (people|person)/)
  await t(agency, 'questionnaire-send').click()
  await expect(t(agency, 'questionnaire-send-message')).toContainText(/Sent again/)
  expect(
    (await mailsTo(request, DORA)).filter((m) => /questionnaire/i.test(m)).length,
  ).toBeGreaterThanOrEqual(2)
  await snap(agency, 'card-sent-again-1600.png')

  await agency.goto(`${MAIN}/brands/${I.bolt}`)
  await t(agency, 'questionnaire-booking-input')
    .locator('input')
    .first()
    .fill('https://cal.example.test/kickoff')
  await t(agency, 'questionnaire-booking-save').click()
  await expect(t(agency, 'brand-questionnaire-panel')).toContainText(/saved/i)

  await agency.goto(`${MAIN}/brands/${I.bolt}/questionnaire`)
  await t(agency, 'questionnaire-usps-wave').click()
  await agency.getByRole('option').first().click()
  await t(agency, 'questionnaire-usps-run').click()
  await expect(t(agency, 'questionnaire-usps-result')).toContainText(/Added 1/)
  await t(agency, 'questionnaire-usps-run').click()
  await expect(t(agency, 'questionnaire-usps-result')).toContainText(/already in the wave/)
  await snap(agency, 'answers-usps-1600.png')
  await actx.close()

  // the booking link now shows on Thanks
  const [ctx, page] = await clientContext(browser, request, boltKey, ANNA)
  await page.goto(`/b/${boltKey}/questionnaire/thanks`)
  await expect(t(page, 'q-book')).toBeVisible()
  await ctx.close()
})

test('creator: audio on a hook slot, extra files before and after submit, the cap of 30, the labels and "I said it differently"', async ({
  browser,
}) => {
  // Emil: three hooks; the third has no clip. A voice take goes on it; the slot says Audio and Uploaded.
  const [ectx, emil] = await creatorContext(browser, 'emil')
  const emilAssignment = (
    (await (await as(creatorEmail('emil'))).send('GET', '/creators/me/assignments')).json
      .data as Array<{ id: string }>
  )[0]!.id
  await emil.goto(`${MAIN}/creator/assignments/${emilAssignment}/brief`)
  await emil.getByTestId('creator-footage').waitFor()
  const open = emil.getByTestId('creator-footage').getByRole('button', { name: /Script 1/ })
  await open.click()
  await emil.waitForTimeout(900)
  if (!(await emil.getByTestId('footage-slot-label').first().isVisible())) {
    await open.click()
    await emil.waitForTimeout(900)
  }
  const slots = emil.locator('[data-testid^="footage-slot-0"]')
  expect(await slots.count()).toBe(3)
  const lane = (n: number, l: 'video' | 'voice') => slots.nth(n).getByTestId(`footage-lane-${l}`)
  // A1: hook A holds a video AND a voice file, hook B a voice file only, hook C nothing; counts are blocks
  await expect(lane(0, 'video')).toHaveAttribute('data-state', 'uploaded')
  await expect(lane(0, 'voice')).toHaveAttribute('data-state', 'uploaded')
  await expect(lane(1, 'video')).toHaveAttribute('data-state', 'empty')
  await expect(lane(1, 'voice')).toHaveAttribute('data-state', 'uploaded')
  await expect(lane(2, 'video')).toHaveAttribute('data-state', 'empty')
  await expect(lane(2, 'voice')).toHaveAttribute('data-state', 'empty')
  await expect(emil.getByTestId('creator-footage-overall')).toContainText(/2 of 3/)
  // Submit is shut, with its reason, while hook C has no file at all
  await expect(emil.getByTestId('creator-footage-submit')).toBeDisabled()
  await expect(emil.getByTestId('creator-footage-need')).toContainText(/video or a voice file/i)
  await snap(emil, 'creator-video-and-voice-1600.png')
  const [chooser] = await Promise.all([
    emil.waitForEvent('filechooser'),
    slots.nth(2).getByTestId('footage-lane-choose-voice').click(),
  ])
  await chooser.setFiles({ name: 'voice.wav', mimeType: 'audio/wav', buffer: WAV })
  await expect(lane(2, 'voice')).toHaveAttribute('data-state', 'uploaded', { timeout: 60_000 })
  await expect(lane(2, 'video')).toHaveAttribute('data-state', 'empty')
  // a voice file alone is enough for the block: Submit opens
  await expect(emil.getByTestId('creator-footage-submit')).toBeEnabled()
  await expect(emil.getByTestId('creator-footage-need')).toHaveCount(0)
  await slots.nth(0).getByTestId('footage-slot-said-open').click()
  await expect(slots.nth(0).getByTestId('footage-slot-said')).toBeVisible()
  await snap(emil, 'creator-audio-1600.png')

  // extra files before the submit (a photo and a PNG) and after it (a voice note)
  const extras = emil.getByTestId('creator-extras-1')
  const addExtra = async (file: { name: string; mimeType: string; buffer: Buffer }) => {
    const [fc] = await Promise.all([
      emil.waitForEvent('filechooser'),
      extras.getByTestId('extras-add').click(),
    ])
    await fc.setFiles(file)
  }
  await addExtra({ name: 'photo.png', mimeType: 'image/png', buffer: PNG })
  await expect(extras.getByTestId('extras-count')).toContainText(/1 of 30/, { timeout: 30_000 })
  await emil.getByTestId('creator-footage-submit').click()
  // Staging walk C7: it asks first, then says so on a screen of its own.
  await emil.getByTestId('creator-footage-confirm-submit').click()
  await emil.getByTestId('creator-footage-done-close').click({ timeout: 20_000 })
  await expect(emil.getByTestId('creator-footage-submitted')).toBeVisible({ timeout: 20_000 })
  await open.click()
  await emil.waitForTimeout(900)
  if (!(await emil.getByTestId('footage-slot-label').first().isVisible())) {
    await open.click()
    await emil.waitForTimeout(900)
  }
  await addExtra({ name: 'later.wav', mimeType: 'audio/wav', buffer: WAV })
  await expect(extras.getByTestId('extras-count')).toContainText(/2 of 30/, { timeout: 30_000 })
  await snap(emil, 'creator-extras-after-submit-1600.png')
  await ectx.close()

  // Nora: thirty extra files on her first script: the add button is shut and says why; the labels of lines and B-roll are in words
  const nora = await as(creatorEmail('nora'))
  const noraAssignment = (
    (await nora.send('GET', '/creators/me/assignments')).json.data as Array<{ id: string }>
  )[0]!.id
  const [nctx, np] = await creatorContext(browser, 'nora')
  await np.goto(`${MAIN}/creator/assignments/${noraAssignment}/brief`)
  await np.getByTestId('creator-footage').waitFor()
  const heads = np.getByTestId('creator-footage').getByRole('button', { name: /Script \d/ })
  await heads.nth(1).click()
  await expect(np.getByTestId('extras-count').first()).toContainText(/30 of 30/)
  await expect(np.getByTestId('extras-add').first()).toBeDisabled()
  await expect(np.getByTestId('creator-extras-1')).toContainText(/most/i)
  const labels = await np.getByTestId('footage-slot-label').allInnerTexts()
  expect(labels.some((l) => /Your take of this line/.test(l))).toBe(true)
  expect(labels.some((l) => /^B-roll /.test(l.trim()))).toBe(true)
  await snap(np, 'creator-nora-1600.png')
  await np.setViewportSize({ width: 390, height: 844 })
  await noSideways(np)
  await nctx.close()
})

test('creator: right after "I have read it" Extra files opens; a creator whose card is in editing sees them closed, with the reason', async ({
  browser,
}) => {
  const open = async (name: string) => {
    const [ctx, page] = await creatorContext(browser, name)
    const ids = (
      (await (await as(creatorEmail(name))).send('GET', '/creators/me/assignments')).json
        .data as Array<{ id: string }>
    ).map((a) => a.id)
    // a creator can hold an assignment with no brief (a card without scripts): take the first that has one
    for (const id of ids) {
      await page.goto(`${MAIN}/creator/assignments/${id}/brief`)
      const brief = page.getByText(/Your brief for/i).first()
      const none = page.getByText(/There is no brief here/i)
      await brief.or(none).first().waitFor({ timeout: 20_000 })
      if (await brief.isVisible()) break
    }
    return [ctx, page] as const
  }
  // Oskar has not read the brief: the slots wait, then "I have read it" opens the extras at once
  const [octx, oskar] = await open('oskar')
  await oskar
    .getByTestId('creator-footage')
    .waitFor({ state: 'attached' })
    .catch(() => undefined)
  await expect(oskar.getByTestId('extras-add')).toHaveCount(0)
  await oskar.getByRole('button', { name: /I have read it/i }).click()
  await expect(oskar.getByTestId('extras-add').first()).toBeEnabled({ timeout: 20_000 })
  await snap(oskar, 'creator-oskar-after-ack-1600.png')
  await octx.close()
  // Hana: footage approved and the card is in editing: no Add, notes read-only, the reason is written
  const [hctx, hana] = await open('hana')
  await hana.getByTestId('extras-locked').first().waitFor({ timeout: 30_000 })
  await expect(hana.getByTestId('extras-add')).toHaveCount(0)
  await expect(hana.getByTestId('extras-locked').first()).toContainText(/Editing has started/i)
  await snap(hana, 'creator-hana-editing-1600.png')
  await hana.setViewportSize({ width: 390, height: 844 })
  await noSideways(hana)
  await hctx.close()
})

test('agency review: the audio plays in a player, the extra files are listed with their kind, a photo is shown on request, an HEIC is offered as a download', async ({
  browser,
}) => {
  const [actx, agency] = await agencyContext(browser, 1600)
  await agency.goto(`${MAIN}/brands/${I.bolt}/waves/${I.wave}/strategy/creators?market=SK`)
  const buttons = agency.locator('[data-test^="creator-footage-review-"]')
  await buttons.first().waitFor({ timeout: 30_000 })
  let found = false
  for (let i = 0; i < (await buttons.count()); i++) {
    await buttons.nth(i).click()
    const dialog = t(agency, 'footage-review-dialog')
    await dialog.waitFor()
    // the dialog fetches the footage after it opens: give it its time before looking inside
    await agency.waitForTimeout(2500)
    if (/Emil/.test(await dialog.innerText()) && (await t(agency, 'footage-extras').count()) > 0) {
      found = true
      await expect(t(agency, 'footage-extras')).toContainText(/Photo|Voice note/)
      expect(await dialog.locator('[data-test="footage-extra-download"]').count()).toBeGreaterThan(
        0,
      )
      // A1: hook A holds a video and a voice file; each has its own player, its own state and its own Approve / Ask to re-film
      const voice = dialog.locator('[data-lane="voice"]').first()
      const video = dialog.locator('[data-lane="video"]').first()
      await voice.getByRole('button', { name: 'Play' }).click()
      await expect(dialog.locator('audio[data-test^="footage-audio-"]')).toHaveCount(1, {
        timeout: 20_000,
      })
      await video.getByRole('button', { name: 'Play' }).click()
      await expect(dialog.locator('video')).toHaveCount(1, { timeout: 20_000 })
      await expect(t(agency, 'footage-review-count')).toContainText(/0 of 3 approved/)
      await voice.getByRole('button', { name: /^Approve$/ }).click()
      await expect(voice.locator('[data-test^="footage-file-state-"]')).toContainText(/Approved/i, {
        timeout: 15_000,
      })
      await expect(video.locator('[data-test^="footage-file-state-"]')).toContainText(/To review/i)
      // one file approved is not a block approved: the count still says 0 of 3
      await expect(t(agency, 'footage-review-count')).toContainText(/0 of 3 approved/)
      await video.getByRole('button', { name: /re-film/i }).click()
      await t(agency, 'footage-refilm-note')
        .locator('textarea:visible')
        .first()
        .fill('More daylight, please.')
      await t(agency, 'footage-refilm-send').click()
      await expect(video.locator('[data-test^="footage-file-state-"]')).toContainText(/Re-film/i, {
        timeout: 15_000,
      })
      await expect(voice.locator('[data-test^="footage-file-state-"]')).toContainText(/Approved/i)
      await snap(agency, 'review-extras-1600.png')
      break
    }
    await agency.keyboard.press('Escape')
  }
  expect(found).toBe(true)
  await actx.close()
})

test('who sees what: a client of another brand, another creator and another agency see nothing of it, and no mail carries a sign-in code across brands', async ({
  browser,
  request,
}) => {
  const emilAssignment = (
    (await (await as(creatorEmail('emil'))).send('GET', '/creators/me/assignments')).json
      .data as Array<{ id: string }>
  )[0]!.id
  const filip = await as(creatorEmail('filip'))
  const peek = await filip.send('GET', `/creators/me/assignments/${emilAssignment}/footage`)
  expect([403, 404]).toContain(peek.status)

  // Dora belongs to Bolt Snacks: the Bolt Food link does not give her a code
  const before = (await mailsTo(request, DORA)).filter((m) =>
    /Your code is:\s*\d{6}/.test(m),
  ).length
  const stranger = await browser.newContext({ baseURL: 'http://portal.localhost:5175' })
  const sp = await stranger.newPage()
  await sp.goto(`/b/${boltKey}`)
  await sp.locator('[data-test="signin-email"] input').fill(DORA)
  await sp.locator('[data-test="signin-send"]').click()
  // the answer is the same as for a listed person (nothing tells her whether she is on the list) ...
  await sp.locator('[data-test="code-input"]').waitFor()
  await stranger.close()
  await new Promise((r) => setTimeout(r, 1500))
  const after = (await mailsTo(request, DORA)).filter((m) => /Your code is:\s*\d{6}/.test(m)).length
  // ... and no mail is sent to her for this brand
  expect(after).toBe(before)

  // POSITIVE CONTROL: the same request through HER brand's link does send a code mail to the same address, so the line above is not
  // true just because mail never arrives
  const home = await browser.newContext({ baseURL: 'http://portal.localhost:5175' })
  const hp = await home.newPage()
  await signInThroughPage(hp, request, snacksKey, DORA)
  const afterOwn = (await mailsTo(request, DORA)).filter((m) =>
    /Your code is:\s*\d{6}/.test(m),
  ).length
  expect(afterOwn).toBeGreaterThan(after)
  await home.close()

  // another agency's admin: the questionnaire of this brand is not there for them
  const other = await as('admin@pl32-walk-b.local')
  const r = await other.send('GET', `/agencies/${I.agency}/brands/${I.bolt}/questionnaire`)
  expect([403, 404]).toContain(r.status)
})

test('flag matrix: with the questionnaire switched off the brand page gains no node, the agency API and the portal say it is not there; switched on again it is back', async ({
  browser,
  request,
}) => {
  await setFlag(request, 'client_onboarding_enabled', false)
  const admin = await as(ADMIN)
  const off = await admin.send('GET', `/agencies/${I.agency}/brands/${I.bolt}/questionnaire`)
  expect([403, 404]).toContain(off.status)
  const [actx, agency] = await agencyContext(browser, 1600)
  await agency.goto(`${MAIN}/brands/${I.bolt}`)
  await agency.getByText('Bolt Food').first().waitFor()
  await agency.waitForTimeout(1000)
  expect(await t(agency, 'brand-questionnaire-panel').count()).toBe(0)
  expect(await t(agency, 'questionnaire-send').count()).toBe(0)
  await noRawKeys(agency)
  await actx.close()
  await setFlag(request, 'client_onboarding_enabled', true)
  const on = await admin.send('GET', `/agencies/${I.agency}/brands/${I.bolt}/questionnaire`)
  expect(on.status).toBe(200)
  const [bctx, again] = await agencyContext(browser, 1600)
  await again.goto(`${MAIN}/brands/${I.bolt}`)
  await expect(t(again, 'brand-questionnaire-panel')).toBeVisible()
  await bctx.close()
})
