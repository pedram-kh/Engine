import { mkdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

import { expect, test, type BrowserContext, type Page } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, noSignedLink, signInAgency, STAFF } from '../pl71/kit'
import {
  ask,
  ids,
  matrixPath,
  noSidewaysScroll,
  openDialog,
  openStep,
  php,
  setLimits,
  setUsed,
  slowWorker,
  T,
  uspsPath,
  worker,
} from './kit'

/**
 * PL-9.1 — the AI drafts of the USPs and the matrix in a real browser, against the real API and the PRETEND provider: asking, waiting
 * (two people, one run), editing, accepting, throwing away, the PDF, every refusal, the matrix with cells a person wrote, and the
 * client's portal showing nothing of it. The world is the walk's brand "Oatvane" (invented) with its six waves.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.pl91.config.ts playwright/pl91/pl91-drafts.spec.ts`.
 */
const PDF = fileURLToPath(
  new URL('../../../api/database/seeders/walk-media/pl91-oatvane-brief.pdf', import.meta.url),
)
const SHOTS = process.env.PL91_SHOTS ?? 'test-results/pl91-shots'
const VERA = 'vera@client.example.test'
const PORTAL = 'http://portal.localhost:5175'
const HOST = 'http://127.0.0.1:8000'

test.describe.configure({ mode: 'serial' })

let adaCtx: BrowserContext
let staffCtx: BrowserContext
let veraCtx: BrowserContext
let ada: Page
let staff: Page
let vera: Page

async function shot(page: Page, name: string): Promise<void> {
  await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true, animations: 'disabled' })
}
/** A draft's card by the title it shows. */
const draft = (page: Page, title: string) =>
  page.locator(T('ai-draft')).filter({ has: page.locator(T('ai-draft-title'), { hasText: title }) })
const refused = (page: Page) => page.locator(T('ai-ask-refused'))
async function cancel(page: Page): Promise<void> {
  await page.locator(T('ai-ask-cancel')).click()
  await expect(page.locator(T('ai-ask-title'))).toHaveCount(0)
}
const uspTitles = (page: Page): Promise<string[]> => page.locator(T('usp-title')).allInnerTexts()

test.beforeAll(async ({ browser, request }) => {
  test.setTimeout(240_000)
  mkdirSync(SHOTS, { recursive: true })
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  const size = { viewport: { width: 1600, height: 1000 } }
  adaCtx = await browser.newContext(size)
  staffCtx = await browser.newContext(size)
  veraCtx = await browser.newContext({ ...size, baseURL: PORTAL })
  ada = await adaCtx.newPage()
  staff = await staffCtx.newPage()
  vera = await veraCtx.newPage()
  await signInAgency(ada, ADA)
  await signInAgency(staff, STAFF)
  await signInThroughPage(vera, request, ids().key, VERA)
})
test.afterAll(async ({ request }) => {
  await adaCtx.close()
  await staffCtx.close()
  await veraCtx.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('no limit set: the dialog says what is sent and why it cannot be asked', async () => {
  await openStep(ada, uspsPath(1))
  await expect(ada.locator(T('ai-box'))).toHaveCount(0)
  await shot(ada, '01-usps-nothing-yet')
  const dialog = await openDialog(ada)
  await expect(dialog.locator(`${T('ai-ask-sent')} li`)).toHaveCount(4)
  await expect(dialog.locator(T('ai-ask-file-goes'))).toHaveText(
    'This file goes to the AI service.',
  )
  await expect(refused(ada)).toContainText('No spending limit is set yet')
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled()
  await shot(ada, '02-ask-no-limit')
  await cancel(ada)
})

test('AI is not set up: said before anything is asked (a second API without a provider answers)', async () => {
  const there = '**/waves/*/ai'
  await ada.route(there, async (route) => {
    const url = route
      .request()
      .url()
      .replace(/^http:\/\/[^/]+/, 'http://127.0.0.1:8010')
    await route.fulfill({ response: await route.fetch({ url }) })
  })
  await openDialog(ada)
  await expect(refused(ada)).toContainText('AI is not set up')
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled()
  await shot(ada, '03-ask-not-set-up')
  await cancel(ada)
  await ada.unroute(there)
})

test('a draft may not cost more than a draft may cost, and a used-up or nearly used budget is said; staff see no amount', async () => {
  setLimits({ platform: 25_000, agency: 5_000, run: 1 })
  await openDialog(ada)
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await ada.locator(T('ai-ask-submit')).click()
  await expect(refused(ada)).toContainText('could cost more than one draft may')
  await shot(ada, '04-ask-too-expensive')
  await cancel(ada)

  setLimits({ run: 50 })
  // Staging walk C3: no amount in the ask box, for an admin either; the month's figure stands in Settings.
  const noAmount = async (box: Awaited<ReturnType<typeof openDialog>>): Promise<void> =>
    expect(await box.innerText()).not.toContain('$')
  setUsed(5_000)
  const usedUp = await openDialog(ada)
  await expect(refused(ada)).toContainText('is used up')
  await noAmount(usedUp)
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled()
  await shot(ada, '05-ask-used-up')
  await cancel(ada)

  setUsed(4_200)
  const nearly = await openDialog(ada)
  await expect(ada.locator(T('ai-ask-nearly'))).toBeVisible({ timeout: 15_000 })
  await noAmount(nearly)
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled()
  await shot(ada, '06-ask-nearly-used')
  await cancel(ada)

  await openStep(staff, uspsPath(1))
  const dialog = await openDialog(staff)
  await expect(staff.locator(T('ai-ask-nearly'))).toBeVisible({ timeout: 15_000 })
  await noAmount(dialog)
  await shot(staff, '07-ask-staff-no-amount')
  await cancel(staff)
  setUsed(0)
})

test('asking, waiting and the same run for a second person; the drafts come without a reload', async () => {
  await ask(ada)
  await expect(ada.locator(T('ai-running'))).toHaveAttribute('data-state', 'asked')
  await expect(ada.locator(T('ai-ask'))).toBeDisabled()
  await expect(ada.locator(T('ai-waiting'))).toContainText('Waiting to start')
  await shot(ada, '08-waiting')

  // The second person sees that same run, and asking again does not make another one.
  await staff.goto(uspsPath(1))
  await expect(staff.locator(T('ai-running'))).toBeVisible({ timeout: 30_000 })
  await expect(staff.locator(T('ai-ask'))).toBeDisabled()
  const again = await staff.evaluate(async (path) => {
    await fetch('/sanctum/csrf-cookie')
    const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
    const r = await fetch(path, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
      },
      body: '{}',
    })
    return (await r.json()) as { data: { started: boolean } }
  }, `/api/v1/agencies/${ids().agency}/brands/${ids().brand}/waves/${ids().waves[0]}/ai/usps`)
  expect(again.data.started).toBe(false)

  // One of the six is longer than a USP's title may be.
  const slow = slowWorker(`
$ai->then(function (AiRequest $r) use ($hold, $sample) {
  $hold();
  $all = $sample($r);
  $all['usps'][1]['title'] = 'Sample reason 2 with a title that is much longer than forty characters';
  return json_encode($all);
});`)
  await expect(ada.locator(T('ai-running'))).toHaveAttribute('data-state', 'running', {
    timeout: 30_000,
  })
  await shot(ada, '09-writing')
  await ada.setViewportSize({ width: 1280, height: 800 })
  await noSidewaysScroll(ada)
  await shot(ada, '10-writing-laptop')
  await slow.finish()
  for (const page of [ada, staff]) {
    await expect(page.locator(T('ai-draft'))).toHaveCount(6, { timeout: 15_000 })
    await expect(page.locator(T('ai-running'))).toHaveCount(0)
    await expect(page.locator(T('ai-waiting'))).toContainText('AI drafts waiting below: 6')
    await expect(page.locator(T('ai-box-title'))).toHaveText('AI draft')
    await expect(page.locator(T('usp-title'))).toHaveCount(0)
  }
  await noSidewaysScroll(ada)
  await shot(ada, '11-drafts-laptop')
  await ada.setViewportSize({ width: 1600, height: 1000 })
  await shot(ada, '12-drafts')
})

test('a draft that is too long says so and waits until it is shorter; an edited draft says so', async () => {
  const long = draft(ada, 'Sample reason 2')
  await expect(long.locator(T('ai-draft-too-long'))).toHaveText(
    /Too long: shorten before accepting/,
  )
  await expect(long.locator(T('ai-draft-accept'))).toBeDisabled()
  await expect(ada.locator(T('ai-draft-too-long'))).toHaveCount(1)
  await long.locator(`${T('ai-draft-choose')} input`).check()
  await expect(ada.locator(T('ai-chosen-too-long'))).toBeVisible()
  await expect(ada.locator(T('ai-accept-chosen'))).toBeDisabled()
  await long.locator(`${T('ai-draft-choose')} input`).uncheck()

  await long.locator(T('ai-draft-edit')).click()
  const form = ada.locator(T('ai-draft-form'))
  await expect(form.locator(T('ai-field-title'))).toContainText('40')
  await shot(ada, '13-editing-too-long')
  await form
    .locator(`${T('ai-field-title')} textarea`)
    .first()
    .fill('Ready before the bus')
  await form.locator(T('ai-draft-save')).click()
  const mine = draft(ada, 'Ready before the bus')
  await expect(mine.locator(T('ai-draft-edited'))).toBeVisible()
  await expect(mine.locator(T('ai-draft-too-long'))).toHaveCount(0)
  await expect(mine.locator(T('ai-draft-accept'))).toBeEnabled()
  // An edit is still a draft: no USP exists.
  await expect(ada.locator(T('usp-title'))).toHaveCount(0)
  await shot(ada, '14-edited')

  await mine.locator(T('ai-draft-accept')).click()
  await expect.poll(() => uspTitles(ada)).toEqual(['Ready before the bus'])
  await expect(ada.locator(T('ai-draft'))).toHaveCount(5)
})

test('throwing one away, accepting two together, throwing the rest away after a question', async () => {
  await draft(ada, 'Sample reason 1').locator(T('ai-draft-throw-away')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(4)
  for (const title of ['Sample reason 3', 'Sample reason 4'])
    await draft(ada, title)
      .locator(`${T('ai-draft-choose')} input`)
      .check()
  await expect(ada.locator(T('ai-chosen'))).toContainText('2')
  await shot(ada, '15-two-chosen')
  await ada.locator(T('ai-accept-chosen')).click()
  await expect
    .poll(() => uspTitles(ada))
    .toEqual(['Ready before the bus', 'Sample reason 3', 'Sample reason 4'])
  // Accepting drafts of the same set is not "the USPs changed".
  await expect(ada.locator(T('ai-changed-since'))).toHaveCount(0)

  await ada.locator(`${T('ai-choose-all')} input`).check()
  await ada.locator(T('ai-throw-chosen')).click()
  await expect(ada.locator(T('ai-throw-confirm'))).toBeVisible()
  await shot(ada, '16-throw-away-question')
  await ada.locator(T('ai-throw-cancel')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(2)
  await ada.locator(T('ai-throw-chosen')).click()
  await ada.locator(T('ai-throw-confirm')).click()
  await expect(ada.locator(T('ai-box'))).toHaveCount(0)
  await ada.reload()
  await expect(ada.locator(T('usp-title'))).toHaveCount(3, { timeout: 30_000 })
  await expect(ada.locator(T('ai-box'))).toHaveCount(0)
})

test('the provider does not answer, and the model refuses: a plain sentence, no draft, the real USPs untouched', async () => {
  await ask(ada)
  worker(
    `$ai->then(new AiProviderFailure(AiProviderFailure::DOWN), new AiProviderFailure(AiProviderFailure::DOWN));`,
  )
  await expect(ada.locator(T('ai-failure'))).toContainText('did not answer', { timeout: 15_000 })
  await expect(ada.locator(T('usp-title'))).toHaveCount(3)
  await shot(ada, '17-provider-failed')

  await ask(ada)
  worker(`$ai->then(new AiAnswer(AiAnswer::REFUSED, '', 900, 5));`)
  await expect(ada.locator(T('ai-failure'))).toContainText('did not want to write this', {
    timeout: 15_000,
  })
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0)
  await shot(ada, '18-model-refused')
  await ada.locator(T('ai-failure-close')).click()
  await expect(ada.locator(T('ai-box'))).toHaveCount(0)
})

test('a PDF: not a PDF and a file that is too large are refused in place; the brief is sent and its run says so', async () => {
  await openStep(ada, uspsPath(2))
  await openDialog(ada)
  const input = ada.locator(T('ai-ask-upload'))
  await input.setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('x') })
  await expect(ada.locator(T('ai-ask-file-error'))).toContainText('Only a PDF can be sent')
  await shot(ada, '19-not-a-pdf')
  await input.setInputFiles({
    name: 'large.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.alloc(20 * 1024 * 1024 + 1, 1),
  })
  await expect(ada.locator(T('ai-ask-file-error'))).toContainText('20 MB')
  await shot(ada, '20-file-too-large')
  await input.setInputFiles(PDF)
  await expect(ada.locator(T('ai-ask-file'))).toContainText('pl91-oatvane-brief.pdf', {
    timeout: 30_000,
  })
  await expect(ada.locator(T('ai-ask-file-error'))).toHaveCount(0)
  await noSignedLink(ada)
  await shot(ada, '21-pdf-picked')
  await ada.locator(T('ai-ask-submit')).click()
  await expect(ada.locator(T('ai-running'))).toBeVisible({ timeout: 15_000 })
  worker()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(4, { timeout: 15_000 })
  const run = JSON.parse(
    php(`$r = \\Illuminate\\Support\\Facades\\DB::table('ai_runs')->orderByDesc('id')->first();
echo 'OUT='.json_encode(['file' => $r->brand_file_id !== null, 'sent' => $r->sent_fields]).PHP_EOL;`),
  ) as { file: boolean; sent: string }
  expect(run.file).toBe(true)
  expect(run.sent).toContain('file')
  await noSignedLink(ada)
})

test('the USPs were changed after the draft was written: a line says so and offers to ask again', async () => {
  await expect(ada.locator(T('ai-changed-since'))).toHaveCount(0)
  await ada.locator(T('usp-menu-btn')).first().click()
  await ada.locator(T('usp-menu-delete')).click()
  await ada
    .locator('.v-dialog .v-btn')
    .filter({ hasText: /^Delete/ })
    .click()
  await expect(ada.locator(T('usp-title'))).toHaveCount(1)
  await ada.reload()
  await expect(ada.locator(T('ai-changed-since'))).toBeVisible({ timeout: 30_000 })
  await expect(ada.locator(T('usp-title'))).toHaveCount(1)
  await shot(ada, '22-changed-since')
  await ada.locator(T('ai-changed-close')).click()
  await expect(ada.locator(T('ai-changed-since'))).toHaveCount(0)
  await expect(ada.locator(T('ai-draft'))).toHaveCount(4)
})

test('an approved section, and a brand that told us nothing, cannot be drafted', async () => {
  await openStep(ada, uspsPath(3))
  await openDialog(ada)
  await expect(refused(ada)).toContainText('approved')
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled()
  await shot(ada, '23-section-approved')
  await cancel(ada)

  await openStep(ada, `/brands/${ids().silent}/waves/${ids().silentWave}/strategy/usps`)
  await openDialog(ada)
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await ada.locator(T('ai-ask-submit')).click()
  await expect(refused(ada)).toContainText('nothing to write a draft from yet')
  await shot(ada, '24-nothing-to-go-on')
  await cancel(ada)
})

test('the matrix: drafts only for the four empty cells, beside the five a person wrote', async () => {
  await openStep(ada, matrixPath(4))
  const table = ada.locator(T('matrix-step'))
  await expect(table).toContainText('Breakfast, and you still catch the bus.')
  await shot(ada, '25-matrix-before')
  const dialog = await openDialog(ada)
  await expect(dialog.locator(T('ai-ask-file'))).toHaveCount(0)
  await shot(ada, '26-matrix-ask')
  await ada.locator(T('ai-ask-submit')).click()
  await expect(ada.locator(T('ai-running'))).toBeVisible({ timeout: 15_000 })
  worker()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(4, { timeout: 15_000 })
  await shot(ada, '27-matrix-drafts')
  await ada.setViewportSize({ width: 1280, height: 800 })
  await noSidewaysScroll(ada)
  await shot(ada, '28-matrix-drafts-laptop')
  await ada.setViewportSize({ width: 1600, height: 1000 })

  // A person fills one of those four by hand: its draft is not offered any more.
  const gone = php(`
$d = \\Illuminate\\Support\\Facades\\DB::table('ai_drafts')->where('wave_id', \\Illuminate\\Support\\Facades\\DB::table('waves')->where('ulid', '${ids().waves[3]}')->value('id'))->orderBy('id')->first();
$x = (new ReflectionClass(\\Database\\Seeders\\Pl73WalkSeeder::class))->newInstance();
$w = \\Illuminate\\Support\\Facades\\DB::table('waves')->where('id', $d->wave_id)->value('ulid');
$f = fn ($t, $id) => \\Illuminate\\Support\\Facades\\DB::table($t)->where('id', $id)->value('ulid');
$ada = \\App\\Modules\\Identity\\Models\\User::query()->where('email', '${ADA}')->firstOrFail();
$x->request($ada, 'PUT', "/api/v1/agencies/${ids().agency}/brands/${ids().brand}/waves/{$w}/strategy/matrix/cells", ['market' => $f('wave_markets', $d->market_id), 'cells' => [['persona' => $f('wave_personas', $d->persona_id), 'usp' => $f('wave_usps', $d->usp_id), 'level' => 'priority', 'message_line' => 'Written by a person in between.', 'rationale' => null]]]);
\\Laravel\\Pennant\\Feature::activate('ai_enabled');
echo 'OUT='.$d->ulid.PHP_EOL;`)
  await ada.reload()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(3, { timeout: 30_000 })
  await expect(ada.locator(`[data-draft-id="${gone}"]`)).toHaveCount(0)
  await expect(table).toContainText('Written by a person in between.')

  await ada.locator(`${T('ai-choose-all')} input`).check()
  await ada.locator(T('ai-accept-chosen')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0, { timeout: 15_000 })
  // What people wrote stands as it was.
  for (const line of [
    'Breakfast, and you still catch the bus.',
    'You eat once, and it holds.',
    'Written by a person in between.',
  ])
    await expect(table).toContainText(line)
  await shot(ada, '29-matrix-full')

  await openDialog(ada)
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await ada.locator(T('ai-ask-submit')).click()
  await expect(refused(ada)).toContainText('Nothing is empty here')
  await shot(ada, '30-nothing-to-draft')
  await cancel(ada)
})

test('an empty matrix offers to begin', async () => {
  await openStep(ada, matrixPath(2))
  await expect(ada.locator(T('ai-offer'))).toBeVisible({ timeout: 30_000 })
  // F8: one button, the offer's own.
  await expect(ada.getByRole('button', { name: 'AI draft' })).toHaveCount(1)
  await shot(ada, '31-matrix-offer')
  await ada.locator(T('ai-offer-ask')).click()
  await expect(ada.locator(T('ai-ask-title'))).toContainText('Slovakia')
  await cancel(ada)
})

test('F6, F7: the matrix drafts stand in their cells; one with an internal code waits until it was edited', async () => {
  await openStep(ada, matrixPath(6))
  const cards = ada.locator(T('ai-draft'))
  await expect(cards).toHaveCount(7, { timeout: 30_000 })
  await expect(ada.locator(T('ai-matrix-cell'))).toHaveCount(9)
  for (const [width, name] of [
    [1600, '31b-matrix-marks'],
    [1280, '31c-matrix-marks-laptop'],
  ] as const) {
    await ada.setViewportSize({ width, height: 1000 })
    await noSidewaysScroll(ada)
    // Every card is inside the cell of its own persona and USP, under that persona's heading and beside that USP.
    const wrong = await ada.locator(T('ai-matrix')).evaluate((box) => {
      const x = (e: Element) => Math.round(e.getBoundingClientRect().left)
      const heads = [...box.querySelectorAll('[data-test="ai-matrix-persona"]')].map(x)
      const cells = [...box.querySelectorAll('[data-test="ai-matrix-cell"]')]
      return cells.filter((c, i) => Math.abs(x(c) - (heads[i % heads.length] ?? -1)) > 1).length
    })
    expect(wrong).toBe(0)
    await shot(ada, name)
  }
  await ada.setViewportSize({ width: 1600, height: 1000 })

  const coded = cards.filter({ has: ada.locator(T('ai-draft-has-code')) })
  await expect(coded).toHaveCount(1)
  await expect(coded).toContainText('so U1 leads')
  await expect(coded.locator(T('ai-draft-accept'))).toBeDisabled()
  const id = await coded.getAttribute('data-draft-id')
  const card = ada.locator(`[data-draft-id="${id}"]`)
  await card.locator(T('ai-draft-edit')).click()
  await card
    .locator(`${T('ai-field-rationale')} textarea`)
    .first()
    .fill('Time is the bigger problem, so Warm in ninety seconds leads.')
  await card.locator(T('ai-draft-save')).click()
  await expect(card.locator(T('ai-draft-has-code'))).toHaveCount(0)
  await card.locator(T('ai-draft-accept')).click()
  await expect(cards).toHaveCount(6, { timeout: 15_000 })
  await expect(ada.locator(T('matrix-table'))).toContainText(
    'You eat once, and it holds till lunch.',
  )
})

test('the client sees the section: accepting says so first; the portal shows nothing of AI before, and only a USP after', async () => {
  const words: string[] = []
  const calls: string[] = []
  vera.on('request', (r) => {
    if (/\/ai(\/|\?|$)/.test(new URL(r.url()).pathname)) calls.push(r.url())
  })
  const portal = async (name: string): Promise<string> => {
    await vera.goto(`/b/${ids().key}/w/${ids().waves[4]}`)
    await expect(vera.getByText('Warm in ninety seconds').first()).toBeVisible({ timeout: 30_000 })
    await shot(vera, name)
    const html = await vera.content()
    words.push(html)
    expect(html).not.toMatch(/data-test="ai-/)
    // The accepted USP's own words are the pretend provider's sample sentence, which names itself; everything else is the portal's.
    const text = (await vera.locator('body').innerText()).replace(
      'A sample text from the pretend AI, number 1. It was not written from the answers.',
      '',
    )
    expect(text).not.toMatch(/\bAI\b/)
    expect(text).not.toMatch(/draft/i)
    return text
  }

  await openStep(ada, uspsPath(5))
  await ask(ada)
  worker()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(5, { timeout: 15_000 })
  await expect(ada.locator(T('ai-client-sees'))).toHaveText(
    /Accepting shows this to the client at once\./,
  )
  await shot(ada, '32-client-sees')
  expect(await portal('33-portal-before')).not.toContain('Sample reason')

  await draft(ada, 'Sample reason 1').locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(4)
  const after = await portal('34-portal-after')
  expect(after).toContain('Sample reason 1')
  expect(after).not.toContain('Sample reason 2')
  expect(calls).toEqual([])
  expect(words).toHaveLength(2)
})

test('with the flag off neither page has a node or a request of it, and neither has the portal', async ({
  request,
}) => {
  const flag = `${HOST}/api/v1/_test/feature-flag/ai_enabled`
  expect((await request.delete(flag, { headers: { Accept: 'application/json' } })).status()).toBe(
    200,
  )
  const calls: string[] = []
  const listen = (r: { url: () => string }): void => {
    if (/\/ai(\/|$)/.test(new URL(r.url()).pathname)) calls.push(r.url())
  }
  ada.on('request', listen)
  for (const [path, ready, name] of [
    [uspsPath(5), 'usps-grid', '35-usps-flag-off'],
    [matrixPath(4), 'matrix-step', '36-matrix-flag-off'],
  ] as const) {
    await ada.goto(path)
    await expect(ada.locator(T(ready))).toBeVisible({ timeout: 30_000 })
    await ada.waitForLoadState('networkidle')
    await expect(ada.locator('[data-test^="ai-"]')).toHaveCount(0)
    expect(await ada.locator('body').innerText()).not.toContain('AI draft')
    await shot(ada, name)
  }
  expect(calls).toEqual([])
  ada.off('request', listen)
  await vera.reload()
  await expect(vera.getByText('Warm in ninety seconds').first()).toBeVisible({ timeout: 30_000 })
  expect(await vera.content()).not.toMatch(/data-test="ai-/)

  // The positive control: with the flag on again, the same page has the button again.
  expect((await request.post(flag, { headers: { Accept: 'application/json' } })).status()).toBe(200)
  await openStep(ada, uspsPath(5))
})
