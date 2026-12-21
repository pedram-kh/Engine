import { mkdirSync } from 'node:fs'

import { expect, test, type BrowserContext, type Locator, type Page } from '@playwright/test'

import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, signInAgency } from '../pl71/kit'
import {
  call,
  cancelAsk,
  choose,
  marked,
  noSidewaysScroll,
  oat,
  openAsk,
  php,
  refusedWith,
  setLimits,
  step,
  submit,
  T,
  waveApi,
  worker,
} from './kit'

/**
 * PL-9.2 — AI drafts of scripts and translations in a real browser against the real API and the PRETEND provider: a new script from a
 * concept; the gaps of a half-written Draft script; "place taken" by name; a translation beside its English with every mark; "Translate
 * again"; the line for a weak language; and every refusal of this stage in place.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.pl92.config.ts playwright/pl92/pl92-scripts.spec.ts`.
 */
const SHOTS = process.env.PL92_SHOTS ?? 'test-results/pl92-shots'

test.describe.configure({ mode: 'serial' })
let ctx: BrowserContext
let ada: Page

async function shot(name: string): Promise<void> {
  await ada.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true, animations: 'disabled' })
}
async function laptop(name: string): Promise<void> {
  await ada.setViewportSize({ width: 1280, height: 800 })
  await noSidewaysScroll(ada)
  await shot(name)
  await ada.setViewportSize({ width: 1600, height: 1000 })
}
async function openScript(n: number): Promise<void> {
  await ada.goto(step(n, 'scripts'))
  await expect(ada.locator(T('script-editor'))).toBeVisible({ timeout: 30_000 })
}
/** The editor's field that holds exactly this text (a field's text is its value, so a text filter does not find it). */
async function fieldWith(text: string): Promise<Locator> {
  const at = (): Promise<string | null> =>
    ada.evaluate(
      (wanted) =>
        [...document.querySelectorAll('textarea')]
          .find((x) => x.value === wanted)
          ?.closest('[data-test]')
          ?.getAttribute('data-test') ?? null,
      text,
    )
  await expect.poll(at, { timeout: 15_000 }).not.toBeNull()
  return ada.locator(`${T((await at()) ?? '')} textarea`)
}
const speaker = (who: string) => ada.locator(`${T(`ai-ask-speaker-${who}`)} input`)
/** Every text of a wave's script in one language, as it is in the database: field, text, where it came from. */
function texts(n: number, language: string): [string, string, string][] {
  return JSON.parse(
    php(`
use Illuminate\\Support\\Facades\\DB;
$s = DB::table('wave_scripts')->where('ulid', '${oat(n).script}')->value('id');
$h = DB::table('wave_script_hook_texts as t')->join('wave_script_hooks as h', 'h.id', '=', 't.hook_id')->where('h.script_id', $s)->where('t.language', '${language}')->orderBy('h.position')->orderBy('t.field')->get(['t.field', 't.body', 't.origin'])->map(fn ($r) => [$r->field, $r->body, $r->origin])->all();
$l = DB::table('wave_script_line_texts as t')->join('wave_script_lines as h', 'h.id', '=', 't.line_id')->where('h.script_id', $s)->where('t.language', '${language}')->orderBy('h.position')->get(['t.body', 't.origin'])->map(fn ($r) => ['line', $r->body, $r->origin])->all();
echo 'OUT='.json_encode([...$h, ...$l]).PHP_EOL;`),
  ) as [string, string, string][]
}

test.beforeAll(async ({ browser, request }) => {
  test.setTimeout(240_000)
  mkdirSync(SHOTS, { recursive: true })
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  ctx = await browser.newContext({ viewport: { width: 1600, height: 1000 } })
  ada = await ctx.newPage()
  await signInAgency(ada, ADA)
  setLimits({ platform: 25_000, agency: 5_000, run: 50 })
})
test.afterAll(async ({ request }) => {
  await ctx.close()
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('a new script for a creator without one: concept, length and product, then a draft in the shape of a script', async () => {
  await ada.goto(step(8, 'scripts'))
  await ada.locator(T(`rail-ai-${oat(8).slot}`)).click({ timeout: 30_000 })
  await expect(ada.locator(T('ai-new-title'))).toContainText('Nela New')
  await expect(ada.locator(T('ai-new-offer'))).toBeVisible()
  await shot('20-new-script-offer')
  const dialog = await openAsk(ada, 'ai-new-ask')
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled() // no concept is picked yet
  // The client named three products: none is guessed, so the server asks for it.
  await choose(ada, 'ai-ask-concept', 'The kettle race')
  const product = dialog.locator(`${T('ai-ask-product')} input`).first()
  await product.fill('Oatvane Cup, apple and cinnamon')
  await choose(ada, 'ai-ask-seconds', /^\s*15/)
  await expect(dialog.locator(T('ai-ask-not-sent'))).toContainText('anything about the creator')
  await shot('21-new-script-ask')
  await submit(ada, marked('has_code'))

  await expect(ada.locator(T('ai-draft'))).toHaveCount(1, { timeout: 15_000 })
  await expect(ada.locator(T('script-editor'))).toHaveCount(0)
  await expect(ada.locator(T('ai-block'))).toHaveCount(7)
  await shot('22-new-script-draft')
  await laptop('23-new-script-draft-laptop')
  await expect(ada.locator(T('ai-draft-has-code'))).toBeVisible()
  await expect(ada.locator(T('ai-draft-accept'))).toBeDisabled()
  await ada.locator(T('ai-draft-edit')).click()
  await ada
    .locator(`${T('ai-field-hook_1_audio')} textarea`)
    .first()
    .fill('The kettle clicks. I am done.')
  await shot('24-new-script-editing')
  await ada.locator(T('ai-draft-save')).click()
  await expect(ada.locator(T('ai-draft-edited'))).toBeVisible()
  await ada.locator(T('ai-draft-accept')).click()

  // The draft is a script now, and it is open: what the person typed in the draft has no mark, the rest has it.
  await expect(ada.locator(T('script-editor'))).toBeVisible({ timeout: 15_000 })
  await expect(ada).toHaveURL(/script=/)
  await fieldWith('The kettle clicks. I am done.')
  await expect(ada.locator('[data-test$="-en-ai"]').first()).toBeVisible()
  const marks = await ada.locator('[data-test$="-en-ai"]').count()
  await shot('25-new-script-accepted')

  // A person changes one of them: its mark goes, the others stay.
  const box = await fieldWith('Sample opening 2, from the pretend AI.')
  await box.fill('Two shoes, one glove, one cup.')
  await expect(ada.locator('[data-test$="-en-ai"]')).toHaveCount(marks - 1)
  await expect(ada.locator(T('script-save-chip'))).toContainText('All changes saved', {
    timeout: 15_000,
  })
})

test('the gaps of a half-written script: only the empty hook and the two empty lines; what a person wrote is sent along and stays', async () => {
  await openScript(9)
  const before = texts(9, 'en')
  expect(before).toHaveLength(6)
  await expect(ada.locator(T('ai-parts-open'))).toHaveText('Empty hooks and lines: 3')
  await shot('26-gaps-bar')
  const dialog = await openAsk(ada, 'ai-parts-ask')
  await expect(dialog.locator(T('ai-ask-sent'))).toContainText('already written in this script')
  // The script names its concept (staging walk, part 2): it is said, not asked for.
  await expect(dialog.locator(T('ai-ask-own-concept'))).toBeVisible()
  await expect(dialog.locator(T('ai-ask-concept'))).toHaveCount(0)

  // Product needed: nothing typed and several names known.
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('')
  await refusedWith(ada, 'Say which product this is for.')
  await shot('27-product-needed')
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  await submit(ada)
  await expect(ada.locator(T('ai-block'))).toHaveCount(3, { timeout: 15_000 })
  await expect(ada.locator(T('ai-block-taken'))).toHaveCount(0)
  await shot('28-gaps-draft')
})

test('place taken: somebody wrote in a line meanwhile; the draft names it, and the rest can be accepted', async () => {
  const script = (
    (await call(ada, 'GET', waveApi(9, `strategy/scripts/${oat(9).script}`))).body as {
      data: { lines: { id: string; revision: number }[] }
    }
  ).data
  const line = script.lines[2]
  if (line === undefined) throw new Error('the third line is there')
  const wrote = await call(
    ada,
    'PUT',
    waveApi(9, `strategy/scripts/${oat(9).script}/lines/${line.id}`),
    { texts: { en: 'A colleague wrote this line.' }, revision: line.revision },
  )
  expect(wrote.status).toBe(200)

  // Accepting what is on the screen is refused, with the sentence that says what to do.
  await ada.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-draft-place-taken'))).toContainText('Nothing was changed', {
    timeout: 15_000,
  })
  await expect(ada.locator(T('ai-error'))).toHaveCount(0) // said once
  // What the colleague wrote is on the screen now, without a reload.
  await expect(ada.locator(T('script-editor'))).toContainText('A colleague wrote this line.')
  const taken = ada.locator(T('ai-block')).filter({ has: ada.locator(T('ai-block-taken')) })
  await expect(taken).toHaveCount(1)
  // The hook is 1 in a script's numbering, so the third line is called Line 4.
  await expect(taken.locator(T('ai-block-name'))).toHaveText('Line 4')
  await expect(ada.locator(T('ai-draft-accept'))).toBeDisabled()
  expect(texts(9, 'en')).toHaveLength(7)
  await shot('29-place-taken')
  await laptop('30-place-taken-laptop')

  await taken.locator(T('ai-block-leave-out')).click()
  await expect(ada.locator(T('ai-block-taken'))).toHaveCount(0)
  await ada.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0, { timeout: 15_000 })
  const after = texts(9, 'en')
  expect(after.map(([, , origin]) => origin)).toEqual([
    'manual',
    'manual',
    'manual',
    'manual',
    'ai',
    'ai',
    'manual',
    'manual',
    'manual',
    'ai',
  ])
  expect(after[8]?.[1]).toBe('A colleague wrote this line.')
  await fieldWith('A colleague wrote this line.')
  await shot('31-gaps-accepted')
})

test('a draft with nothing left in it is not accepted', async () => {
  await ada.locator(T('script-add-hook')).click()
  await expect(ada.locator(T('ai-parts-open'))).toHaveText('Empty hooks and lines: 1', {
    timeout: 15_000,
  })
  const dialog = await openAsk(ada, 'ai-parts-ask')
  // The script names its concept (staging walk, part 2): it is said, not asked for.
  await expect(dialog.locator(T('ai-ask-own-concept'))).toBeVisible()
  await expect(dialog.locator(T('ai-ask-concept'))).toHaveCount(0)
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  await submit(ada)
  await expect(ada.locator(T('ai-block'))).toHaveCount(1, { timeout: 15_000 })
  await ada.locator(T('ai-draft-edit')).click()
  for (const field of ['audio', 'overlay', 'visual'])
    await ada
      .locator(`[data-test^="ai-field-hook_"][data-test$="_${field}"] textarea`)
      .first()
      .fill('')
  await ada.locator(T('ai-draft-save')).click()
  await expect(ada.locator(T('ai-block-left-out'))).toBeVisible()
  await ada.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-error'))).toContainText('has no text left to accept', {
    timeout: 15_000,
  })
  await shot('32-draft-empty')
  await ada.locator(T('ai-draft-throw-away')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0)
})

test('who speaks is asked, remembered for this creator in this visit only, and said to be sent', async () => {
  await openScript(10)
  await ada.locator(T('script-language-hu')).click()
  await expect(ada.locator(T('ai-texts-open'))).toHaveText('Empty texts in Hungarian: 9', {
    timeout: 15_000,
  })
  await shot('33-translation-bar')
  const dialog = await openAsk(ada, 'ai-texts-ask')
  await expect(dialog.locator(T('ai-ask-weak'))).toHaveCount(0)
  await expect(dialog.locator(T('ai-ask-speaker-goes'))).toContainText('is sent to the AI service')
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  await expect(ada.locator(T('ai-ask-submit'))).toBeDisabled() // nobody said who speaks
  await speaker('not_said').check()
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await shot('34-translation-ask')
  await cancelAsk(ada)
  const kept = await ada.evaluate(() =>
    JSON.stringify([{ ...localStorage }, { ...sessionStorage }, document.cookie]),
  )
  expect(kept).not.toContain('not_said')
  await openAsk(ada, 'ai-texts-ask')
  await expect(speaker('not_said')).toBeChecked()
  await cancelAsk(ada)
  await ada.reload()
  await ada.locator(T('script-language-hu')).click({ timeout: 30_000 })
  await openAsk(ada, 'ai-texts-ask')
  for (const who of ['woman', 'man', 'not_said']) await expect(speaker(who)).not.toBeChecked()
  await cancelAsk(ada)
})

test('a translation beside its English: too long stops; a missing number, the on-screen line and the speaker only warn', async () => {
  const ask = async (who: string, mark: string): Promise<void> => {
    const dialog = await openAsk(ada, 'ai-texts-ask')
    await speaker(who).check()
    await dialog
      .locator(`${T('ai-ask-product')} input`)
      .first()
      .fill('Oatvane Cup')
    await submit(ada, marked(mark))
    await expect(ada.locator(T('ai-pair'))).toHaveCount(9, { timeout: 15_000 })
  }
  await ask('woman', 'too_long')
  await expect(ada.locator(T('ai-mark-too-long'))).toHaveCount(1)
  await expect(ada.locator(T('ai-draft-accept'))).toBeDisabled()
  await expect(ada.locator(T('ai-speaker-not-said'))).toHaveCount(0)
  await shot('35-translation-too-long')

  await ask('woman', 'has_code')
  await expect(ada.locator(T('ai-mark-has-code'))).toHaveCount(1)
  await expect(ada.locator(T('ai-mark-too-long'))).toHaveCount(0)
  await expect(ada.locator(T('ai-draft-accept'))).toBeDisabled()
  await shot('36-translation-has-code')

  await ask('man', 'check_on_screen')
  await expect(ada.locator(T('ai-mark-check-on-screen'))).toHaveCount(2)
  await expect(ada.locator(T('ai-draft-accept'))).toBeEnabled()
  await shot('37-translation-on-screen')

  await ask('not_said', 'number_missing')
  await expect(ada.locator(T('ai-mark-number-missing')).first()).toBeVisible()
  await expect(ada.locator(T('ai-speaker-not-said'))).toContainText('gender was not given')
  await expect(ada.locator(T('ai-draft-accept'))).toBeEnabled()
  expect(await ada.locator(T('ai-box')).innerText()).not.toMatch(/native|reviewed|proofread/i) // T5
  await shot('38-translation-number-missing')
  await laptop('39-translation-laptop')
  expect(texts(10, 'hu')).toEqual([])
  await ada.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0, { timeout: 15_000 })
  expect(texts(10, 'hu').map(([, , origin]) => origin)).toEqual(Array(9).fill('ai'))
  expect(texts(10, 'en').map(([, , origin]) => origin)).toEqual(Array(9).fill('manual'))
})

test('translate again: the eight untouched AI texts, never the line a person changed', async () => {
  await ada.locator(T('script-language-sk')).click()
  await expect(ada.locator(T('ai-again-open'))).toHaveText('Unchanged AI texts in Slovak: 8', {
    timeout: 15_000,
  })
  await expect(ada.locator(T('ai-texts'))).toHaveCount(0)
  await shot('40-translate-again-bar')
  const before = texts(10, 'sk')
  const dialog = await openAsk(ada, 'ai-again-ask')
  await expect(dialog.locator(T('ai-ask-intro'))).toContainText(
    'A text a person wrote or changed stays',
  )
  await speaker('woman').check()
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  await shot('41-translate-again-ask')
  await submit(ada)
  await expect(ada.locator(T('ai-pair'))).toHaveCount(8, { timeout: 15_000 })
  await expect(ada.locator(T('ai-mark-replaces'))).toHaveCount(8)
  expect(texts(10, 'sk')).toEqual(before)
  await shot('42-translate-again-draft')
  await ada.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0, { timeout: 15_000 })
  const after = texts(10, 'sk')
  expect(after[7]).toEqual(before[7]) // the person's line
  expect(after.filter((x, i) => x[1] !== before[i]?.[1])).toHaveLength(8)
  await shot('43-translate-again-accepted')
})

test('Irish: one honest line that the result is likely weaker', async () => {
  await openScript(11)
  const dialog = await openAsk(ada, 'ai-texts-ask')
  await expect(dialog.locator(T('ai-ask-weak'))).toContainText(
    'likely weaker in this language (Irish)',
  )
  await shot('44-weak-language')
  await cancelAsk(ada)
})

test('refusals in place: a language that is not offered, one that left the market, no English, a script that is gone or not a draft', async () => {
  const languages = (list: string[]) =>
    call(ada, 'PUT', waveApi(11, `strategy/markets/${oat(11).market}/script-languages`), {
      languages: list,
    })
  // The market loses Irish while the dialog is open.
  const dialog = await openAsk(ada, 'ai-texts-ask')
  await speaker('man').check()
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  expect((await languages(['tr'])).status).toBe(200)
  await refusedWith(ada, 'language')
  await shot('45-language-not-in-market')
  await cancelAsk(ada)

  await openScript(11)
  await expect(ada.locator(T('ai-language-closed'))).toContainText(
    'Turkish: AI translation is not offered for this language.',
    { timeout: 15_000 },
  )
  await expect(ada.locator(T('ai-texts-ask'))).toHaveCount(0)
  await shot('46-language-not-offered')

  // A script with no English has nothing to translate.
  expect((await languages(['ga'])).status).toBe(200)
  const concepts = await call(ada, 'GET', waveApi(11, `strategy/concepts?market=${oat(11).market}`))
  const concept = (concepts.body as { data: { id: string }[] }).data[0]?.id
  expect(
    (await call(ada, 'POST', waveApi(11, 'strategy/scripts'), { slot: oat(11).slot, concept }))
      .status,
  ).toBe(201)
  await ada.goto(step(11, 'scripts'))
  await ada.locator('[data-test^="rail-script-"]').nth(1).click({ timeout: 30_000 })
  await expect(ada.locator(T('script-title'))).toContainText('2')
  await ada.waitForLoadState('networkidle')
  await expect(ada.locator(T('ai-texts'))).toHaveCount(0)

  // Sent to the client meanwhile: no longer a draft, said where the buttons were.
  await openScript(9)
  await expect(ada.locator(T('ai-texts-open'))).toBeVisible({ timeout: 15_000 })
  const gone = await openAsk(ada, 'ai-texts-ask')
  await speaker('man').check()
  await gone
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  const at = `strategy/scripts/${oat(9).script}`
  expect((await call(ada, 'POST', waveApi(9, `${at}/versions`))).status).toBe(201)
  await refusedWith(ada, 'no longer a draft')
  await shot('47-not-draft-refused')
  await cancelAsk(ada)
  await ada.reload()
  await expect(ada.locator(T('ai-script-closed'))).toContainText('no longer a draft', {
    timeout: 30_000,
  })
  await expect(ada.locator(T('ai-parts-ask'))).toHaveCount(0)
  await shot('48-not-draft')

  await openScript(10)
  await ada.locator(T('script-language-hu')).click()
  const last = await openAsk(ada, 'ai-again-ask')
  await speaker('man').check()
  await last
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  expect(
    (await call(ada, 'POST', waveApi(10, `strategy/scripts/${oat(10).script}/archive`))).status,
  ).toBeLessThan(300)
  await refusedWith(ada, 'This was removed by someone else.')
  await shot('49-script-gone')
  await cancelAsk(ada)
})

test('a run that ends without a draft says why, and the script is as it was', async () => {
  await ada.goto(step(8, 'scripts'))
  await ada.locator(T(`rail-ai-${oat(8).slot}`)).click({ timeout: 30_000 })
  const dialog = await openAsk(ada, 'ai-new-ask')
  await choose(ada, 'ai-ask-concept', 'Seven things')
  await dialog
    .locator(`${T('ai-ask-product')} input`)
    .first()
    .fill('Oatvane Cup')
  await ada.locator(T('ai-ask-submit')).click()
  await expect(ada.locator(T('ai-running'))).toBeVisible({ timeout: 15_000 })
  await shot('50-new-script-running')
  worker(`$ai->then(new AiAnswer(AiAnswer::REFUSED, '', 900, 5));`)
  await expect(ada.locator(T('ai-failure'))).toContainText('did not want to write this', {
    timeout: 15_000,
  })
  await expect(ada.locator(T('ai-draft'))).toHaveCount(0)
  await shot('51-new-script-refused')
})
