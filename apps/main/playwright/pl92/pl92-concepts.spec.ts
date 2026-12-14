import { mkdirSync } from 'node:fs'

import { expect, test, type BrowserContext, type Page } from '@playwright/test'

import { signInThroughPage } from '../../../portal/playwright/fixtures/stack'
import { neutralizeThrottle, restoreThrottle } from '../fixtures/test-helpers'
import { ADA, signInAgency, signInMain } from '../pl71/kit'
import {
  aiCalls,
  call,
  ids,
  marked,
  noSidewaysScroll,
  oat,
  openAsk,
  setLimits,
  step,
  submit,
  T,
  waveApi,
} from './kit'

/**
 * PL-9.2 — AI drafts of concepts in a real browser against the real API and the PRETEND provider: ask, run, edit, accept, throw away; the
 * mark of an accepted concept; then the two walls (the client's portal and the creator see no mark and no word of it) and both flags off.
 * Run ALONE: `DB_DATABASE=<throwaway> pnpm exec playwright test --config playwright.pl92.config.ts playwright/pl92/pl92-concepts.spec.ts`.
 */
const SHOTS = process.env.PL92_SHOTS ?? 'test-results/pl92-shots'
const VERA = 'vera@client.example.test'
const HOST = 'http://127.0.0.1:8000'

test.describe.configure({ mode: 'serial' })
let adaCtx: BrowserContext
let olgaCtx: BrowserContext
let veraCtx: BrowserContext
let ada: Page
let olga: Page
let vera: Page

async function shot(page: Page, name: string): Promise<void> {
  await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true, animations: 'disabled' })
}
const draft = (title: string) =>
  ada.locator(T('ai-draft')).filter({ has: ada.locator(T('ai-draft-title'), { hasText: title }) })

test.beforeAll(async ({ browser, request }) => {
  test.setTimeout(240_000)
  mkdirSync(SHOTS, { recursive: true })
  await neutralizeThrottle(request, 'auth-ip')
  await neutralizeThrottle(request, 'auth-login-email')
  const size = { viewport: { width: 1600, height: 1000 } }
  adaCtx = await browser.newContext(size)
  olgaCtx = await browser.newContext({ viewport: { width: 390, height: 844 } })
  veraCtx = await browser.newContext({ ...size, baseURL: 'http://portal.localhost:5175' })
  ada = await adaCtx.newPage()
  olga = await olgaCtx.newPage()
  vera = await veraCtx.newPage()
  await signInAgency(ada, ADA)
  await signInMain(olga, ids().olga)
  await signInThroughPage(vera, request, ids().key, VERA)
  setLimits({ platform: 25_000, agency: 5_000, run: 50 })
})
test.afterAll(async ({ request }) => {
  await Promise.all([adaCtx.close(), olgaCtx.close(), veraCtx.close()])
  await restoreThrottle(request, 'auth-ip')
  await restoreThrottle(request, 'auth-login-email')
})

test('a market without concepts: the dialog says what is sent, then three to six drafts come, each with its persona', async () => {
  await ada.goto(step(7, 'concepts'))
  await expect(ada.locator(T('concepts-empty'))).toBeVisible({ timeout: 30_000 })
  await shot(ada, '01-concepts-empty')
  const dialog = await openAsk(ada, 'ai-ask')
  await expect(dialog.locator(T('ai-ask-title'))).toContainText('Slovakia')
  await expect(dialog.locator(`${T('ai-ask-sent')} li`)).toHaveCount(5)
  await expect(dialog.locator(T('ai-ask-not-sent'))).toContainText('Never sent')
  await expect(ada.locator(T('ai-ask-submit'))).toBeEnabled({ timeout: 15_000 })
  await shot(ada, '02-concepts-ask')
  await submit(ada, marked('has_code'))

  const cards = ada.locator(T('ai-draft'))
  await expect(cards).toHaveCount(3, { timeout: 15_000 })
  // One for each of the three personas of this market.
  await expect(ada.locator(T('ai-draft-persona'))).toHaveCount(3)
  expect(new Set(await ada.locator(T('ai-draft-persona')).allInnerTexts()).size).toBe(3)
  await expect(ada.locator(T('concepts-grid'))).toHaveCount(0)
  await shot(ada, '03-concept-drafts')
  await ada.setViewportSize({ width: 1280, height: 800 })
  await noSidewaysScroll(ada)
  await shot(ada, '04-concept-drafts-laptop')
  await ada.setViewportSize({ width: 1600, height: 1000 })
})

test('an internal code stops the accepting until the draft was edited; then it is a concept with a small mark', async () => {
  const coded = draft('Sample idea 1')
  await expect(coded.locator(T('ai-draft-has-code'))).toBeVisible()
  await expect(ada.locator(T('ai-draft-has-code'))).toHaveCount(1)
  await expect(coded.locator(T('ai-draft-accept'))).toBeDisabled()
  await coded.locator(T('ai-draft-edit')).click()
  const form = ada.locator(T('ai-draft-form'))
  await form
    .locator(`${T('ai-field-hook')} textarea`)
    .first()
    .fill('The kettle clicks. So do I.')
  await form
    .locator(`${T('ai-field-title')} textarea`)
    .first()
    .fill('Click')
  await shot(ada, '05-concept-editing')
  await form.locator(T('ai-draft-save')).click()
  const mine = draft('Click')
  await expect(mine.locator(T('ai-draft-edited'))).toBeVisible()
  await expect(mine.locator(T('ai-draft-has-code'))).toHaveCount(0)
  await expect(ada.locator(T('concepts-grid'))).toHaveCount(0) // an edit is still a draft
  await mine.locator(T('ai-draft-accept')).click()
  await expect(ada.locator(T('concept-title'))).toHaveText(['Click'], { timeout: 15_000 })
  await expect(ada.locator(T('concept-from-ai'))).toHaveCount(1)
  await expect(ada.locator(T('ai-draft'))).toHaveCount(2)
})

test('asked again: two accepted together, the rest thrown away after a question; a concept written by hand has no mark', async () => {
  const dialog = await openAsk(ada, 'ai-ask')
  await expect(dialog.locator(T('ai-ask-replaces'))).toBeVisible() // two drafts still wait
  await submit(ada)
  await expect(ada.locator(T('ai-draft'))).toHaveCount(3, { timeout: 15_000 })
  for (const title of ['Sample idea 2', 'Sample idea 3'])
    await draft(title)
      .locator(`${T('ai-draft-choose')} input`)
      .check()
  await ada.locator(T('ai-accept-chosen')).click()
  await expect(ada.locator(T('concept-title'))).toHaveText(
    ['Click', 'Sample idea 2', 'Sample idea 3'],
    { timeout: 15_000 },
  )
  await ada.locator(`${T('ai-choose-all')} input`).check()
  await ada.locator(T('ai-throw-chosen')).click()
  await ada.locator(T('ai-throw-confirm')).click()
  await expect(ada.locator(T('ai-box'))).toHaveCount(0)

  const persona = await ada.evaluate(
    async (p) =>
      (
        (await (await fetch(p, { headers: { Accept: 'application/json' } })).json()) as {
          data: { id: string }[]
        }
      ).data[0]?.id,
    waveApi(7, `strategy/personas?market=${oat(7).market}`),
  )
  const made = await call(ada, 'POST', waveApi(7, 'strategy/concepts'), {
    market: oat(7).market,
    persona,
    title: 'Written by a person',
  })
  expect(made.status).toBe(201)
  await ada.reload()
  await expect(ada.locator(T('concept-title'))).toHaveCount(4, { timeout: 30_000 })
  await expect(ada.locator(T('concept-from-ai'))).toHaveCount(3)
  await shot(ada, '06-concepts-accepted')
})

test('the client reads a script that came from AI drafts: no mark, no button, no request and no word about AI', async () => {
  const calls = aiCalls(vera)
  await vera.goto(`/b/${ids().key}/w/${oat(12).id}?section=scripts&market=${oat(12).market}`)
  await expect(vera.locator(T('cv-script'))).toBeVisible({ timeout: 30_000 })
  const text = await vera.locator('body').innerText()
  expect(text).toContain('I have 90 seconds before the lift comes.') // the control: the accepted text is there
  expect(text).not.toMatch(/\bAI\b/)
  expect(text).not.toMatch(/\bdraft/i)
  expect(await vera.content()).not.toMatch(/data-test="ai-|from-ai/)
  expect(calls.seen).toEqual([])
  calls.stop()
  await shot(vera, '07-portal-script')
})

test('the creator reads the same script: no mark and no word about AI', async () => {
  const calls = aiCalls(olga)
  await olga.goto(`/creator/assignments/${ids().assignment}/brief`)
  await expect(olga.locator('[data-testid="creator-brief-title"]')).toBeVisible({ timeout: 30_000 })
  await expect(olga.locator('body')).toContainText('I have 90 seconds before the lift comes.')
  const text = await olga.locator('body').innerText()
  expect(text).not.toMatch(/\bAI\b/)
  expect(text).not.toMatch(/\bdraft/i)
  expect(await olga.content()).not.toMatch(/data-test(id)?="[^"]*\bai\b/)
  expect(calls.seen).toEqual([])
  calls.stop()
  await shot(olga, '08-creator-brief')
})

test('the agency sees the mark on that script, and with either flag off no page has a node or a request of it', async ({
  request,
}) => {
  const headers = { Accept: 'application/json' }
  const flag = `${HOST}/api/v1/_test/feature-flag/ai_enabled`
  const script = step(12, 'scripts')
  await ada.goto(script)
  await expect(ada.locator(T('script-editor'))).toBeVisible({ timeout: 30_000 })
  await expect(ada.locator('[data-test$="-en-ai"]').first()).toBeVisible()
  await expect(ada.locator(T('ai-script-closed'))).toContainText('no longer a draft')
  await shot(ada, '09-script-marks-not-draft')

  expect((await request.delete(flag, { headers })).status()).toBe(200)
  const calls = aiCalls(ada)
  for (const [path, ready, name] of [
    [step(7, 'concepts'), 'concepts-grid', '10-concepts-flag-off'],
    [script, 'script-editor', '11-scripts-flag-off'],
    [step(8, 'scripts'), 'scripts-rail', '12-no-script-flag-off'],
  ] as const) {
    await ada.goto(path)
    await expect(ada.locator(T(ready))).toBeVisible({ timeout: 30_000 })
    await ada.waitForLoadState('networkidle')
    await expect(
      ada.locator('[data-test^="ai-"], [data-test^="rail-ai-"], [data-test$="-ai"]'),
    ).toHaveCount(0)
    // The accepted sample texts name the pretend AI themselves; the words of this feature are "AI draft".
    expect(await ada.locator('body').innerText()).not.toMatch(/AI draft/i)
    await shot(ada, name)
  }
  expect(calls.seen).toEqual([])
  // The control: on again, the same page has it again, and asks for it.
  expect((await request.post(flag, { headers })).status()).toBe(200)
  await ada.goto(step(8, 'scripts'))
  await ada.locator(T(`rail-ai-${oat(8).slot}`)).click({ timeout: 30_000 })
  await expect(ada.locator(T('ai-new-ask'))).toBeVisible()
  expect(calls.seen.length).toBeGreaterThan(0)

  // With the flag of creators and scripts off, the same address has nothing of it, whatever the AI flag says.
  const scripts = `${HOST}/api/v1/_test/feature-flag/creators_scripts_enabled`
  expect((await request.delete(scripts, { headers })).status()).toBe(200)
  calls.seen.length = 0
  await ada.goto(step(8, 'scripts', `?draft=${oat(8).slot}`))
  await ada.waitForLoadState('networkidle')
  await expect(ada.locator(T('agency-layout'))).toBeVisible()
  await expect(ada.locator('[data-test^="ai-"], [data-test^="rail-ai-"]')).toHaveCount(0)
  expect(calls.seen).toEqual([])
  calls.stop()
  await shot(ada, '13-scripts-flag-off')
  expect((await request.post(scripts, { headers })).status()).toBe(200)
})
